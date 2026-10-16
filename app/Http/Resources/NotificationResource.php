<?php

namespace App\Http\Resources;

use App\Models\PlatformNotification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public feed entry. `subject` is enough for the app to open the Product or Supplier;
 * title/body are the display snapshot taken when the activation was recorded; published_at
 * is the publication time. `id` identifies the entry; the feed order and the new-count
 * marker (after_id / latest_id) are the publication sequence, not this id. Query-free.
 */
class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isProduct = $this->type === PlatformNotification::TYPE_PRODUCT_FEATURED;

        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->title,
            'body' => $this->body,
            'subject' => [
                'type' => $isProduct ? 'product' : 'supplier',
                'id' => $isProduct ? $this->product_id : $this->supplier_id,
            ],
            // Current Product primary image / Supplier logo (null when none).
            'image_url' => $this->resource->subjectImageUrl(),
            'published_at' => $this->published_at,
        ];
    }
}
