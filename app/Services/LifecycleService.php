<?php

namespace App\Services;

use App\Models\Category;
use App\Models\DeletionBlock;
use App\Models\Product;
use App\Models\VisibilityBlock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class LifecycleService
{
    /**
     * Visibility causes on $model whose source is NOT $model itself, classified for the API
     * (stable order of recording, unique): 'supplier', 'category' (a Product's assigned
     * Category), 'parent_category' (a Category's Parent / a Product's Category Parent), 'product'.
     *
     * @return array<int, string>
     */
    public function externalVisibilityBlockers(Model $model): array
    {
        $blocks = VisibilityBlock::where('blockable_type', $model->getMorphClass())
            ->where('blockable_id', $model->id)
            ->where(function ($query) use ($model) {
                $query->where('source_type', '!=', $model->getMorphClass())
                    ->orWhere('source_id', '!=', $model->id);
            })
            ->orderBy('id')
            ->get(['source_type', 'source_id']);

        $categoryMorph = (new Category)->getMorphClass();
        $assignedCategoryId = $model instanceof Product ? $model->category_id : null;

        $dependencies = [];
        foreach ($blocks as $block) {
            if ($block->source_type === $categoryMorph) {
                $dependencies[] = $assignedCategoryId !== null && (int) $block->source_id === (int) $assignedCategoryId
                    ? 'category'
                    : 'parent_category';

                continue;
            }

            $dependencies[] = $block->source_type;
        }

        return array_values(array_unique($dependencies));
    }

    /**
     * Apply a visibility block from $source to all $targets.
     */
    public function hide(Model $source, array $targets): void
    {
        if (empty($targets)) {
            return;
        }

        DB::transaction(function () use ($source, $targets) {
            $this->applyVisibilitySource($source->getMorphClass(), $source->id, $targets);
        });
    }

    /**
     * Copy every visibility cause currently blocking $from onto $targets (additive).
     *
     * Used when a Category is attached under a Parent: the targets inherit the Parent's
     * blocker sources, so later removing a source (e.g. showing the Parent) behaves correctly.
     */
    public function inheritVisibility(Model $from, array $targets): void
    {
        if (empty($targets)) {
            return;
        }

        $sources = VisibilityBlock::where('blockable_type', $from->getMorphClass())
            ->where('blockable_id', $from->id)
            ->get(['source_type', 'source_id']);

        if ($sources->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($sources, $targets) {
            foreach ($sources as $source) {
                $this->applyVisibilitySource($source->source_type, $source->source_id, $targets);
            }
        });
    }

    /**
     * Reconcile the causes a target inherits from its dependencies after those dependencies change.
     *
     * The applicable set is derived from the FINAL dependencies: causes reachable only through the
     * old dependencies are removed, every cause of the new dependencies is ensured (no duplicates),
     * and causes still reachable through the new graph are never removed. Causes from any other
     * source (e.g. the target's own) are untouched. Physical visibility is then recalculated.
     *
     * @param  array<int, Model|null>  $oldDependencies
     * @param  array<int, Model|null>  $newDependencies
     */
    public function reconcileInheritedVisibility(Model $target, array $oldDependencies, array $newDependencies): void
    {
        $oldSources = $this->visibilitySourcesOf($oldDependencies);
        $newSources = $this->visibilitySourcesOf($newDependencies);

        $staleSources = array_diff_key($oldSources, $newSources);
        unset($staleSources[$target->getMorphClass().':'.$target->id]);

        DB::transaction(function () use ($target, $staleSources, $newSources) {
            foreach ($staleSources as [$sourceType, $sourceId]) {
                VisibilityBlock::where('blockable_type', $target->getMorphClass())
                    ->where('blockable_id', $target->id)
                    ->where('source_type', $sourceType)
                    ->where('source_id', $sourceId)
                    ->delete();
            }

            foreach ($newSources as [$sourceType, $sourceId]) {
                $this->applyVisibilitySource($sourceType, $sourceId, [$target]);
            }

            $this->recalculateVisibility([$target->getMorphClass() => [$target->id]]);
        });
    }

    /**
     * Idempotently set a record's OWN visibility intent (its self-source cause only).
     * External causes are never touched; no lifecycle churn when the intent is unchanged.
     */
    public function setSelfVisibility(Model $model, bool $visible): void
    {
        $hasSelfCause = VisibilityBlock::where('blockable_type', $model->getMorphClass())
            ->where('blockable_id', $model->id)
            ->where('source_type', $model->getMorphClass())
            ->where('source_id', $model->id)
            ->exists();

        if (! $visible && ! $hasSelfCause) {
            $this->hide($model, [$model]);
        } elseif ($visible && $hasSelfCause) {
            $this->show($model, [$model]);
        }
    }

    /**
     * The requested self-visibility from validated input (`nullable|boolean`).
     *
     * Omitted or null => null (no change / default). Multipart "0"/"1" are parsed like
     * false/true; only values the boolean validation rule already accepts reach here.
     */
    public static function requestedVisibility(array $data): ?bool
    {
        if (! array_key_exists('is_visible', $data) || $data['is_visible'] === null) {
            return null;
        }

        return filter_var($data['is_visible'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }

    /**
     * Distinct visibility causes currently blocking any of the given models, keyed by "type:id".
     *
     * @param  array<int, Model|null>  $models
     * @return array<string, array{0: string, 1: int}>
     */
    private function visibilitySourcesOf(array $models): array
    {
        $models = array_values(array_filter($models));

        if (empty($models)) {
            return [];
        }

        $blocks = VisibilityBlock::where(function ($query) use ($models) {
            foreach ($models as $model) {
                $query->orWhere(function ($blockable) use ($model) {
                    $blockable->where('blockable_type', $model->getMorphClass())
                        ->where('blockable_id', $model->id);
                });
            }
        })->get(['source_type', 'source_id']);

        $sources = [];
        foreach ($blocks as $block) {
            $sources[$block->source_type.':'.$block->source_id] = [$block->source_type, (int) $block->source_id];
        }

        return $sources;
    }

    /**
     * Record one visibility source on all targets and hide them physically.
     */
    private function applyVisibilitySource(string $sourceType, int $sourceId, array $targets): void
    {
        $now = Carbon::now();
        $targetMap = []; // to update is_visible later

        foreach ($targets as $target) {
            $blockableType = $target->getMorphClass();
            $blockableId = $target->id;

            $targetMap[$blockableType][] = $blockableId;

            VisibilityBlock::firstOrCreate([
                'blockable_type' => $blockableType,
                'blockable_id' => $blockableId,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
            ], [
                'created_at' => $now,
            ]);
        }

        // Set is_visible = false for all targets immediately
        foreach ($targetMap as $type => $ids) {
            $modelClass = Relation::getMorphedModel($type);
            if ($modelClass) {
                $modelClass::withTrashed()->whereIn('id', $ids)->update(['is_visible' => false]);
            }
        }
    }

    /**
     * Remove a visibility block from $source for all $targets.
     */
    public function show(Model $source, array $targets): void
    {
        if (empty($targets)) {
            return;
        }

        DB::transaction(function () use ($source, $targets) {
            $sourceType = $source->getMorphClass();
            $sourceId = $source->id;
            $targetMap = [];

            foreach ($targets as $target) {
                $blockableType = $target->getMorphClass();
                $blockableId = $target->id;
                $targetMap[$blockableType][] = $blockableId;

                VisibilityBlock::where('blockable_type', $blockableType)
                    ->where('blockable_id', $blockableId)
                    ->where('source_type', $sourceType)
                    ->where('source_id', $sourceId)
                    ->delete();
            }

            // Recalculate visibility
            $this->recalculateVisibility($targetMap);
        });
    }

    /**
     * Apply a deletion block from $source to all $targets.
     */
    public function softDelete(Model $source, array $targets): void
    {
        if (empty($targets)) {
            return;
        }

        DB::transaction(function () use ($source, $targets) {
            $now = Carbon::now();
            $sourceType = $source->getMorphClass();
            $sourceId = $source->id;

            $targetMap = [];

            foreach ($targets as $target) {
                $blockableType = $target->getMorphClass();
                $blockableId = $target->id;
                $targetMap[$blockableType][] = $blockableId;

                DeletionBlock::firstOrCreate([
                    'blockable_type' => $blockableType,
                    'blockable_id' => $blockableId,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                ], [
                    'created_at' => $now,
                ]);
            }

            // Set deleted_at for all targets immediately if not already set
            foreach ($targetMap as $type => $ids) {
                $modelClass = Relation::getMorphedModel($type);
                if ($modelClass) {
                    $modelClass::withTrashed()->whereIn('id', $ids)->whereNull('deleted_at')->update(['deleted_at' => $now]);
                }
            }
        });
    }

    /**
     * Remove a deletion block from $source for all $targets.
     */
    public function restore(Model $source, array $targets): void
    {
        if (empty($targets)) {
            return;
        }

        DB::transaction(function () use ($source, $targets) {
            $sourceType = $source->getMorphClass();
            $sourceId = $source->id;
            $targetMap = [];

            foreach ($targets as $target) {
                $blockableType = $target->getMorphClass();
                $blockableId = $target->id;
                $targetMap[$blockableType][] = $blockableId;

                DeletionBlock::where('blockable_type', $blockableType)
                    ->where('blockable_id', $blockableId)
                    ->where('source_type', $sourceType)
                    ->where('source_id', $sourceId)
                    ->delete();
            }

            // Recalculate deletion
            $this->recalculateDeletion($targetMap);
        });
    }

    /**
     * Safely sweep all provenance referencing these permanently deleted IDs.
     */
    public function cleanProvenanceForForceDeletedRecords(string $type, array $ids): void
    {
        if (empty($ids)) {
            return;
        }

        DB::transaction(function () use ($type, $ids) {
            VisibilityBlock::where(function ($query) use ($type, $ids) {
                $query->where('blockable_type', $type)->whereIn('blockable_id', $ids);
            })->orWhere(function ($query) use ($type, $ids) {
                $query->where('source_type', $type)->whereIn('source_id', $ids);
            })->delete();

            DeletionBlock::where(function ($query) use ($type, $ids) {
                $query->where('blockable_type', $type)->whereIn('blockable_id', $ids);
            })->orWhere(function ($query) use ($type, $ids) {
                $query->where('source_type', $type)->whereIn('source_id', $ids);
            })->delete();
        });
    }

    protected function recalculateVisibility(array $targetMap): void
    {
        foreach ($targetMap as $type => $ids) {
            $modelClass = Relation::getMorphedModel($type);
            if (! $modelClass) {
                continue;
            }

            // Find IDs that STILL have visibility blocks
            $stillBlockedIds = VisibilityBlock::where('blockable_type', $type)
                ->whereIn('blockable_id', $ids)
                ->pluck('blockable_id')
                ->unique()
                ->toArray();

            // IDs that have 0 blocks remaining
            $unblockedIds = array_values(array_diff($ids, $stillBlockedIds));

            if (! empty($unblockedIds)) {
                $modelClass::withTrashed()->whereIn('id', $unblockedIds)->update(['is_visible' => true]);
            }
        }
    }

    protected function recalculateDeletion(array $targetMap): void
    {
        foreach ($targetMap as $type => $ids) {
            $modelClass = Relation::getMorphedModel($type);
            if (! $modelClass) {
                continue;
            }

            $stillBlockedIds = DeletionBlock::where('blockable_type', $type)
                ->whereIn('blockable_id', $ids)
                ->pluck('blockable_id')
                ->unique()
                ->toArray();

            $unblockedIds = array_values(array_diff($ids, $stillBlockedIds));

            if (! empty($unblockedIds)) {
                $modelClass::withTrashed()->whereIn('id', $unblockedIds)->update(['deleted_at' => null]);
            }
        }
    }
}
