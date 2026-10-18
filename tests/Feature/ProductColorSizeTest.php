<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Color and Size are both one free-form text (max 40 characters, the configured Product
 * specification value limit; the column stays VARCHAR(500)) with the same API conventions:
 * Admin {value, visible}; Public the plain value, present only when set and visible.
 * width/height no longer exist anywhere in the contract.
 */
class ProductColorSizeTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    private Supplier $supplier;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];

        $this->supplier = Supplier::factory()->create();
        $this->category = Category::factory()->create(['image' => 'categories/p.jpg']);
    }

    private function store(array $overrides = []): TestResponse
    {
        return $this->withHeaders($this->headers)->post('/api/v1/admin/products', array_merge([
            'name' => 'كنبة',
            'price' => '1500',
            'supplier_id' => $this->supplier->id,
            'category_id' => $this->category->id,
            'images' => [['file' => UploadedFile::fake()->image('p.jpg'), 'is_primary' => '1']],
        ], $overrides));
    }

    private function update(Product $product, array $data): TestResponse
    {
        return $this->withHeaders($this->headers)->patchJson("/api/v1/admin/products/{$product->id}", $data);
    }

    private function product(array $attributes = []): Product
    {
        return Product::factory()->create(array_merge([
            'category_id' => $this->category->id,
            'supplier_id' => $this->supplier->id,
        ], $attributes));
    }

    public function test_schema_has_size_and_no_width_or_height(): void
    {
        $this->assertTrue(Schema::hasColumns('products', ['color', 'size', 'color_visible', 'size_visible']));
        $this->assertFalse(Schema::hasColumn('products', 'width'));
        $this->assertFalse(Schema::hasColumn('products', 'height'));

        $size = collect(Schema::getColumns('products'))->firstWhere('name', 'size');
        $this->assertTrue($size['nullable']);
    }

    public function test_store_accepts_long_arabic_color_and_free_form_size(): void
    {
        $color = 'خشبي طبيعي مع تفاصيل باللون الأسود';

        $response = $this->store(['color' => $color, 'size' => '180×200 سم'])
            ->assertCreated()
            ->assertJsonPath('data.specifications.color', ['value' => $color, 'visible' => true])
            ->assertJsonPath('data.specifications.size', ['value' => '180×200 سم', 'visible' => true]);

        $product = Product::findOrFail($response->json('data.id'));
        $this->assertSame($color, $product->color);
        $this->assertSame('180×200 سم', $product->size);
    }

    public function test_free_form_values_round_trip_unchanged_on_admin_and_public(): void
    {
        foreach (['180×200 سم', '180*200 سم', 'مقاسات متعددة حسب الطلب', 'بيج / بني / أوف وايت'] as $text) {
            $id = $this->store(['size' => $text, 'color' => $text])->assertCreated()->json('data.id');

            $this->assertSame($text, Product::findOrFail($id)->size);
            $this->getJson("/api/v1/public/products/{$id}")
                ->assertOk()
                ->assertJsonPath('data.specifications.size', $text)
                ->assertJsonPath('data.specifications.color', $text);
            $this->withHeaders($this->headers)->getJson("/api/v1/admin/products/{$id}")
                ->assertOk()
                ->assertJsonPath('data.specifications.size', ['value' => $text, 'visible' => true])
                ->assertJsonPath('data.specifications.color', ['value' => $text, 'visible' => true]);
        }
    }

    public function test_40_characters_are_accepted_and_41_are_rejected_for_color_and_size(): void
    {
        $exact = str_repeat('ب', 40);
        $over = str_repeat('ب', 41);

        $id = $this->store(['color' => $exact, 'size' => $exact])->assertCreated()->json('data.id');
        $product = Product::findOrFail($id);
        $this->assertSame($exact, $product->color);
        $this->assertSame($exact, $product->size);

        $this->store(['color' => $over, 'size' => $over])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'البيانات المدخلة غير صحيحة.')
            ->assertJsonValidationErrors(['color', 'size']);

        $this->update($product, ['color' => $over])->assertUnprocessable()->assertJsonValidationErrors(['color']);
        $this->update($product, ['size' => $over])->assertUnprocessable()->assertJsonValidationErrors(['size']);
        $this->assertSame($exact, $product->fresh()->color);
        $this->assertSame($exact, $product->fresh()->size);

        $this->update($product, ['size' => ['not', 'text']])->assertUnprocessable()->assertJsonValidationErrors(['size']);
    }

    public function test_validation_messages_are_arabic(): void
    {
        $errors = $this->store(['color' => str_repeat('x', 41), 'size' => str_repeat('x', 41)])->assertUnprocessable()->json('errors');

        $this->assertStringContainsString('اللون', $errors['color'][0]);
        $this->assertStringContainsString('المقاس', $errors['size'][0]);
        $this->assertStringContainsString('40', $errors['size'][0]);
    }

    public function test_update_sets_clears_and_preserves_size_like_color(): void
    {
        $product = $this->product(['size' => null, 'color' => null]);

        $this->update($product, ['size' => 'مقاسات متعددة حسب الطلب', 'color' => 'بيج'])
            ->assertOk()
            ->assertJsonPath('data.specifications.size', ['value' => 'مقاسات متعددة حسب الطلب', 'visible' => true])
            ->assertJsonPath('data.specifications.color', ['value' => 'بيج', 'visible' => true]);

        // Omitted => preserved.
        $this->update($product, ['name' => 'اسم جديد'])->assertOk();
        $this->assertSame('مقاسات متعددة حسب الطلب', $product->fresh()->size);
        $this->assertSame('بيج', $product->fresh()->color);

        // Explicit null => cleared.
        $this->update($product, ['size' => null, 'color' => null])
            ->assertOk()
            ->assertJsonPath('data.specifications.size', ['value' => null, 'visible' => true])
            ->assertJsonPath('data.specifications.color', ['value' => null, 'visible' => true]);
    }

    public function test_store_without_size_works_and_width_height_are_not_part_of_the_contract(): void
    {
        $id = $this->store(['width' => '120.5', 'height' => '80'])
            ->assertCreated()
            ->assertJsonPath('data.specifications.size', ['value' => null, 'visible' => true])
            ->json('data.id');

        $product = Product::findOrFail($id);
        $this->assertArrayNotHasKey('width', $product->getAttributes());
        $this->assertArrayNotHasKey('height', $product->getAttributes());

        $public = $this->getJson("/api/v1/public/products/{$id}")->assertOk()->json('data.specifications');
        $admin = $this->withHeaders($this->headers)->getJson("/api/v1/admin/products/{$id}")->assertOk()->json('data.specifications');

        foreach (['width', 'height'] as $removed) {
            $this->assertArrayNotHasKey($removed, $public);
            $this->assertArrayNotHasKey($removed, $admin);
            $this->assertArrayNotHasKey($removed, $admin['size']);
        }

        // Null size is omitted on Public, like a null color.
        $this->assertArrayNotHasKey('size', $public);
    }

    public function test_pieces_count_is_free_form_text_with_color_conventions(): void
    {
        foreach (['5 قطع كاملة', '3 قطع + 2 كرسي', 'قطعتين', 'حسب الطلب', '5'] as $text) {
            $id = $this->store(['pieces_count' => $text])
                ->assertCreated()
                ->assertJsonPath('data.specifications.pieces_count', ['value' => $text, 'visible' => true])
                ->json('data.id');

            $this->assertSame($text, Product::findOrFail($id)->pieces_count);
            $this->getJson("/api/v1/public/products/{$id}")->assertOk()->assertJsonPath('data.specifications.pieces_count', $text);
        }

        $product = $this->product(['pieces_count' => 'قطعتين', 'pieces_count_visible' => false]);
        $this->assertArrayNotHasKey('pieces_count', $this->getJson("/api/v1/public/products/{$product->id}")->json('data.specifications'));
        $this->withHeaders($this->headers)->getJson("/api/v1/admin/products/{$product->id}")
            ->assertJsonPath('data.specifications.pieces_count', ['value' => 'قطعتين', 'visible' => false]);

        $empty = $this->product(['pieces_count' => null]);
        $this->assertArrayNotHasKey('pieces_count', $this->getJson("/api/v1/public/products/{$empty->id}")->json('data.specifications'));

        $this->update($product, ['pieces_count' => '3 قطع + 2 كرسي'])->assertOk()
            ->assertJsonPath('data.specifications.pieces_count.value', '3 قطع + 2 كرسي');
        $this->update($product, ['name' => 'اسم'])->assertOk();
        $this->assertSame('3 قطع + 2 كرسي', $product->fresh()->pieces_count);
    }

    public function test_pieces_count_validation(): void
    {
        $this->store(['pieces_count' => str_repeat('ق', 40)])->assertCreated();

        $errors = $this->store(['pieces_count' => str_repeat('ق', 41)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pieces_count'])
            ->json('errors.pieces_count');
        $this->assertStringContainsString('عدد القطع', $errors[0]);

        $this->update($this->product(), ['pieces_count' => ['x']])->assertUnprocessable()->assertJsonValidationErrors(['pieces_count']);
    }

    public function test_pieces_count_migration_keeps_numbers_verbatim_as_text(): void
    {
        $migration = require database_path('migrations/2026_10_08_000003_change_pieces_count_to_string_on_products_table.php');

        $five = $this->product(['pieces_count' => '5']);
        $none = $this->product(['pieces_count' => null]);

        $migration->down();
        $migration->up();

        $this->assertSame('5', $five->fresh()->pieces_count);
        $this->assertNull($none->fresh()->pieces_count);

        // Rollback refuses to destroy free-form text.
        $this->product(['pieces_count' => 'حسب الطلب']);
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    public function test_size_and_color_follow_the_same_visibility_rules(): void
    {
        $hidden = $this->product(['size' => '180×200 سم', 'size_visible' => false, 'color' => 'بني', 'color_visible' => false]);
        $nulls = $this->product(['size' => null, 'size_visible' => true, 'color' => null, 'color_visible' => true]);

        $public = $this->getJson("/api/v1/public/products/{$hidden->id}")->assertOk()->json('data.specifications');
        $this->assertArrayNotHasKey('size', $public);
        $this->assertArrayNotHasKey('color', $public);

        $public = $this->getJson("/api/v1/public/products/{$nulls->id}")->assertOk()->json('data.specifications');
        $this->assertArrayNotHasKey('size', $public);
        $this->assertArrayNotHasKey('color', $public);

        // Admin always returns the value with its visibility flag, identically for both.
        $this->withHeaders($this->headers)->getJson("/api/v1/admin/products/{$hidden->id}")
            ->assertOk()
            ->assertJsonPath('data.specifications.size', ['value' => '180×200 سم', 'visible' => false])
            ->assertJsonPath('data.specifications.color', ['value' => 'بني', 'visible' => false]);

        $this->update($hidden, ['size_visible' => true])->assertOk();
        $this->getJson("/api/v1/public/products/{$hidden->id}")->assertOk()->assertJsonPath('data.specifications.size', '180×200 سم');
    }
}
