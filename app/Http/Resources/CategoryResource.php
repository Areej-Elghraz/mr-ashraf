<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isParent = is_null($this->parent_id);

        $directProductsCount = $this->products_count ?? 0;
        $childrenProductsCount = $isParent ? ($this->children_products_count ?? 0) : 0;
        $totalProductsCount = $directProductsCount + $childrenProductsCount;
        $childrenCount = $isParent ? ($this->children_count ?? 0) : 0;

        // dd($directProductsCount, $childrenProductsCount, $totalProductsCount, $childrenCount);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'image_url' => $this->image ? url('storage/'.$this->image) : null,
            'is_visible' => (bool) $this->is_visible,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'deleted_at' => $this->deleted_at,
            'children_count' => $childrenCount,
            'products_count' => $totalProductsCount,
            'children' => CategoryResource::collection($this->whenLoaded('children')),
            'parent' => new CategoryResource($this->whenLoaded('parent')),
            // Bounded preview; products_count above describes the full applicable set.
            'products' => ProductResource::collection($this->whenLoaded('products')),
        ];
    }
}
