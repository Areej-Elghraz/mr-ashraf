<?php

namespace App\Http\Controllers\Admin\PlatformContent;

use App\Http\Controllers\Controller;
use App\Http\Requests\PlatformContent\UpdateHeroRequest;
use App\Http\Resources\HeroResource;
use App\Models\Hero;
use App\Support\ImageStorage;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class HeroController extends Controller
{
    use ApiResponseTrait;

    public function show(): JsonResponse
    {
        // Read-only (no DB write on GET); null fields until the first save.
        return $this->successResponse(
            new HeroResource(Hero::current() ?? new Hero),
            'تم جلب بيانات الواجهة الرئيسية بنجاح.'
        );
    }

    public function update(UpdateHeroRequest $request): JsonResponse
    {
        $data = $request->safe()->only(['title', 'description']);

        // Store the new file first; it is removed if persisting fails, and the replaced file
        // is deleted only after the outermost transaction commits.
        $newImage = $request->hasFile('image')
            ? ImageStorage::store($request->file('image'), ImageStorage::HEROES)
            : null;

        try {
            [$hero, $oldImage] = $this->persist($data, $newImage);
        } catch (Throwable $e) {
            ImageStorage::delete($newImage, 'hero update rollback');

            throw $e;
        }

        if ($newImage !== null && $oldImage && $oldImage !== $newImage) {
            ImageStorage::deleteAfterCommit($oldImage, 'hero image replacement');
        }

        return $this->successResponse(
            new HeroResource($hero),
            'تم تحديث الواجهة الرئيسية بنجاح.'
        );
    }

    /**
     * Update the single row under a row lock. The row exists from setup; if it was removed
     * outside the application it is recreated as id 1, and two concurrent recreations are
     * resolved by the single-row key (the loser retries once as an update).
     *
     * @param  array<string, string>  $data
     * @return array{0: Hero, 1: string|null} the saved Hero and its previous image path
     */
    private function persist(array $data, ?string $newImage): array
    {
        $values = $newImage !== null ? array_merge($data, ['image' => $newImage]) : $data;

        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($values) {
                    $hero = Hero::query()->lockForUpdate()->find(Hero::SINGLETON_ID);

                    if ($hero === null) {
                        $hero = new Hero;
                        $hero->id = Hero::SINGLETON_ID;
                    }

                    $oldImage = $hero->image;

                    $hero->fill($values);
                    $this->ensureComplete($hero);
                    $hero->save();

                    return [$hero, $oldImage];
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 2) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Defensive: a saved Hero always has every field (validation already requires all of them
     * until the Hero is configured), so a partial first save can never be persisted.
     */
    private function ensureComplete(Hero $hero): void
    {
        $missing = array_values(array_filter(['title', 'description', 'image'], fn ($field) => blank($hero->{$field})));

        if ($missing !== []) {
            throw ValidationException::withMessages(array_combine($missing, array_map(
                fn ($field) => __('validation.required', ['attribute' => __("validation.attributes.{$field}")]),
                $missing
            )));
        }
    }
}
