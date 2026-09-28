<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Fail-safe check: Ensure no legacy deleted_by_cascade_id exists
        $categoryCascadeCount = DB::table('categories')->whereNotNull('deleted_by_cascade_id')->count();
        $productCascadeCount = DB::table('products')->whereNotNull('deleted_by_cascade_id')->count();

        if ($categoryCascadeCount > 0 || $productCascadeCount > 0) {
            throw new Exception("Migration failed: Found existing deleted_by_cascade_id records ($categoryCascadeCount categories, $productCascadeCount products). Please resolve manually before dropping.");
        }

        Schema::table('categories', function (Blueprint $table) {
            $table->boolean('is_visible')->default(true)->after('image');
            $table->dropIndex(['deleted_by_cascade_id']);
            $table->dropColumn('deleted_by_cascade_id');
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->boolean('is_visible')->default(true)->after('cover');
            $table->boolean('is_verified')->default(false)->after('is_visible');
            if (Schema::hasColumn('suppliers', 'joined_at')) {
                $table->dropIndex(['joined_at']);
                $table->dropColumn('joined_at');
            }
            if (Schema::hasColumn('suppliers', 'verified_at')) {
                $table->dropIndex(['verified_at']);
                $table->dropColumn('verified_at');
            }
        });

        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_visible')->default(true)->after('supplier_id');
            $table->dropIndex(['deleted_by_cascade_id']);
            $table->dropColumn('deleted_by_cascade_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('is_visible');
            $table->uuid('deleted_by_cascade_id')->nullable();
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('is_visible');
            $table->dropColumn('is_verified');
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('verified_at')->nullable();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('is_visible');
            $table->uuid('deleted_by_cascade_id')->nullable();
        });
    }
};
