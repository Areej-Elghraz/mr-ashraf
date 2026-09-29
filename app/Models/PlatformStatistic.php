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

    /**
     * Precompute the public platform statistics (same values as before), so the Resource
     * only serializes them.
     *
     * @return array{years_of_experience: int, products_count: int, categories_count: int, suppliers_count: int}
     */
    public static function snapshot(): array
    {
        $yearsOfExperience = 0;
        $about = About::first();
        if ($about && $about->experience_start_year) {
            $yearsOfExperience = max(0, now()->year - $about->experience_start_year);
        }

        return [
            'years_of_experience' => $yearsOfExperience,
            'products_count' => Product::count(),
            'categories_count' => Category::count(),
            'suppliers_count' => Supplier::count(),
        ];
    }
}
