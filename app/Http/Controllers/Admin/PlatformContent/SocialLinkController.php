<?php

namespace App\Http\Controllers\Admin\PlatformContent;

use App\Http\Controllers\Controller;
use App\Http\Requests\PlatformContent\UpdateSocialLinkRequest;
use App\Http\Resources\AdminSocialLinkResource;
use App\Models\SocialLink;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class SocialLinkController extends Controller
{
    use ApiResponseTrait;

    public function index(): JsonResponse
    {
        return $this->successResponse(
            AdminSocialLinkResource::collection(SocialLink::query()->orderBy('id')->get()),
            'تم جلب روابط التواصل الاجتماعي بنجاح.'
        );
    }

    public function update(UpdateSocialLinkRequest $request, SocialLink $socialLink): JsonResponse
    {
        $socialLink->update($request->validated());

        return $this->successResponse(
            new AdminSocialLinkResource($socialLink),
            'تم تحديث رابط التواصل الاجتماعي بنجاح.'
        );
    }
}
