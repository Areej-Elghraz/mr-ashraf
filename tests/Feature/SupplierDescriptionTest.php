<?php

namespace Tests\Feature;

use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Supplier `description` is required: POST requires a non-empty string; PUT/PATCH (the same
 * apiResource update action) may omit it (kept) but never clear it. Logo/cover unchanged.
 */
class SupplierDescriptionTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    private function storePayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'معرض النور',
            'manager' => 'أحمد',
            'description' => 'معرض أثاث منزلي',
            'phone' => '0100',
            'whatsapp' => '0111',
            'logo' => UploadedFile::fake()->image('logo.jpg'),
            'cover' => UploadedFile::fake()->image('cover.jpg'),
            'catalog_cover' => UploadedFile::fake()->image('catalog.jpg'),
        ], $overrides);
    }

    private function existingSupplier(): Supplier
    {
        Storage::disk('public')->put('suppliers/logos/old.jpg', 'l');
        Storage::disk('public')->put('suppliers/covers/old.jpg', 'c');

        $supplier = Supplier::factory()->create([
            'description' => 'الوصف الأصلي',
            'logo' => 'suppliers/logos/old.jpg',
            'cover' => 'suppliers/covers/old.jpg',
        ]);
        $supplier->contacts()->create(['type' => 'phone', 'value' => '0100']);
        $supplier->contacts()->create(['type' => 'whatsapp', 'value' => '0111']);

        return $supplier;
    }

    public function test_store_with_a_valid_description_succeeds(): void
    {
        $response = $this->withHeaders($this->headers)->post('/api/v1/admin/suppliers', $this->storePayload())
            ->assertCreated()
            ->assertJsonPath('data.description', 'معرض أثاث منزلي');

        $this->assertDatabaseHas('suppliers', ['id' => $response->json('data.id'), 'description' => 'معرض أثاث منزلي']);
    }

    public function test_store_rejects_a_missing_null_empty_or_whitespace_description(): void
    {
        $missing = $this->storePayload();
        unset($missing['description']);

        $cases = [
            'missing' => $missing,
            'null' => $this->storePayload(['description' => null]),
            'empty' => $this->storePayload(['description' => '']),
            'whitespace' => $this->storePayload(['description' => "   \n\t "]),
        ];

        foreach ($cases as $label => $payload) {
            $this->withHeaders($this->headers)->post('/api/v1/admin/suppliers', $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['description' => 'حقل الوصف مطلوب.']);
        }

        $this->assertSame(0, Supplier::withTrashed()->count());
    }

    public function test_store_still_requires_logo_and_cover(): void
    {
        $payload = $this->storePayload();
        unset($payload['logo'], $payload['cover']);

        $this->withHeaders($this->headers)->post('/api/v1/admin/suppliers', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['logo', 'cover'])
            ->assertJsonMissingValidationErrors(['description']);
    }

    public function test_put_and_patch_without_description_preserve_it_and_the_images(): void
    {
        $supplier = $this->existingSupplier();

        foreach (['putJson' => 'اسم بعد PUT', 'patchJson' => 'اسم بعد PATCH'] as $method => $name) {
            $this->withHeaders($this->headers)->{$method}("/api/v1/admin/suppliers/{$supplier->id}", ['name' => $name])
                ->assertOk()
                ->assertJsonPath('data.name', $name)
                ->assertJsonPath('data.description', 'الوصف الأصلي');
        }

        $supplier->refresh();
        $this->assertSame('الوصف الأصلي', $supplier->description);
        $this->assertSame('suppliers/logos/old.jpg', $supplier->logo);
        $this->assertSame('suppliers/covers/old.jpg', $supplier->cover);
        Storage::disk('public')->assertExists(['suppliers/logos/old.jpg', 'suppliers/covers/old.jpg']);
    }

    public function test_put_and_patch_with_a_valid_description_update_it(): void
    {
        $supplier = $this->existingSupplier();

        $this->withHeaders($this->headers)->putJson("/api/v1/admin/suppliers/{$supplier->id}", ['description' => 'وصف PUT'])
            ->assertOk()->assertJsonPath('data.description', 'وصف PUT');
        $this->assertSame('وصف PUT', $supplier->fresh()->description);

        $this->withHeaders($this->headers)->patchJson("/api/v1/admin/suppliers/{$supplier->id}", ['description' => 'وصف PATCH'])
            ->assertOk()->assertJsonPath('data.description', 'وصف PATCH');
        $this->assertSame('وصف PATCH', $supplier->fresh()->description);

        // Multipart (method override) with a new logo: description and logo update, cover kept.
        $this->withHeaders($this->headers)->post("/api/v1/admin/suppliers/{$supplier->id}", [
            '_method' => 'PUT',
            'description' => 'وصف multipart',
            'logo' => UploadedFile::fake()->image('new-logo.png'),
        ])->assertOk()->assertJsonPath('data.description', 'وصف multipart');

        $supplier->refresh();
        $this->assertSame('وصف multipart', $supplier->description);
        $this->assertNotSame('suppliers/logos/old.jpg', $supplier->logo);
        $this->assertSame('suppliers/covers/old.jpg', $supplier->cover);
    }

    public function test_put_and_patch_reject_a_null_empty_or_whitespace_description(): void
    {
        $supplier = $this->existingSupplier();

        foreach (['putJson', 'patchJson'] as $method) {
            foreach (['null' => null, 'empty' => '', 'whitespace' => "  \n "] as $label => $value) {
                $this->withHeaders($this->headers)
                    ->{$method}("/api/v1/admin/suppliers/{$supplier->id}", ['name' => 'لن يُحفظ', 'description' => $value])
                    ->assertUnprocessable()
                    ->assertJsonValidationErrors(['description' => 'حقل الوصف مطلوب.']);
            }
        }

        $supplier->refresh();
        $this->assertSame('الوصف الأصلي', $supplier->description);
        $this->assertNotSame('لن يُحفظ', $supplier->name);
    }

    public function test_description_column_is_not_nullable(): void
    {
        $column = collect(Schema::getColumns('suppliers'))->firstWhere('name', 'description');

        $this->assertFalse($column['nullable']);
    }

    public function test_not_null_migration_aborts_without_changes_when_a_description_is_missing(): void
    {
        $migration = require database_path('migrations/2026_10_15_000000_make_description_required_on_suppliers_table.php');
        $migration->down();

        $kept = Supplier::factory()->create(['description' => 'موجود']);
        $blank = Supplier::factory()->create(['description' => '   ']);
        $trashed = Supplier::factory()->create(['description' => null]);
        $trashed->delete();

        try {
            $migration->up();
            $this->fail('The migration should abort while blank descriptions exist.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString("ids: {$blank->id}, {$trashed->id}", $e->getMessage());
            $this->assertStringContainsString('Nothing was changed', $e->getMessage());
        }

        $this->assertTrue(collect(Schema::getColumns('suppliers'))->firstWhere('name', 'description')['nullable']);
        $this->assertSame(
            [$kept->id => 'موجود', $blank->id => '   ', $trashed->id => null],
            DB::table('suppliers')->orderBy('id')->pluck('description', 'id')->all()
        );

        // Once every supplier has a description, the constraint is applied.
        DB::table('suppliers')->whereIn('id', [$blank->id, $trashed->id])->update(['description' => 'وصف']);
        $migration->up();
        $this->assertFalse(collect(Schema::getColumns('suppliers'))->firstWhere('name', 'description')['nullable']);
    }
}
