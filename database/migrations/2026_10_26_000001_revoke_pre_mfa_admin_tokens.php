<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Authentication V2 makes MFA mandatory. Bearer tokens issued before this deploy were obtained
 * with a password only and could otherwise be refreshed forever, so every Admin token is revoked
 * once; the Admin logs in again (password + MFA). Tokens are short-lived credentials, not data.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('personal_access_tokens')
            ->whereIn('tokenable_type', [(new User)->getMorphClass(), User::class])
            ->delete();
    }

    public function down(): void
    {
        // Revoked credentials cannot (and must not) be restored.
    }
};
