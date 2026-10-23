<?php

namespace App\Http\Requests\Supplier;

/**
 * Admin Supplier index and trash: the shared index rules plus the optional `verified` filter.
 *
 * Unlike the Public filter (PublicSupplierIndexRequest, where 0 means "no filter"), the Admin
 * filter has three states: verified=1 => verified only, verified=0 => unverified only,
 * omitted / empty => every Supplier.
 */
class AdminSupplierIndexRequest extends SupplierIndexRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'verified' => 'nullable|boolean',
        ];
    }

    /**
     * true => verified only, false => unverified only, null => no filter.
     */
    public function verifiedFilter(): ?bool
    {
        return $this->filled('verified') ? $this->boolean('verified') : null;
    }
}
