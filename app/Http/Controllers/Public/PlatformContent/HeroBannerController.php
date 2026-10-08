<?php

namespace App\Http\Controllers\Public\PlatformContent;

use App\Http\Controllers\Controller;
use App\Http\Resources\HeroBannerResource;
use App\Models\HeroBanner;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class HeroBannerController extends Controller
{
    use ApiResponseTrait;

    public function show(): JsonResponse
    {
        // Read-only; before the first admin save there is no banner (data: null).
        $banner = HeroBanner::current();

        return $this->successResponse(
            $banner ? new HeroBannerResource($banner) : null,
            'تم جلب البانر الرئيسي بنجاح.'
        );
    }
}
