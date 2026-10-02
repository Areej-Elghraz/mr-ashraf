<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Models\User;
use App\Services\SupplierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Product Store over real multipart (current contract), including the schema the insert
 * depends on (new_started_at) and client mistakes that must be 422, never a generic 500.
 */
class ProductCreateTest extends TestCase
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
        DB::table('governorates')->insert([['id' => 1, 'name' => 'القاهرة'], ['id' => 2, 'name' => 'الجيزة']]);
    }

    private function images(int $count, int $primaryIndex = 0): array
    {
        return array_map(
            fn ($i) => ['file' => UploadedFile::fake()->image("p{$i}.jpg"), 'is_primary' => $i === $primaryIndex ? '1' : '0'],
            range(0, $count - 1)
        );
    }

    private function store(array $overrides = []): TestResponse
    {
        return $this->withHeaders($this->headers)->post('/api/v1/admin/products', array_merge([
            'name' => 'كنبة',
            'price' => '1500.50',
            'supplier_id' => $this->supplier->id,
            'category_id' => $this->category->id,
            'images' => $this->images(1),
        ], $overrides));
    }

    public function test_new_started_at_column_is_not_null_with_an_explicit_default(): void
    {
        // A NOT NULL TIMESTAMP without an explicit default breaks the migration on MariaDB
        // (explicit_defaults_for_timestamp=OFF + NO_ZERO_DATE): "1067 Invalid default value".
        $column = collect(Schema::getColumns('products'))->firstWhere('name', 'new_started_at');

        $this->assertNotNull($column);
        $this->assertFalse($column['nullable']);
        $this->assertNotNull($column['default']);
        $this->assertTrue(Schema::hasIndex('products', ['new_started_at']));
    }

    public function test_minimum_valid_product_with_one_image(): void
    {
        $this->freezeSecond();

        $response = $this->store()->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم إضافة المنتج بنجاح.')
            ->assertJsonPath('data.is_new', true)
            ->assertJsonPath('data.is_visible', true)
            ->assertJsonCount(1, 'data.images')
            ->assertJsonPath('data.images.0.is_primary', true);

        $product = Product::findOrFail($response->json('data.id'));
        $this->assertTrue($product->new_started_at->equalTo($product->created_at));

        // No raw FK fields in the Resource.
        foreach (['supplier_id', 'category_id', 'parent_id'] as $fk) {
            $this->assertArrayNotHasKey($fk, $response->json('data'));
        }
        $this->assertSame($this->supplier->id, $response->json('data.supplier.id'));
        $this->assertSame($this->category->id, $response->json('data.category.id'));
    }

    public function test_seven_images_with_primary_at_a_non_zero_index(): void
    {
        $response = $this->store(['images' => $this->images(7, 4)])->assertCreated()->assertJsonCount(7, 'data.images');

        $product = Product::findOrFail($response->json('data.id'));
        $this->assertSame(7, $product->images()->count());
        $this->assertSame(1, $product->images()->where('is_primary', true)->count());
        // The 5th submitted image (index 4) is the primary one.
        $this->assertSame(
            $product->images()->orderBy('id')->skip(4)->value('id'),
            $product->images()->where('is_primary', true)->value('id')
        );
        $this->assertCount(7, Storage::disk('public')->allFiles('product_images'));
    }

    public function test_eight_images_is_422_in_arabic_and_stores_nothing(): void
    {
        $this->store(['images' => $this->images(8)])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'البيانات المدخلة غير صحيحة.')
            ->assertJsonPath('errors.images.0', 'لا يمكن رفع أكثر من 7 صور للمنتج.');

        $this->assertSame(0, Product::withTrashed()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_delivery_areas_and_featured_schedule(): void
    {
        $response = $this->store([
            'delivery_available' => '1',
            'delivery_from_days' => '2',
            'delivery_to_days' => '5',
            'delivery_areas' => [1, 2],
            'featured_from' => now()->subHour()->toIso8601String(),
            'featured_until' => now()->addDays(3)->toIso8601String(),
        ])->assertCreated();

        $response->assertJsonPath('data.delivery.available', true)
            ->assertJsonPath('data.delivery.period.from_days', 2)
            ->assertJsonPath('data.delivery.period.to_days', 5)
            ->assertJsonPath('data.delivery.areas', [['id' => 1, 'name' => 'القاهرة'], ['id' => 2, 'name' => 'الجيزة']])
            ->assertJsonPath('data.is_featured', true);
    }

    public function test_hidden_supplier_is_inherited_on_create(): void
    {
        app(SupplierService::class)->hideSupplier($this->supplier);

        $response = $this->store()->assertCreated()->assertJsonPath('data.is_visible', false);

        $this->getJson('/api/v1/public/products/'.$response->json('data.id'))->assertNotFound();
    }

    public function test_out_of_range_numbers_are_422_not_500(): void
    {
        // Values beyond the column capacity used to pass validation and fail the INSERT
        // under MySQL/MariaDB strict mode ("1264 Out of range value") => generic 500.
        $cases = [
            'price' => ['price' => '100000000000'],
            'width' => ['width' => '100000000000'],
            'height' => ['height' => '100000000000'],
            'pieces_count' => ['pieces_count' => '99999999999'],
            'delivery_to_days' => ['delivery_available' => '1', 'delivery_from_days' => '1', 'delivery_to_days' => '99999999999'],
        ];

        foreach ($cases as $field => $overrides) {
            $this->store($overrides)->assertUnprocessable()->assertJsonValidationErrors([$field]);
        }

        // Exactly at capacity is accepted.
        $this->store(['price' => '99999999.99', 'width' => '99999999.99'])->assertCreated();
    }

    public function test_description_is_bounded_by_the_text_column_byte_capacity_on_store_and_update(): void
    {
        // products.description is TEXT utf8mb4: 65,535 BYTES (an Arabic letter is 2 bytes).
        $max = str_repeat('م', 32767).'a';        // 65,535 bytes
        $over = str_repeat('م', 32768);           // 65,536 bytes
        $this->assertSame(65535, strlen($max));
        $this->assertSame(65536, strlen($over));
        $message = 'يتجاوز الوصف الحد الأقصى المسموح به للحجم (65535 بايت، أي ما يقارب 32767 حرفًا عربيًا).';

        $id = $this->store(['description' => $max])->assertCreated()->json('data.id');
        $this->assertSame($max, Product::findOrFail($id)->description);

        $this->store(['description' => $over])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'البيانات المدخلة غير صحيحة.')
            ->assertJsonPath('errors.description.0', $message);

        $update = fn (string $description) => $this->withHeaders($this->headers)
            ->patchJson("/api/v1/admin/products/{$id}", ['description' => $description]);

        $update($over)->assertUnprocessable()->assertJsonPath('errors.description.0', $message);
        $this->assertSame($max, Product::findOrFail($id)->description);

        $update('وصف جديد')->assertOk()->assertJsonPath('data.description', 'وصف جديد');
        $update($max)->assertOk();
    }

    public function test_malformed_image_payloads_are_422(): void
    {
        $this->store(['images' => 'abc'])->assertUnprocessable()->assertJsonValidationErrors(['images']);
        $this->store(['images' => ['abc']])->assertUnprocessable();
        $this->store(['images' => $this->images(2, 9)])->assertUnprocessable()->assertJsonValidationErrors(['images']);
        $this->store(['delivery_areas' => [999]])->assertUnprocessable()->assertJsonValidationErrors(['delivery_areas.0']);

        $this->assertSame(0, Product::withTrashed()->count());
    }

    public function test_db_failure_rolls_back_and_removes_stored_files(): void
    {
        // Fail on the image row insert, after the files were already stored.
        ProductImage::creating(function () {
            throw new \RuntimeException('simulated failure');
        });

        $this->store(['images' => $this->images(3)])
            ->assertStatus(500)
            ->assertJsonPath('message', 'حدث خطأ غير متوقع. يرجى المحاولة مرة أخرى لاحقًا.');

        $this->assertSame(0, Product::withTrashed()->count());
        $this->assertSame(0, ProductImage::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
