<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One Email OTP challenge. Written only by App\Services\LoginOtpService.
 */
class AdminLoginChallenge extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'epoch' => 'integer',
            'attempts' => 'integer',
            'resend_count' => 'integer',
            'expires_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }
}
