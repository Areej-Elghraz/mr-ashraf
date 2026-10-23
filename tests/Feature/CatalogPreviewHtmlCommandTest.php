<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CatalogPreviewHtmlCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $out;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        config(['mr_ashraf.catalog.enabled' => false]);
        $this->out = Storage::disk('local')->path('preview/catalog.html');
    }

    private function file(string $directory): string
    {
        $im = imagecreatetruecolor(600, 500);
        imagefill($im, 0, 0, imagecolorallocate($im, 120, 80, 40));
        ob_start();
        imagejpeg($im);
        $path = $directory.'/'.Str::uuid().'.jpg';
        Storage::disk('public')->put($path, (string) ob_get_clean());

        return $path;
    }

    private function readySupplier(): Supplier
    {
        $supplier = Supplier::factory()->create(['logo' => $this->file('suppliers/logos'), 'catalog_cover' => $this->file('suppliers/catalog_covers')]);
        $supplier->contacts()->create(['type' => 'phone', 'value' => '01000000000']);
        $supplier->contacts()->create(['type' => 'whatsapp', 'value' => '01000000001']);
        $parent = Category::factory()->create(['image' => $this->file('categories')]);
        foreach (range(1, 8) as $i) {
            $product = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => $parent->id]);
            ProductImage::create(['product_id' => $product->id, 'path' => $this->file('product_images'), 'is_primary' => true]);
        }

        return $supplier;
    }

    public function test_writes_an_html_preview_without_writing_to_the_database(): void
    {
        $supplier = $this->readySupplier();
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^\s*(insert|update|delete|replace)/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        $this->artisan('catalog:preview-html', ['supplier' => $supplier->id, '--out' => $this->out, '--force' => true])
            ->expectsOutputToContain('Content key: ')
            ->expectsOutputToContain('Valid until: ')
            ->assertSuccessful();

        $this->assertSame([], $writes);
        $html = file_get_contents($this->out);
        $this->assertSame(6, substr_count($html, '<section class="catalog-page'));
        // Blade escapes the name (a Faker name may contain an apostrophe or ampersand).
        $this->assertStringContainsString(e($supplier->name), $html);
        $this->assertFalse(config('mr_ashraf.catalog.enabled'), 'the flag is restored');
    }

    public function test_requires_the_catalog_flag_or_force_and_never_forces_in_production(): void
    {
        $supplier = $this->readySupplier();

        $this->artisan('catalog:preview-html', ['supplier' => $supplier->id, '--out' => $this->out])->assertFailed();

        $this->app['env'] = 'production';
        $this->artisan('catalog:preview-html', ['supplier' => $supplier->id, '--out' => $this->out, '--force' => true])
            ->expectsOutput('--force is not available in production.')
            ->assertFailed();
        $this->assertFileDoesNotExist($this->out);
    }

    public function test_a_valid_at_is_accepted_and_an_invalid_at_is_rejected_before_reading_data(): void
    {
        $supplier = $this->readySupplier();

        $this->artisan('catalog:preview-html', ['supplier' => $supplier->id, '--out' => $this->out, '--force' => true, '--at' => '2026-10-19T12:00:00+03:00'])
            ->assertSuccessful();
        $this->assertFileExists($this->out);
        unlink($this->out);

        foreach (['tomorrow', '2026-02-30', '2026-13-01T10:00', '19/10/2026', '2026-10-19T25:00', '2026-10-19 12:00 +3'] as $at) {
            $queries = 0;
            DB::listen(function () use (&$queries) {
                $queries++;
            });

            $this->artisan('catalog:preview-html', ['supplier' => $supplier->id, '--out' => $this->out, '--force' => true, '--at' => $at])
                ->expectsOutputToContain('Invalid --at value')
                ->assertFailed();

            $this->assertSame(0, $queries, "{$at}: rejected before any query");
            $this->assertFileDoesNotExist($this->out, $at);
        }
    }

    public function test_a_failed_write_is_reported_and_leaves_no_partial_file(): void
    {
        $supplier = $this->readySupplier();
        $directory = dirname($this->out).'/existing-directory';
        mkdir($directory, 0775, true);

        $this->artisan('catalog:preview-html', ['supplier' => $supplier->id, '--out' => $directory, '--force' => true])
            ->expectsOutputToContain('Could not write')
            ->assertFailed();

        $this->assertDirectoryExists($directory);
        $this->assertSame([], glob(dirname($this->out).'/*.tmp-*'), 'no temp file left behind');
    }

    public function test_an_unavailable_catalog_reports_the_reasons(): void
    {
        $supplier = Supplier::factory()->create(['catalog_cover' => null]);

        $this->artisan('catalog:preview-html', ['supplier' => $supplier->id, '--out' => $this->out, '--force' => true])
            ->expectsOutputToContain('Catalog not available: not_enough_products')
            ->doesntExpectOutputToContain('catalog_cover')
            ->assertFailed();
        $this->assertFileDoesNotExist($this->out);
    }
}
