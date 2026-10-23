<?php

namespace App\Http\Controllers\Admin\PlatformContent;

use App\Http\Controllers\Controller;
use App\Http\Requests\PlatformContent\StoreFaqRequest;
use App\Http\Requests\PlatformContent\UpdateFaqRequest;
use App\Http\Resources\AdminFaqResource;
use App\Models\Faq;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class FaqController extends Controller
{
    use ApiResponseTrait;

    public function index(): JsonResponse
    {
        return $this->successResponse(
            AdminFaqResource::collection(Faq::query()->orderByDesc('created_at')->orderByDesc('id')->get()),
            'تم جلب الأسئلة الشائعة بنجاح.'
        );
    }

    public function show(Faq $faq): JsonResponse
    {
        return $this->successResponse(
            new AdminFaqResource($faq),
            'تم جلب السؤال الشائع بنجاح.'
        );
    }

    public function store(StoreFaqRequest $request): JsonResponse
    {
        $faq = Faq::create($request->validated());

        return $this->successResponse(
            new AdminFaqResource($faq),
            'تم إنشاء السؤال الشائع بنجاح.',
            201
        );
    }

    public function update(UpdateFaqRequest $request, Faq $faq): JsonResponse
    {
        $faq->update($request->validated());

        return $this->successResponse(
            new AdminFaqResource($faq),
            'تم تحديث السؤال الشائع بنجاح.'
        );
    }

    public function destroy(Faq $faq): JsonResponse
    {
        $faq->delete();

        return $this->successResponse([], 'تم حذف السؤال الشائع بنجاح.');
    }
}
