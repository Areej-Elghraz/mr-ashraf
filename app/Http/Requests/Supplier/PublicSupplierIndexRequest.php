<?php

namespace App\Http\Requests\Supplier;

/**
 * Public Supplier index: the shared index rules plus the optional `verified` filter.
 *
 * A decodable cursor that does not match the public ordering (e.g. the former verified-first
 * order) is rejected by the shared cursor guard (PaginatesCollections, 422 INVALID_CURSOR).
 */
class PublicSupplierIndexRequest extends SupplierIndexRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'verified' => 'nullable|boolean',
            'cursor' => 'nullable|string',
        ];
    }

    public function messages(): array
    {
        return [
            'cursor.string' => 'مؤشر الصفحة غير صالح، ابدأ من الصفحة الأولى.',
        ];
    }

    /**
     * verified=1 => verified Suppliers only; verified=0 or omitted => no filter.
     */
    public function wantsVerifiedOnly(): bool
    {
        return $this->boolean('verified');
    }
}
