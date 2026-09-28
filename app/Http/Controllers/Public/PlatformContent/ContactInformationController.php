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
        $contactInfo = ContactInformation::firstOrCreate([]);

        return $this->successResponse(
            new ContactInformationResource($contactInfo),
            'تم جلب معلومات الاتصال بنجاح.'
        );
    }
}
