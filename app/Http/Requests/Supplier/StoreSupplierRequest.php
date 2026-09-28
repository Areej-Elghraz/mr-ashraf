<?php

namespace App\Http\Requests\Supplier;

use Illuminate\Foundation\Http\FormRequest;

class StoreSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'manager' => 'required|string|max:255',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'logo' => 'required|image|mimes:jpeg,png,jpg,webp|max:2048',
            'cover' => 'required|image|mimes:jpeg,png,jpg,webp|max:5120',
            'is_visible' => 'nullable|boolean',
            'is_verified' => 'nullable|boolean',
            'phone' => 'required|string|max:50',
            'whatsapp' => 'required|string|max:50',
        ];
    }
}
