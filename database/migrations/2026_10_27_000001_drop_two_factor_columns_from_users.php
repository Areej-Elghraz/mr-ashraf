<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TOTP MFA was replaced by Email OTP: its secret, recovery-code and step columns are obsolete.
 * `auth_epoch` stays (account-wide revocation). Forward-only: no Admin row is touched besides
 * losing these (never-populated or no-longer-used) columns.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
        'two_factor_last_used_step',
    ];

    public function up(): void
    {
        $present = array_values(array_filter(self::COLUMNS, fn (string $c) => Schema::hasColumn('users', $c)));

        if ($present !== []) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn($present));
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->dateTime('two_factor_confirmed_at')->nullable();
            $table->unsignedBigInteger('two_factor_last_used_step')->nullable();
        });
    }
};
