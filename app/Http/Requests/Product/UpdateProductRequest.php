<?php

namespace App\Http\Requests\Product;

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
        return [
            'name' => 'sometimes|string|max:255',
            'supplier_id' => [
                'sometimes',
                Rule::exists('suppliers', 'id')->whereNull('deleted_at'),
            ],
            'category_id' => [
                'sometimes',
                Rule::exists('categories', 'id')->whereNull('deleted_at'),
            ],
            'price' => 'sometimes|numeric|min:0|max:99999999.99',
            'description' => ['nullable', 'string', MaxUtf8Bytes::forTextColumn()],
            'delivery_available' => 'nullable|boolean',
            'delivery_from_days' => 'nullable|integer|min:0|max:2147483647|required_if:delivery_available,true',
            'delivery_to_days' => 'nullable|integer|min:0|max:2147483647|gte:delivery_from_days|required_if:delivery_available,true',

            // Specifications
            'base_material' => 'nullable|string|max:255',
            'color' => 'nullable|string|max:500',
            'size' => 'nullable|string|max:500',
            'style_pattern' => 'nullable|string|max:255',
            'pieces_count' => 'nullable|string|max:500',
            'manufacturing_origin_country' => 'nullable|string|max:255',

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
}
