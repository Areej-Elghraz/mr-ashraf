<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Support\MariaDbGate;
use Tests\TestCase;

class AuthV2MigrationCompatibilityTest extends TestCase
{
    public function test_fresh_install_has_the_final_email_otp_schema(): void
    {
        if (getenv('INTEGRATION_SCENARIO') !== 'fresh') {
            $this->markTestSkipped('Dedicated fresh-install database only.');
        }
        MariaDbGate::assert();
        $this->assertSame(45, DB::table('migrations')->count());
        $this->assertFinalSchema();
    }

    public function test_populated_original_upgrade_preserves_business_data_and_revokes_only_user_tokens(): void
    {
        if (getenv('INTEGRATION_SCENARIO') !== 'upgrade') {
            $this->markTestSkipped('Dedicated populated-upgrade database only.');
        }
        MariaDbGate::assert();
        $this->assertSame([], Schema::getTables());
        $paths = array_values(array_filter(glob(database_path('migrations/*.php')), fn (string $path): bool => basename($path) < '2026_10_26'));
        $this->assertCount(40, $paths);
        $this->assertSame(0, Artisan::call('migrate', ['--path' => $paths, '--realpath' => true, '--force' => true]));
        $this->assertSame(40, DB::table('migrations')->count());
        $this->assertFalse(Schema::hasColumn('users', 'auth_epoch'));

        $admin = User::factory()->create(['email' => 'admin@example.invalid', 'phone' => '01000000000', 'password' => Hash::make('SyntheticUpgradePassword!42')]);
        $category = Category::factory()->create(['name' => 'Upgrade fixture']);
        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id, 'supplier_id' => $supplier->id]);
        DB::table('product_images')->insert(['product_id' => $product->id, 'path' => 'products/upgrade-fixture.jpg', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('sessions')->insert(['id' => 'upgrade-synthetic-session', 'user_id' => $admin->id, 'payload' => base64_encode('synthetic'), 'last_activity' => time()]);
        foreach (['user', User::class, Supplier::class] as $type) {
            DB::table('personal_access_tokens')->insert(['tokenable_type' => $type, 'tokenable_id' => $admin->id, 'name' => 'synthetic-upgrade', 'token' => hash('sha256', $type), 'abilities' => '["access"]', 'created_at' => now(), 'updated_at' => now()]);
        }
        $beforeUser = (array) DB::table('users')->where('id', $admin->id)->first();
        $before = $this->businessSnapshot();
        $paths = array_values(array_filter(glob(database_path('migrations/*.php')), fn (string $path): bool => basename($path) >= '2026_10_26'));
        $this->assertCount(5, $paths);
        $this->assertSame(0, Artisan::call('migrate', ['--path' => array_slice($paths, 0, 4), '--realpath' => true, '--force' => true]));
        DB::statement("SET time_zone = '+03:00'");
        DB::table('admin_login_challenges')->insert([
            'user_id' => $admin->id, 'purpose' => 'bearer', 'binding_hash' => str_repeat('a', 64),
            'code_hash' => str_repeat('b', 64), 'expires_at' => '2026-10-28 12:05:00',
            'created_at' => '2026-10-28 12:00:00', 'updated_at' => '2026-10-28 12:01:00',
        ]);
        $this->assertSame(0, Artisan::call('migrate', ['--path' => array_slice($paths, 4), '--realpath' => true, '--force' => true]));
        $this->assertSame('+03:00', DB::selectOne('SELECT @@SESSION.time_zone AS zone')->zone);
        foreach (['+00:00', '+03:00', '-05:00'] as $zone) {
            DB::statement('SET time_zone = ?', [$zone]);
            $times = DB::table('admin_login_challenges')->where('user_id', $admin->id)->first(['created_at', 'updated_at']);
            $this->assertSame(['2026-10-28 09:00:00', '2026-10-28 09:01:00'], [$times->created_at, $times->updated_at]);
        }
        DB::statement("SET time_zone = '+00:00'");
        $afterUser = (array) DB::table('users')->where('id', $admin->id)->first();
        $this->assertSame(0, $afterUser['auth_epoch']);
        unset($afterUser['auth_epoch']);
        $this->assertSame($beforeUser, $afterUser);
        $this->assertTrue(Hash::check('SyntheticUpgradePassword!42', $afterUser['password']));
        $this->assertSame('bcrypt', password_get_info($afterUser['password'])['algoName']);
        $this->assertSame($before, $this->businessSnapshot());
        $this->assertSame([Supplier::class], DB::table('personal_access_tokens')->pluck('tokenable_type')->all());
        $this->assertSame(45, DB::table('migrations')->count());
        $this->assertSame(4, DB::table('migrations')->where('batch', 2)->count());
        $this->assertSame(1, DB::table('migrations')->where('batch', 3)->count());
        $this->assertFinalSchema();
    }

    private function assertFinalSchema(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'auth_epoch'));
        foreach (['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_used_step'] as $column) {
            $this->assertFalse(Schema::hasColumn('users', $column));
        }
        $this->assertSame(['id', 'user_id', 'purpose', 'binding_hash', 'code_hash', 'epoch', 'attempts', 'resend_count', 'expires_at', 'last_sent_at', 'consumed_at', 'created_at', 'updated_at'], Schema::getColumnListing('admin_login_challenges'));
        $types = DB::table('information_schema.columns')->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'admin_login_challenges')->whereIn('column_name', ['created_at', 'updated_at'])
            ->pluck('data_type')->all();
        $this->assertSame(['datetime', 'datetime'], $types);
        $indexes = Schema::getIndexes('admin_login_challenges');
        $this->assertNotEmpty(array_filter($indexes, fn (array $index): bool => $index['columns'] === ['purpose', 'binding_hash'] && $index['unique']));
        $this->assertNotEmpty(array_filter($indexes, fn (array $index): bool => $index['columns'] === ['expires_at']));
        $this->assertNotEmpty(array_filter($indexes, fn (array $index): bool => $index['columns'] === ['user_id']));
        $keys = Schema::getForeignKeys('admin_login_challenges');
        $this->assertCount(1, $keys);
        $this->assertSame(['user_id'], $keys[0]['columns']);
        $this->assertSame('users', $keys[0]['foreign_table']);
        $this->assertSame('cascade', $keys[0]['on_delete']);
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function businessSnapshot(): array
    {
        $snapshot = [];
        foreach (Schema::getTables() as $table) {
            $name = $table['name'];
            if (in_array($name, ['users', 'migrations', 'personal_access_tokens', 'admin_login_challenges'], true)) {
                continue;
            }
            $rows = DB::table($name)->get()->map(fn (object $row): array => (array) $row)->all();
            usort($rows, fn (array $a, array $b): int => strcmp(json_encode($a), json_encode($b)));
            $snapshot[$name] = $rows;
        }
        ksort($snapshot);

        return $snapshot;
    }
}
