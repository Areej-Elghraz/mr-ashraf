<?php

namespace App\Services;

use App\Models\DeletionBlock;
use App\Models\VisibilityBlock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class LifecycleService
{
    /**
     * Apply a visibility block from $source to all $targets.
     */
    public function hide(Model $source, array $targets): void
    {
        if (empty($targets)) {
            return;
        }

        DB::transaction(function () use ($source, $targets) {
            $now = Carbon::now();
            $sourceType = $source->getMorphClass();
            $sourceId = $source->id;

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
        });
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

    /**
     * Inherit visibility provenance for a newly created record from its parents.
     */
    public function inheritVisibilityProvenance(Model $target, array $parents, bool $isExplicitlyHidden): void
    {
        DB::transaction(function () use ($target, $parents, $isExplicitlyHidden) {
            $now = Carbon::now();
            $blockableType = $target->getMorphClass();
            $blockableId = $target->id;
            $blocksToInsert = [];
            $uniqueSources = []; // track source_type + source_id

            // Gather blocks from parents
            foreach ($parents as $parent) {
                if (! $parent) {
                    continue;
                }

                $parentType = $parent->getMorphClass();
                $parentId = $parent->id;

                $parentBlocks = VisibilityBlock::where('blockable_type', $parentType)
                    ->where('blockable_id', $parentId)
                    ->get();

                foreach ($parentBlocks as $block) {
                    $key = $block->source_type.'_'.$block->source_id;
                    if (! isset($uniqueSources[$key])) {
                        $uniqueSources[$key] = true;
                        $blocksToInsert[] = [
                            'blockable_type' => $blockableType,
                            'blockable_id' => $blockableId,
                            'source_type' => $block->source_type,
                            'source_id' => $block->source_id,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }
            }

            // Self-source block if explicitly hidden
            if ($isExplicitlyHidden) {
                $key = $blockableType.'_'.$blockableId;
                if (! isset($uniqueSources[$key])) {
                    $uniqueSources[$key] = true;
                    $blocksToInsert[] = [
                        'blockable_type' => $blockableType,
                        'blockable_id' => $blockableId,
                        'source_type' => $blockableType,
                        'source_id' => $blockableId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            if (! empty($blocksToInsert)) {
                VisibilityBlock::insert($blocksToInsert);
                $target->is_visible = false;
                $target->saveQuietly();
            } else {
                $target->is_visible = true;
                $target->saveQuietly();
            }
        });
    }
}
