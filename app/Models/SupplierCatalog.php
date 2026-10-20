<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catalog generation state and the published PDF of one Supplier (see the
 * create_supplier_catalogs_table migration). Written only by CatalogGenerationService, always
 * with conditional UPDATEs (never a read-modify-save of a loaded model).
 */
class SupplierCatalog extends Model
{
    public const STATUS_IDLE = 'idle';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_GENERATING = 'generating';

    public const STATUS_FAILED = 'failed';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'supplier_id' => 'integer',
            'pdf_schema' => 'integer',
            'pdf_bytes' => 'integer',
            'pdf_pages' => 'integer',
            'pdf_valid_until' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'requested_at' => 'immutable_datetime',
            'request_seq' => 'integer',
            'claimed_seq' => 'integer',
            'attempts' => 'integer',
            'churn' => 'integer',
            'next_attempt_at' => 'immutable_datetime',
            'last_error_at' => 'immutable_datetime',
            'lease_token' => 'integer',
            'lease_expires_at' => 'immutable_datetime',
            'generation_started_at' => 'immutable_datetime',
            'warnings' => 'array',
        ];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }
}
