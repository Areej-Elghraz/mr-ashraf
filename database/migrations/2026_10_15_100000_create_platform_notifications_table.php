<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Public, shared notification feed: one immutable row per qualifying activation event.
 *
 * - Event identity: (type, product_id, activation) / (type, supplier_id, activation) are
 *   unique. The subject is identified ONLY by its live foreign key: a force delete nulls it
 *   (history is kept, the row leaves the feed for good) and, since NULLs are distinct in a
 *   unique index, the historical row also leaves the event key space — a later subject that
 *   reuses the id can never collide with, or be linked to, the old row. `activation` is the
 *   subject's activation sequence number (products.featured_activation_seq /
 *   suppliers.verification_seq) at the time the event happened.
 * - Recording and publication are separate: a row is recorded when the activation happens
 *   and is published (published_seq / published_at set) only once its subject is publicly
 *   visible and the activation is still current. Unpublished rows never reach the API.
 * - `published_seq` is the public feed order, cursor and new-count marker. It is allocated
 *   only while holding the single platform_notification_locks row (SELECT ... FOR UPDATE),
 *   which also stores the last allocated value, so sequence numbers are allocated AND
 *   committed in the same order (see NotificationService).
 * - `pushed_at` / `push_attempts` / `push_last_attempted_at` are push-delivery bookkeeping
 *   for a later FCM integration (no push is sent yet).
 * - Guard (CHECK on MySQL/MariaDB, BEFORE INSERT/UPDATE triggers on SQLite): the type is
 *   known. The same condition on every driver. It cannot also say "only that type's subject
 *   column holds a value": MariaDB / MySQL refuse a CHECK on a column whose foreign key has
 *   an ON DELETE action (error 1901 / 3823), and nullOnDelete() is required for the
 *   force-delete rule above. That pairing is enforced by PlatformNotification (saving guard);
 *   NotificationService is the only writer.
 */
return new class extends Migration
{
    private const GUARD = 'platform_notifications_subject_check';

    public function up(): void
    {
        Schema::create('platform_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32);
            $table->unsignedInteger('activation');
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('body');
            $table->unsignedBigInteger('published_seq')->nullable()->unique();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('pushed_at')->nullable()->index();
            $table->unsignedSmallInteger('push_attempts')->default(0);
            $table->timestamp('push_last_attempted_at')->nullable();
            $table->timestamps();

            $table->unique(['type', 'product_id', 'activation'], 'platform_notifications_product_event_unique');
            $table->unique(['type', 'supplier_id', 'activation'], 'platform_notifications_supplier_event_unique');
        });

        $this->createGuard();

        Schema::create('platform_notification_locks', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('last_published_seq')->default(0);
        });

        DB::table('platform_notification_locks')->insertOrIgnore(['id' => 1, 'last_published_seq' => 0]);
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_notification_locks');
        Schema::dropIfExists('platform_notifications');
    }

    private function createGuard(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $event) {
                $trigger = self::GUARD.'_'.strtolower($event);

                DB::unprepared(sprintf(<<<'SQL'
                    CREATE TRIGGER %s BEFORE %s ON platform_notifications
                    FOR EACH ROW WHEN NOT (%s)
                    BEGIN
                        SELECT RAISE(ABORT, 'platform_notifications: invalid type');
                    END
                    SQL, $trigger, $event, $this->guardCondition('NEW.')));
            }

            return;
        }

        DB::statement('ALTER TABLE platform_notifications ADD CONSTRAINT '.self::GUARD.' CHECK ('.$this->guardCondition().')');
    }

    private function guardCondition(string $row = ''): string
    {
        return "{$row}type IN ('product_featured', 'supplier_verified')";
    }
};
