<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;

class ProductGetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'includes' => 'nullable|array',
            'includes.*' => 'string|in:supplier,category,images,mainImage,galleryImages,deliveryAreas',
        ];
    }
}
