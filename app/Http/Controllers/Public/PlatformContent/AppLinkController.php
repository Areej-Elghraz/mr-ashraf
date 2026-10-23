<?php

namespace App\Http\Controllers\Public\PlatformContent;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicAppLinkResource;
use App\Models\AppLink;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class AppLinkController extends Controller
{
    use ApiResponseTrait;

    public function index(): JsonResponse
    {
        return $this->successResponse(
            PublicAppLinkResource::collection(AppLink::where('is_visible', true)->orderBy('id')->get()),
            'تم جلب روابط التطبيق بنجاح.'
        );
    }
}
