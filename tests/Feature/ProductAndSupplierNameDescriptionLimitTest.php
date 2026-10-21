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
 * Product name (50), Product description (180) and Supplier name (50) are limited on Create
 * and Update from config('mr_ashraf.content_limits'). On Update a stored legacy value longer
 * than the limit passes only when sent unchanged (MaxLengthUnlessUnchanged); the same applies
 * to the Supplier description (180). Stored values are never truncated or rewritten.
 */
class ProductAndSupplierNameDescriptionLimitTest extends TestCase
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

        $this->supplier = $this->supplier();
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

    private function putProduct(Product $product, array $data): TestResponse
    {
        return $this->withHeaders($this->headers)->putJson("/api/v1/admin/products/{$product->id}", $data);
    }

    private function product(array $attributes = []): Product
    {
        return Product::factory()->create(array_merge([
            'category_id' => $this->category->id,
            'supplier_id' => $this->supplier->id,
        ], $attributes));
    }

    private function storeSupplier(array $overrides = []): TestResponse
    {
        return $this->withHeaders($this->headers)->post('/api/v1/admin/suppliers', $overrides + [
            'manager' => 'أحمد',
            'name' => 'معرض',
            'description' => 'وصف',
            'phone' => '01000000000',
            'whatsapp' => '01000000001',
            'logo' => UploadedFile::fake()->image('logo.jpg'),
            'cover' => UploadedFile::fake()->image('cover.jpg'),
            'catalog_cover' => UploadedFile::fake()->image('catalog.jpg'),
        ]);
    }

    private function updateSupplier(Supplier $supplier, array $data): TestResponse
    {
        return $this->withHeaders($this->headers)->post("/api/v1/admin/suppliers/{$supplier->id}", $data + ['_method' => 'PATCH']);
    }

    private function putSupplier(Supplier $supplier, array $data): TestResponse
    {
        return $this->withHeaders($this->headers)->putJson("/api/v1/admin/suppliers/{$supplier->id}", $data);
    }

    /**
     * Stored as-is, bypassing validation (data that predates the limits).
     */
    private function supplier(array $attributes = []): Supplier
    {
        $supplier = Supplier::factory()->create(array_merge(['name' => 'معرض', 'description' => 'قديم'], $attributes));
        $supplier->contacts()->create(['type' => 'phone', 'value' => '01000000000']);
        $supplier->contacts()->create(['type' => 'whatsapp', 'value' => '01000000001']);

        return $supplier;
    }

    public function test_defaults_are_50_50_and_180(): void
    {
        $this->assertSame(50, config('mr_ashraf.content_limits.product_name'));
        $this->assertSame(50, config('mr_ashraf.content_limits.supplier_name'));
        $this->assertSame(180, config('mr_ashraf.content_limits.product_description'));
    }

    public function test_env_values_are_clamped_to_the_column_capacity(): void
    {
        $keys = ['PRODUCT_NAME_MAX_LENGTH', 'SUPPLIER_NAME_MAX_LENGTH', 'PRODUCT_DESCRIPTION_MAX_LENGTH'];
        // [raw => [names (VARCHAR 255), description (TEXT)]]
        $cases = ['0' => [1, 1], '-5' => [1, 1], 'abc' => [1, 1], '9999' => [255, 9999], '99999' => [255, 16383], '33' => [33, 33]];

        try {
            foreach ($cases as $raw => [$name, $description]) {
                foreach ($keys as $key) {
                    $_SERVER[$key] = $_ENV[$key] = (string) $raw;
                }

                $limits = (require config_path('mr_ashraf.php'))['content_limits'];

                $this->assertSame($name, $limits['product_name'], "raw {$raw}");
                $this->assertSame($name, $limits['supplier_name'], "raw {$raw}");
                $this->assertSame($description, $limits['product_description'], "raw {$raw}");
            }
        } finally {
            foreach ($keys as $key) {
                unset($_SERVER[$key], $_ENV[$key]);
            }
        }
    }

    public function test_product_name_accepts_up_to_50_and_rejects_51_characters_on_create(): void
    {
        $this->storeProduct(['name' => Str::repeat('ك', 49)])->assertCreated();

        $exact = Str::repeat('ك', 50);
        $id = $this->storeProduct(['name' => $exact])->assertCreated()->json('data.id');
        $this->assertSame($exact, Product::findOrFail($id)->name);

        $errors = $this->storeProduct(['name' => Str::repeat('ك', 51)])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['name'])
            ->json('errors.name');
        $this->assertStringContainsString('50', $errors[0]);

        $this->assertSame(2, Product::count());
    }

    public function test_product_description_accepts_up_to_180_and_rejects_181_characters_on_create(): void
    {
        $this->storeProduct(['description' => Str::repeat('و', 179)])->assertCreated();

        $exact = Str::repeat('و', 180);
        $id = $this->storeProduct(['description' => $exact])->assertCreated()->json('data.id');
        $this->assertSame($exact, Product::findOrFail($id)->description);

        $errors = $this->storeProduct(['description' => Str::repeat('و', 181)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['description'])
            ->json('errors.description');
        $this->assertStringContainsString('180', $errors[0]);

        $this->assertSame(2, Product::count());
    }

    public function test_product_description_stays_optional_and_nullable(): void
    {
        $omitted = $this->storeProduct()->assertCreated()->json('data.id');
        $this->assertNull(Product::findOrFail($omitted)->description);

        $null = $this->storeProduct(['description' => null])->assertCreated()->json('data.id');
        $this->assertNull(Product::findOrFail($null)->description);

        // Clearing on Update stays possible, also for a legacy over-limit description.
        $product = $this->product(['description' => Str::repeat('و', 400)]);
        $this->updateProduct($product, ['description' => null])->assertOk()->assertJsonPath('data.description', null);
        $this->assertNull($product->fresh()->description);
    }

    /**
     * TrimStrings + ConvertEmptyStringsToNull turn empty and whitespace-only values (Unicode
     * whitespace included) into null before validation: optional on create, a clear on update.
     */
    public function test_product_description_blank_values_are_null_on_create_and_clear_on_update(): void
    {
        foreach (['empty' => '', 'spaces' => "   \n\t ", 'nbsp' => "\u{00A0}\u{00A0}", 'ideographic' => "\u{3000}"] as $case => $blank) {
            $id = $this->storeProduct(['description' => $blank])->assertCreated()->assertJsonPath('data.description', null)->json('data.id');
            $this->assertNull(Product::findOrFail($id)->description, "create: {$case}");

            $product = $this->product(['description' => 'وصف قديم']);
            $this->updateProduct($product, ['description' => $blank])->assertOk()->assertJsonPath('data.description', null);
            $this->assertNull($product->fresh()->description, "update: {$case}");
        }
    }

    public function test_product_description_omitted_on_update_is_kept(): void
    {
        $product = $this->product(['description' => 'وصف قديم']);

        $this->updateProduct($product, ['name' => 'اسم جديد'])->assertOk()->assertJsonPath('data.description', 'وصف قديم');
        $this->putProduct($product, ['price' => 2000])->assertOk()->assertJsonPath('data.description', 'وصف قديم');
        $this->assertSame('وصف قديم', $product->fresh()->description);
    }

    public function test_product_description_can_be_cleared_with_a_multipart_update(): void
    {
        $product = $this->product(['description' => 'وصف قديم']);

        $this->withHeaders($this->headers)
            ->post("/api/v1/admin/products/{$product->id}", ['_method' => 'PATCH', 'description' => ''])
            ->assertOk()
            ->assertJsonPath('data.description', null);

        $this->assertNull($product->fresh()->description);
    }

    public function test_product_description_keeps_the_text_column_byte_bound(): void
    {
        $message = 'يتجاوز الوصف الحد الأقصى المسموح به للحجم (65535 بايت، أي ما يقارب 32767 حرفًا عربيًا).';
        $over = str_repeat('م', 32768);   // 65,536 bytes
        // A character limit set above the column capacity at runtime cannot overflow it.
        config(['mr_ashraf.content_limits.product_description' => 70000]);

        $this->storeProduct(['description' => $over])
            ->assertUnprocessable()->assertJsonPath('errors.description', [$message]);

        $product = $this->product(['description' => 'قديم']);
        $this->updateProduct($product, ['description' => $over])
            ->assertUnprocessable()->assertJsonPath('errors.description', [$message]);
        $this->assertSame('قديم', $product->fresh()->description);

        // With the default limit the same input fails the character limit and the byte bound.
        config(['mr_ashraf.content_limits.product_description' => 180]);
        $errors = $this->storeProduct(['description' => $over])->assertUnprocessable()->json('errors.description');
        $this->assertCount(2, $errors);
        $this->assertSame($message, $errors[1]);
    }

    public function test_supplier_name_accepts_up_to_50_and_rejects_51_characters_on_create(): void
    {
        $this->storeSupplier(['name' => Str::repeat('م', 49)])->assertCreated();

        $exact = Str::repeat('م', 50);
        $this->storeSupplier(['name' => $exact])->assertCreated()->assertJsonPath('data.name', $exact);

        $errors = $this->storeSupplier(['name' => Str::repeat('م', 51)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name'])
            ->json('errors.name');
        $this->assertStringContainsString('50', $errors[0]);

        // setUp Supplier + the two created above.
        $this->assertSame(3, Supplier::count());
    }

    public function test_presence_rules_are_unchanged(): void
    {
        $this->storeProduct(['name' => ''])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->storeSupplier(['name' => ''])->assertUnprocessable()->assertJsonValidationErrors(['name']);

        $product = $this->product(['name' => 'قديم']);
        $this->updateProduct($product, ['name' => null])->assertUnprocessable()->assertJsonValidationErrors(['name']);

        $this->updateSupplier($this->supplier, ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->updateSupplier($this->supplier, ['description' => ''])->assertUnprocessable()->assertJsonValidationErrors(['description']);

        // Omitted on Update => kept.
        $this->updateProduct($product, ['price' => 2000])->assertOk();
        $this->assertSame('قديم', $product->fresh()->name);
        $this->updateSupplier($this->supplier, ['manager' => 'محمود'])->assertOk();
        $this->assertSame('معرض', $this->supplier->fresh()->name);
        $this->assertSame('قديم', $this->supplier->fresh()->description);
    }

    public function test_new_or_changed_values_must_respect_the_limits_on_update(): void
    {
        $product = $this->product(['name' => 'كنبة', 'description' => 'وصف']);

        $this->updateProduct($product, ['name' => Str::repeat('ك', 51), 'description' => Str::repeat('و', 181)])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'description']);
        $this->assertSame('كنبة', $product->fresh()->name);
        $this->assertSame('وصف', $product->fresh()->description);

        $this->updateProduct($product, ['name' => Str::repeat('ك', 50), 'description' => Str::repeat('و', 180)])->assertOk();
        $this->assertSame(Str::repeat('ك', 50), $product->fresh()->name);

        $this->updateSupplier($this->supplier, ['name' => Str::repeat('م', 51)])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->updateSupplier($this->supplier, ['name' => Str::repeat('م', 50)])->assertOk();
        $this->assertSame(Str::repeat('م', 50), $this->supplier->fresh()->name);
    }

    public function test_unchanged_legacy_product_values_pass_unrelated_and_full_updates(): void
    {
        $name = Str::repeat('ك', 120);
        $description = Str::repeat('و', 471);
        $product = $this->product(['name' => $name, 'description' => $description, 'price' => 1000]);

        // Unrelated field only.
        $this->updateProduct($product, ['price' => 2000])->assertOk();
        // The dashboard echoes every field, changing only the price.
        $this->updateProduct($product, ['name' => $name, 'description' => $description, 'price' => 2500])
            ->assertOk()->assertJsonPath('data.price', 2500);
        $this->putProduct($product, ['name' => $name, 'description' => $description, 'price' => 3000])->assertOk();
        // Multipart PATCH (the dashboard's form submission).
        $this->withHeaders($this->headers)
            ->post("/api/v1/admin/products/{$product->id}", ['_method' => 'PATCH', 'name' => $name, 'description' => $description, 'price' => 3500])
            ->assertOk();

        $fresh = $product->fresh();
        $this->assertSame($name, $fresh->name);
        $this->assertSame($description, $fresh->description);
        $this->assertEquals(3500, $fresh->price);
    }

    public function test_a_changed_legacy_product_value_must_respect_the_limit(): void
    {
        $name = Str::repeat('ك', 120);
        $description = Str::repeat('و', 471);
        $product = $this->product(['name' => $name, 'description' => $description]);

        foreach (['patch' => fn (array $data) => $this->updateProduct($product, $data), 'put' => fn (array $data) => $this->putProduct($product, $data)] as $method => $send) {
            $send(['name' => $name.'ز'])->assertUnprocessable()->assertJsonValidationErrors(['name']);
            $send(['name' => Str::substr($name, 1)])->assertUnprocessable()->assertJsonValidationErrors(['name']);
            $send(['description' => $description.'ز'])->assertUnprocessable()->assertJsonValidationErrors(['description']);
            $send(['description' => Str::substr($description, 1)])->assertUnprocessable()->assertJsonValidationErrors(['description']);

            $this->assertSame($name, $product->fresh()->name, $method);
            $this->assertSame($description, $product->fresh()->description, $method);
        }

        // Shortened within the limits => accepted.
        $this->updateProduct($product, ['name' => 'كنبة', 'description' => 'وصف جديد'])->assertOk();
        $this->assertSame('كنبة', $product->fresh()->name);
        $this->assertSame('وصف جديد', $product->fresh()->description);
    }

    public function test_the_legacy_exception_cannot_introduce_new_over_limit_values(): void
    {
        $legacyName = Str::repeat('ك', 120);
        $legacyDescription = Str::repeat('و', 471);
        $this->product(['name' => $legacyName, 'description' => $legacyDescription]);
        $other = $this->product(['name' => 'كنبة', 'description' => 'وصف']);

        // Another Product's stored legacy value is not this Product's stored value.
        $this->updateProduct($other, ['name' => $legacyName])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->updateProduct($other, ['description' => $legacyDescription])->assertUnprocessable()->assertJsonValidationErrors(['description']);
        // Another field's stored value is not this field's stored value.
        $self = $this->product(['name' => 'كنبة', 'description' => Str::repeat('ن', 60)]);
        $this->updateProduct($self, ['name' => $self->description])->assertUnprocessable()->assertJsonValidationErrors(['name']);

        $legacySupplier = $this->supplier(['name' => Str::repeat('م', 188)]);
        $this->updateSupplier($this->supplier, ['name' => $legacySupplier->name])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);

        $this->assertSame('كنبة', $other->fresh()->name);
        $this->assertSame('وصف', $other->fresh()->description);
        $this->assertSame('كنبة', $self->fresh()->name);
        $this->assertSame('معرض', $this->supplier->fresh()->name);
    }

    public function test_updating_a_soft_deleted_product_with_unchanged_legacy_values_is_404_and_changes_nothing(): void
    {
        $product = $this->product(['name' => Str::repeat('ك', 120), 'description' => Str::repeat('و', 471), 'price' => 1000]);
        $product->delete();
        $before = Product::withTrashed()->findOrFail($product->id)->getRawOriginal();
        $legacy = ['name' => $product->name, 'description' => $product->description];

        $this->updateProduct($product, $legacy + ['price' => 2500])->assertNotFound();
        $this->putProduct($product, $legacy + ['price' => 2500])->assertNotFound();

        $this->assertSame($before, Product::withTrashed()->findOrFail($product->id)->getRawOriginal());
    }

    public function test_unchanged_legacy_supplier_values_pass_and_changed_ones_must_fit(): void
    {
        $name = Str::repeat('م', 188);
        $description = Str::repeat('و', 300);
        $supplier = $this->supplier(['name' => $name, 'description' => $description]);

        // Unrelated update, then full payloads that echo the legacy values (PATCH and PUT).
        $this->updateSupplier($supplier, ['manager' => 'محمود'])->assertOk();
        $this->updateSupplier($supplier, ['name' => $name, 'description' => $description, 'is_verified' => '1'])->assertOk();
        $this->putSupplier($supplier, ['name' => $name, 'description' => $description, 'manager' => 'سعيد'])->assertOk();

        $fresh = $supplier->fresh();
        $this->assertSame($name, $fresh->name);
        $this->assertSame($description, $fresh->description);
        $this->assertSame('سعيد', $fresh->manager);
        $this->assertTrue((bool) $fresh->is_verified);

        // Changed but still over the limit => rejected, stored values kept (PATCH and PUT).
        $this->updateSupplier($supplier, ['name' => $name.'ز', 'description' => $description.'ز'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'description']);
        $this->putSupplier($supplier, ['name' => Str::substr($name, 1), 'description' => Str::substr($description, 1)])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'description']);
        $this->assertSame($name, $supplier->fresh()->name);
        $this->assertSame($description, $supplier->fresh()->description);

        // Shortened within the limits => accepted.
        $this->putSupplier($supplier, ['name' => Str::repeat('م', 50), 'description' => Str::repeat('و', 180)])->assertOk();
        $this->assertSame(Str::repeat('م', 50), $supplier->fresh()->name);
        $this->assertSame(Str::repeat('و', 180), $supplier->fresh()->description);
    }

    public function test_limits_follow_configuration(): void
    {
        config([
            'mr_ashraf.content_limits.product_name' => 5,
            'mr_ashraf.content_limits.product_description' => 6,
            'mr_ashraf.content_limits.supplier_name' => 7,
        ]);

        $this->storeProduct(['name' => Str::repeat('ك', 6)])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->storeProduct(['description' => Str::repeat('و', 7)])->assertUnprocessable()->assertJsonValidationErrors(['description']);
        $this->storeProduct(['name' => Str::repeat('ك', 5), 'description' => Str::repeat('و', 6)])->assertCreated();
        $this->storeSupplier(['name' => Str::repeat('م', 8)])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->storeSupplier(['name' => Str::repeat('م', 7)])->assertCreated();

        $product = $this->product(['name' => 'كنبة', 'description' => 'وصف']);
        $this->updateProduct($product, ['name' => Str::repeat('ك', 6)])->assertUnprocessable();
        $this->updateProduct($product, ['description' => Str::repeat('و', 7)])->assertUnprocessable();
        $this->updateProduct($product, ['name' => Str::repeat('ك', 5), 'description' => Str::repeat('و', 6)])->assertOk();
        $this->updateSupplier($this->supplier, ['name' => Str::repeat('م', 8)])->assertUnprocessable();
        $this->updateSupplier($this->supplier, ['name' => Str::repeat('م', 7)])->assertOk();
    }

    public function test_limits_count_unicode_code_points_for_arabic_diacritics_and_emoji(): void
    {
        $vocalized = 'مُحَمَّد';   // 4 visible letters, 8 code points
        $family = '👨‍👩‍👧';    // 1 visible emoji, 5 code points (3 emoji + 2 ZWJ)
        $this->assertSame(8, mb_strlen($vocalized));
        $this->assertSame(5, mb_strlen($family));

        // Names: 50 code points pass, 51 fail.
        $this->storeProduct(['name' => Str::repeat($family, 10)])->assertCreated();
        // Only 10 visible emoji plus one mark, but 51 code points.
        $this->storeProduct(['name' => Str::repeat($family, 10).'ْ'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->storeSupplier(['name' => Str::repeat('👍🏽', 25)])->assertCreated();
        $this->storeSupplier(['name' => Str::repeat('👍🏽', 25).'🇪'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);

        // Description: 180 code points pass, 181 fail.
        $description = Str::repeat($vocalized, 22).'لالا';   // 176 + 4
        $this->assertSame(180, mb_strlen($description));
        $this->storeProduct(['description' => $description])->assertCreated();
        $this->storeProduct(['description' => $description.'ّ'])
            ->assertUnprocessable()->assertJsonValidationErrors(['description']);

        $product = $this->product();
        $this->updateProduct($product, ['name' => Str::repeat($vocalized, 6).'لال'])   // 48 + 3
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->updateProduct($product, ['name' => Str::repeat($vocalized, 6).'لا'])->assertOk();
        $this->assertSame(Str::repeat($vocalized, 6).'لا', $product->fresh()->name);
    }
}
