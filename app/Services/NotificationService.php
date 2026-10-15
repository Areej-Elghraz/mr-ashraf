<?php

namespace App\Services;

use App\Models\PlatformNotification;
use App\Models\Product;
use App\Models\Supplier;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

/**
 * The only writer of the notification feed. Two separate steps:
 *
 * 1. RECORD — one immutable row per (type, subject FK, activation), where activation is the
 *    subject's current activation number (products.featured_activation_seq /
 *    suppliers.verification_seq, 0 = legacy, never recorded). Recording happens when the
 *    activation happens, whether or not the subject is publicly visible; the title/body
 *    snapshot is taken then. Callers hold the subject's row lock (ProductService /
 *    SupplierService writes, or sync() below), so the activation checked is the committed one.
 *    Recording again (retry, concurrent request, scheduled re-check) returns the existing row.
 *
 * 2. PUBLISH — a recorded row gets the next published_seq (and published_at) once its subject
 *    is publicly visible and the activation is still current. It happens at most once; a
 *    published row that is hidden and shown again keeps its number (no new count, no new
 *    push). A row whose activation became obsolete is never published.
 *
 * Ordering: published_seq is allocated only while holding the single
 * platform_notification_locks row (SELECT ... FOR UPDATE), which also stores the last
 * allocated value. Allocations are therefore serialized: a later number is allocated AND
 * committed after every lower one, so once a reader sees last_published_seq = N, every row
 * numbered <= N is committed and no new row numbered <= N can appear. The lock is held until
 * the OUTERMOST transaction commits, so writers publish at the end of their transaction.
 * Lock order is always subject row(s) first, then the publication lock; sync()'s publication
 * step takes the publication lock and only reads subjects (no deadlock).
 */
class NotificationService
{
    private const PRODUCT_FEATURED_TITLE = 'منتج مميز جديد';

    private const SUPPLIER_VERIFIED_TITLE = 'مورد موثّق جديد';

    /**
     * Attempts for the transactions this service owns (sync items, publishPending). Laravel
     * retries ONLY concurrency failures (deadlock / lock wait timeout / SQLSTATE 40001), and
     * only for the outermost transaction; every other error is rethrown after rollback. A
     * retry re-runs the whole closure from its locks, so idempotency and numbering hold.
     */
    private const TRANSACTION_ATTEMPTS = 3;

    /**
     * Record the Product's current Featured activation if it is Featured at $at and has a
     * notifiable activation number, then publish it when publicly visible. Call inside the
     * write's transaction with the Product row locked.
     */
    public function recordProductFeatured(Product $product, ?CarbonInterface $at = null): ?PlatformNotification
    {
        $at ??= now();
        $activation = (int) $product->featured_activation_seq;

        if ($activation < 1 || ! $product->isFeaturedAt($at)) {
            return null;
        }

        return $this->publishIfVisible($this->record(PlatformNotification::TYPE_PRODUCT_FEATURED, 'product_id', $product->getKey(), $activation, [
            'title' => self::PRODUCT_FEATURED_TITLE,
            'body' => $product->name,
        ]));
    }

    /**
     * Record the Supplier's current verification activation (verified, number >= 1), then
     * publish it when publicly visible. Call inside the write's transaction with the Supplier
     * row locked.
     */
    public function recordSupplierVerified(Supplier $supplier): ?PlatformNotification
    {
        $activation = (int) $supplier->verification_seq;

        if ($activation < 1 || ! $supplier->is_verified) {
            return null;
        }

        return $this->publishIfVisible($this->record(PlatformNotification::TYPE_SUPPLIER_VERIFIED, 'supplier_id', $supplier->getKey(), $activation, [
            'title' => self::SUPPLIER_VERIFIED_TITLE,
            'body' => $supplier->name,
        ]));
    }

