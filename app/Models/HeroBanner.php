<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The single homepage Hero Banner (V1). Always row id 1; the database rejects any other id.
 */
#[Fillable(['title', 'description', 'image'])]
class HeroBanner extends Model
{
    public const SINGLETON_ID = 1;

    public $incrementing = false;

    protected $keyType = 'int';

    /**
     * The configured banner, or null before the first save.
     */
    public static function current(): ?self
    {
        return static::query()->find(self::SINGLETON_ID);
    }
}
