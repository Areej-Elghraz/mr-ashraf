<?php

namespace App\Http\Controllers\Admin\PlatformContent;

use App\Http\Controllers\Controller;
use App\Http\Requests\PlatformContent\UpdateContactInformationRequest;
use App\Http\Resources\ContactInformationResource;
use App\Models\ContactInformation;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class ContactInformationController extends Controller
{
    use ApiResponseTrait;

    public function show(): JsonResponse
    {
        // Read-only: an unconfigured row is returned as an unsaved empty model (no DB write on GET).
        $contactInfo = ContactInformation::query()->first() ?? new ContactInformation;

        return $this->successResponse(
            new ContactInformationResource($contactInfo),
            'تم جلب معلومات الاتصال بنجاح.'
        );
    }

    public function update(UpdateContactInformationRequest $request): JsonResponse
    {
        $contactInfo = ContactInformation::firstOrCreate([]);

        $contactInfo->update($request->validated());

        return $this->successResponse(
            new ContactInformationResource($contactInfo),
            'تم تحديث معلومات الاتصال بنجاح.'
        );
    }
}
