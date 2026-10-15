<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Push delivery state for notifications:push (App\Services\NotificationPushService).
 * Additive only; the feed, publication and activation columns are untouched.
 *
 * push_state:
 *   pending  published (or not yet published), never claimed
 *   sending  claimed; the FCM request may be in flight (recovered to `unknown` when stale)
 *   retry    a DEFINITE "not sent" failure; claimable again at push_next_attempt_at
 *   sent     accepted by FCM (pushed_at)                          — final
 *   failed   permanent rejection or attempts exhausted             — final
 *   unknown  outcome not knowable (at-most-once: never retried)    — final
 *   expired  not pushed within the maximum age                     — final
 *
 * push_last_error holds a short code only (never a response body, token or credential).
 * Existing rows start as `pending`; the maximum push age keeps old ones from being sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_notifications', function (Blueprint $table) {
            $table->string('push_state', 16)->default('pending')->index();
            $table->timestamp('push_next_attempt_at')->nullable();
            $table->string('push_last_error', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('platform_notifications', function (Blueprint $table) {
            $table->dropIndex(['push_state']);
            $table->dropColumn(['push_state', 'push_next_attempt_at', 'push_last_error']);
        });
    }
};
