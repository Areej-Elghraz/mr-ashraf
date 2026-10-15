<?php

namespace App\Http\Requests\Supplier;

use App\Support\ImagePolicy;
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
            'description' => 'required|string',
            'logo' => ['required', ImagePolicy::rule()],
            'cover' => ['required', ImagePolicy::rule()],
            'is_visible' => 'nullable|boolean',
            'is_verified' => 'nullable|boolean',
            'phone' => 'required|string|max:50',
            'whatsapp' => 'required|string|max:50',
        ];
    }
}
