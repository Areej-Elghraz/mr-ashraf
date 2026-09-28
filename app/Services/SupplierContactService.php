<?php

namespace App\Services;

use App\Models\Supplier;

class SupplierContactService
{
    public function updateContacts(Supplier $supplier, ?string $phone, ?string $whatsapp): void
    {
        if ($phone) {
            $supplier->contacts()->updateOrCreate(
                ['type' => 'phone'],
                ['value' => $phone]
            );
        } else {
            $supplier->contacts()->where('type', 'phone')->delete();
        }

        if ($whatsapp) {
            $supplier->contacts()->updateOrCreate(
                ['type' => 'whatsapp'],
                ['value' => $whatsapp]
            );
        } else {
            $supplier->contacts()->where('type', 'whatsapp')->delete();
        }
    }
}
