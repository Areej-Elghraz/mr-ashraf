<?php

namespace App\Http\Requests\Supplier;

use App\Rules\PhoneNumber;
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
            'manager' => 'required|string|max:'.config('mr_ashraf.validation.supplier_manager_max'),
            'name' => 'required|string|max:'.config('mr_ashraf.content_limits.supplier_name'),
            'description' => 'required|string|max:'.config('mr_ashraf.content_limits.supplier_description'),
            'logo' => ['required', ImagePolicy::rule()],
            'cover' => ['required', ImagePolicy::rule()],
            // Optional: a Supplier without its own catalog cover uses the default cover asset.
            'catalog_cover' => ['nullable', ImagePolicy::rule()],
            'is_visible' => 'nullable|boolean',
            'is_verified' => 'nullable|boolean',
            'phone' => ['required', 'string', new PhoneNumber],
            'whatsapp' => ['required', 'string', new PhoneNumber],
        ];
    }
}
