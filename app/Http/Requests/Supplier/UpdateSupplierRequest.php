<?php

namespace App\Http\Requests\Supplier;

use App\Models\Supplier;
use App\Rules\MaxLengthUnlessUnchanged;
use App\Rules\PhoneNumber;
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
        $supplier = $this->route('supplier');
        $limits = config('mr_ashraf.content_limits');

        return [
            'manager' => 'sometimes|required|string|max:255',
            // An unchanged legacy name / description longer than the limit still passes; new or
            // changed values must fit.
            'name' => ['sometimes', 'required', 'string', new MaxLengthUnlessUnchanged($limits['supplier_name'], $supplier?->getRawOriginal('name'))],
            'description' => ['sometimes', 'required', 'string', new MaxLengthUnlessUnchanged($limits['supplier_description'], $supplier?->getRawOriginal('description'))],
            // Omitted => current logo/cover/catalog_cover preserved; supplied => replaced safely.
            // A legacy Supplier without a catalog_cover can still be updated.
            'logo' => ['nullable', ImagePolicy::rule()],
            'cover' => ['nullable', ImagePolicy::rule()],
            'catalog_cover' => ['nullable', ImagePolicy::rule()],
            'is_visible' => 'nullable|boolean',
            'is_verified' => 'nullable|boolean',
            // An unchanged legacy number that does not meet the rule still passes.
            'phone' => ['sometimes', 'required', 'string', new PhoneNumber($this->storedContact($supplier, 'phone'))],
            'whatsapp' => ['sometimes', 'required', 'string', new PhoneNumber($this->storedContact($supplier, 'whatsapp'))],
        ];
    }

    private function storedContact(?Supplier $supplier, string $type): ?string
    {
        return $supplier?->contacts->firstWhere('type', $type)?->getRawOriginal('value');
    }
}
