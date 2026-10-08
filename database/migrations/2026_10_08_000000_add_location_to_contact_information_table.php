<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive: one free-form platform location text. Existing rows keep their values
 * (location starts as NULL; nothing is derived from the structured address).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('contact_information', 'location')) {
            return;
        }

        Schema::table('contact_information', function (Blueprint $table) {
            $table->string('location', 500)->nullable()->after('place');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('contact_information', 'location')) {
            return;
        }

        Schema::table('contact_information', function (Blueprint $table) {
            $table->dropColumn('location');
        });
    }
};
