<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Supplier;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 2026_10_24_000000_drop_legacy_catalog_cover_from_categories: no-op on a fresh database, drops the
 * obsolete categories.catalog_cover column from a legacy one (rows and their image kept), and its
 * rollback restores only the empty column definition. suppliers.catalog_cover is never touched.
 */
class DropLegacyCategoryCatalogCoverMigrationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * DDL inside the test transaction: MariaDB commits it implicitly, so these run on SQLite
     * only (the MariaDB path is verified separately on a disposable database).
     */
    private function skipUnlessSqlite(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Re-running DDL inside the test transaction is SQLite-only.');
        }
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_10_24_000000_drop_legacy_catalog_cover_from_categories.php');
    }

    public function test_a_fresh_database_never_has_the_column_and_up_is_a_no_op(): void
    {
        $this->assertFalse(Schema::hasColumn('categories', 'catalog_cover'));
        $this->assertTrue(Schema::hasColumn('suppliers', 'catalog_cover'));

        $this->migration()->up();
        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('categories', 'catalog_cover'));
        $this->assertTrue(Schema::hasColumn('suppliers', 'catalog_cover'));
    }

    public function test_up_drops_the_legacy_column_and_keeps_the_rows_and_images(): void
    {
        $this->skipUnlessSqlite();

        // A database migrated before the removal.
        Schema::table('categories', fn (Blueprint $table) => $table->string('catalog_cover')->nullable()->after('image'));
        $category = Category::factory()->create(['image' => 'categories/kept.jpg']);
        $this->assertSame(1, DB::table('categories')->where('id', $category->id)->update(['catalog_cover' => 'categories/catalog_covers/old.jpg']));
        $supplier = Supplier::factory()->create(['catalog_cover' => 'suppliers/catalog_covers/kept.jpg']);

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('categories', 'catalog_cover'));
        $this->assertSame('categories/kept.jpg', DB::table('categories')->where('id', $category->id)->value('image'));
        $this->assertSame('suppliers/catalog_covers/kept.jpg', DB::table('suppliers')->where('id', $supplier->id)->value('catalog_cover'));
        // Category creation keeps working on the final schema.
        Category::factory()->create(['image' => 'categories/new.jpg']);
    }

    public function test_down_restores_only_the_empty_column_and_both_directions_are_repeatable(): void
    {
        $this->skipUnlessSqlite();

        $category = Category::factory()->create(['image' => 'categories/kept.jpg']);

        $this->migration()->down();
        $this->migration()->down();

        $this->assertTrue(Schema::hasColumn('categories', 'catalog_cover'));
        $this->assertNull(DB::table('categories')->where('id', $category->id)->value('catalog_cover'));
        $this->assertSame('categories/kept.jpg', DB::table('categories')->where('id', $category->id)->value('image'));

        $this->migration()->up();
        $this->assertFalse(Schema::hasColumn('categories', 'catalog_cover'));
        $this->assertTrue(Schema::hasColumn('suppliers', 'catalog_cover'));
    }
}
