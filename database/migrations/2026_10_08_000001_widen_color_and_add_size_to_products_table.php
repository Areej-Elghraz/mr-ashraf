<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Product specifications:
 * - color: VARCHAR(255) -> VARCHAR(500) (widening only; every existing value fits).
 * - size: new nullable VARCHAR(500) free-form text that replaces width/height.
 *   Not backfilled from width/height (their unit was never recorded).
 * - width / height: dropped. Their values are permanently discarded (approved);
 *   no product row and no other column is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('color', 500)->nullable()->change();
        });

        if (! Schema::hasColumn('products', 'size')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('size', 500)->nullable()->after('color');
            });
        }

        $obsolete = array_values(array_filter(['width', 'height'], fn ($column) => Schema::hasColumn('products', $column)));

        if ($obsolete !== []) {
            Schema::table('products', function (Blueprint $table) use ($obsolete) {
                $table->dropColumn($obsolete);
            });
        }
    }

    /**
     * Restores the previous schema shape. Dropped width/height values cannot be recovered
     * (the columns come back empty), and size values are discarded.
     */
    public function down(): void
    {
        foreach (['width', 'height'] as $column) {
            if (! Schema::hasColumn('products', $column)) {
                Schema::table('products', function (Blueprint $table) use ($column) {
                    $table->decimal($column, 10, 2)->nullable()->after('color');
                });
            }
        }

        if (Schema::hasColumn('products', 'size')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('size');
            });
        }

        // Narrow back only when no stored value would be truncated.
        $longest = (int) DB::table('products')->max(DB::raw(
            DB::getDriverName() === 'sqlite' ? 'LENGTH(color)' : 'CHAR_LENGTH(color)'
        ));

        if ($longest <= 255) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('color', 255)->nullable()->change();
            });
        }
    }
};
