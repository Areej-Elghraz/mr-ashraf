<?php

namespace App\Http\Controllers\Public\PlatformContent;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicSocialLinkResource;
use App\Models\SocialLink;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class SocialLinkController extends Controller
{
    use ApiResponseTrait;

    public function index(): JsonResponse
    {
        return $this->successResponse(
            PublicSocialLinkResource::collection(SocialLink::where('is_visible', true)->orderBy('id')->get()),
            'تم جلب روابط التواصل الاجتماعي بنجاح.'
        );
    }
}
