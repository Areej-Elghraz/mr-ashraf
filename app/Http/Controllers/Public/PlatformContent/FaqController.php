<?php

namespace App\Http\Controllers\Public\PlatformContent;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicFaqResource;
use App\Models\Faq;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class FaqController extends Controller
{
    use ApiResponseTrait;

    public function index(): JsonResponse
    {
        return $this->successResponse(
            PublicFaqResource::collection(Faq::where('is_visible', true)->orderBy('id')->get()),
            'تم جلب الأسئلة الشائعة بنجاح.'
        );
    }
}
