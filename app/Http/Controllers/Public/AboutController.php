<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\About;
use App\Traits\ApiResponseTrait;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class AboutController extends Controller
{
    use ApiResponseTrait;

    public function show(): JsonResponse
    {
        $about = About::first();

        $yearsOfExperience = null;
        if ($about && $about->experience_start_year) {
            $yearsOfExperience = Carbon::now()->year - $about->experience_start_year;
        }

        return $this->successResponse(
            [
                'name' => $about->name ?? null,
                'bio' => $about->bio ?? null,
                'image' => ($about && $about->image) ? url('storage/'.$about->image) : null,
                'years_of_experience' => $yearsOfExperience,
            ],
            'تم جلب البيانات بنجاح.'
        );
    }
}
