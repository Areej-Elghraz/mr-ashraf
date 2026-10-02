<?php

namespace App\Http\Requests\Product;

use App\Rules\MaxUtf8Bytes;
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
            'color' => 'nullable|string|max:255',
            'width' => 'nullable|numeric|min:0|max:99999999.99',
            'height' => 'nullable|numeric|min:0|max:99999999.99',
            'style_pattern' => 'nullable|string|max:255',
            'pieces_count' => 'nullable|integer|min:1|max:4294967295',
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
            'featured_from' => 'nullable|date',
            'featured_until' => 'nullable|date',

            // Delivery Areas
            'delivery_areas' => 'nullable|array',
            'delivery_areas.*' => 'exists:governorates,id',
        ];
    }
}
