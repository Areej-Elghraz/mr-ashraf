<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * products.price: DECIMAL(10,2) NOT NULL -> DECIMAL(10,2) NULL (the Product price is optional).
 *
 * up(): only the column's nullability changes (an in-place ALTER on MariaDB / MySQL; same type,
 * precision and scale, no default). No row is read or written: every stored price, including the
 * 0 used so far for "no price", stays exactly as it is.
 *
 * down(): first checks EVERY product row, soft-deleted ones included. If any price is NULL it
 * aborts without changing anything and lists the affected product ids; NULL is never converted to
 * 0 or any other value. Give those products a price (or decide on their value), then roll back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('price', 10, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        $missing = DB::table('products')->whereNull('price')->orderBy('id')->pluck('id')->all();

        if ($missing !== []) {
            throw new RuntimeException('Cannot make products.price NOT NULL: '.count($missing).' product(s) (soft-deleted included) have no price, ids: '.implode(', ', $missing).'. Nothing was changed.');
        }

        Schema::table('products', function (Blueprint $table) {
            $table->decimal('price', 10, 2)->nullable(false)->change();
        });
    }
};
