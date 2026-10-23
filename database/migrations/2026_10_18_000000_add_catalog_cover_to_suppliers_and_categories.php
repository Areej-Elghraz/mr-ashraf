<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Optional Supplier catalog cover (null => the default cover asset is used). Parent
     * Categories use their `image` as catalog cover: this migration no longer adds
     * categories.catalog_cover; 2026_10_24_000000_drop_legacy_catalog_cover_from_categories
     * removes it from databases migrated before that change.
     */
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('catalog_cover')->nullable()->after('cover');
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('catalog_cover');
        });
    }
};
