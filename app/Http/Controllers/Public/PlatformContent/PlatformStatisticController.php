<?php

namespace App\Http\Controllers\Public\PlatformContent;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlatformStatisticResource;
use App\Models\PlatformStatistic;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class PlatformStatisticController extends Controller
{
    use ApiResponseTrait;

    public function index(): JsonResponse
    {
        // Live statistics are computed on read; GET never persists a row.
        return $this->successResponse(
            new PlatformStatisticResource(PlatformStatistic::snapshot()),
            'تم جلب الإحصائيات بنجاح.'
        );
    }
}
