<?php

namespace App\Http\Requests\Product;

use App\Models\Product;
use App\Rules\MaxLengthUnlessUnchanged;
use App\Rules\MaxUtf8Bytes;
use App\Rules\TimezoneAwareDateTime;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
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
        $product = $this->product();
        $limits = config('mr_ashraf.content_limits');

        return [
            // An unchanged legacy name / description longer than the limit still passes.
            'name' => ['sometimes', 'string', new MaxLengthUnlessUnchanged($limits['product_name'], $product?->getRawOriginal('name'))],
            'supplier_id' => [
                'sometimes',
                Rule::exists('suppliers', 'id')->whereNull('deleted_at'),
            ],
            'category_id' => [
                'sometimes',
                Rule::exists('categories', 'id')->whereNull('deleted_at'),
            ],
            'price' => 'sometimes|numeric|min:0|max:'.config('mr_ashraf.validation.price_max'),
            'description' => [
                'nullable',
                'string',
                new MaxLengthUnlessUnchanged($limits['product_description'], $product?->getRawOriginal('description')),
                MaxUtf8Bytes::forTextColumn(),
            ],
            'delivery_available' => 'nullable|boolean',
            'delivery_from_days' => 'nullable|integer|min:0|max:2147483647|required_if:delivery_available,true',
            'delivery_to_days' => 'nullable|integer|min:0|max:2147483647|gte:delivery_from_days|required_if:delivery_available,true',

            // Specifications (values; the limit is config('mr_ashraf.content_limits.product_specification_value'))
            ...$this->specificationRules($product),

            // Spec Visibilities
            'base_material_visible' => 'nullable|boolean',
            'color_visible' => 'nullable|boolean',
            'size_visible' => 'nullable|boolean',
            'style_pattern_visible' => 'nullable|boolean',
            'pieces_count_visible' => 'nullable|boolean',
            'manufacturing_origin_country_visible' => 'nullable|boolean',

            // Lifecycle and Featured
            'is_visible' => 'nullable|boolean',
            // Time-zone-aware ISO 8601 only (Z or offset); naive and date-only values are 422.
            'featured_from' => ['nullable', 'bail', new TimezoneAwareDateTime],
            'featured_until' => ['nullable', 'bail', new TimezoneAwareDateTime],

            // Delivery Areas
            'delivery_areas' => 'nullable|array',
            'delivery_areas.*' => 'exists:governorates,id',
        ];
    }

    /**
     * A stored legacy value longer than the limit passes when sent unchanged (e.g. a full
     * update payload); new or changed values must respect the limit. Omitted => untouched,
     * null => cleared (as before).
     *
     * @return array<string, array<int, mixed>>
     */
    private function specificationRules(?Product $product): array
    {
        $max = config('mr_ashraf.content_limits.product_specification_value');
        $rules = [];

        foreach (Product::SPECIFICATION_FIELDS as $field) {
            $rules[$field] = ['nullable', 'string', new MaxLengthUnlessUnchanged($max, $product?->getRawOriginal($field))];
        }

        return $rules;
    }

    /**
     * withTrashed: an unchanged legacy value sent to a soft-deleted Product must pass
     * validation so the controller still answers 404 (it never edits trashed Products).
     */
    private function product(): ?Product
    {
        return Product::withTrashed()->find($this->route('product'));
    }
}
