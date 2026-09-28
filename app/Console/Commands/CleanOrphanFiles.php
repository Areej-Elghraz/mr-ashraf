<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\ProductImage;
use App\Models\Supplier;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanOrphanFiles extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'files:clean-orphans';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Clean up orphan images in the public storage that are not linked in the database after a grace period.';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $graceHours = (int) config('mr_ashraf.orphan_file_grace_hours', 24);
        $disk = Storage::disk('public');
        $directories = ['categories']; // Add more as more models get images

        $this->info("Starting orphan file cleanup. Grace period: {$graceHours} hours.");

        // Get all in-use category images
        // We include soft-deleted models too, because their images shouldn't be deleted until forceDelete
        $inUseCategoryImages = Category::withTrashed()
            ->whereNotNull('image')
            ->pluck('image')
            ->toArray();

        $inUseSupplierLogos = Supplier::withTrashed()
            ->whereNotNull('logo')
            ->pluck('logo')
            ->toArray();

        $inUseSupplierCovers = Supplier::withTrashed()
            ->whereNotNull('cover')
            ->pluck('cover')
            ->toArray();

        $inUseProductImages = ProductImage::pluck('path')
            ->toArray();

        $allInUseImages = collect(array_merge(
            $inUseCategoryImages,
            $inUseSupplierLogos,
            $inUseSupplierCovers,
            $inUseProductImages
        ));

        $directories = ['categories', 'suppliers/logos', 'suppliers/covers', 'products'];

        $deletedCount = 0;

        foreach ($directories as $dir) {
            if (! $disk->exists($dir)) {
                continue;
            }

            $files = $disk->files($dir);

            foreach ($files as $file) {
                // If the file is not in the database
                if (! $allInUseImages->contains($file)) {
                    // Check if it's older than the grace period
                    $lastModified = $disk->lastModified($file);
                    $fileAgeHours = Carbon::createFromTimestamp($lastModified)->diffInHours(now());

                    if ($fileAgeHours >= $graceHours) {
                        $disk->delete($file);
                        $this->line("Deleted orphan file: {$file}");
                        $deletedCount++;
                    }
                }
            }
        }

        $this->info("Cleanup completed. Deleted {$deletedCount} orphan files.");
    }
}
