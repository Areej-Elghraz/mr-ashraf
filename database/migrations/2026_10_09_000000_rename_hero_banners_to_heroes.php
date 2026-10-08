<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * "Hero Banner" becomes "Hero", and the singleton row always exists.
 *
 * up() (idempotent; never overwrites configured content):
 * 1. hero_banners -> heroes.
 * 2. title / description / image become nullable (an unconfigured Hero is all-null).
 * 3. The single-row guard is (re)created under the new name: CHECK (id = 1) on
 *    MySQL/MariaDB/PostgreSQL, BEFORE INSERT/UPDATE triggers on SQLite (SQLite rebuilds
 *    the table when columns change, which drops triggers, so they are always recreated).
 * 4. A configured image under hero_banners/ is copied to heroes/, the row's path is updated,
 *    and only then is the old file deleted (a missing file leaves the path untouched).
 * 5. Row id 1 is inserted with null content when absent (insert-or-ignore).
 *
 * down() reverses it: the all-null placeholder row is removed, the image is moved back,
 * the columns become NOT NULL again and the table is renamed back. It refuses (changing
 * nothing) while a partially empty row exists, since NOT NULL could not be restored.
 */
return new class extends Migration
{
    private const OLD_TABLE = 'hero_banners';

    private const TABLE = 'heroes';

    private const OLD_DIRECTORY = 'hero_banners';

    private const DIRECTORY = 'heroes';

    public function up(): void
    {
        if (Schema::hasTable(self::OLD_TABLE) && ! Schema::hasTable(self::TABLE)) {
            $this->dropGuard(self::OLD_TABLE);
            Schema::rename(self::OLD_TABLE, self::TABLE);
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->string('title')->nullable()->change();
            $table->string('description')->nullable()->change();
            $table->string('image')->nullable()->change();
        });

        $this->dropGuard(self::TABLE);
        $this->createGuard(self::TABLE);

        $this->moveImage(self::OLD_DIRECTORY, self::DIRECTORY, self::TABLE);

        DB::table(self::TABLE)->insertOrIgnore([
            'id' => 1,
            'title' => null,
            'description' => null,
            'image' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        // The automatically created, never configured row did not exist before.
        DB::table(self::TABLE)->whereNull('title')->whereNull('description')->whereNull('image')->delete();

        if (DB::table(self::TABLE)->where(fn ($q) => $q->whereNull('title')->orWhereNull('description')->orWhereNull('image'))->exists()) {
            throw new RuntimeException('Cannot restore hero_banners: the Hero row is partially empty and the old columns are NOT NULL. Nothing was changed.');
        }

        $this->moveImage(self::DIRECTORY, self::OLD_DIRECTORY, self::TABLE);

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->string('title')->nullable(false)->change();
            $table->string('description')->nullable(false)->change();
            $table->string('image')->nullable(false)->change();
        });

        $this->dropGuard(self::TABLE);
        Schema::rename(self::TABLE, self::OLD_TABLE);
        $this->dropGuard(self::OLD_TABLE);
        $this->createGuard(self::OLD_TABLE);
    }

    private function createGuard(string $table): void
    {
        $name = "{$table}_single_row";

        if (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $event) {
                $trigger = $name.'_'.strtolower($event);

                DB::unprepared(<<<SQL
                    CREATE TRIGGER {$trigger} BEFORE {$event} ON {$table}
                    FOR EACH ROW WHEN NEW.id <> 1
                    BEGIN
                        SELECT RAISE(ABORT, '{$table} holds a single row (id = 1)');
                    END
                    SQL);
            }

            return;
        }

        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK (id = 1)");
    }

    /**
     * Drop every single-row guard (old or new name) attached to the table, if present.
     */
    private function dropGuard(string $table): void
    {
        $names = ['hero_banners_single_row', 'heroes_single_row'];

        if (DB::getDriverName() === 'sqlite') {
            foreach ($names as $name) {
                foreach (['insert', 'update'] as $event) {
                    DB::unprepared("DROP TRIGGER IF EXISTS {$name}_{$event}");
                }
            }

            return;
        }

        $existing = DB::table('information_schema.table_constraints')
            ->where('constraint_type', 'CHECK')
            ->where('table_name', $table)
            ->whereIn('constraint_name', $names)
            ->when(DB::getDriverName() !== 'pgsql', fn ($q) => $q->where('constraint_schema', DB::getDatabaseName()))
            ->pluck('constraint_name');

        foreach ($existing as $name) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$name}");
        }
    }

    /**
     * Copy the configured image to the new directory, point the row at it, then delete the
     * old file. Never touches a missing file or a path outside $from.
     */
    private function moveImage(string $from, string $to, string $table): void
    {
        $disk = Storage::disk('public');

        foreach (DB::table($table)->where('image', 'like', "{$from}/%")->get(['id', 'image']) as $row) {
            if (! $disk->exists($row->image)) {
                continue;
            }

            $target = $to.'/'.basename($row->image);

            if (! $disk->exists($target) && ! $disk->copy($row->image, $target)) {
                continue;
            }

            DB::table($table)->where('id', $row->id)->update(['image' => $target]);
            $disk->delete($row->image);
        }
    }
};
