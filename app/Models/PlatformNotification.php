<?php

namespace App\Models;

use App\Traits\PaginatesCollections;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * One immutable feed entry per qualifying activation event (see the
 * create_platform_notifications_table migration). Written only by NotificationService.
 *
 * Lifecycle: recorded when the activation happens (published_seq NULL, never in the API),
 * published once (published_seq / published_at set) when the subject is publicly visible
 * and the activation is still current. A published row is shown only while that remains
 * true; hiding and showing the subject never re-publishes it.
 */
#[Fillable([
    'type',
    'activation',
    'product_id',
    'supplier_id',
    'title',
    'body',
])]
class PlatformNotification extends Model
{
    use PaginatesCollections;

    public const TYPE_PRODUCT_FEATURED = 'product_featured';

    public const TYPE_SUPPLIER_VERIFIED = 'supplier_verified';

    /*
    | Push delivery states (see the add_push_state migration and NotificationPushService).
    */
    public const PUSH_PENDING = 'pending';

    public const PUSH_SENDING = 'sending';

    public const PUSH_RETRY = 'retry';

    public const PUSH_SENT = 'sent';

    public const PUSH_FAILED = 'failed';

    public const PUSH_UNKNOWN = 'unknown';

    public const PUSH_EXPIRED = 'expired';

    /** States from which a push may still be attempted. */
    public const PUSH_OPEN_STATES = [self::PUSH_PENDING, self::PUSH_RETRY];

    /** Each type's subject column; the other subject column is always NULL. */
    public const SUBJECT_COLUMNS = [
        self::TYPE_PRODUCT_FEATURED => 'product_id',
        self::TYPE_SUPPLIER_VERIFIED => 'supplier_id',
    ];

    /**
     * Type / subject guard (the database CHECK covers only the type; see the
     * create_platform_notifications_table migration). A row is created with a known type and
     * only that type's subject; type and subject never change afterwards. A force delete nulls
     * the subject through the foreign key (ON DELETE SET NULL), not through this model, so the
     * historical row stays consistent and can still be saved.
     */
    protected static function booted(): void
    {
        static::saving(function (self $notification) {
            $column = self::SUBJECT_COLUMNS[$notification->type] ?? null;

            if ($column === null) {
                throw new LogicException("Unknown notification type [{$notification->type}].");
            }

            if ($notification->exists && $notification->isDirty(['type', 'product_id', 'supplier_id'])) {
                throw new LogicException('A notification\'s type and subject cannot change.');
            }

            $other = $column === 'product_id' ? 'supplier_id' : 'product_id';

            if ($notification->getAttribute($other) !== null
                || (! $notification->exists && $notification->getAttribute($column) === null)) {
                throw new LogicException("A {$notification->type} notification references only its {$column}.");
            }
        });
    }

    protected function casts(): array
    {
        return [
            'activation' => 'integer',
            'published_seq' => 'integer',
            'published_at' => 'datetime',
            'pushed_at' => 'datetime',
            'push_attempts' => 'integer',
            'push_last_attempted_at' => 'datetime',
            'push_next_attempt_at' => 'datetime',
        ];
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * Eager-load what subjectImageUrl() reads (a fixed number of queries per page).
     */
    public function scopeWithSubjectImage($query)
    {
        return $query->with(['product.mainImage', 'supplier']);
    }

    /**
     * The subject's CURRENT image (not a snapshot): the Product's primary image or the
     * Supplier's logo, as an absolute public URL built like ProductResource /
     * SupplierResource. Reads only already-loaded relations (withSubjectImage) and never
     * queries; null when not loaded or when the subject has no image.
     */
    public function subjectImageUrl(): ?string
    {
        if ($this->type === self::TYPE_PRODUCT_FEATURED) {
            $product = $this->relationLoaded('product') ? $this->product : null;
            $image = $product?->relationLoaded('mainImage') ? $product->mainImage : null;

            return $image?->path ? url('storage/'.$image->path) : null;
        }

        $supplier = $this->relationLoaded('supplier') ? $this->supplier : null;

        return $supplier?->logo ? asset('storage/'.$supplier->logo) : null;
    }

    /**
     * The subject is publicly visible now and this row's activation is the subject's current
     * one (an obsolete activation never comes back):
     * - product_featured: Product::publiclyEligible, currently Featured (PHP now(), as
     *   Product::scopeFeatured) and products.featured_activation_seq = activation;
     * - supplier_verified: Supplier::public, verified and suppliers.verification_seq = activation.
     * A force-deleted subject (NULL foreign key) never matches. Unknown types never match.
     */
    public function scopeWithCurrentVisibleSubject($query)
    {
        return $query->where(function ($q) {
            $q->where(function ($product) {
                $product->where('platform_notifications.type', self::TYPE_PRODUCT_FEATURED)
                    ->whereHas('product', fn ($p) => $p->publiclyEligible()
                        ->featured()
                        ->whereColumn('products.featured_activation_seq', 'platform_notifications.activation'));
            })->orWhere(function ($supplier) {
                $supplier->where('platform_notifications.type', self::TYPE_SUPPLIER_VERIFIED)
                    ->whereHas('supplier', fn ($s) => $s->public()
                        ->where('suppliers.is_verified', true)
                        ->whereColumn('suppliers.verification_seq', 'platform_notifications.activation'));
            });
        });
    }

    /**
     * The public feed / new-count set: published AND currently visible (see above). Used by
     * both so they always agree.
     */
    public function scopePubliclyVisible($query)
    {
        return $query->whereNotNull('platform_notifications.published_seq')->withCurrentVisibleSubject();
    }

    /**
     * Newest publication first. published_seq is allocated and committed in order (see
     * NotificationService), so it is a stable cursor and new-count marker.
     */
    public function scopeApplyIndexSort($query)
    {
        return $query->orderByDesc('platform_notifications.published_seq');
    }

    /**
     * The last allocated published_seq (0 before the first publication). Read it BEFORE the
     * rows it bounds: every row with published_seq <= this value is already committed.
     */
    public static function latestPublishedSeq(): int
    {
        return (int) (DB::table('platform_notification_locks')->where('id', 1)->value('last_published_seq') ?? 0);
    }

    /**
     * `latest_id` = the last allocated published_seq (global, read first). `new_count` =
     * publicly visible notifications with after_id < published_seq <= latest_id; 0 without a
     * marker (first installation baseline) or with a marker at/after latest_id. A notification
     * published before the marker that becomes visible again is not counted again.
     *
     * @return array{new_count: int, latest_id: int}
     */
    public static function newCountSince(?int $afterId): array
    {
        $latestId = self::latestPublishedSeq();

        $newCount = $afterId === null || $afterId >= $latestId
            ? 0
            : self::query()->publiclyVisible()
                ->where('platform_notifications.published_seq', '>', $afterId)
                ->where('platform_notifications.published_seq', '<=', $latestId)
                ->count();

        return ['new_count' => $newCount, 'latest_id' => $latestId];
    }
}
