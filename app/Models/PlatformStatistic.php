<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PlatformStatistic extends Model
{
    use HasFactory;

    protected $fillable = ['launch_date'];

    protected $casts = [
        'launch_date' => 'date',
    ];
}
