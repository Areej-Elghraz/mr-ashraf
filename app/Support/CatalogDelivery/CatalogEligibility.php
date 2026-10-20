<?php

namespace App\Support\CatalogDelivery;

use App\Models\Supplier;
use App\Services\CatalogGenerationService;
use App\Support\Catalog\CatalogReadiness;
use App\Support\Catalog\CatalogReadinessResult;

/**
 * Public catalog eligibility (S7.1): whether a catalog can be requested for a Supplier NOW, with
 * one stable public reason code when it cannot. It is a snapshot in time, never a promise that
 * generation will succeed: POST and download evaluate readiness again on their own.
 *
 * Rules: exactly CatalogReadiness (S2) — feature enabled, public Supplier, at least
 * catalog.min_products publicly eligible Products, Supplier and Parent catalog covers, required
 * image files present with valid paths — plus generation not blocked by a missing renderer
 * configuration (CatalogGenerationService::blockedReason). Read-only: one consistent snapshot read
 * and one stat() per required image; no page plan, content key, HTML, image decoding or render.
 *
 * A renderer pause or an exhausted daily budget does NOT make a Supplier ineligible: a current
 * stored PDF is still downloadable, and a new request stays queued until the renderer resumes.
 */
class CatalogEligibility
{
    public function __construct(
        private readonly CatalogReadiness $readiness,
        private readonly CatalogGenerationService $generation,
    ) {}

    /** Null when eligible; otherwise the public reason code. */
    public function check(Supplier $supplier): ?string
    {
        if ($this->generationBlocked()) {
            return CatalogPublicState::REASON_TEMPORARILY_UNAVAILABLE;
        }

        return self::reasonCode($this->readiness->evaluate($supplier->id, now()));
    }

    /** The catalog is disabled, or no worker can render (renderer credentials / PDF parser missing). */
    public function generationBlocked(): bool
    {
        return $this->generation->blockedReason() !== null;
    }

    /**
     * The public reason for a readiness result (null when available), by priority. The result's
     * details (paths, Category ids and names, counts) are never exposed.
     */
    public static function reasonCode(CatalogReadinessResult $result): ?string
    {
        if ($result->available) {
            return null;
        }

        $reasons = $result->reasons;

        return match (true) {
            in_array(CatalogReadinessResult::DISABLED, $reasons, true) => CatalogPublicState::REASON_TEMPORARILY_UNAVAILABLE,
            in_array(CatalogReadinessResult::NOT_ENOUGH_PRODUCTS, $reasons, true) => CatalogPublicState::REASON_NOT_ENOUGH_PRODUCTS,
            array_intersect([
                CatalogReadinessResult::MISSING_SUPPLIER_CATALOG_COVER,
                CatalogReadinessResult::MISSING_PARENT_CATALOG_COVERS,
                CatalogReadinessResult::MISSING_IMAGE_FILES,
                CatalogReadinessResult::INVALID_IMAGE_PATHS,
            ], $reasons) !== [] => CatalogPublicState::REASON_MISSING_REQUIRED_IMAGES,
            // supplier_unavailable (hidden / deleted meanwhile) or any future reason.
            default => CatalogPublicState::REASON_NOT_ELIGIBLE,
        };
    }
}
