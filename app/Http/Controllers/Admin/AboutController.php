<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\PlatformContent\AboutRequest;
use App\Models\About;
use App\Support\ImageStorage;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class AboutController extends Controller
{
    use ApiResponseTrait;

    public function show(): JsonResponse
    {
        // Read-only: an unconfigured About is returned as an unsaved empty model (no DB write on GET).
        $about = About::query()->first() ?? new About;

        return $this->successResponse(
            $this->format($about),
            'تم جلب بيانات حول المنصة بنجاح.'
        );
    }

    public function update(AboutRequest $request): JsonResponse
    {
        $about = About::firstOrCreate([]);

        $data = $request->only(['name', 'bio', 'experience_start_year']);
        $oldImage = $about->image;
        $newImage = null;

        // Store the new file first; the old file is removed only after the DB commit.
        if ($request->hasFile('image')) {
            $newImage = ImageStorage::store($request->file('image'), ImageStorage::ABOUT);
            $data['image'] = $newImage;
        }

        try {
            DB::transaction(fn () => $about->update($data));
        } catch (Throwable $e) {
            ImageStorage::delete($newImage, 'about update rollback');

            throw $e;
        }

        if ($newImage !== null && $oldImage && $oldImage !== $newImage) {
            ImageStorage::delete($oldImage, 'about image replacement');
        }

        return $this->successResponse(
            $this->format($about),
            'تم تحديث البيانات بنجاح.'
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function format(About $about): array
    {
        return [
            'name' => $about->name,
            'bio' => $about->bio,
            'image' => $about->image ? url('storage/'.$about->image) : null,
            'experience_start_year' => $about->experience_start_year,
        ];
    }
}
