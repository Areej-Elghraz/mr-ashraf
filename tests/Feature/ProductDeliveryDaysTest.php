<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Optional delivery days: NULL / NULL is stored for an unspecified range and served as
 * delivery.period = {0, 0} ("غير محدد"); an explicit 0..0 means unspecified too. A specified
 * range is two integers with from <= to (both or neither, checked on the EFFECTIVE range on
 * PATCH). Unavailable delivery keeps period = null. Legacy rows are never rewritten.
 */
class ProductDeliveryDaysTest extends TestCase
{
    use RefreshDatabase;

    private const BOTH_OR_NEITHER = 'يجب تحديد أقل مدة وأقصى مدة للتوصيل معاً، أو تركهما فارغتين (غير محدد).';

    private array $headers;

    private Supplier $supplier;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
        $this->supplier = Supplier::factory()->create(['is_visible' => true]);
        $this->category = Category::factory()->create(['image' => 'categories/p.jpg', 'is_visible' => true]);
    }

    private function store(array $overrides = []): TestResponse
    {
        return $this->withHeaders($this->headers)->post('/api/v1/admin/products', array_merge([
            'name' => 'دولاب',
            'price' => '1000',
            'supplier_id' => $this->supplier->id,
            'category_id' => $this->category->id,
            'images' => [['file' => UploadedFile::fake()->image('p.jpg'), 'is_primary' => '1']],
        ], $overrides));
    }

    private function patchProduct(Product $product, array $data): TestResponse
    {
        return $this->withHeaders($this->headers)->patchJson("/api/v1/admin/products/{$product->id}", $data);
    }

    /** A Product row as stored, bypassing the write path (legacy data). */
    private function legacy(bool $available, ?int $from, ?int $to): Product
    {
        $product = Product::factory()->create(['supplier_id' => $this->supplier->id, 'category_id' => $this->category->id, 'is_visible' => true]);
        DB::table('products')->where('id', $product->id)->update(['delivery_available' => $available, 'delivery_from_days' => $from, 'delivery_to_days' => $to]);

        return $product->fresh();
    }

    private function stored(int|Product $product): array
    {
        $row = DB::table('products')->where('id', $product instanceof Product ? $product->id : $product)->first();

        return [(bool) $row->delivery_available, $row->delivery_from_days === null ? null : (int) $row->delivery_from_days, $row->delivery_to_days === null ? null : (int) $row->delivery_to_days];
    }

    private function assertPeriodEverywhere(int $id, ?array $period): void
    {
        $this->withHeaders($this->headers)->getJson("/api/v1/admin/products/{$id}")->assertOk()->assertJsonPath('data.delivery.period', $period);
        $this->getJson("/api/v1/public/products/{$id}")->assertOk()->assertJsonPath('data.delivery.period', $period);

        // Collections use the same representation (strict: integers, never null inside period).
        $row = collect($this->getJson('/api/v1/public/products?paginate=0&limit=16')->assertOk()->json('data'))->firstWhere('id', $id);
        $this->assertSame($period, $row['delivery']['period']);
    }

    // ------------------------------------------------------------------ Create

    public static function unspecifiedCreatePayloads(): array
    {
        return [
            'days omitted' => [[]],
            'empty strings (multipart null)' => [['delivery_from_days' => '', 'delivery_to_days' => '']],
            'explicit 0..0' => [['delivery_from_days' => '0', 'delivery_to_days' => '0']],
        ];
    }

    #[DataProvider('unspecifiedCreatePayloads')]
    public function test_create_available_without_a_range_stores_null_and_returns_zeros(array $days): void
    {
        $id = $this->store(['delivery_available' => '1', ...$days])->assertCreated()
            ->assertJsonPath('data.delivery.available', true)
            ->assertJsonPath('data.delivery.period', ['from_days' => 0, 'to_days' => 0])
            ->json('data.id');

        $this->assertSame([true, null, null], $this->stored($id));
        $this->assertPeriodEverywhere($id, ['from_days' => 0, 'to_days' => 0]);
    }

    public function test_create_with_a_specified_range_keeps_the_integers(): void
    {
        $id = $this->store(['delivery_available' => '1', 'delivery_from_days' => '3', 'delivery_to_days' => '7'])->assertCreated()
            ->assertJsonPath('data.delivery.period', ['from_days' => 3, 'to_days' => 7])->json('data.id');
        $this->assertSame([true, 3, 7], $this->stored($id));
        $this->assertPeriodEverywhere($id, ['from_days' => 3, 'to_days' => 7]);

        // 0..N (N > 0) is a real range, not "unspecified".
        $id = $this->store(['delivery_available' => '1', 'delivery_from_days' => '0', 'delivery_to_days' => '3'])->assertCreated()
            ->assertJsonPath('data.delivery.period', ['from_days' => 0, 'to_days' => 3])->json('data.id');
        $this->assertSame([true, 0, 3], $this->stored($id));
    }

    public function test_create_rejects_one_sided_inverted_and_out_of_range_values(): void
    {
        $this->store(['delivery_available' => '1', 'delivery_from_days' => '3'])
            ->assertUnprocessable()->assertJsonPath('errors.delivery_to_days', [self::BOTH_OR_NEITHER])->assertJsonMissingPath('errors.delivery_from_days');
        $this->store(['delivery_available' => '1', 'delivery_to_days' => '7'])
            ->assertUnprocessable()->assertJsonPath('errors.delivery_from_days', [self::BOTH_OR_NEITHER])->assertJsonMissingPath('errors.delivery_to_days');
        $this->store(['delivery_available' => '1', 'delivery_from_days' => '0', 'delivery_to_days' => ''])
            ->assertUnprocessable()->assertJsonPath('errors.delivery_to_days', [self::BOTH_OR_NEITHER]);
        $this->store(['delivery_available' => '1', 'delivery_from_days' => '7', 'delivery_to_days' => '3'])
            ->assertUnprocessable()->assertJsonPath('errors.delivery_to_days', ['يجب أن يكون أقصى مدة للتوصيل بالأيام أكبر من أو يساوي 7.']);
        $this->store(['delivery_available' => '1', 'delivery_from_days' => '-1', 'delivery_to_days' => '2'])
            ->assertUnprocessable()->assertJsonValidationErrors(['delivery_from_days']);
        $this->store(['delivery_available' => '1', 'delivery_from_days' => 'abc', 'delivery_to_days' => '2'])
            ->assertUnprocessable()->assertJsonValidationErrors(['delivery_from_days']);

        $this->assertSame(0, Product::count());
    }

    public function test_create_ignores_days_when_delivery_is_not_available(): void
    {
        foreach ([['delivery_available' => '0'], []] as $availability) {
            $id = $this->store([...$availability, 'delivery_from_days' => '3', 'delivery_to_days' => '7'])->assertCreated()
                ->assertJsonPath('data.delivery.available', false)
                ->assertJsonPath('data.delivery.period', null)
                ->json('data.id');

            $this->assertSame([false, null, null], $this->stored($id));
        }

        // Not validated as a range either: nothing is stored.
        $this->store(['delivery_available' => '0', 'delivery_from_days' => '9', 'delivery_to_days' => '1'])->assertCreated();
    }

    // ------------------------------------------------------------------ Update

    public function test_update_without_day_fields_keeps_the_stored_range(): void
    {
        $specified = $this->legacy(true, 3, 7);
        $this->patchProduct($specified, ['price' => 1200])->assertOk()->assertJsonPath('data.delivery.period', ['from_days' => 3, 'to_days' => 7]);
        $this->patchProduct($specified, ['delivery_available' => true])->assertOk();
        $this->assertSame([true, 3, 7], $this->stored($specified));

        $unspecified = $this->legacy(true, null, null);
        $this->patchProduct($unspecified, ['price' => 1200])->assertOk()->assertJsonPath('data.delivery.period', ['from_days' => 0, 'to_days' => 0]);
        $this->assertSame([true, null, null], $this->stored($unspecified));
    }

    public function test_update_to_unspecified_and_back_to_numbers(): void
    {
        $product = $this->legacy(true, 3, 7);

        $this->patchProduct($product, ['delivery_from_days' => null, 'delivery_to_days' => null])->assertOk()
            ->assertJsonPath('data.delivery.period', ['from_days' => 0, 'to_days' => 0]);
        $this->assertSame([true, null, null], $this->stored($product));

        $this->patchProduct($product, ['delivery_from_days' => 2, 'delivery_to_days' => 4])->assertOk()
            ->assertJsonPath('data.delivery.period', ['from_days' => 2, 'to_days' => 4]);
        $this->assertSame([true, 2, 4], $this->stored($product));

        // An explicit 0..0 also means unspecified and is stored as NULL.
        $this->patchProduct($product, ['delivery_available' => true, 'delivery_from_days' => 0, 'delivery_to_days' => 0])->assertOk()
            ->assertJsonPath('data.delivery.period', ['from_days' => 0, 'to_days' => 0]);
        $this->assertSame([true, null, null], $this->stored($product));
    }

    public function test_update_validates_the_effective_range_with_omitted_sides_from_storage(): void
    {
        $product = $this->legacy(true, 3, 7);

        // One side changed, the other kept: valid effective range.
        $this->patchProduct($product, ['delivery_from_days' => 5])->assertOk()->assertJsonPath('data.delivery.period', ['from_days' => 5, 'to_days' => 7]);
        $this->patchProduct($product, ['delivery_to_days' => 9])->assertOk()->assertJsonPath('data.delivery.period', ['from_days' => 5, 'to_days' => 9]);

        // Effective range inverted or one-sided => 422, nothing written.
        $this->patchProduct($product, ['delivery_from_days' => 10])->assertUnprocessable()
            ->assertJsonPath('errors.delivery_to_days', ['يجب أن يكون أقصى مدة للتوصيل بالأيام أكبر من أو يساوي 10.']);
        $this->patchProduct($product, ['delivery_to_days' => 2])->assertUnprocessable()
            ->assertJsonPath('errors.delivery_to_days', ['يجب أن يكون أقصى مدة للتوصيل بالأيام أكبر من أو يساوي 5.']);
        $this->patchProduct($product, ['delivery_from_days' => null])->assertUnprocessable()
            ->assertJsonPath('errors.delivery_from_days', [self::BOTH_OR_NEITHER]);
        $this->patchProduct($product, ['delivery_available' => true, 'delivery_to_days' => null])->assertUnprocessable()
            ->assertJsonPath('errors.delivery_to_days', [self::BOTH_OR_NEITHER]);

        $this->assertSame([true, 5, 9], $this->stored($product));

        // From unspecified, a single side is one-sided.
        $unspecified = $this->legacy(true, null, null);
        $this->patchProduct($unspecified, ['delivery_from_days' => 2])->assertUnprocessable()->assertJsonPath('errors.delivery_to_days', [self::BOTH_OR_NEITHER]);
    }

    public function test_availability_transitions(): void
    {
        $product = $this->legacy(true, 3, 7);

        // true -> false clears days (as before) and returns period null.
        $this->patchProduct($product, ['delivery_available' => false])->assertOk()->assertJsonPath('data.delivery.period', null);
        $this->assertSame([false, null, null], $this->stored($product));

        // Days sent while it stays unavailable are ignored (not stored, not validated).
        $this->patchProduct($product, ['delivery_from_days' => 5, 'delivery_to_days' => 1])->assertOk()->assertJsonPath('data.delivery.period', null);
        $this->assertSame([false, null, null], $this->stored($product));

        // false -> true without days => unspecified.
        $this->patchProduct($product, ['delivery_available' => true])->assertOk()->assertJsonPath('data.delivery.period', ['from_days' => 0, 'to_days' => 0]);
        $this->assertSame([true, null, null], $this->stored($product));

        // false -> true with days.
        $this->patchProduct($product, ['delivery_available' => false])->assertOk();
        $this->patchProduct($product, ['delivery_available' => true, 'delivery_from_days' => 2, 'delivery_to_days' => 4])->assertOk()
            ->assertJsonPath('data.delivery.period', ['from_days' => 2, 'to_days' => 4]);

        // false -> true with one side only: the old (cleared) side is not inherited.
        $this->patchProduct($product, ['delivery_available' => false])->assertOk();
        $this->patchProduct($product, ['delivery_available' => true, 'delivery_from_days' => 2])->assertUnprocessable()
            ->assertJsonPath('errors.delivery_to_days', [self::BOTH_OR_NEITHER]);
    }

    public function test_values_stored_while_unavailable_never_resurface(): void
    {
        // Legacy "hidden" days behind delivery_available=false.
        $product = $this->legacy(false, 3, 7);
        $this->getJson("/api/v1/public/products/{$product->id}")->assertOk()->assertJsonPath('data.delivery.period', null);

        // Unrelated edit: the legacy row is not rewritten.
        $this->patchProduct($product, ['price' => 50])->assertOk();
        $this->assertSame([false, 3, 7], $this->stored($product));

        // Switching on without days => unspecified, not the hidden 3..7.
        $this->patchProduct($product, ['delivery_available' => true])->assertOk()->assertJsonPath('data.delivery.period', ['from_days' => 0, 'to_days' => 0]);
        $this->assertSame([true, null, null], $this->stored($product));

        // Switching on with one side: the hidden side is not used to complete it.
        $other = $this->legacy(false, 3, 7);
        $this->patchProduct($other, ['delivery_available' => true, 'delivery_to_days' => 9])->assertUnprocessable()
            ->assertJsonPath('errors.delivery_from_days', [self::BOTH_OR_NEITHER]);
    }

    // ------------------------------------------------------------------ Legacy rows

    public static function legacyUnspecifiedRanges(): array
    {
        return [
            'explicit 0..0' => [0, 0],
            'incomplete null..7' => [null, 7],
            'incomplete 3..null' => [3, null],
            'inverted 10..7' => [10, 7],
        ];
    }

    #[DataProvider('legacyUnspecifiedRanges')]
    public function test_legacy_ranges_are_served_as_unspecified_and_never_rewritten(?int $from, ?int $to): void
    {
        $product = $this->legacy(true, $from, $to);

        $this->assertPeriodEverywhere($product->id, ['from_days' => 0, 'to_days' => 0]);

        // The dashboard re-submits what it received (0..0) or null: no write, not an edit.
        $before = DB::table('products')->where('id', $product->id)->value('new_started_at');
        $this->travel(1)->hours();
        $this->patchProduct($product, ['delivery_available' => true, 'delivery_from_days' => 0, 'delivery_to_days' => 0])->assertOk();
        $this->patchProduct($product, ['delivery_from_days' => null, 'delivery_to_days' => null])->assertOk();
        $this->assertSame($before, DB::table('products')->where('id', $product->id)->value('new_started_at'));

        // An unrelated edit (a real edit for "New") does not touch the stored days either.
        $this->patchProduct($product, ['price' => 999])->assertOk();
        $this->assertSame([true, $from, $to], $this->stored($product));

        // A real range replaces it.
        $this->patchProduct($product, ['delivery_from_days' => 1, 'delivery_to_days' => 2])->assertOk()->assertJsonPath('data.delivery.period', ['from_days' => 1, 'to_days' => 2]);
        $this->assertSame([true, 1, 2], $this->stored($product));
    }

    public function test_unchanged_unspecified_form_is_not_an_edit_but_a_real_change_is(): void
    {
        $product = $this->legacy(true, null, null);
        DB::table('products')->where('id', $product->id)->update(['new_started_at' => now()]);
        $start = DB::table('products')->where('id', $product->id)->value('new_started_at');

        $this->travel(1)->hours();
        $this->patchProduct($product, ['delivery_available' => true, 'delivery_from_days' => 0, 'delivery_to_days' => 0])->assertOk();
        $this->assertSame($start, DB::table('products')->where('id', $product->id)->value('new_started_at'));

        $this->travel(1)->hours();
        $this->patchProduct($product, ['delivery_from_days' => 1, 'delivery_to_days' => 3])->assertOk();
        $this->assertNotSame($start, DB::table('products')->where('id', $product->id)->value('new_started_at'));
    }

    public function test_unavailable_period_stays_null_with_the_same_keys(): void
    {
        $product = $this->legacy(false, null, null);

        foreach (["/api/v1/public/products/{$product->id}", "/api/v1/admin/products/{$product->id}"] as $uri) {
            $delivery = $this->withHeaders($this->headers)->getJson($uri)->assertOk()->json('data.delivery');
            $this->assertSame(['available', 'areas', 'all_governorates', 'period'], array_keys($delivery));
            $this->assertNull($delivery['period']);
        }

        $available = $this->legacy(true, null, null);
        $delivery = $this->getJson("/api/v1/public/products/{$available->id}")->json('data.delivery');
        $this->assertSame(['available', 'all_governorates', 'period'], array_keys($delivery));
        $this->assertSame(['from_days', 'to_days'], array_keys($delivery['period']));
    }
}
