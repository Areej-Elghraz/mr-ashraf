<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The single homepage Hero (V1). Always row id 1 (the database rejects any other id); the
 * row exists from setup with null content until the admin's first save fills all fields.
 */
#[Fillable(['title', 'description', 'image'])]
class Hero extends Model
{
    public const SINGLETON_ID = 1;

    protected $table = 'heroes';

    public $incrementing = false;

    protected $keyType = 'int';

    /**
     * The singleton row (null only if it was removed outside the application).
     */
    public static function current(): ?self
    {
        return static::query()->find(self::SINGLETON_ID);
    }

    /**
     * Configured = the first save has filled every field (they are only ever set together
     * and can never be cleared afterwards).
     */
    public function isConfigured(): bool
    {
        return filled($this->title) && filled($this->description) && filled($this->image);
    }
}
