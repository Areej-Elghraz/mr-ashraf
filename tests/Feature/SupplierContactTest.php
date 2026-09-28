<?php

namespace Tests\Feature;

use App\Models\Supplier;
use App\Models\SupplierContact;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierContactTest extends TestCase
{
    use RefreshDatabase;

    public function test_supplier_can_only_have_one_phone_and_one_whatsapp()
    {
        $supplier = Supplier::factory()->create();

        // Insert first phone
        SupplierContact::create([
            'supplier_id' => $supplier->id,
            'type' => 'phone',
            'value' => '01000000000',
        ]);

        // Insert whatsapp
        SupplierContact::create([
            'supplier_id' => $supplier->id,
            'type' => 'whatsapp',
            'value' => '01000000000',
        ]);

        $this->assertDatabaseCount('supplier_contacts', 2);

        // Try to insert second phone
        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/UNIQUE constraint failed|Duplicate entry/');

        SupplierContact::create([
            'supplier_id' => $supplier->id,
            'type' => 'phone',
            'value' => '01111111111',
        ]);
    }
}
