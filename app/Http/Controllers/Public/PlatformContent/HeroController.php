<?php

namespace App\Http\Controllers\Public\PlatformContent;

use App\Http\Controllers\Controller;
use App\Http\Resources\HeroResource;
use App\Models\Hero;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class HeroController extends Controller
{
    use ApiResponseTrait;

    public function show(): JsonResponse
    {
        // Read-only. Always an object: null fields until the admin's first save.
        return $this->successResponse(
            new HeroResource(Hero::current() ?? new Hero),
            'تم جلب بيانات الواجهة الرئيسية بنجاح.'
        );
    }
}
