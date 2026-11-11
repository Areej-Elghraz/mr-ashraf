<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Support\DeliveryPeriod;
use App\Support\ImagePolicy;
use App\Support\ImageStorage;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class ProductService
{
    public function __construct(
        protected LifecycleService $lifecycleService,
        protected NotificationService $notifications,
    ) {}

    public function createProduct(array $data): Product
    {
        // Multipart "0"/"1" are parsed like false/true; omitted/null means visible by default.
        $isExplicitlyHidden = LifecycleService::requestedVisibility($data) === false;

        $deliveryAreas = $data['delivery_areas'] ?? [];
        if (isset($data['delivery_available']) && ! $data['delivery_available']) {
            $deliveryAreas = [];
        }

        // Not available (false / omitted) => NULL days; available without a usable range
        // (omitted, null or 0..0) => NULL = unspecified.
        [$from, $to] = [$data[DeliveryPeriod::FROM] ?? null, $data[DeliveryPeriod::TO] ?? null];
        $unspecified = empty($data['delivery_available']) || DeliveryPeriod::isUnspecified($from, $to);
        $data[DeliveryPeriod::FROM] = $unspecified ? null : (int) $from;
        $data[DeliveryPeriod::TO] = $unspecified ? null : (int) $to;

        // Validated shape: images[i] = ['file' => UploadedFile, 'is_primary' => bool-ish].
        $images = $this->normalizeCreateImages($data['images'] ?? []);
        $physicalFilesToKeep = [];

        DB::beginTransaction();
        try {
            unset($data['delivery_areas'], $data['images']);

            if (isset($data['featured_from']) && isset($data['featured_until'])) {
                $data['featured_cancelled_at'] = null;
            }

            $product = new Product;
            $product->fill($data);
            $product->is_visible = true;

            // A schedule given on create is the Product's first Featured activation.
            if ($product->featured_from !== null && $product->featured_until !== null) {
                $this->advanceFeaturedActivation($product, false, now());
            }

            $product->save();

            if (! empty($deliveryAreas)) {
                $product->deliveryAreas()->sync($deliveryAreas);
            }

            foreach ($images as $image) {
                $path = ImageStorage::store($image['file'], ImageStorage::PRODUCT_IMAGES);
                $physicalFilesToKeep[] = $path;

                ProductImage::create([
                    'product_id' => $product->id,
                    'path' => $path,
                    'is_primary' => $image['is_primary'],
                ]);
            }

            // Canonical provenance: inherit every current cause of each dependency
            // (Supplier, Category, Parent), then record the Product's own cause if requested.
            foreach ($this->visibilityDependencies($product) as $dependency) {
                $this->lifecycleService->inheritVisibility($dependency, [$product]);
            }

            if ($isExplicitlyHidden) {
                $this->lifecycleService->hide($product, [$product]);
            }

            // Physical visibility is derived from the recorded causes.
            $product->refresh();

            // Created already Featured: record (and, when publicly visible, publish) it.
            $this->notifications->recordProductFeatured($product);

            DB::commit();

            return $product;
        } catch (Throwable $e) {
            DB::rollBack();
            ImageStorage::delete($physicalFilesToKeep, 'product create rollback');
            throw $e;
        }
    }

    /**
     * Defensive re-check of the Store image contract (1..ImagePolicy::maxProductImages()
     * images, exactly one primary).
     *
     * @param  array<int, mixed>  $images
     * @return array<int, array{file: UploadedFile, is_primary: bool}>
     */
    protected function normalizeCreateImages(array $images): array
    {
        $normalized = [];

        foreach ($images as $image) {
            if (! is_array($image) || ! (($image['file'] ?? null) instanceof UploadedFile)) {
                throw ValidationException::withMessages(['images' => 'بيانات الصور غير صالحة.']);
            }

            $normalized[] = [
                'file' => $image['file'],
                'is_primary' => filter_var($image['is_primary'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }

        $primaries = count(array_filter($normalized, fn (array $image) => $image['is_primary']));

        $max = ImagePolicy::maxProductImages();

        if ($normalized === [] || count($normalized) > $max || $primaries !== 1) {
            throw ValidationException::withMessages([
                'images' => "يجب رفع من 1 إلى {$max} صور مع تحديد صورة رئيسية واحدة فقط.",
            ]);
        }

        return $normalized;
    }

    /*
    |--------------------------------------------------------------------------
    | Product image mutations
    |--------------------------------------------------------------------------
    |
    | Invariants: 1..ImagePolicy::maxProductImages() images, exactly one primary, no
    | reordering. Files are stored
    | before the transaction and removed if it fails; replaced/deleted files are removed
    | only after commit. Each mutation is a qualifying Product edit and calls
    | restartNewWindowIfStillNew inside its transaction (Product row locked).
    */

    public function addImage(Product $product, UploadedFile $file): ProductImage
    {
        $this->ensureImageCapacity($product);

        $editedAt = now();
        $path = ImageStorage::store($file, ImageStorage::PRODUCT_IMAGES);

        try {
            return DB::transaction(function () use ($product, $path, $editedAt) {
                $locked = $this->lockProduct($product);
                $this->ensureImageCapacity($product);

                $image = $product->images()->create([
                    'path' => $path,
                    // Only a Product without images (legacy data) gets its first image as primary.
                    'is_primary' => ! $product->images()->where('is_primary', true)->exists(),
                ]);

                // Qualifying Product edit (image add).
                $this->restartNewWindowIfStillNew($locked, $editedAt);

                return $image;
            });
        } catch (Throwable $e) {
            ImageStorage::delete($path, 'product image add rollback');

            throw $e;
        }
    }

    public function deleteImage(Product $product, ProductImage $image): void
    {
        $editedAt = now();

        $deletedPath = DB::transaction(function () use ($product, $image, $editedAt) {
            $locked = $this->lockProduct($product);
            // Decide on the CURRENT row (it may have become primary or been deleted meanwhile).
            $current = $this->lockImage($locked, $image->id);

            if ($product->images()->count() <= 1) {
                throw ValidationException::withMessages([
                    'image' => 'لا يمكن حذف الصورة الوحيدة للمنتج.',
                ]);
            }

            if ($current->is_primary) {
                throw ValidationException::withMessages([
                    'image' => 'لا يمكن حذف الصورة الرئيسية. قم بتعيين صورة أخرى كرئيسية أولاً.',
                ]);
            }

            $current->delete();

            // Qualifying Product edit (image delete).
            $this->restartNewWindowIfStillNew($locked, $editedAt);

            return $current->path;
        });

        ImageStorage::delete($deletedPath, 'product image delete');
    }

    /**
     * @return bool false when the image was already the primary one (no change)
     */
    public function setPrimaryImage(Product $product, ProductImage $image): bool
    {
        if ($image->is_primary) {
            return false;
        }

        $editedAt = now();

        return DB::transaction(function () use ($product, $image, $editedAt) {
            $locked = $this->lockProduct($product);
            // The image may have been deleted (404) or made primary meanwhile.
            $current = $this->lockImage($locked, $image->id);

            if ($current->is_primary) {
                return false;
            }

            $product->images()->update(['is_primary' => false]);
            $current->update(['is_primary' => true]);

            // Qualifying Product edit (primary change; an already-primary image returned above).
            $this->restartNewWindowIfStillNew($locked, $editedAt);

            return true;
        });
    }

    /**
     * Replace the primary image's file; the old file is removed only after commit.
     */
    public function replacePrimaryImage(Product $product, ProductImage $primaryImage, UploadedFile $file): void
    {
        $editedAt = now();
        $newPath = ImageStorage::store($file, ImageStorage::PRODUCT_IMAGES);

        try {
            $oldPath = DB::transaction(function () use ($product, $newPath, $editedAt) {
                $locked = $this->lockProduct($product);

                // Replace the CURRENT primary (the primary may have moved since the request read it).
                $current = $locked->images()->where('is_primary', true)->orderBy('id')->lockForUpdate()->first();

                if (! $current) {
                    throw (new ModelNotFoundException)->setModel(ProductImage::class);
                }

                $oldPath = $current->path;
                $current->update(['path' => $newPath]);

                // Qualifying Product edit (primary file replacement).
                $this->restartNewWindowIfStillNew($locked, $editedAt);

                return $oldPath;
            });
        } catch (Throwable $e) {
            ImageStorage::delete($newPath, 'product primary replacement rollback');

            throw $e;
        }

        ImageStorage::delete($oldPath, 'product primary replacement');
    }

    /**
     * Re-read one of the (already locked) Product's images under a row lock; 404 when it no
     * longer exists. Lock order: Product row, then its image rows.
     */
    protected function lockImage(Product $lockedProduct, int $imageId): ProductImage
    {
        return ProductImage::query()
            ->where('product_id', $lockedProduct->id)
            ->whereKey($imageId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    protected function ensureImageCapacity(Product $product): void
    {
        $max = ImagePolicy::maxProductImages();

        if ($product->images()->count() >= $max) {
            throw ValidationException::withMessages([
                'image' => "المنتج يحتوي بالفعل على الحد الأقصى من الصور وهو {$max}.",
            ]);
        }
    }

    /**
     * Serialize concurrent image mutations of the same Product (row lock inside the transaction).
     */
    /**
     * Serialize concurrent mutations of the same Product: row lock inside the transaction,
     * returning the freshly read locked row (its new_started_at is the current persisted one).
     */
    protected function lockProduct(Product $product): Product
    {
        return Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * THE canonical "New" restart for a qualifying Product edit.
     *
     * Call ONLY after an actual qualifying change (Product content / Featured schedule /
     * delivery / image add, delete, primary change or replacement), inside the edit's
     * transaction, with the Product row locked and one timestamp captured for the operation.
     * The window restarts at $editedAt ONLY if the Product was still New at that moment;
     * an expired Product never becomes New again. Lifecycle actions (hide/show/delete/
     * restore/cascades) and cancel-featured never call this.
     */
    protected function restartNewWindowIfStillNew(Product $product, CarbonInterface $editedAt, bool $save = true): void
    {
        if (! $product->isNewAt($editedAt)) {
            return;
        }

        $product->forceFill(['new_started_at' => $editedAt]);

        if ($save) {
            $product->save();
        }
    }

    /**
     * Final delivery days for an update, against the locked current row (UpdateProductRequest
     * has validated the effective range):
     * - delivery_available=false => NULL (as before); not available and not switched on => any
     *   sent days are ignored (nothing written);
     * - available and no day field sent => unchanged, except when delivery is being switched on:
     *   then unspecified (NULL), never a value stored while delivery was off;
     * - an omitted side keeps the stored value; an unspecified result (null / 0..0) is NULL,
     *   unless the stored range already reads as unspecified (NULL, a legacy 0..0, or a legacy
     *   incomplete / inverted range): then nothing is written, so legacy rows are not rewritten
     *   and an unchanged form does not count as an edit.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function resolveDeliveryDays(Product $product, array $data): array
    {
        $sentDays = array_key_exists(DeliveryPeriod::FROM, $data) || array_key_exists(DeliveryPeriod::TO, $data);
        $wasAvailable = (bool) $product->delivery_available;
        $switchesAvailability = array_key_exists('delivery_available', $data);
        $available = $switchesAvailability ? (bool) $data['delivery_available'] : $wasAvailable;
        $storedFrom = $product->getAttributes()[DeliveryPeriod::FROM] ?? null;
        $storedTo = $product->getAttributes()[DeliveryPeriod::TO] ?? null;

        $from = array_key_exists(DeliveryPeriod::FROM, $data) ? $data[DeliveryPeriod::FROM] : ($wasAvailable ? $storedFrom : null);
        $to = array_key_exists(DeliveryPeriod::TO, $data) ? $data[DeliveryPeriod::TO] : ($wasAvailable ? $storedTo : null);
        unset($data[DeliveryPeriod::FROM], $data[DeliveryPeriod::TO]);

        if (! $available) {
            if ($switchesAvailability) {
                $data[DeliveryPeriod::FROM] = $data[DeliveryPeriod::TO] = null;
            }

            return $data;
        }

        if ($wasAvailable && ! $sentDays) {
            return $data;
        }

        if (DeliveryPeriod::isUnspecified($from, $to)) {
            if (! ($wasAvailable && DeliveryPeriod::isUnspecified($storedFrom, $storedTo))) {
                $data[DeliveryPeriod::FROM] = $data[DeliveryPeriod::TO] = null;
            }

            return $data;
        }

        $data[DeliveryPeriod::FROM] = (int) $from;
        $data[DeliveryPeriod::TO] = (int) $to;

        return $data;
    }

    public function updateProduct(Product $product, array $data): Product
    {
        $deliveryAreas = $data['delivery_areas'] ?? null;

        if (array_key_exists('delivery_available', $data)) {
            if (! $data['delivery_available']) {
                $deliveryAreas = [];
            }
        } elseif ($product->delivery_available === false) {
            $deliveryAreas = [];
        }

        $editedAt = now();

        DB::transaction(function () use ($product, $data, $deliveryAreas, $editedAt) {
            // Work on the locked, current persisted row (no-op detection + New state).
            $product->setRawAttributes($this->lockProduct($product)->getAttributes(), true);
            $wasFeatured = $product->isFeaturedAt($editedAt);

            $data = $this->resolveDeliveryDays($product, $data);

            unset($data['delivery_areas']);

            $featuredScheduleChanged =
                array_key_exists('featured_from', $data)
                || array_key_exists('featured_until', $data);

            if ($featuredScheduleChanged) {
                $finalFeaturedFrom = array_key_exists('featured_from', $data)
                    ? $data['featured_from']
                    : $product->featured_from;

                $finalFeaturedUntil = array_key_exists('featured_until', $data)
                    ? $data['featured_until']
                    : $product->featured_until;

                $hasFeaturedFrom = $finalFeaturedFrom !== null;
                $hasFeaturedUntil = $finalFeaturedUntil !== null;

                if ($hasFeaturedFrom !== $hasFeaturedUntil) {
                    throw ValidationException::withMessages([
                        'featured' => 'يجب تحديد تاريخ بداية ونهاية فترة التمييز معاً.',
                    ]);
                }

                if ($hasFeaturedFrom && $hasFeaturedUntil) {
                    $from = Carbon::parse($finalFeaturedFrom);
                    $until = Carbon::parse($finalFeaturedUntil);

                    if ($until->lt($from)) {
                        throw ValidationException::withMessages([
                            'featured_until' => 'يجب أن يكون تاريخ نهاية التمييز بعد أو مساوياً لتاريخ البداية.',
                        ]);
                    }

                    // Editing/creating a complete schedule starts a valid new schedule.
                    $data['featured_cancelled_at'] = null;
                } else {
                    // Both are null: Featured schedule has been removed completely.
                    $data['featured_cancelled_at'] = null;
                }
            }

            // Omitted/null => keep the Product's current self visibility intent.
            $requestedVisibility = LifecycleService::requestedVisibility($data);
            unset($data['is_visible']);

            $oldDependencies = $this->visibilityDependencies($product);

            $product->fill($data);

            // Actual persisted change only: same-value fields are not dirty (Eloquent compares
            // cast values), and an unchanged delivery-area set syncs nothing.
            $contentChanged = $product->isDirty();
            $deliveryChanged = false;

            if ($deliveryAreas !== null) {
                $deliveryChanged = collect($product->deliveryAreas()->sync($deliveryAreas))->flatten()->isNotEmpty();
            }

            // Qualifying Product edit (content / Featured schedule / delivery).
            if ($contentChanged || $deliveryChanged) {
                $this->restartNewWindowIfStillNew($product, $editedAt, save: false);
            }

            // Only an actual schedule change is a Featured write: resubmitting the same
            // instants (in any accepted format) changes nothing. Re-sending a cancelled
            // schedule clears featured_cancelled_at, which is a change (re-featuring).
            if ($featuredScheduleChanged && $product->isDirty(['featured_from', 'featured_until', 'featured_cancelled_at'])) {
                $this->advanceFeaturedActivation($product, $wasFeatured, $editedAt);
            }

            $product->save();

            // Reconcile inherited causes against the FINAL Supplier/Category/Parent dependencies.
            if ($product->wasChanged('supplier_id') || $product->wasChanged('category_id')) {
                $this->lifecycleService->reconcileInheritedVisibility(
                    $product,
                    $oldDependencies,
                    $this->visibilityDependencies($product)
                );
            }

            // The Product's own cause is independent of dependency causes.
            if ($requestedVisibility !== null) {
                $this->lifecycleService->setSelfVisibility($product, $requestedVisibility);
            }

            // Featured at the edit time after a schedule write: record (and, when publicly
            // visible, publish) the current activation if it has no notification yet.
            if ($featuredScheduleChanged) {
                $this->notifications->recordProductFeatured($product, $editedAt);
            }
        });

        return $product;
    }

    /**
     * Cancel the Product's Featured schedule early, on the locked current row (same checks
     * and order as before: already cancelled => no change; no complete schedule or an ended
     * one => validation error). Not a qualifying edit for "New".
     *
     * @return bool false when the schedule was already cancelled (no change)
     */
    public function cancelFeatured(Product $product): bool
    {
        return DB::transaction(function () use ($product) {
            $product->setRawAttributes($this->lockProduct($product)->getAttributes(), true);
            $cancelledAt = now();

            if ($product->featured_cancelled_at !== null) {
                return false;
            }

            if (! $product->featured_from || ! $product->featured_until) {
                throw ValidationException::withMessages([
                    'featured' => 'المنتج غير مميز أو لا يملك فترة تمييز مكتملة.',
                ]);
            }

            if ($product->featured_until->lt($cancelledAt)) {
                throw ValidationException::withMessages([
                    'featured' => 'لا يمكن إلغاء تمييز منتج انتهت فترة تمييزه.',
                ]);
            }

            $wasFeatured = $product->isFeaturedAt($cancelledAt);
            $product->featured_cancelled_at = $cancelledAt;
            $this->advanceFeaturedActivation($product, $wasFeatured, $cancelledAt);
            $product->save();

            return true;
        });
    }

    /**
     * Featured activation numbering (notification validity). Called for every write of the
     * Featured schedule (create with a schedule, update that actually changes the schedule,
     * cancel) on the locked row, with the operation's single timestamp:
     * a write that keeps a currently Featured Product Featured continues the same activation;
     * any other one (ending the current activation, or writing a schedule that was not
     * active) takes the next number. So a notification of an older activation is obsolete
     * for good, and every later start is a new activation. Never exposed.
     */
    protected function advanceFeaturedActivation(Product $product, bool $wasFeatured, CarbonInterface $at): void
    {
        if ($wasFeatured && $product->isFeaturedAt($at)) {
            return;
        }

        $product->forceFill(['featured_activation_seq' => (int) $product->featured_activation_seq + 1]);
    }

    /**
     * The records whose visibility causes a Product inherits: its Supplier, its assigned
     * Category and, when that Category is a Child, the Parent.
     *
     * @return array<int, Supplier|Category>
     */
    protected function visibilityDependencies(Product $product): array
    {
        $category = Category::withTrashed()
            ->with(['parent' => fn ($query) => $query->withTrashed()])
            ->find($product->category_id);

        return array_values(array_filter([
            Supplier::withTrashed()->find($product->supplier_id),
            $category,
            $category?->parent,
        ]));
    }

    public function hideProduct(Product $product): void
    {
        $this->lifecycleService->hide($product, [$product]);
    }

    public function showProduct(Product $product): void
    {
        $this->lifecycleService->show($product, [$product]);
    }

    public function softDeleteProduct(Product $product): void
    {
        $this->lifecycleService->softDelete($product, [$product]);
    }

    public function restoreProduct(Product $product): void
    {
        $supplier = Supplier::withTrashed()->find($product->supplier_id);
        $category = Category::withTrashed()->with('parent')->find($product->category_id);

        $supplierDeleted = $supplier && $supplier->trashed();
        $categoryDeleted = $category && $category->trashed();
        $parentDeleted = $category && $category->parent && $category->parent->trashed();

        if ($supplierDeleted || $categoryDeleted || $parentDeleted) {
            $errors = [];
            if ($supplierDeleted) {
                $errors[] = 'المورد';
            }
            if ($categoryDeleted) {
                $errors[] = 'التصنيف';
            } elseif ($parentDeleted) {
                $errors[] = 'التصنيف الرئيسي';
            }

            $message = 'لا يمكن استعادة المنتج لأن العناصر التالية محذوفة: '.implode(' و ', $errors).'.';
            throw new ConflictHttpException($message);
        }

        $this->lifecycleService->restore($product, [$product]);
    }

    public function forceDeleteProduct(Product $product): void
    {
        $this->forceDeleteProducts([$product->id]);
    }

    public function forceDeleteProducts(array $productIds): void
    {
        if (empty($productIds)) {
            return;
        }

        $physicalFilesToDelete = DB::transaction(fn () => $this->forceDeleteProductRecords($productIds), 3);

        // Only after the outermost transaction commits: a failed force delete keeps every file.
        ImageStorage::deleteAfterCommit($physicalFilesToDelete, 'product force delete');
    }

    /**
     * Database part of a Product force delete; MUST run inside the caller's transaction so a
     * parent (Category / Supplier) force delete is one atomic unit. Locks the Products, then
     * their images (id order), deletes rows and provenance, and returns the image paths for
     * the caller to delete only AFTER its transaction commits.
     *
     * @param  array<int, int>  $productIds
     * @return array<int, string>
     */
    public function forceDeleteProductRecords(array $productIds): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('forceDeleteProductRecords must run inside a database transaction.');
        }

        if (empty($productIds)) {
            return [];
        }

        $productIds = Product::withTrashed()->whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->pluck('id')->all();

        if (empty($productIds)) {
            return [];
        }

        $paths = ProductImage::whereIn('product_id', $productIds)->orderBy('id')->lockForUpdate()->pluck('path')->all();

        DB::table('product_delivery_areas')->whereIn('product_id', $productIds)->delete();
        ProductImage::whereIn('product_id', $productIds)->delete();
        Product::withTrashed()->whereIn('id', $productIds)->forceDelete();

        $this->lifecycleService->cleanProvenanceForForceDeletedRecords('product', $productIds);

        return $paths;
    }
}
