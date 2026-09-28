<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VisibilityBlock extends Model
{
    public $timestamps = false; // We will handle created_at manually if needed, or set to true and ignore updated_at

    // Actually we added created_at timestamp using useCurrent(), we don't have updated_at
    public const UPDATED_AT = null;

    protected $fillable = [
        'blockable_type',
        'blockable_id',
        'source_type',
        'source_id',
    ];

    public function blockable()
    {
        return $this->morphTo();
    }

    public function source()
    {
        return $this->morphTo();
    }
}
