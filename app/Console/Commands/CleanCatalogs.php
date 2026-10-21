<?php

namespace App\Console\Commands;

use App\Support\Catalog\Images\CatalogImageCache;
use App\Support\Catalog\Pdf\CatalogPdfStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Deletes catalog PDFs no longer referenced by supplier_catalogs and abandoned temp files, both
 * only after the grace period (catalog.storage.grace_minutes), then prunes the image derivative
 * cache (CatalogImageCache::prune: TTL, budget, recent entries protected).
 */
class CleanCatalogs extends Command
{
    protected $signature = 'catalogs:clean';

    protected $description = 'Remove unreferenced catalog PDFs and temp files, and prune the catalog image cache.';

    public function handle(CatalogPdfStorage $storage, CatalogImageCache $images): int
    {
        // Direct cron entry: never clean while in maintenance mode (a migration may be changing
        // supplier_catalogs, so the referenced set could be incomplete).
        if (app()->isDownForMaintenance()) {
            Log::info('catalog.skipped_maintenance', ['command' => $this->getName()]);
            $this->info('Catalog cleanup skipped: maintenance mode.');

            return self::SUCCESS;
        }

        // Read before listing the files: a file published after this read is younger than the grace period.
        $referenced = array_fill_keys(
            DB::table('supplier_catalogs')->whereNotNull('pdf_path')->pluck('pdf_path')->all(),
            true,
        );

        $pdfs = $storage->clean($referenced, time());
        $cache = $images->prune();

        Log::info('catalog.cleanup', ['pdfs' => $pdfs, 'image_cache' => $cache]);
        $this->info('Catalog PDFs: '.json_encode($pdfs));
        $this->info('Image cache: '.json_encode($cache));

        return self::SUCCESS;
    }
}
