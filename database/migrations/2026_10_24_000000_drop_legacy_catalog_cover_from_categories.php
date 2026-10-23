<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Removes the obsolete categories.catalog_cover column from databases migrated before the
     * Category catalog cover was dropped (a Parent's `image` is its catalog cover page). A fresh
     * database never has it (2026_10_18_000000 only adds suppliers.catalog_cover): no-op there.
     * suppliers.catalog_cover is a separate, current feature and is never touched.
     */
    public function up(): void
    {
        if (Schema::hasColumn('categories', 'catalog_cover')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->dropColumn('catalog_cover');
            });
        }
    }

    /**
     * Restores the column definition only (empty): the dropped values and files are not restored.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('categories', 'catalog_cover')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->string('catalog_cover')->nullable()->after('image');
            });
        }
    }
};