    /**
     * Scheduled synchronization (notifications:sync), idempotent and safe to overlap:
     * records every current activation that has no row yet (a future Featured schedule that
     * has started, or a write whose recording did not happen), then publishes every recorded,
     * unpublished row whose subject is visible and whose activation is still current.
     *
     * @return array{recorded: int, published: int}
     */
    public function sync(): array
    {
        // Whole seconds: the same instant as scopeFeatured($at->getTimestamp()) below.
        $at = now()->startOfSecond();
        $recorded = $published = 0;

        // Each activation is recorded (and, when visible, published) in its own short transaction.
        $count = function (?PlatformNotification $notification) use (&$recorded, &$published) {
            if ($notification?->wasRecentlyCreated) {
                $recorded++;
                $published += (int) ($notification->published_seq !== null);
            }
        };

        $productIds = Product::withTrashed()
            ->featured($at->getTimestamp())
            ->where('products.featured_activation_seq', '>=', 1)
            ->whereNotExists(fn ($q) => $q->from('platform_notifications')
                ->where('platform_notifications.type', PlatformNotification::TYPE_PRODUCT_FEATURED)
                ->whereColumn('platform_notifications.product_id', 'products.id')
                ->whereColumn('platform_notifications.activation', 'products.featured_activation_seq'))
            ->orderBy('products.id')
            ->pluck('products.id');

        foreach ($productIds as $id) {
            $count(DB::transaction(function () use ($id, $at) {
                $locked = Product::withTrashed()->whereKey($id)->lockForUpdate()->first();

                return $locked === null ? null : $this->recordProductFeatured($locked, $at);
            }, self::TRANSACTION_ATTEMPTS));
        }

        $supplierIds = Supplier::withTrashed()
            ->where('suppliers.is_verified', true)
            ->where('suppliers.verification_seq', '>=', 1)
            ->whereNotExists(fn ($q) => $q->from('platform_notifications')
                ->where('platform_notifications.type', PlatformNotification::TYPE_SUPPLIER_VERIFIED)
                ->whereColumn('platform_notifications.supplier_id', 'suppliers.id')
                ->whereColumn('platform_notifications.activation', 'suppliers.verification_seq'))
            ->orderBy('suppliers.id')
            ->pluck('suppliers.id');

        foreach ($supplierIds as $id) {
            $count(DB::transaction(function () use ($id) {
                $locked = Supplier::withTrashed()->whereKey($id)->lockForUpdate()->first();

                return $locked === null ? null : $this->recordSupplierVerified($locked);
            }, self::TRANSACTION_ATTEMPTS));
        }

        return ['recorded' => $recorded, 'published' => $published + $this->publishPending()];
    }

    /**
     * Publish every recorded, unpublished row that is publishable now, in recording order.
     */
    public function publishPending(): int
    {
        return DB::transaction(function () {
            $sequence = $this->lockPublication();

            // Read only after the lock is held: the snapshot includes every committed row.
            $ids = PlatformNotification::query()
                ->whereNull('platform_notifications.published_seq')
                ->withCurrentVisibleSubject()
                ->orderBy('platform_notifications.id')
                ->pluck('platform_notifications.id');

            return $this->allocate($ids->all(), $sequence);
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function record(string $type, string $subjectColumn, int $subjectId, int $activation, array $snapshot): PlatformNotification
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Notifications are recorded inside the subject write transaction.');
        }

        // Plain read first (no locks). No locking read of a possibly MISSING key here: on
        // InnoDB it takes a gap lock, and two writers holding the same gap then deadlock on
        // their inserts. The caller's subject row lock already serializes recording per
        // subject; a row this snapshot misses is caught by the unique index below.
        $existing = PlatformNotification::query()
            ->where('type', $type)
            ->where($subjectColumn, $subjectId)
            ->where('activation', $activation)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return PlatformNotification::create([
                'type' => $type,
                $subjectColumn => $subjectId,
                'activation' => $activation,
                'title' => $snapshot['title'],
                'body' => mb_substr((string) $snapshot['body'], 0, 255),
            ]);
        } catch (UniqueConstraintViolationException $e) {
            // Recorded meanwhile (committed after this transaction's snapshot): read the
            // existing row with a locking (current) read.
            return $this->findEvent($type, $subjectColumn, $subjectId, $activation) ?? throw $e;
        }
    }

    private function findEvent(string $type, string $subjectColumn, int $subjectId, int $activation): ?PlatformNotification
    {
        // Locking read of an EXISTING row: sees it even inside an older snapshot.
        return PlatformNotification::query()
            ->where('type', $type)
            ->where($subjectColumn, $subjectId)
            ->where('activation', $activation)
            ->lockForUpdate()
            ->first();
    }

    private function publishIfVisible(PlatformNotification $notification): PlatformNotification
    {
        if ($notification->published_seq !== null) {
            return $notification;
        }

        $sequence = $this->lockPublication();

        $publishable = PlatformNotification::query()
            ->whereKey($notification->getKey())
            ->whereNull('platform_notifications.published_seq')
            ->withCurrentVisibleSubject()
            ->exists();

        if ($publishable) {
            $this->allocate([$notification->getKey()], $sequence);
            $notification->refresh();
        }

        return $notification;
    }

    /**
     * Lock the publication row (held until the outermost transaction commits) and return the
     * last allocated published_seq.
     */
    private function lockPublication(): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Notifications are published inside a database transaction.');
        }

        $lock = DB::table('platform_notification_locks')->where('id', 1)->lockForUpdate()->first();

        if ($lock === null) {
            throw new RuntimeException('The platform_notification_locks row (id 1) is missing.');
        }

        return (int) $lock->last_published_seq;
    }

    /**
     * Allocate the next numbers to $ids (in order) and store the new last value. Caller holds
     * the publication lock.
     *
     * @param  array<int, int>  $ids
     */
    private function allocate(array $ids, int $sequence): int
    {
        if ($ids === []) {
            return 0;
        }

        $publishedAt = now();

        foreach ($ids as $id) {
            $sequence++;

            DB::table('platform_notifications')
                ->where('id', $id)
                ->whereNull('published_seq')
                ->update(['published_seq' => $sequence, 'published_at' => $publishedAt, 'updated_at' => $publishedAt]);
        }

        DB::table('platform_notification_locks')->where('id', 1)->update(['last_published_seq' => $sequence]);

        return count($ids);
    }
}
