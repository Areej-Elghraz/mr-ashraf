<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProductService;
use App\Services\SupplierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Human-readable API messages are Arabic for every error class (field names and
 * machine-readable values stay as they are).
 */
class ArabicApiMessagesTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $token = User::factory()->create()->createToken('admin', ['access'])->plainTextToken;
        $this->headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    private function assertArabic(?string $text, string $label = ''): void
    {
        $this->assertNotNull($text, $label);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $text, $label);
        $this->assertDoesNotMatchRegularExpression('/\b(The|field|must|is required|invalid|Unauthenticated|Forbidden|mismatch)\b/i', $text, $label);
    }

    public function test_every_framework_validation_rule_has_an_arabic_translation(): void
    {
        $flatten = function (array $lines, string $prefix = '') use (&$flatten): array {
            $keys = [];
            foreach ($lines as $key => $value) {
                $keys = array_merge($keys, is_array($value) ? $flatten($value, "{$prefix}{$key}.") : ["{$prefix}{$key}"]);
            }

            return $keys;
        };

        $en = $flatten(require lang_path('en/validation.php'));
        $ar = $flatten(require lang_path('ar/validation.php'));

        // A missing key falls back to the English line (fallback_locale=en).
        $this->assertSame([], array_values(array_diff($en, $ar)));
    }

    public function test_rules_that_used_to_fall_back_to_english_are_arabic(): void
    {
        $this->assertSame('ar', app()->getLocale());

        $rules = ['lowercase', 'uppercase', 'list', 'decimal:2', 'ascii', 'hex_color', 'max_digits:2', 'missing'];

        foreach ($rules as $rule) {
            $message = Validator::make(['name' => 'ÄB c,123'], ['name' => $rule])->errors()->first('name');
            $this->assertArabic($message, $rule);
        }
    }

    public function test_malformed_price_ranges_is_422_in_arabic_not_500(): void
    {
        foreach (['/api/v1/admin/products', '/api/v1/public/products'] as $uri) {
            $response = $this->withHeaders($this->headers)->getJson($uri.'?price_ranges=abc')
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['price_ranges']);

            $this->assertSame('البيانات المدخلة غير صحيحة.', $response->json('message'));
            $this->assertArabic($response->json('errors.price_ranges.0'));
        }
    }

    public function test_product_restore_conflict_message_has_no_english_labels(): void
    {
        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create(['supplier_id' => $supplier->id, 'category_id' => Category::factory()->create()->id]);
        app(SupplierService::class)->softDeleteSupplier($supplier);
        $this->assertSoftDeleted('products', ['id' => $product->id]);

        // Make the Product restorable only by itself (Supplier stays deleted).
        app(ProductService::class)->softDeleteProduct(Product::withTrashed()->find($product->id));

        $this->withHeaders($this->headers)->postJson("/api/v1/admin/products/{$product->id}/restore")
            ->assertStatus(409)
            ->assertExactJson([
                'success' => false,
                'message' => 'لا يمكن استعادة المنتج لأن العناصر التالية محذوفة: المورد.',
                'errors' => [],
            ]);
    }

    public function test_english_framework_http_exception_messages_are_replaced_with_arabic(): void
    {
        Route::middleware('api')->get('api/v1/_test/http/{status}', function (int $status) {
            throw new HttpException($status, match ($status) {
                419 => 'CSRF token mismatch.',
                403 => 'Invalid signature.',
                default => 'Unsupported Media Type',
            });
        });

        $this->getJson('/api/v1/_test/http/419')->assertStatus(419)->assertJsonPath('message', 'انتهت صلاحية الجلسة. يرجى إعادة المحاولة.');
        $this->getJson('/api/v1/_test/http/403')->assertStatus(403)->assertJsonPath('message', 'ليس لديك صلاحية لتنفيذ هذا الإجراء.');
        $this->getJson('/api/v1/_test/http/415')->assertStatus(415)->assertJsonPath('message', 'الطلب غير صالح.');
    }

    public function test_arabic_http_exception_messages_pass_through(): void
    {
        Route::middleware('api')->get('api/v1/_test/arabic', function () {
            throw new HttpException(422, 'رسالة عربية محددة.');
        });

        $this->getJson('/api/v1/_test/arabic')->assertStatus(422)->assertJsonPath('message', 'رسالة عربية محددة.');
    }

    public function test_representative_error_classes_are_arabic(): void
    {
        $responses = [
            '401' => $this->getJson('/api/v1/admin/products'),
            '404 binding' => $this->withHeaders($this->headers)->getJson('/api/v1/admin/products/999'),
            '404 route' => $this->getJson('/api/v1/public/does-not-exist'),
            '405' => $this->patchJson('/api/v1/public/products'),
            '422' => $this->withHeaders($this->headers)->postJson('/api/v1/admin/products', []),
        ];

        foreach ($responses as $label => $response) {
            $this->assertArabic($response->json('message'), $label);
            foreach ((array) $response->json('errors') as $field => $messages) {
                foreach ((array) $messages as $message) {
                    $this->assertArabic($message, "{$label} {$field}");
                }
            }
        }

        // Missing-ability (refresh token on an access route) => Arabic 403 (fresh guard state).
        $this->app['auth']->forgetGuards();
        $refresh = User::factory()->create()->createToken('r', ['refresh'])->plainTextToken;
        $forbidden = $this->withHeaders(['Authorization' => "Bearer {$refresh}", 'Accept' => 'application/json'])
            ->getJson('/api/v1/admin/products')
            ->assertForbidden();
        $this->assertArabic($forbidden->json('message'), '403 ability');
    }

    public function test_throttled_login_is_arabic(): void
    {
        foreach (range(1, 5) as $i) {
            $this->postJson('/api/v1/auth/login', ['identifier' => 'x@test.com', 'password' => 'wrong-pass']);
        }

        $response = $this->postJson('/api/v1/auth/login', ['identifier' => 'x@test.com', 'password' => 'wrong-pass'])->assertStatus(429);
        $this->assertArabic($response->json('message'), '429');
    }
}
