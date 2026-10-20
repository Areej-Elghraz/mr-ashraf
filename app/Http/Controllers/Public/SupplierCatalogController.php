<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\SupplierCatalogEligibilityResource;
use App\Http\Resources\SupplierCatalogStateResource;
use App\Models\Supplier;
use App\Services\CatalogDeliveryService;
use App\Support\CatalogDelivery\CatalogEligibility;
use App\Support\CatalogDelivery\CatalogPublicState;
use App\Support\CatalogDelivery\CatalogStatusReader;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Public supplier catalog (S7 / S7.1): eligibility, request (POST), Smart Polling status (GET)
 * and verified download. Only a publicly visible, non-deleted Supplier has a catalog; anything
 * else is 404.
 * See docs/catalog-api.md for the contract and the client state machine.
 */
class SupplierCatalogController extends Controller
{
    use ApiResponseTrait;

    private const STREAM_CHUNK_BYTES = 64 * 1024;

    // Dependencies are injected per action: a status poll never builds the generation services.

    public function store(CatalogDeliveryService $delivery, string $supplier): JsonResponse
    {
        $supplier = $this->publicSupplier($supplier);
        if ($supplier === null) {
            return $this->notFound();
        }

        $state = $delivery->prepare($supplier);

        return $this->stateResponse($state, $state->isPending() ? 202 : 200);
    }

    /** Whether the catalog can be requested now (decides whether the catalog button is shown). */
    public function eligibility(CatalogEligibility $eligibility, string $supplier): JsonResponse
    {
        $supplier = $this->publicSupplier($supplier);
        if ($supplier === null) {
            return $this->notFound();
        }

        $reason = $eligibility->check($supplier);

        return $this->successResponse(
            new SupplierCatalogEligibilityResource(['reason_code' => $reason]),
            $reason === null ? 'يمكن طلب كتالوج هذا المورد.' : $this->unavailableMessage($reason),
        );
    }

    public function show(CatalogStatusReader $reader, string $supplier): JsonResponse
    {
        $supplier = $this->publicSupplier($supplier);
        if ($supplier === null) {
            return $this->notFound();
        }

        return $this->stateResponse($reader->status($supplier, now()), 200);
    }

    public function download(Request $request, CatalogDeliveryService $delivery, string $supplier): Response
    {
        $supplier = $this->publicSupplier($supplier);
        if ($supplier === null) {
            return $this->notFound();
        }

        $download = $delivery->download($supplier);
        if (! $download->isFile()) {
            $state = $download->state;

            // A download URL never answers 200 with JSON.
            return $this->stateResponse($state, in_array($state->state, [CatalogPublicState::UNAVAILABLE, CatalogPublicState::FAILED], true) ? 409 : 202);
        }

        $headers = [
            'Content-Type' => 'application/pdf',
            'Content-Length' => (string) $download->bytes,
            'Content-Disposition' => $download->contentDisposition,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Accept-Ranges' => 'none',
        ];
        $handle = $download->takeHandle();

        if ($request->isMethod('HEAD')) {
            fclose($handle);

            return new Response('', 200, $headers);
        }

        // Range is ignored on purpose (V1): always the complete file, from the handle that was
        // verified before the response, in fixed-size chunks (never the whole PDF in memory).
        return new StreamedResponse(function () use ($handle) {
            try {
                while (! feof($handle)) {
                    $chunk = fread($handle, self::STREAM_CHUNK_BYTES);
                    if ($chunk === false) {
                        break;
                    }
                    echo $chunk;
                    flush();
                }
            } finally {
                fclose($handle);
            }
        }, 200, $headers);
    }

    /** A publicly visible, non-deleted Supplier (soft-deleted ones are excluded by the model). */
    private function publicSupplier(string $id): ?Supplier
    {
        return Supplier::query()->without('contacts')->public()->whereKey((int) $id)->first(['id', 'name']);
    }

    private function notFound(): JsonResponse
    {
        return $this->errorResponse('المورد غير متاح.', null, 404);
    }

    private function stateResponse(CatalogPublicState $state, int $status): JsonResponse
    {
        $response = $this->successResponse(new SupplierCatalogStateResource($state), $this->message($state), $status);

        if (($retryAfter = $state->retryAfterHeader()) !== null) {
            $response->headers->set('Retry-After', (string) $retryAfter);
        }

        return $response;
    }

    private function message(CatalogPublicState $state): string
    {
        return match ($state->state) {
            CatalogPublicState::READY => 'الكتالوج جاهز للتحميل.',
            CatalogPublicState::QUEUED, CatalogPublicState::GENERATING => 'جاري تجهيز الكتالوج.',
            CatalogPublicState::DELAYED => $state->reasonCode === CatalogPublicState::REASON_TEMPORARILY_UNAVAILABLE
                ? 'خدمة تجهيز الكتالوج غير متاحة مؤقتاً. يرجى المحاولة لاحقاً.'
                : 'تجهيز الكتالوج يستغرق وقتاً أطول من المعتاد. يرجى المحاولة لاحقاً.',
            CatalogPublicState::FAILED => 'تعذر تجهيز الكتالوج حالياً. يرجى المحاولة لاحقاً.',
            CatalogPublicState::UNAVAILABLE => $this->unavailableMessage((string) $state->reasonCode),
            default => 'يرجى طلب الكتالوج.',
        };
    }

    private function unavailableMessage(string $reasonCode): string
    {
        return match ($reasonCode) {
            CatalogPublicState::REASON_NOT_ENOUGH_PRODUCTS => 'لا يتوفر عدد كافٍ من المنتجات لإنشاء كتالوج لهذا المورد.',
            CatalogPublicState::REASON_TEMPORARILY_UNAVAILABLE => 'خدمة الكتالوج غير متاحة حالياً.',
            default => 'الكتالوج غير متاح لهذا المورد حالياً.',
        };
    }
}
