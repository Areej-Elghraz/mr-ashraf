<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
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
            ->expectsOutput('Product names longer than 50 characters: 0')
            ->expectsOutput('Product descriptions longer than 180 characters: 0')
            ->expectsOutput('Supplier names longer than 50 characters: 0')
            ->expectsOutput('FAQ answers longer than 2000 characters: 0')
            ->expectsOutput('About bios longer than 5000 characters: 0')
            ->expectsOutput('Read-only report: no record was changed.')
            ->assertSuccessful();
    }

    public function test_reports_over_limit_faq_answers_and_about_bios_without_changing_them(): void
    {
        DB::table('faqs')->insert([
            ['question' => 'سؤال قصير؟', 'answer' => str_repeat('ج', 2000), 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()],
            ['question' => 'سؤال طويل الإجابة؟', 'answer' => str_repeat('ج', 2001), 'is_visible' => false, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('abouts')->insert(['bio' => str_repeat('ب', 5001), 'created_at' => now(), 'updated_at' => now()]);
        $snapshot = fn () => [DB::table('faqs')->orderBy('id')->pluck('answer')->all(), DB::table('abouts')->pluck('bio')->all()];
        $before = $snapshot();

        $this->artisan('content:audit-limits')
            ->expectsOutput('FAQ answers longer than 2000 characters: 1')
            ->expectsTable(['faq_id', 'question', 'length', 'visible'], [[DB::table('faqs')->max('id'), 'سؤال طويل الإجابة؟', 2001, 'no']])
            ->expectsOutput('About bios longer than 5000 characters: 1')
            ->expectsOutput('Read-only report: no record was changed.')
            ->assertSuccessful();

        $this->assertSame($before, $snapshot());
    }

    public function test_faq_and_about_checks_use_the_shared_validation_limits(): void
    {
        config(['mr_ashraf.validation.faq_answer_max' => 3, 'mr_ashraf.validation.about_bio_max' => 3]);
        DB::table('faqs')->insert(['question' => 'س؟', 'answer' => 'أربعة', 'is_visible' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('abouts')->insert(['bio' => 'abc', 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('content:audit-limits')
            ->expectsOutput('FAQ answers longer than 3 characters: 1')
            ->expectsOutput('About bios longer than 3 characters: 0')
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

    public function test_reports_over_limit_product_names_descriptions_and_supplier_names_without_changing_them(): void
    {
        $supplier = Supplier::factory()->create(['name' => Str::repeat('م', 188)]);
        $trashedSupplier = Supplier::factory()->create(['name' => Str::repeat('ر', 51)]);
        $trashedSupplier->delete();
        Supplier::factory()->create(['name' => Str::repeat('ع', 50)]);

        $long = Product::factory()->create(['supplier_id' => $supplier->id, 'name' => Str::repeat('ك', 51), 'description' => Str::repeat('و', 471)]);
        $trashed = Product::factory()->create(['supplier_id' => $supplier->id, 'name' => 'ترابيزة', 'description' => Str::repeat('ص', 181)]);
        $trashed->delete();
        Product::factory()->create(['supplier_id' => $supplier->id, 'name' => Str::repeat('ن', 50), 'description' => Str::repeat('ف', 180)]);
        Product::factory()->create(['supplier_id' => $supplier->id, 'description' => null]);

        $before = DB::table('products')->orderBy('id')->get()->toJson().DB::table('suppliers')->orderBy('id')->get()->toJson();

        $this->artisan('content:audit-limits')
            ->expectsOutput('Product names longer than 50 characters: 1')
            ->expectsTable(['product_id', 'product_name', 'length', 'trashed'], [
                [$long->id, Str::repeat('ك', 51), 51, 'no'],
            ])
            ->expectsOutput('Product descriptions longer than 180 characters: 2')
            ->expectsTable(['product_id', 'product_name', 'length', 'trashed'], [
                [$long->id, Str::repeat('ك', 51), 471, 'no'],
                [$trashed->id, 'ترابيزة', 181, 'yes'],
            ])
            ->expectsOutput('Supplier names longer than 50 characters: 2')
            ->expectsTable(['supplier_id', 'name', 'length', 'trashed'], [
                [$supplier->id, Str::repeat('م', 188), 188, 'no'],
                [$trashedSupplier->id, Str::repeat('ر', 51), 51, 'yes'],
            ])
            ->expectsOutput('Read-only report: no record was changed.')
            ->assertSuccessful();

        $after = DB::table('products')->orderBy('id')->get()->toJson().DB::table('suppliers')->orderBy('id')->get()->toJson();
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

    public function test_uses_the_configured_name_and_description_limits(): void
    {
        config([
            'mr_ashraf.content_limits.product_name' => 3,
            'mr_ashraf.content_limits.product_description' => 4,
            'mr_ashraf.content_limits.supplier_name' => 5,
        ]);
        $supplier = Supplier::factory()->create(['name' => 'معرض كبير']);
        Product::factory()->create(['supplier_id' => $supplier->id, 'name' => 'كنبة', 'description' => 'وصف']);

        $this->artisan('content:audit-limits')
            ->expectsOutput('Product names longer than 3 characters: 1')
            ->expectsOutput('Product descriptions longer than 4 characters: 0')
            ->expectsOutput('Supplier names longer than 5 characters: 1')
            ->assertSuccessful();
    }
}
