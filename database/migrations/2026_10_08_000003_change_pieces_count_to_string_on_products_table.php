<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * products.pieces_count: UNSIGNED INT -> nullable VARCHAR(500) free-form text
 * (e.g. "3 قطع + 2 كرسي"). Existing numbers are kept verbatim as text (5 -> "5");
 * no unit or description is added. pieces_count_visible is unchanged.
 *
 * down(): converts back to UNSIGNED INT only when every stored value is a plain
 * non-negative integer; otherwise it aborts without changing anything, because the
 * conversion would destroy the free-form text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('pieces_count', 500)->nullable()->change();
        });

        // Normalize to plain digit strings on every driver (no decimals, no padding).
        DB::table('products')->whereNotNull('pieces_count')->orderBy('id')->each(function ($row) {
            $normalized = (string) $row->pieces_count;

            if (is_numeric($normalized) && (string) (int) $normalized !== $normalized && (float) $normalized == (int) $normalized) {
                DB::table('products')->where('id', $row->id)->update(['pieces_count' => (string) (int) $normalized]);
            }
        });
    }

    public function down(): void
    {
        $nonNumeric = DB::table('products')
            ->whereNotNull('pieces_count')
            ->pluck('pieces_count', 'id')
            ->filter(fn ($value) => ! ctype_digit((string) $value) || (int) $value > 4294967295)
            ->keys()
            ->all();

        if ($nonNumeric !== []) {
            throw new RuntimeException('Cannot convert pieces_count back to an integer column; free-form values exist for product ids: '.implode(', ', $nonNumeric).'. Nothing was changed.');
        }

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('pieces_count')->nullable()->change();
        });
    }
};
