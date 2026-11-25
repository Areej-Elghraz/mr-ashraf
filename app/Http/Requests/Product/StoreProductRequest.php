<?php

namespace App\Http\Requests\Product;

use App\Models\Product;
use App\Rules\MaxUtf8Bytes;
use App\Rules\TimezoneAwareDateTime;
use App\Support\DeliveryPeriod;
use App\Support\ImagePolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:'.config('mr_ashraf.content_limits.product_name'),
            'supplier_id' => [
                'required',
                Rule::exists('suppliers', 'id')->whereNull('deleted_at'),
            ],
            'category_id' => [
                'required',
                Rule::exists('categories', 'id')->whereNull('deleted_at'),
            ],
            // Optional. NULL and 0 both mean "no announced price" (App\Support\ProductPrice).
            'price' => 'nullable|numeric|min:0|max:'.config('mr_ashraf.validation.price_max'),
            // Characters from config; the byte bound still protects the TEXT column.
            'description' => ['nullable', 'string', 'max:'.config('mr_ashraf.content_limits.product_description'), MaxUtf8Bytes::forTextColumn()],
            'delivery_available' => 'nullable|boolean',
            // Optional: both or neither, from <= to (DeliveryPeriod, after()). Omitted / null / 0..0 = unspecified.
            'delivery_from_days' => 'nullable|integer|min:0|max:2147483647',
            'delivery_to_days' => 'nullable|integer|min:0|max:2147483647',

            // Specifications (values; the limit is config('mr_ashraf.content_limits.product_specification_value'))
            ...$this->specificationRules(),

            // Spec Visibilities (defaults to true)
            'base_material_visible' => 'nullable|boolean',
            'color_visible' => 'nullable|boolean',
            'size_visible' => 'nullable|boolean',
            'style_pattern_visible' => 'nullable|boolean',
            'pieces_count_visible' => 'nullable|boolean',
            'manufacturing_origin_country_visible' => 'nullable|boolean',

            // Lifecycle and Featured
            'is_visible' => 'nullable|boolean',
            // Time-zone-aware ISO 8601 only (Z or offset); naive and date-only values are 422.
            'featured_from' => ['nullable', 'bail', new TimezoneAwareDateTime, 'required_with:featured_until'],
            'featured_until' => ['nullable', 'bail', new TimezoneAwareDateTime, 'required_with:featured_from', 'after_or_equal:featured_from'],

            // Images: 1..ImagePolicy::maxProductImages() entries, each images[i][file] +
            // images[i][is_primary]; exactly one primary.
            'images' => ['required', 'array', 'min:'.config('mr_ashraf.validation.product_images_min'), 'max:'.ImagePolicy::maxProductImages()],
            'images.*' => ['required', 'array:file,is_primary'],
            'images.*.file' => ['required', ImagePolicy::rule()],
            'images.*.is_primary' => ['required', 'boolean'],

            // Delivery Areas
            'delivery_areas' => 'nullable|array',
            'delivery_areas.*' => 'exists:governorates,id',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function specificationRules(): array
    {
        $max = config('mr_ashraf.content_limits.product_specification_value');

        return array_fill_keys(Product::SPECIFICATION_FIELDS, 'nullable|string|max:'.$max);
    }

    public function messages(): array
    {
        return [
            'images.min' => 'يجب رفع صورة واحدة على الأقل للمنتج.',
            'images.max' => 'لا يمكن رفع أكثر من :max صور للمنتج.',
        ];
    }

    /**
     * Exactly one submitted image must be marked primary; an available delivery range is
     * both-or-neither with from <= to.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $images = $this->input('images');

                if (! is_array($images) || $validator->errors()->has('images')) {
                    return;
                }

                $primaries = collect($images)
                    ->filter(fn ($image) => is_array($image)
                        && filter_var($image['is_primary'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true)
                    ->count();

                if ($primaries !== 1) {
                    $validator->errors()->add('images', 'يجب تحديد صورة رئيسية واحدة فقط من بين الصور المرفوعة.');
                }
            },
            function (Validator $validator) {
                // Days sent while delivery is not available are ignored (stored as NULL).
                if ($validator->errors()->has('delivery_available') || ! $this->boolean('delivery_available')) {
                    return;
                }

                DeliveryPeriod::validate($validator, $this->input(DeliveryPeriod::FROM), $this->input(DeliveryPeriod::TO));
            },
        ];
    }
}
