<?php

namespace App\Http\Resources;

use App\Support\CatalogDelivery\CatalogPublicState;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public catalog state (S7). Every key is always present; values are null when not applicable.
 *
 * @property CatalogPublicState $resource
 */
class SupplierCatalogStateResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $state = $this->resource;

        return [
            'state' => $state->state,
            'action' => $state->action,
            'poll_after_seconds' => $state->pollAfterSeconds,
            'retry_after_seconds' => $state->retryAfterSeconds,
            'reason_code' => $state->reasonCode,
            'download_url' => $state->state === CatalogPublicState::READY
                ? url("api/v1/public/suppliers/{$state->supplierId}/catalog/download")
                : null,
            'catalog' => $state->catalog,
        ];
    }
}
