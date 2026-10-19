<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /api/v1/admin/validation-limits exposes the configured Admin input limits (the same
 * configuration the Form Requests use) behind the Admin `access` token.
 */
class ValidationLimitsEndpointTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/admin/validation-limits';

    private function asAdminWith(array $abilities): static
    {
        $token = User::factory()->create()->createToken('admin', $abilities)->plainTextToken;

        return $this->withHeaders(['Authorization' => "Bearer {$token}", 'Accept' => 'application/json']);
    }

    public function test_returns_the_configured_limits(): void
    {
        $this->asAdminWith(['access'])->getJson(self::URL)
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'تم جلب حدود الإدخال بنجاح.',
                'data' => [
                    'product' => [
                        'name_max_length' => 50,
                        'description_max_length' => 180,
                        'specification_value_max_length' => 40,
                        'specification_fields' => ['base_material', 'color', 'size', 'style_pattern', 'pieces_count', 'manufacturing_origin_country'],
                        'images_max_count' => 7,
                    ],
                    'category' => ['name_max_length' => 20],
                    'supplier' => ['name_max_length' => 50, 'description_max_length' => 180],
                    'hero' => ['title_max_length' => 30, 'description_max_length' => 70],
                    'phone' => ['max_length' => 20, 'max_length_includes_plus' => true, 'allowed' => 'ascii_digits_optional_leading_plus', 'pattern' => '^\+?[0-9]+$'],
                    'images' => ['max_size_kb' => 2048, 'mimes' => ['jpeg', 'jpg', 'png', 'gif', 'webp']],
                ],
            ]);
    }

    public function test_values_follow_configuration(): void
    {
        config([
            'mr_ashraf.content_limits.product_specification_value' => 12,
            'mr_ashraf.content_limits.category_name' => 9,
            'mr_ashraf.content_limits.product_name' => 30,
            'mr_ashraf.content_limits.product_description' => 120,
            'mr_ashraf.content_limits.supplier_name' => 25,
            'mr_ashraf.content_limits.phone' => 15,
        ]);

        $this->asAdminWith(['access'])->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.product.specification_value_max_length', 12)
            ->assertJsonPath('data.category.name_max_length', 9)
            ->assertJsonPath('data.product.name_max_length', 30)
            ->assertJsonPath('data.product.description_max_length', 120)
            ->assertJsonPath('data.supplier.name_max_length', 25)
            ->assertJsonPath('data.phone.max_length', 15);
    }

    public function test_requires_an_admin_access_token(): void
    {
        $this->getJson(self::URL)->assertUnauthorized()->assertJsonPath('success', false);

        $this->asAdminWith(['refresh'])->getJson(self::URL)->assertForbidden()->assertJsonPath('success', false);
    }
}
