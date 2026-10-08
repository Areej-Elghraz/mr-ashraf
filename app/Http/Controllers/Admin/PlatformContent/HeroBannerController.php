<?php

namespace App\Http\Controllers\Admin\PlatformContent;

use App\Http\Controllers\Controller;
use App\Http\Requests\PlatformContent\UpdateHeroBannerRequest;
use App\Http\Resources\HeroBannerResource;
use App\Models\HeroBanner;
use App\Support\ImageStorage;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class HeroBannerController extends Controller
{
    use ApiResponseTrait;

    public function show(): JsonResponse
    {
        // Read-only: before the first save the form gets empty fields (no DB write on GET).
        return $this->successResponse(
            new HeroBannerResource(HeroBanner::current() ?? new HeroBanner),
            'تم جلب البانر الرئيسي بنجاح.'
        );
    }

    public function update(UpdateHeroBannerRequest $request): JsonResponse
    {
        $data = $request->safe()->only(['title', 'description']);

        // Store the new file first; it is removed if persisting fails, and the replaced file
        // is deleted only after the outermost transaction commits.
        $newImage = $request->hasFile('image')
            ? ImageStorage::store($request->file('image'), ImageStorage::HERO_BANNERS)
            : null;

        try {
            [$banner, $oldImage] = $this->persist($data, $newImage);
        } catch (Throwable $e) {
            ImageStorage::delete($newImage, 'hero banner update rollback');

            throw $e;
        }

        if ($newImage !== null && $oldImage && $oldImage !== $newImage) {
            ImageStorage::deleteAfterCommit($oldImage, 'hero banner image replacement');
        }

        return $this->successResponse(
            new HeroBannerResource($banner),
            'تم تحديث البانر الرئيسي بنجاح.'
        );
    }

    /**
     * Update the single row under a row lock, or create it on the first save.
     *
     * Two concurrent first saves both see no row; the database allows only id 1, so the loser
     * gets a unique-key violation and retries once, now locking and updating the winner's row.
     *
     * @param  array<string, string>  $data
     * @return array{0: HeroBanner, 1: string|null} the saved banner and its previous image path
     */
    private function persist(array $data, ?string $newImage): array
    {
        $values = $newImage !== null ? array_merge($data, ['image' => $newImage]) : $data;

        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($values) {
                    $banner = HeroBanner::query()->lockForUpdate()->find(HeroBanner::SINGLETON_ID);
                    $oldImage = $banner?->image;

                    if ($banner === null) {
                        $this->ensureComplete($values);

                        $banner = new HeroBanner;
                        $banner->id = HeroBanner::SINGLETON_ID;
                    }

                    $banner->fill($values)->save();

                    return [$banner, $oldImage];
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 2) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Defensive: the row is only ever created complete (validation already requires every
     * field when no banner exists).
     *
     * @param  array<string, string>  $values
     */
    private function ensureComplete(array $values): void
    {
        $missing = array_diff(['title', 'description', 'image'], array_keys(array_filter($values)));

        if ($missing !== []) {
            throw ValidationException::withMessages(array_combine($missing, array_map(
                fn ($field) => __('validation.required', ['attribute' => __("validation.attributes.{$field}")]),
                $missing
            )));
        }
    }
}
