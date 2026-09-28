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
        $statistic = PlatformStatistic::firstOrCreate([]);

        return $this->successResponse(
            new PlatformStatisticResource($statistic),
            'تم جلب الإحصائيات بنجاح.'
        );
    }
}
