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
     * Precompute the public platform statistics, so the Resource only serializes them.
     * Counts use the public eligibility scopes of the public listings.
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
            // Same eligibility as the public listings (soft-deleted rows are excluded by default).
            'products_count' => Product::query()->publiclyEligible()->count(),
            // Non-empty Categories only, like the public Category listings.
            'categories_count' => Category::query()->publiclyEligible()->withPublicProducts()->count(),
            'suppliers_count' => Supplier::query()->public()->count(),
        ];
    }
}
