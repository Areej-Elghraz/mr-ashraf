<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Rules\PhoneNumber;
use App\Support\ImagePolicy;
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

        return $this->successResponse([
            'product' => [
                'name_max_length' => $limits['product_name'],
                'description_max_length' => $limits['product_description'],
                'specification_value_max_length' => $limits['product_specification_value'],
                'specification_fields' => Product::SPECIFICATION_FIELDS,
                'images_max_count' => ImagePolicy::maxProductImages(),
            ],
            'category' => [
                'name_max_length' => $limits['category_name'],
            ],
            'supplier' => [
                'name_max_length' => $limits['supplier_name'],
                'description_max_length' => $limits['supplier_description'],
            ],
            'hero' => [
                'title_max_length' => $limits['hero_title'],
                'description_max_length' => $limits['hero_description'],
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
            ],
        ], 'تم جلب حدود الإدخال بنجاح.');
    }
}
