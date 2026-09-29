<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Product "New" window start. Existing Products start their window at created_at, so no
     * existing Product becomes New again (a row without created_at gets a far-past start).
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->timestamp('new_started_at')->nullable()->after('featured_cancelled_at');
        });

        DB::table('products')
            ->whereNull('new_started_at')
            ->update(['new_started_at' => DB::raw("COALESCE(created_at, '1970-01-01 00:00:00')")]);

        Schema::table('products', function (Blueprint $table) {
            $table->timestamp('new_started_at')->nullable(false)->change();
            $table->index('new_started_at');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['new_started_at']);
            $table->dropColumn('new_started_at');
        });
    }
};
