<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * suppliers.description: nullable TEXT -> NOT NULL TEXT (a Supplier description is required).
 *
 * up(): first checks EVERY supplier row, soft-deleted ones included. If any description is
 * NULL, empty or whitespace-only, it aborts without changing anything and lists the affected
 * supplier ids; nothing is filled in automatically. Give those suppliers a description
 * (Admin dashboard / API) and run the migration again.
 *
 * down(): makes the column nullable again; no data is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        $missing = DB::table('suppliers')
            ->select(['id', 'description'])
            ->orderBy('id')
            ->lazy()
            ->filter(fn ($row) => $row->description === null || preg_match('/^\s*$/u', (string) $row->description) === 1)
            ->pluck('id')
            ->all();

        if ($missing !== []) {
            throw new RuntimeException('Cannot make suppliers.description NOT NULL: '.count($missing).' supplier(s) (soft-deleted included) have a missing or blank description, ids: '.implode(', ', $missing).'. Add a description to each of them, then run the migration again. Nothing was changed.');
        }

        Schema::table('suppliers', function (Blueprint $table) {
            $table->text('description')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->text('description')->nullable()->change();
        });
    }
};
