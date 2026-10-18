<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * `php artisan content:audit-limits` lists stored values over the configured limits and never
 * writes anything.
 */
class AuditContentLimitsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_nothing_when_all_values_fit(): void
    {
        Product::factory()->create();

        $this->artisan('content:audit-limits')
            ->expectsOutput('Product specification values longer than 40 characters: 0')
            ->expectsOutput('Category names longer than 20 characters: 0')
            ->expectsOutput('Read-only report: no record was changed.')
            ->assertSuccessful();
    }

    public function test_reports_over_limit_values_with_identifiers_without_changing_them(): void
    {
        $parent = Category::factory()->create(['name' => Str::repeat('ق', 21)]);
        $child = Category::factory()->create(['name' => Str::repeat('ف', 25), 'parent_id' => $parent->id]);
        Category::factory()->create(['name' => Str::repeat('ك', 20)]);

        $product = Product::factory()->create([
            'category_id' => $child->id,
            'name' => 'كنبة',
            'color' => Str::repeat('ل', 41),
            'pieces_count' => Str::repeat('ع', 300),
            'size' => Str::repeat('م', 40),
        ]);
        $trashed = Product::factory()->create(['category_id' => $child->id, 'name' => 'ترابيزة', 'base_material' => Str::repeat('خ', 50)]);
        $trashed->delete();

        $before = DB::table('products')->orderBy('id')->get()->toJson().DB::table('categories')->orderBy('id')->get()->toJson();

        $this->artisan('content:audit-limits')
            ->expectsOutput('Product specification values longer than 40 characters: 3')
            ->expectsTable(['product_id', 'product_name', 'field', 'length', 'trashed'], [
                [$product->id, 'كنبة', 'color', 41, 'no'],
                [$product->id, 'كنبة', 'pieces_count', 300, 'no'],
                [$trashed->id, 'ترابيزة', 'base_material', 50, 'yes'],
            ])
            ->expectsOutput('Category names longer than 20 characters: 2')
            ->expectsTable(['category_id', 'type', 'parent_id', 'name', 'length', 'trashed'], [
                [$parent->id, 'parent', '-', Str::repeat('ق', 21), 21, 'no'],
                [$child->id, 'child', $parent->id, Str::repeat('ف', 25), 25, 'no'],
            ])
            ->assertSuccessful();

        $after = DB::table('products')->orderBy('id')->get()->toJson().DB::table('categories')->orderBy('id')->get()->toJson();
        $this->assertSame($before, $after);
    }

    public function test_uses_the_configured_limits(): void
    {
        config(['mr_ashraf.content_limits.product_specification_value' => 3, 'mr_ashraf.content_limits.category_name' => 100]);
        Product::factory()->create(['color' => 'أحمر', 'size' => 'كبير', 'base_material' => 'خشب', 'style_pattern' => 'X', 'pieces_count' => '3', 'manufacturing_origin_country' => 'مصر']);

        $this->artisan('content:audit-limits')
            ->expectsOutput('Product specification values longer than 3 characters: 2')
            ->expectsOutput('Category names longer than 100 characters: 0')
            ->assertSuccessful();
    }
}
