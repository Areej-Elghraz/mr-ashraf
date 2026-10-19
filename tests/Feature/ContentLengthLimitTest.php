<?php

namespace Tests\Feature;

use App\Models\Hero;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Admin content length limits come from config('mr_ashraf.content_limits') and are enforced
 * identically on Create and Update: Supplier description (180), Hero title (30) and
 * description (70).
 */
class ContentLengthLimitTest extends TestCase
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

    private function storeSupplier(array $overrides = [])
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

    private function updateSupplier(Supplier $supplier, array $data)
    {
        return $this->withHeaders($this->headers)->post("/api/v1/admin/suppliers/{$supplier->id}", $data + ['_method' => 'PATCH']);
    }

    private function supplier(): Supplier
    {
        $supplier = Supplier::factory()->create(['description' => 'قديم']);
        $supplier->contacts()->create(['type' => 'phone', 'value' => '01000000000']);
        $supplier->contacts()->create(['type' => 'whatsapp', 'value' => '01000000001']);

        return $supplier;
    }

    public function test_defaults_preserve_the_approved_limits(): void
    {
        $this->assertSame(
            ['supplier_description' => 180, 'hero_title' => 30, 'hero_description' => 70, 'product_specification_value' => 40, 'category_name' => 20, 'product_name' => 50, 'supplier_name' => 50, 'product_description' => 180, 'phone' => 20],
            config('mr_ashraf.content_limits')
        );
    }

    public function test_supplier_description_of_180_characters_is_accepted_on_create_and_update(): void
    {
        // Multibyte (Arabic) text: the limit counts characters, not bytes.
        $text = Str::repeat('م', 180);

        $this->storeSupplier(['description' => $text])->assertCreated()->assertJsonPath('data.description', $text);

        $supplier = $this->supplier();
        $this->updateSupplier($supplier, ['description' => $text])->assertOk();
        $this->assertSame($text, $supplier->fresh()->description);
    }

    public function test_supplier_description_of_181_characters_is_rejected_on_create_and_update(): void
    {
        $text = Str::repeat('م', 181);

        $this->storeSupplier(['description' => $text])->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['description']);
        $this->assertSame(0, Supplier::count());

        $supplier = $this->supplier();
        $this->updateSupplier($supplier, ['description' => $text])->assertUnprocessable()
            ->assertJsonValidationErrors(['description']);
        // Never truncated or saved.
        $this->assertSame('قديم', $supplier->fresh()->description);
    }

    public function test_supplier_description_presence_rules_are_unchanged(): void
    {
        $this->storeSupplier(['description' => ''])->assertUnprocessable()->assertJsonValidationErrors(['description']);

        $supplier = $this->supplier();
        $this->updateSupplier($supplier, ['description' => ''])->assertUnprocessable()->assertJsonValidationErrors(['description']);
        // Omitted on update => kept.
        $this->updateSupplier($supplier, ['name' => 'جديد'])->assertOk();
        $this->assertSame('قديم', $supplier->fresh()->description);
    }

    public function test_supplier_description_limit_follows_configuration(): void
    {
        config(['mr_ashraf.content_limits.supplier_description' => 10]);

        $this->storeSupplier(['description' => Str::repeat('a', 11)])->assertUnprocessable()->assertJsonValidationErrors(['description']);
        $this->storeSupplier(['description' => Str::repeat('a', 10)])->assertCreated();

        $supplier = $this->supplier();
        $this->updateSupplier($supplier, ['description' => Str::repeat('a', 11)])->assertUnprocessable();
        $this->updateSupplier($supplier, ['description' => Str::repeat('a', 10)])->assertOk();
    }

    public function test_hero_limits_follow_configuration(): void
    {
        $patch = fn (array $data) => $this->withHeaders($this->headers)
            ->post('/api/v1/admin/platform/hero', $data + ['_method' => 'PATCH']);

        $patch(['title' => Str::repeat('ع', 31), 'description' => 'وصف', 'image' => UploadedFile::fake()->image('h.jpg')])
            ->assertUnprocessable()->assertJsonValidationErrors(['title']);
        $patch(['title' => Str::repeat('ع', 30), 'description' => Str::repeat('و', 70), 'image' => UploadedFile::fake()->image('h.jpg')])
            ->assertOk();
        $patch(['description' => Str::repeat('و', 71)])->assertUnprocessable()->assertJsonValidationErrors(['description']);

        config(['mr_ashraf.content_limits.hero_title' => 5, 'mr_ashraf.content_limits.hero_description' => 8]);

        $patch(['title' => Str::repeat('ع', 6)])->assertUnprocessable()->assertJsonValidationErrors(['title']);
        $patch(['description' => Str::repeat('و', 9)])->assertUnprocessable()->assertJsonValidationErrors(['description']);
        $patch(['title' => Str::repeat('ع', 5), 'description' => Str::repeat('و', 8)])->assertOk();
        $this->assertSame(Str::repeat('ع', 5), Hero::current()->title);
    }
}
