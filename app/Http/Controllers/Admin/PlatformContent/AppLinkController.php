<?php

namespace App\Http\Controllers\Admin\PlatformContent;

use App\Http\Controllers\Controller;
use App\Http\Requests\PlatformContent\UpdateAppLinkRequest;
use App\Http\Resources\AdminAppLinkResource;
use App\Models\AppLink;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class AppLinkController extends Controller
{
    use ApiResponseTrait;

    public function index(): JsonResponse
    {
        return $this->successResponse(
            AdminAppLinkResource::collection(AppLink::query()->orderBy('id')->get()),
            'تم جلب روابط التطبيق بنجاح.'
        );
    }

    public function update(UpdateAppLinkRequest $request, AppLink $appLink): JsonResponse
    {
        $appLink->update($request->validated());

        return $this->successResponse(
            new AdminAppLinkResource($appLink),
            'تم تحديث رابط التطبيق بنجاح.'
        );
    }
}
