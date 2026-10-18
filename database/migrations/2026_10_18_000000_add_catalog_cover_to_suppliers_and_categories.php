<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Catalog-specific cover images (Supplier, Parent Category). Nullable: existing records
     * keep null until the Admin uploads one; nothing is backfilled.
     */
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('catalog_cover')->nullable()->after('cover');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->string('catalog_cover')->nullable()->after('image');
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('catalog_cover');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('catalog_cover');
        });
    }
};
