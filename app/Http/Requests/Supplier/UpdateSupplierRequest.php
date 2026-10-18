<?php

namespace App\Http\Requests\Supplier;

use App\Support\ImagePolicy;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'manager' => 'sometimes|required|string|max:255',
            'name' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|required|string|max:'.config('mr_ashraf.content_limits.supplier_description'),
            // Omitted => current logo/cover/catalog_cover preserved; supplied => replaced safely.
            // A legacy Supplier without a catalog_cover can still be updated.
            'logo' => ['nullable', ImagePolicy::rule()],
            'cover' => ['nullable', ImagePolicy::rule()],
            'catalog_cover' => ['nullable', ImagePolicy::rule()],
            'is_visible' => 'nullable|boolean',
            'is_verified' => 'nullable|boolean',
            'phone' => 'sometimes|required|string|max:50',
            'whatsapp' => 'sometimes|required|string|max:50',
        ];
    }
}
