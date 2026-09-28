<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'name' => 'required|string|max:255',
            'supplier_id' => [
                'required',
                Rule::exists('suppliers', 'id')->whereNull('deleted_at'),
            ],
            'category_id' => [
                'required',
                Rule::exists('categories', 'id')->whereNull('deleted_at'),
            ],
            'price' => 'required|numeric|min:0',
            'description' => 'nullable|string',
            'delivery_available' => 'nullable|boolean',
            'delivery_from_days' => 'nullable|integer|min:0|required_if:delivery_available,true',
            'delivery_to_days' => 'nullable|integer|min:0|gte:delivery_from_days|required_if:delivery_available,true',

            // Specifications
            'base_material' => 'nullable|string|max:255',
            'color' => 'nullable|string|max:255',
            'width' => 'nullable|numeric|min:0',
            'height' => 'nullable|numeric|min:0',
            'style_pattern' => 'nullable|string|max:255',
            'pieces_count' => 'nullable|integer|min:1',
            'manufacturing_origin_country' => 'nullable|string|max:255',

            // Spec Visibilities (defaults to true)
            'base_material_visible' => 'nullable|boolean',
            'color_visible' => 'nullable|boolean',
            'size_visible' => 'nullable|boolean',
            'style_pattern_visible' => 'nullable|boolean',
            'pieces_count_visible' => 'nullable|boolean',
            'manufacturing_origin_country_visible' => 'nullable|boolean',

            // Lifecycle and Featured
            'is_visible' => 'nullable|boolean',
            'featured_from' => 'nullable|date|required_with:featured_until',
            'featured_until' => 'nullable|date|required_with:featured_from|after_or_equal:featured_from',

            // Images (1-4 array, images[0] is primary)
            'images' => 'required|array|min:1|max:4',
            'images.*' => 'image|mimes:jpeg,png,jpg,webp|max:5120',

            // Delivery Areas
            'delivery_areas' => 'nullable|array',
            'delivery_areas.*' => 'exists:governorates,id',
        ];
    }
}
