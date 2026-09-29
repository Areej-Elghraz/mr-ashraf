<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Serializes a precomputed statistics snapshot (PlatformStatistic::snapshot()).
 * Query-free: every value is prepared before serialization.
 */
class PlatformStatisticResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'years_of_experience' => $this->resource['years_of_experience'],
            'products_count' => $this->resource['products_count'],
            'categories_count' => $this->resource['categories_count'],
            'suppliers_count' => $this->resource['suppliers_count'],
        ];
    }
}
