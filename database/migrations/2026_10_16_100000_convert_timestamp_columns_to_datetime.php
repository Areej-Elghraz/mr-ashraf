<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every application TIMESTAMP column becomes DATETIME (MySQL / MariaDB only; SQLite stores
 * both as text and is untouched).
 *
 * Why: the application writes and reads UTC wall-clock values ('Y-m-d H:i:s', app timezone
 * UTC). A TIMESTAMP column additionally converts every value through the connection's
 * SESSION time zone (here SYSTEM = Asia/Riyadh), so the stored instant is skewed by that
 * offset, a dump/restore to a server in another time zone shifts all values, and the type
 * ends in 2038. DATETIME stores the wall value as is: no conversion, range up to 9999.
 *
 * Preserving the values: MariaDB converts TIMESTAMP -> DATETIME by rendering each stored
 * instant in the CURRENT SESSION time zone, i.e. exactly the string the application reads.
 * That is only true in the session time zone the data was written with. The application
 * has never set a connection time zone (config database.connections.mysql.timezone is
 * null), so that is the server's GLOBAL time zone: this migration switches the session to
 *
 * @@GLOBAL.time_zone for the conversion (whatever the connection is configured with) and
 * restores it afterwards. Run it BEFORE configuring a UTC connection time zone.
 *
 * Nullability and DEFAULT CURRENT_TIMESTAMP are preserved per column; indexes are kept by
 * MODIFY. Refuses (changing nothing) when a zero date exists. down() converts back under the
 * same rule and refuses while any value is outside the TIMESTAMP range.
 */
return new class extends Migration
{
    /** @var array<string, array<int, string>> table => columns (every TIMESTAMP column today) */
    private const COLUMNS = [
        'abouts' => ['created_at', 'updated_at'],
        'app_links' => ['created_at', 'updated_at'],
        'categories' => ['created_at', 'updated_at', 'deleted_at'],
        'contact_information' => ['created_at', 'updated_at'],
        'deletion_blocks' => ['created_at'],
        'failed_jobs' => ['failed_at'],
        'faqs' => ['created_at', 'updated_at'],
        'governorates' => ['created_at', 'updated_at'],
        'heroes' => ['created_at', 'updated_at'],
        'password_reset_tokens' => ['created_at'],
        'personal_access_tokens' => ['last_used_at', 'expires_at', 'created_at', 'updated_at'],
        'platform_notifications' => ['published_at', 'pushed_at', 'push_last_attempted_at', 'created_at', 'updated_at', 'push_next_attempt_at'],
        'platform_statistics' => ['created_at', 'updated_at'],
        'products' => ['featured_from', 'featured_until', 'featured_cancelled_at', 'new_started_at', 'created_at', 'updated_at', 'deleted_at'],
        'product_images' => ['created_at', 'updated_at'],
        'social_links' => ['created_at', 'updated_at'],
        'suppliers' => ['created_at', 'updated_at', 'deleted_at'],
        'supplier_contacts' => ['created_at', 'updated_at'],
        'users' => ['email_verified_at', 'created_at', 'updated_at'],
        'visibility_blocks' => ['created_at'],
    ];

    public function up(): void
    {
        $this->convert('timestamp', 'DATETIME', function (string $table, string $column) {
            if (DB::table($table)->where($column, '0000-00-00 00:00:00')->exists()) {
                throw new RuntimeException("Cannot convert {$table}.{$column}: it holds zero dates. Nothing was changed.");
            }
        });
    }

    public function down(): void
    {
        $this->convert('datetime', 'TIMESTAMP', function (string $table, string $column) {
            // TIMESTAMP range (rendered in the global session time zone used for the conversion).
            $outside = DB::table($table)->whereNotNull($column)
                ->where(fn ($q) => $q->where($column, '<', DB::raw('FROM_UNIXTIME(1)'))->orWhere($column, '>', DB::raw('FROM_UNIXTIME(2147483647)')))
                ->exists();

            if ($outside) {
                throw new RuntimeException("Cannot convert {$table}.{$column} back to TIMESTAMP: it holds values outside 1970-2038. Nothing was changed.");
            }
        });
    }

    /**
     * @param  callable(string, string): void  $guard  runs for every column BEFORE any change
     */
    private function convert(string $from, string $to, callable $guard): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $sessionZone = DB::selectOne('SELECT @@SESSION.time_zone AS tz')->tz;
        DB::statement('SET time_zone = @@GLOBAL.time_zone');

        try {
            $plan = [];

            foreach (self::COLUMNS as $table => $columns) {
                foreach ($columns as $column) {
                    $info = DB::selectOne(
                        'SELECT data_type, is_nullable, column_default, extra FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
                        [$table, $column]
                    );

                    if ($info === null) {
                        throw new RuntimeException("Column {$table}.{$column} does not exist. Nothing was changed.");
                    }

                    if (strtolower($info->data_type) !== $from) {
                        continue; // already converted (re-run safe)
                    }

                    if ($info->extra !== '' && $info->extra !== null) {
                        throw new RuntimeException("{$table}.{$column} has an unexpected attribute ({$info->extra}). Nothing was changed.");
                    }

                    $guard($table, $column);

                    $definition = "`{$column}` {$to} ".($info->is_nullable === 'YES' ? 'NULL' : 'NOT NULL');
                    $default = $info->column_default === null ? null : strtolower(trim($info->column_default));

                    if ($default !== null && $default !== 'null') {
                        if (! in_array($default, ['current_timestamp()', 'current_timestamp'], true)) {
                            throw new RuntimeException("{$table}.{$column} has an unexpected default ({$info->column_default}). Nothing was changed.");
                        }
                        $definition .= ' DEFAULT CURRENT_TIMESTAMP';
                    } elseif ($info->is_nullable === 'YES') {
                        $definition .= ' DEFAULT NULL';
                    }

                    $plan[$table][] = "MODIFY {$definition}";
                }
            }

            // Every guard passed: now change the schema (one ALTER per table).
            foreach ($plan as $table => $modifications) {
                DB::statement("ALTER TABLE `{$table}` ".implode(', ', $modifications));
            }
        } finally {
            DB::statement('SET time_zone = ?', [$sessionZone]);
        }
    }
};
