<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Product specification values (each of the six, 40 chars) and Category names (Parent and
 * Child, 20 chars) are limited on Create and Update from config('mr_ashraf.content_limits').
 * On Update a stored legacy value longer than the limit passes only when sent unchanged;
 * stored values are never truncated or rewritten.
 */
class SpecificationAndCategoryNameLimitTest extends TestCase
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
        $this->category = Category::factory()->create(['name' => 'غرف نوم', 'image' => 'categories/p.jpg']);
    }

    private function storeProduct(array $overrides = []): TestResponse
    {
        return $this->withHeaders($this->headers)->post('/api/v1/admin/products', array_merge([
            'name' => 'كنبة',
            'price' => '1500',
            'supplier_id' => $this->supplier->id,
            'category_id' => $this->category->id,
            'images' => [['file' => UploadedFile::fake()->image('p.jpg'), 'is_primary' => '1']],
        ], $overrides));
    }

    private function updateProduct(Product $product, array $data): TestResponse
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

    private function storeCategory(array $data): TestResponse
    {
        return $this->withHeaders($this->headers)->post('/api/v1/admin/categories', $data);
    }

    private function updateCategory(Category $category, array $data): TestResponse
    {
        return $this->withHeaders($this->headers)->patchJson("/api/v1/admin/categories/{$category->id}", $data);
    }

    /**
     * Stored as-is, bypassing validation (data that predates the limits).
     *
     * @return array<string, string>
     */
    private function legacySpecifications(): array
    {
        return [
            'base_material' => Str::repeat('خ', 120),
            'color' => Str::repeat('ل', 300),
            'size' => Str::repeat('م', 300),
            'style_pattern' => Str::repeat('ن', 120),
            'pieces_count' => Str::repeat('ق', 300),
            'manufacturing_origin_country' => Str::repeat('ب', 120),
        ];
    }

    public function test_defaults_are_40_and_20(): void
    {
        $this->assertSame(40, config('mr_ashraf.content_limits.product_specification_value'));
        $this->assertSame(20, config('mr_ashraf.content_limits.category_name'));
    }

    public function test_env_values_are_clamped_to_the_column_capacity(): void
    {
        $keys = ['PRODUCT_SPECIFICATION_VALUE_MAX_LENGTH', 'CATEGORY_NAME_MAX_LENGTH'];

        try {
            foreach (['0' => 1, '-5' => 1, 'abc' => 1, '9999' => 255, '33' => 33] as $raw => $expected) {
                foreach ($keys as $key) {
                    $_SERVER[$key] = $_ENV[$key] = (string) $raw;
                }

                $limits = (require config_path('mr_ashraf.php'))['content_limits'];

                $this->assertSame($expected, $limits['product_specification_value'], "raw {$raw}");
                $this->assertSame($expected, $limits['category_name'], "raw {$raw}");
            }
        } finally {
            foreach ($keys as $key) {
                unset($_SERVER[$key], $_ENV[$key]);
            }
        }
    }

    public function test_each_specification_value_accepts_40_and_rejects_41_characters_on_create(): void
    {
        foreach (Product::SPECIFICATION_FIELDS as $field) {
            $exact = Str::repeat('ع', 40);

            $id = $this->storeProduct([$field => $exact])->assertCreated()->json('data.id');
            $this->assertSame($exact, Product::findOrFail($id)->{$field});

            $errors = $this->storeProduct([$field => Str::repeat('ع', 41)])
                ->assertUnprocessable()
                ->assertJsonValidationErrors([$field])
                ->json("errors.{$field}");
            $this->assertStringContainsString('40', $errors[0], $field);
        }

        $this->assertSame(count(Product::SPECIFICATION_FIELDS), Product::count());
    }

    public function test_the_limit_does_not_apply_to_product_name_or_description(): void
    {
        // Both have their own limits (50 / 180), longer than the 40 of a specification value.
        $this->storeProduct([
            'name' => Str::repeat('ا', 50),
            'description' => Str::repeat('و', 180),
        ])->assertCreated();
    }

    public function test_new_or_changed_specification_values_must_respect_the_limit_on_update(): void
    {
        $product = $this->product();

        foreach (Product::SPECIFICATION_FIELDS as $field) {
            $this->updateProduct($product, [$field => Str::repeat('ع', 41)])
                ->assertUnprocessable()->assertJsonValidationErrors([$field]);
            $this->updateProduct($product, [$field => Str::repeat('ع', 40)])->assertOk();
            $this->assertSame(Str::repeat('ع', 40), $product->fresh()->{$field});
        }
    }

    public function test_unchanged_legacy_specification_values_pass_a_full_update_payload(): void
    {
        $legacy = $this->legacySpecifications();
        $product = $this->product($legacy);

        // The dashboard echoes every field, changing only the price.
        $this->updateProduct($product, $legacy + ['name' => $product->name, 'price' => 2500])
            ->assertOk()
            ->assertJsonPath('data.price', 2500);

        $fresh = $product->fresh();
        foreach ($legacy as $field => $value) {
            $this->assertSame($value, $fresh->{$field}, "{$field} must be kept verbatim");
        }
    }

    public function test_an_unrelated_update_never_fails_on_legacy_values(): void
    {
        $legacy = $this->legacySpecifications();
        $product = $this->product($legacy);

        $this->updateProduct($product, ['name' => 'اسم جديد'])->assertOk();
        $this->updateProduct($product, ['base_material_visible' => false])->assertOk();

        $this->assertSame($legacy['color'], $product->fresh()->color);
    }

    public function test_a_changed_legacy_value_must_respect_the_limit(): void
    {
        $legacy = $this->legacySpecifications();
        $product = $this->product($legacy);

        // Still over the limit after a one-character edit => rejected, stored value kept.
        $this->updateProduct($product, ['color' => $legacy['color'].'ز'])
            ->assertUnprocessable()->assertJsonValidationErrors(['color']);
        $this->updateProduct($product, ['color' => Str::substr($legacy['color'], 1)])
            ->assertUnprocessable()->assertJsonValidationErrors(['color']);
        $this->assertSame($legacy['color'], $product->fresh()->color);

        // Shortened within the limit => accepted; cleared (null) => accepted.
        $this->updateProduct($product, ['color' => 'بيج'])->assertOk();
        $this->assertSame('بيج', $product->fresh()->color);
        $this->updateProduct($product, ['size' => null])->assertOk();
        $this->assertNull($product->fresh()->size);
    }

    public function test_the_legacy_exception_cannot_introduce_new_over_limit_values(): void
    {
        $legacy = $this->legacySpecifications();
        $product = $this->product(array_merge($legacy, ['size' => 'قصير']));

        // Another field's stored legacy value is not this field's stored value.
        $this->updateProduct($product, ['size' => $legacy['color']])
            ->assertUnprocessable()->assertJsonValidationErrors(['size']);

        // Another Product's stored legacy value is not this Product's stored value.
        $other = $this->product(['color' => 'أحمر']);
        $this->updateProduct($other, ['color' => $legacy['color']])
            ->assertUnprocessable()->assertJsonValidationErrors(['color']);

        $this->assertSame('قصير', $product->fresh()->size);
        $this->assertSame('أحمر', $other->fresh()->color);
    }

    public function test_specification_limit_follows_configuration(): void
    {
        config(['mr_ashraf.content_limits.product_specification_value' => 5]);

        $this->storeProduct(['color' => Str::repeat('ل', 6)])->assertUnprocessable()->assertJsonValidationErrors(['color']);
        $this->storeProduct(['color' => Str::repeat('ل', 5)])->assertCreated();

        $product = $this->product(['color' => 'أحمر']);
        $this->updateProduct($product, ['color' => Str::repeat('ل', 6)])->assertUnprocessable();
        $this->updateProduct($product, ['color' => Str::repeat('ل', 5)])->assertOk();
    }

    public function test_limits_count_unicode_code_points_for_arabic_diacritics_and_emoji(): void
    {
        $vocalized = 'مُحَمَّد';   // 4 visible letters, 8 code points
        $family = '👨‍👩‍👧';    // 1 visible emoji, 5 code points (3 emoji + 2 ZWJ)
        $this->assertSame(8, mb_strlen($vocalized));
        $this->assertSame(5, mb_strlen($family));

        // Specification values: exactly 40 code points pass, 41 fail (Store and Update).
        $this->storeProduct(['color' => Str::repeat($vocalized, 5)])->assertCreated();
        $this->storeProduct(['size' => Str::repeat($family, 8)])->assertCreated();
        $this->storeProduct(['color' => Str::repeat($vocalized, 5).'ْ'])
            ->assertUnprocessable()->assertJsonValidationErrors(['color']);
        // Only 9 visible emoji, but 45 code points.
        $this->storeProduct(['size' => Str::repeat($family, 9)])
            ->assertUnprocessable()->assertJsonValidationErrors(['size']);
        $this->storeProduct(['pieces_count' => Str::repeat('👍🏽', 20)])->assertCreated();
        $this->storeProduct(['pieces_count' => Str::repeat('👍🏽', 20).'🇪'])
            ->assertUnprocessable()->assertJsonValidationErrors(['pieces_count']);

        $product = $this->product();
        $this->updateProduct($product, ['style_pattern' => Str::repeat($family, 8).'ـ'])
            ->assertUnprocessable()->assertJsonValidationErrors(['style_pattern']);
        $this->updateProduct($product, ['style_pattern' => Str::repeat($family, 8)])->assertOk();
        $this->assertSame(Str::repeat($family, 8), $product->fresh()->style_pattern);

        // Category names: 20 code points pass, 21 fail (Store and Update).
        $twenty = Str::repeat($vocalized, 2).'لالا';   // 8 + 8 + 4
        $this->assertSame(20, mb_strlen($twenty));
        $this->storeCategory(['name' => $twenty, 'image' => UploadedFile::fake()->image('c.jpg'), 'catalog_cover' => UploadedFile::fake()->image('catalog.jpg')])->assertCreated();
        $this->storeCategory(['name' => $twenty.'ّ', 'image' => UploadedFile::fake()->image('c.jpg')])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->updateCategory($this->category, ['name' => Str::repeat($family, 4).'🇪'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->updateCategory($this->category, ['name' => Str::repeat($family, 4)])->assertOk();
    }

    public function test_updating_a_soft_deleted_product_with_unchanged_legacy_values_is_404_and_changes_nothing(): void
    {
        $legacy = $this->legacySpecifications();
        $product = $this->product($legacy + ['price' => 1000]);
        $product->delete();
        $before = Product::withTrashed()->findOrFail($product->id)->getRawOriginal();

        $this->updateProduct($product, $legacy + ['price' => 2500])->assertNotFound();
        $this->withHeaders($this->headers)->putJson("/api/v1/admin/products/{$product->id}", $legacy + ['name' => 'جديد'])
            ->assertNotFound();
        $this->withHeaders($this->headers)->post("/api/v1/admin/products/{$product->id}", $legacy + ['_method' => 'PATCH', 'price' => 2500])
            ->assertNotFound();

        $after = Product::withTrashed()->findOrFail($product->id);
        $this->assertTrue($after->trashed());
        $this->assertSame($before, $after->getRawOriginal());
    }

    public function test_put_updates_follow_the_same_limits_and_legacy_exception(): void
    {
        $legacy = $this->legacySpecifications();
        $product = $this->product($legacy);
        $put = fn (string $url, array $data) => $this->withHeaders($this->headers)->putJson($url, $data);

        $put("/api/v1/admin/products/{$product->id}", $legacy + ['price' => 3000])->assertOk();
        $this->assertSame($legacy['color'], $product->fresh()->color);
        $this->assertEquals(3000, $product->fresh()->price);

        $put("/api/v1/admin/products/{$product->id}", ['color' => $legacy['color'].'ز'])
            ->assertUnprocessable()->assertJsonValidationErrors(['color']);
        $put("/api/v1/admin/products/{$product->id}", ['color' => Str::repeat('ل', 41)])
            ->assertUnprocessable()->assertJsonValidationErrors(['color']);
        $put("/api/v1/admin/products/{$product->id}", ['color' => Str::repeat('ل', 40)])->assertOk();

        $legacyName = 'غرف المعيشة والصالونات المودرن والكلاسيك';
        $category = Category::factory()->create(['name' => $legacyName, 'image' => 'categories/a.jpg']);

        $put("/api/v1/admin/categories/{$category->id}", ['name' => $legacyName, 'is_visible' => true])->assertOk();
        $put("/api/v1/admin/categories/{$category->id}", ['name' => $legacyName.' جديد'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $put("/api/v1/admin/categories/{$category->id}", ['name' => Str::repeat('ق', 21)])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $put("/api/v1/admin/categories/{$category->id}", ['name' => Str::repeat('ق', 20)])->assertOk();
        $this->assertSame(Str::repeat('ق', 20), $category->fresh()->name);
    }

    public function test_parent_and_child_category_names_accept_20_and_reject_21_characters_on_create(): void
    {
        $image = fn () => UploadedFile::fake()->image('c.jpg');

        $parentId = $this->storeCategory(['name' => Str::repeat('ق', 20), 'image' => $image(), 'catalog_cover' => UploadedFile::fake()->image('catalog.jpg')])
            ->assertCreated()->json('data.id');
        $this->storeCategory(['name' => Str::repeat('ق', 21), 'image' => $image()])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);

        $this->storeCategory(['name' => Str::repeat('ف', 20), 'parent_id' => $parentId])->assertCreated();
        $errors = $this->storeCategory(['name' => Str::repeat('ف', 21), 'parent_id' => $parentId])
            ->assertUnprocessable()->assertJsonValidationErrors(['name'])->json('errors.name');
        $this->assertStringContainsString('20', $errors[0]);

        $this->assertSame(3, Category::count());
    }

    public function test_new_or_changed_category_names_must_respect_the_limit_on_update(): void
    {
        $child = Category::factory()->create(['name' => 'كنب', 'parent_id' => $this->category->id]);

        foreach ([$this->category, $child] as $category) {
            $this->updateCategory($category, ['name' => Str::repeat('ق', 21)])
                ->assertUnprocessable()->assertJsonValidationErrors(['name']);
            $this->updateCategory($category, ['name' => Str::repeat('ق', 20)])->assertOk();
            $this->assertSame(Str::repeat('ق', 20), $category->fresh()->name);
        }
    }

    public function test_unchanged_legacy_category_names_pass_and_changed_ones_must_fit(): void
    {
        $legacyName = 'غرف المعيشة والصالونات المودرن والكلاسيك';
        $parent = Category::factory()->create(['name' => $legacyName, 'image' => 'categories/a.jpg']);
        $child = Category::factory()->create(['name' => $legacyName, 'parent_id' => $parent->id]);

        foreach ([$parent, $child] as $category) {
            // Full payload echoing the unchanged name, and an unrelated update.
            $this->updateCategory($category, ['name' => $legacyName, 'is_visible' => true])->assertOk();
            $this->updateCategory($category, ['is_visible' => true])->assertOk();
            $this->assertSame($legacyName, $category->fresh()->name);

            // Changed but still over the limit => rejected; within the limit => accepted.
            $this->updateCategory($category, ['name' => $legacyName.' جديد'])
                ->assertUnprocessable()->assertJsonValidationErrors(['name']);
            $this->assertSame($legacyName, $category->fresh()->name);
        }

        // Another Category's legacy name cannot be copied onto a short one.
        $this->updateCategory($this->category, ['name' => $legacyName])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);

        $this->updateCategory($parent, ['name' => 'معيشة'])->assertOk();
        $this->assertSame('معيشة', $parent->fresh()->name);
    }

    public function test_category_name_limit_follows_configuration_and_keeps_presence_rules(): void
    {
        config(['mr_ashraf.content_limits.category_name' => 4]);

        $this->storeCategory(['name' => 'خمسة', 'image' => UploadedFile::fake()->image('c.jpg'), 'catalog_cover' => UploadedFile::fake()->image('catalog.jpg')])->assertCreated();
        $this->storeCategory(['name' => 'خمسةا', 'image' => UploadedFile::fake()->image('c.jpg')])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->storeCategory(['image' => UploadedFile::fake()->image('c.jpg')])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);

        $this->updateCategory($this->category, ['name' => null])->assertUnprocessable()->assertJsonValidationErrors(['name']);
    }
}
