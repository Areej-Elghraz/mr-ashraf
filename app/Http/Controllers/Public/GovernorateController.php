<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\DeliveryAreaResource;
use App\Models\Governorate;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class GovernorateController extends Controller
{
    use ApiResponseTrait;

    /**
     * The fixed, small list of Governorates (Product delivery areas); not paginated.
     */
    public function index(): JsonResponse
    {
        return $this->successResponse(
            DeliveryAreaResource::collection(Governorate::query()->orderBy('id')->get(['id', 'name'])),
            'تم جلب المحافظات بنجاح.'
        );
    }
}
