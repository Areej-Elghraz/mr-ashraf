<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'category_id' => ['required', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string'],

            // Delivery
            'delivery_available' => ['boolean'],
            'delivery_from_days' => ['nullable', 'integer', 'min:0'],
            'delivery_to_days' => ['nullable', 'integer', 'min:0', 'gte:delivery_from_days'],

            // Specs
            'base_material' => ['nullable', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:255'],
            'width' => ['nullable', 'numeric', 'min:0'],
            'height' => ['nullable', 'numeric', 'min:0'],
            'style_pattern' => ['nullable', 'string', 'max:255'],
            'pieces_count' => ['nullable', 'integer', 'min:1'],
            'manufacturing_origin_country' => ['nullable', 'string', 'max:255'],

            // Visibility flags
            'base_material_visible' => ['boolean'],
            'color_visible' => ['boolean'],
            'size_visible' => ['boolean'],
            'style_pattern_visible' => ['boolean'],
            'pieces_count_visible' => ['boolean'],
            'manufacturing_origin_country_visible' => ['boolean'],

            // Files
            'images' => ['required', 'array', 'min:1', 'max:4'],
            'images.*' => ['image', 'max:5120'], // 5MB max
        ];
    }
}
