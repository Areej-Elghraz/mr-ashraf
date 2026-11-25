<?php

namespace Tests\Feature;

use App\Models\Category;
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
                        'images_min_count' => 1,
                        'price_min' => 0,
                        'price_max' => 99999999.99,
                        'price_required' => false,
                    ],
                    'category' => ['name_max_length' => 20],
                    'supplier' => ['name_max_length' => 50, 'description_max_length' => 180, 'manager_max_length' => 255, 'catalog_cover_required' => false],
                    'hero' => ['title_max_length' => 30, 'description_max_length' => 70],
                    'faq' => ['question_max_length' => 255, 'answer_max_length' => 2000],
                    'about' => ['name_max_length' => 255, 'bio_max_length' => 5000, 'experience_start_year_min' => 1900, 'experience_start_year_max' => (int) date('Y')],
                    'contact' => ['email_max_length' => 255, 'location_max_length' => 500],
                    'links' => ['url_max_length' => 255],
                    'auth' => ['password_min_length' => 8, 'otp_length' => 6],
                    'collections' => [
                        'limit' => ['min' => 1, 'default' => 4, 'max' => 16],
                        'preview_limit' => [
                            'min' => 1,
                            'default' => 4,
                            'max' => 16,
                            'parameters' => [
                                'supplier' => ['categories_limit', 'products_limit'],
                                'category' => ['children_limit', 'products_limit'],
                            ],
                        ],
                        'search_max_length' => 100,
                        'filter_array_max_items' => 50,
                        'filter_arrays' => [
                            'product' => ['supplier_ids', 'category_ids', 'price_ranges'],
                            'supplier' => ['category_ids'],
                        ],
                        'price_range_min' => 0,
                    ],
                    'phone' => ['max_length' => 20, 'max_length_includes_plus' => true, 'allowed' => 'ascii_digits_optional_leading_plus', 'pattern' => '^\+?[0-9]+$'],
                    'images' => [
                        'max_size_kb' => 2048,
                        'mimes' => ['jpeg', 'jpg', 'png', 'gif', 'webp'],
                        'max_width' => 6000,
                        'max_height' => 6000,
                        'max_pixels' => 16000000,
                        'max_megapixels' => 16,
                        'color' => ['supported' => ['rgb', 'grayscale', 'transparency'], 'rejected' => ['cmyk'], 'icc_profile_max_kb' => 128],
                        'recommendations' => [
                            'enforced' => false,
                            'max_side' => 2560,
                            'by_type' => [
                                'product_image' => ['min_width' => 1268, 'min_height' => 880],
                                'supplier_logo' => ['min_width' => 240, 'min_height' => 240],
                                'supplier_catalog_cover' => ['min_width' => 1588, 'min_height' => 2246],
                                // TOC thumbnail and catalog cover page.
                                'category_image' => ['min_width' => 1588, 'min_height' => 2246],
                            ],
                        ],
                    ],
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
            'mr_ashraf.collection_limit.default' => 6,
            'mr_ashraf.collection_limit.max' => 12,
            'mr_ashraf.relationship_preview_limit.default' => 3,
            'mr_ashraf.relationship_preview_limit.max' => 8,
            'mr_ashraf.index_filters.search_max_length' => 60,
            'mr_ashraf.index_filters.array_max_items' => 20,
        ]);

        $this->asAdminWith(['access'])->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data.product.specification_value_max_length', 12)
            ->assertJsonPath('data.category.name_max_length', 9)
            ->assertJsonPath('data.product.name_max_length', 30)
            ->assertJsonPath('data.product.description_max_length', 120)
            ->assertJsonPath('data.supplier.name_max_length', 25)
            ->assertJsonPath('data.phone.max_length', 15)
            ->assertJsonPath('data.collections.limit', ['min' => 1, 'default' => 6, 'max' => 12])
            ->assertJsonPath('data.collections.preview_limit.default', 3)
            ->assertJsonPath('data.collections.preview_limit.max', 8)
            ->assertJsonPath('data.collections.search_max_length', 60)
            ->assertJsonPath('data.collections.filter_array_max_items', 20);
    }

    public function test_collection_limits_match_what_the_index_endpoints_enforce(): void
    {
        $limits = $this->asAdminWith(['access'])->getJson(self::URL)->assertOk()->json('data.collections');
        $admin = $this->asAdminWith(['access']);
        $query = fn (array $params) => '/api/v1/admin/products?'.http_build_query($params);

        // At the exposed bounds: accepted; one past them: the standard 422 on that key.
        $admin->getJson($query(['limit' => $limits['limit']['max'], 'search' => str_repeat('a', $limits['search_max_length']), 'category_ids' => range(1, $limits['filter_array_max_items'])]))->assertOk();
        $admin->getJson($query(['limit' => $limits['limit']['max'] + 1]))->assertUnprocessable()->assertJsonValidationErrors('limit');
        $admin->getJson($query(['search' => str_repeat('a', $limits['search_max_length'] + 1)]))->assertUnprocessable()->assertJsonValidationErrors('search');
        foreach ($limits['filter_arrays']['product'] as $filter) {
            $items = $filter === 'price_ranges' ? array_fill(0, $limits['filter_array_max_items'] + 1, ['min' => 1]) : range(1, $limits['filter_array_max_items'] + 1);
            $admin->getJson($query([$filter => $items]))->assertUnprocessable()->assertJsonValidationErrors($filter);
        }
        $admin->getJson($query(['price_ranges' => [['min' => $limits['price_range_min'] - 1]]]))->assertUnprocessable()->assertJsonValidationErrors('price_ranges.0.min');
        $admin->getJson('/api/v1/admin/suppliers?'.http_build_query(['category_ids' => range(1, $limits['filter_array_max_items'] + 1)]))->assertUnprocessable()->assertJsonValidationErrors('category_ids');

        $collections = ['supplier' => '/api/v1/admin/suppliers', 'category' => '/api/v1/admin/categories'];
        foreach ($limits['preview_limit']['parameters'] as $entity => $parameters) {
            foreach ($parameters as $parameter) {
                $admin->getJson("{$collections[$entity]}?{$parameter}=".$limits['preview_limit']['max'])->assertOk();
                $admin->getJson("{$collections[$entity]}?{$parameter}=".($limits['preview_limit']['max'] + 1))->assertUnprocessable()->assertJsonValidationErrors($parameter);
            }
        }

        // Without `limit` a collection returns limit.default items.
        Category::factory()->count($limits['limit']['default'] + 1)->create(['image' => 'categories/c.jpg']);
        $admin->getJson('/api/v1/admin/categories')->assertOk()->assertJsonPath('meta.count', $limits['limit']['default']);
    }

    public function test_requires_an_admin_access_token(): void
    {
        $this->getJson(self::URL)->assertUnauthorized()->assertJsonPath('success', false);

        $this->asAdminWith(['refresh'])->getJson(self::URL)->assertForbidden()->assertJsonPath('success', false);
    }
}
