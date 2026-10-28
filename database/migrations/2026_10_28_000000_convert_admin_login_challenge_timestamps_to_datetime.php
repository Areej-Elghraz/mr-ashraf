<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Preserve the project's UTC DATETIME invariant without rewriting the four Auth V2 migrations.
 * TIMESTAMP values are materialized in UTC before conversion; the caller's time zone is restored.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $zone = DB::selectOne('SELECT @@SESSION.time_zone AS zone')->zone;
        DB::statement("SET time_zone = '+00:00'");

        try {
            Schema::table('admin_login_challenges', function (Blueprint $table): void {
                $table->dateTime('created_at')->nullable()->change();
                $table->dateTime('updated_at')->nullable()->change();
            });
        } finally {
            DB::statement('SET time_zone = ?', [$zone]);
        }
    }

    public function down(): void
    {
        // Retain UTC DATETIME: reverting to TIMESTAMP would reintroduce conversion and 2038 limits.
    }
};
