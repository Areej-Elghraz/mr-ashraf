<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplierResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'manager' => $this->manager,
            'name' => $this->name,
            'logo' => $this->logo ? asset('storage/'.$this->logo) : null,
            'cover' => $this->cover ? asset('storage/'.$this->cover) : null,
            // Admin/Trashed only (no website usage): the custom catalog cover, or null when the
            // Supplier uses the default cover asset.
            'catalog_cover' => $this->when($request->is('api/v1/admin/*'), fn () => $this->catalog_cover ? asset('storage/'.$this->catalog_cover) : null),
            'description' => $this->description,
            'is_visible' => (bool) $this->is_visible,
            'is_verified' => (bool) $this->is_verified,
            'joined_at' => $this->joined_at ?? $this->created_at,
            'membership_years' => max(0, (int) ($this->joined_at ?? $this->created_at)->diffInYears(now())),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'deleted_at' => $this->deleted_at,
            'phone' => $this->contacts->where('type', 'phone')->first()?->value,
            'whatsapp' => $this->contacts->where('type', 'whatsapp')->first()?->value,
            'products_count' => $this->products_count ?? 0,
            'parent_categories_count' => $this->parent_categories_count ?? 0,
            'categories' => CategoryResource::collection($this->whenLoaded('derivedCategories')),
            // Bounded preview; products_count above describes the full applicable set.
            'products' => ProductResource::collection($this->whenLoaded('products')),
        ];
    }
}
