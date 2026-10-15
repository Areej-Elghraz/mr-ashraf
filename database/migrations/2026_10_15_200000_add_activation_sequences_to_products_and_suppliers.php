<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Activation sequence numbers for the notification feed (internal: not fillable, never
 * serialized). A notification row is valid only while its `activation` equals the
 * subject's current number, so every new activation gets a new number and an obsolete
 * activation can never be shown or published again.
 *
 * 0 means "legacy / no notifiable activation": every existing row starts at 0, so active,
 * expired and cancelled Featured schedules and already verified Suppliers never produce a
 * retrospective notification.
 *
 * Backfill (no notification is created here): a still-valid FUTURE Featured schedule gets
 * 1, so `notifications:sync` publishes exactly one notification once it starts (if it is
 * still unchanged and valid then). "Future" is decided against the application clock
 * (PHP now(), UTC) bound as a parameter, the same comparison as Product::scopeFeatured —
 * never the database NOW(), whose session time zone may differ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('featured_activation_seq')->default(0);
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->unsignedInteger('verification_seq')->default(0);
        });

        DB::table('products')
            ->whereNotNull('featured_from')
            ->whereNotNull('featured_until')
            ->whereNull('featured_cancelled_at')
            ->whereColumn('featured_until', '>=', 'featured_from')
            ->where('featured_from', '>', now())
            ->update(['featured_activation_seq' => 1]);
    }

    /**
     * Refuses (changing nothing) while notification rows exist: their validity is
     * "activation = the subject's current number", so dropping the numbers and migrating
     * again (back to 0 / 1) could make an obsolete notification current again and make a
     * new activation collide with an old row. A full rollback of the notification feature
     * drops that history anyway; doing it with data present must be a deliberate step
     * (empty platform_notifications first, see docs/deployment.md).
     */
    public function down(): void
    {
        if (Schema::hasTable('platform_notifications') && DB::table('platform_notifications')->exists()) {
            throw new RuntimeException('Cannot roll back the activation sequences while platform_notifications has rows: '
                .'resetting the numbers could revive obsolete notifications. Nothing was changed. '
                .'Empty platform_notifications deliberately first if the notification history may be discarded.');
        }

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('verification_seq');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('featured_activation_seq');
        });
    }
};
