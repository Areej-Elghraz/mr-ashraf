<?php

namespace App\Http\Requests\Supplier;

use App\Models\Supplier;
use App\Rules\MaxLengthUnlessUnchanged;
use App\Rules\PhoneNumber;
use App\Support\ImagePolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'manager' => 'sometimes|required|string|max:'.config('mr_ashraf.validation.supplier_manager_max'),
            // An unchanged legacy name / description longer than the limit still passes; new or
            // changed values must fit.
            'name' => ['sometimes', 'required', 'string', new MaxLengthUnlessUnchanged($limits['supplier_name'], $supplier?->getRawOriginal('name'))],
            'description' => ['sometimes', 'required', 'string', new MaxLengthUnlessUnchanged($limits['supplier_description'], $supplier?->getRawOriginal('description'))],
            // Omitted => current logo/cover/catalog_cover preserved; supplied => replaced safely.
            'logo' => ['nullable', ImagePolicy::rule()],
            'cover' => ['nullable', ImagePolicy::rule()],
            // Optional custom catalog cover (none => the default cover). remove_catalog_cover=1
            // clears it; a new catalog_cover cannot be sent in the same request.
            'catalog_cover' => [
                Rule::prohibitedIf(fn () => $this->boolean('remove_catalog_cover')),
                'nullable',
                ImagePolicy::rule(),
            ],
            'remove_catalog_cover' => 'nullable|boolean',
            'is_visible' => 'nullable|boolean',
            'is_verified' => 'nullable|boolean',
            // An unchanged legacy number that does not meet the rule still passes.
            'phone' => ['sometimes', 'required', 'string', new PhoneNumber($this->storedContact($supplier, 'phone'))],
            'whatsapp' => ['sometimes', 'required', 'string', new PhoneNumber($this->storedContact($supplier, 'whatsapp'))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'catalog_cover.prohibited' => 'لا يمكن رفع غلاف كتالوج جديد وحذفه في نفس الطلب.',
        ];
    }

    private function storedContact(?Supplier $supplier, string $type): ?string
    {
        return $supplier?->contacts->firstWhere('type', $type)?->getRawOriginal('value');
    }
}
