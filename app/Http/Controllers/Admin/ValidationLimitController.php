<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Rules\PhoneNumber;
use App\Services\OtpService;
use App\Support\Catalog\Images\CatalogImagePreparer;
use App\Support\Catalog\Images\IccProfile;
use App\Support\Catalog\Images\ImageRole;
use App\Support\ImagePolicy;
use App\Support\LimitPolicy;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

/**
 * The Admin input limits, read from the same configuration the Form Requests validate with,
 * so the dashboard can never drift from the backend rules.
 */
class ValidationLimitController extends Controller
{
    use ApiResponseTrait;

    public function index(): JsonResponse
    {
        $limits = config('mr_ashraf.content_limits');
        $rules = config('mr_ashraf.validation');

        return $this->successResponse([
            'product' => [
                'name_max_length' => $limits['product_name'],
                'description_max_length' => $limits['product_description'],
                'specification_value_max_length' => $limits['product_specification_value'],
                'specification_fields' => Product::SPECIFICATION_FIELDS,
                'images_max_count' => ImagePolicy::maxProductImages(),
                'images_min_count' => $rules['product_images_min'],
                'price_min' => 0,
                'price_max' => $rules['price_max'],
                // The price is optional; an omitted / null / 0 price is shown as "no announced price".
                'price_required' => false,
            ],
            'category' => [
                'name_max_length' => $limits['category_name'],
            ],
            'supplier' => [
                'name_max_length' => $limits['supplier_name'],
                'description_max_length' => $limits['supplier_description'],
                'manager_max_length' => $rules['supplier_manager_max'],
                // Optional: none => the default catalog cover; removable with remove_catalog_cover=1.
                'catalog_cover_required' => false,
            ],
            'hero' => [
                'title_max_length' => $limits['hero_title'],
                'description_max_length' => $limits['hero_description'],
            ],
            'faq' => [
                'question_max_length' => $rules['faq_question_max'],
                'answer_max_length' => $rules['faq_answer_max'],
            ],
            'about' => [
                'name_max_length' => $rules['about_name_max'],
                'bio_max_length' => $rules['about_bio_max'],
                'experience_start_year_min' => $rules['about_experience_start_year_min'],
                'experience_start_year_max' => (int) date('Y'),
            ],
            'contact' => [
                'email_max_length' => $rules['contact_email_max'],
                'location_max_length' => $rules['contact_location_max'],
            ],
            'links' => [
                'url_max_length' => $rules['link_url_max'],
            ],
            'auth' => [
                'password_min_length' => $rules['password_min'],
                'otp_length' => OtpService::OTP_LENGTH,
            ],
            // Index query parameters (App\Support\LimitPolicy), shared by the Admin, Public and
            // nested collections. Without `limit` a collection returns `limit.default` items.
            'collections' => [
                'limit' => [
                    'min' => 1,
                    'default' => (int) config('mr_ashraf.collection_limit.default'),
                    'max' => (int) config('mr_ashraf.collection_limit.max'),
                ],
                // The relation previews of an `includes[]` (`<relation>_limit` per entity).
                'preview_limit' => [
                    'min' => 1,
                    'default' => LimitPolicy::defaultPreviewLimit(),
                    'max' => (int) config('mr_ashraf.relationship_preview_limit.max'),
                    'parameters' => [
                        'supplier' => ['categories_limit', 'products_limit'],
                        'category' => ['children_limit', 'products_limit'],
                    ],
                ],
                'search_max_length' => (int) config('mr_ashraf.index_filters.search_max_length'),
                'filter_array_max_items' => (int) config('mr_ashraf.index_filters.array_max_items'),
                'filter_arrays' => [
                    'product' => ['supplier_ids', 'category_ids', 'price_ranges'],
                    'supplier' => ['category_ids'],
                ],
                // price_ranges[n][min] / [max]: numeric >= 0, max >= min.
                'price_range_min' => 0,
            ],
            // Admin phone, Supplier phone/WhatsApp, platform contact phone/WhatsApp.
            'phone' => [
                'max_length' => PhoneNumber::maxLength(),
                'max_length_includes_plus' => true,
                'allowed' => 'ascii_digits_optional_leading_plus',
                'pattern' => '^\+?[0-9]+$',
            ],
            'images' => [
                'max_size_kb' => ImagePolicy::maxKilobytes(),
                'mimes' => ImagePolicy::formats(),
                // Enforced on every upload (App\Rules\CatalogSafeImage).
                'max_width' => ImagePolicy::maxWidth(),
                'max_height' => ImagePolicy::maxHeight(),
                'max_pixels' => ImagePolicy::maxPixels(),
                'max_megapixels' => ImagePolicy::maxPixels() / 1_000_000,
                'color' => [
                    'supported' => ['rgb', 'grayscale', 'transparency'],
                    'rejected' => ['cmyk'],
                    'icc_profile_max_kb' => intdiv(IccProfile::MAX_BYTES, 1024),
                ],
                // Informational only: never validated.
                'recommendations' => [
                    'enforced' => false,
                    'max_side' => (int) config('mr_ashraf.images.recommended_max_side'),
                    'by_type' => [
                        'product_image' => $this->catalogSize(ImageRole::GridCard, ImageRole::FeaturedHero),
                        'supplier_logo' => $this->catalogSize(ImageRole::SupplierLogo),
                        'supplier_catalog_cover' => $this->catalogSize(ImageRole::Cover),
                        // The Parent category image is its TOC thumbnail AND its catalog cover page.
                        'category_image' => $this->catalogSize(ImageRole::TocThumb, ImageRole::Cover),
                    ],
                ],
            ],
        ], 'تم جلب حدود الإدخال بنجاح.');
    }

    /**
     * Recommended minimum size for an image used in these catalog slots: the largest slot (CSS
     * px) x its derivative scale, i.e. the size the catalog uses without upscaling.
     *
     * @return array{min_width: int, min_height: int}
     */
    private function catalogSize(ImageRole ...$roles): array
    {
        $config = config('mr_ashraf.catalog.images');
        $width = $height = 0;

        foreach ($roles as $role) {
            [$boxWidth, $boxHeight] = $role->box();
            $scale = CatalogImagePreparer::scaleFor($role, $config);
            $width = max($width, (int) ceil(round($boxWidth * $scale, 2)));
            $height = max($height, (int) ceil(round($boxHeight * $scale, 2)));
        }

        return ['min_width' => $width, 'min_height' => $height];
    }
}
