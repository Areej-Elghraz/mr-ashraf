<?php

namespace App\Console\Commands;

use App\Models\About;
use App\Models\Category;
use App\Models\Hero;
use App\Models\ProductImage;
use App\Models\Supplier;
use App\Support\ImageStorage;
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
        $disk = Storage::disk(ImageStorage::DISK);

        $this->info("Starting orphan file cleanup. Grace period: {$graceHours} hours.");

        // Soft-deleted rows keep their files until force delete, so they count as in use.
        $allInUseImages = collect()
            ->merge(Category::withTrashed()->whereNotNull('image')->pluck('image'))
            ->merge(Supplier::withTrashed()->whereNotNull('logo')->pluck('logo'))
            ->merge(Supplier::withTrashed()->whereNotNull('cover')->pluck('cover'))
            ->merge(Supplier::withTrashed()->whereNotNull('catalog_cover')->pluck('catalog_cover'))
            ->merge(Category::withTrashed()->whereNotNull('catalog_cover')->pluck('catalog_cover'))
            ->merge(ProductImage::query()->pluck('path'))
            ->merge(About::query()->whereNotNull('image')->pluck('image'))
            ->merge(Hero::query()->whereNotNull('image')->pluck('image'))
            ->flip();

        $deletedCount = 0;

        foreach (ImageStorage::directories() as $dir) {
            if (! $disk->exists($dir)) {
                continue;
            }

            // Recursive: covers nested legacy paths such as products/{id}/...
            foreach ($disk->allFiles($dir) as $file) {
                if ($allInUseImages->has($file)) {
                    continue;
                }

                $fileAgeHours = Carbon::createFromTimestamp($disk->lastModified($file))->diffInHours(now());

                if ($fileAgeHours >= $graceHours) {
                    $disk->delete($file);
                    $this->line("Deleted orphan file: {$file}");
                    $deletedCount++;
                }
            }
        }

        $this->info("Cleanup completed. Deleted {$deletedCount} orphan files.");
    }
}
