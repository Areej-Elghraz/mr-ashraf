<?php

namespace App\Http\Controllers\Public\PlatformContent;

use App\Http\Controllers\Controller;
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
}
