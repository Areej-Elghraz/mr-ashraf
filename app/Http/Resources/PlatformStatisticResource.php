<?php

namespace App\Http\Resources;

use App\Models\About;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlatformStatisticResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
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
