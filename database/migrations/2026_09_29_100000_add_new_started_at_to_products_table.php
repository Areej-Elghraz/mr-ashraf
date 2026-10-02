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
     *
     * MySQL/MariaDB portability: a NOT NULL TIMESTAMP without an explicit default fails with
     * "1067 Invalid default value" when explicit_defaults_for_timestamp=OFF (MariaDB < 10.10
     * default) under NO_ZERO_DATE, so the column declares DEFAULT CURRENT_TIMESTAMP (Eloquent
     * always sets the value on create; no ON UPDATE is added). The far-past fallback stays
     * inside the TIMESTAMP range in every session time zone ('1970-01-01 00:00:00' does not).
     * DDL is not transactional there, so a previously half-applied run (column added, change
     * failed) is resumed instead of failing on a duplicate column.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'new_started_at')) {
            Schema::table('products', function (Blueprint $table) {
                $table->timestamp('new_started_at')->nullable()->after('featured_cancelled_at');
            });
        }

        DB::table('products')
            ->whereNull('new_started_at')
            ->update(['new_started_at' => DB::raw("COALESCE(created_at, '1970-01-02 00:00:00')")]);

        Schema::table('products', function (Blueprint $table) {
            $table->timestamp('new_started_at')->useCurrent()->change();
        });

        if (! Schema::hasIndex('products', ['new_started_at'])) {
            Schema::table('products', function (Blueprint $table) {
                $table->index('new_started_at');
            });
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['new_started_at']);
            $table->dropColumn('new_started_at');
        });
    }
};
