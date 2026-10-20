<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public catalog eligibility (S7.1): `eligible` and its public reason code (null when eligible).
 * Both keys are always present.
 *
 * @property array{reason_code: string|null} $resource
 */
class SupplierCatalogEligibilityResource extends JsonResource
{
    /** @return array{eligible: bool, reason_code: string|null} */
    public function toArray(Request $request): array
    {
        return [
            'eligible' => $this->resource['reason_code'] === null,
            'reason_code' => $this->resource['reason_code'],
        ];
    }
}
