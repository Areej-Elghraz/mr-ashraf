<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\PlatformContent\AboutRequest;
use App\Models\About;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class AboutController extends Controller
{
    use ApiResponseTrait;

    public function show(): JsonResponse
    {
        $about = About::firstOrCreate([]);

        return $this->successResponse(
            [
                'name' => $about->name,
                'bio' => $about->bio,
                'image' => $about->image ? url('storage/'.$about->image) : null,
                'experience_start_year' => $about->experience_start_year,
            ],
            'تم جلب بيانات حول المنصة بنجاح.'
        );
    }

    public function update(AboutRequest $request): JsonResponse
    {
        $about = About::firstOrCreate([]);

        $data = $request->only(['name', 'bio', 'experience_start_year']);

        if ($request->hasFile('image')) {
            if ($about->image && Storage::disk('public')->exists($about->image)) {
                Storage::disk('public')->delete($about->image);
            }
            $data['image'] = $request->file('image')->store('about', 'public');
        }

        $about->update($data);

        return $this->successResponse(
            [
                'name' => $about->name,
                'bio' => $about->bio,
                'image' => $about->image ? url('storage/'.$about->image) : null,
                'experience_start_year' => $about->experience_start_year,
            ],
            'تم تحديث البيانات بنجاح.'
        );
    }
}
