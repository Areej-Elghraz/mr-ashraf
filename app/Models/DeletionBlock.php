<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeletionBlock extends Model
{
    public const UPDATED_AT = null;

    // Because we just use useCurrent() for created_at we don't strictly need this, but just to be safe
    public $timestamps = false;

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
