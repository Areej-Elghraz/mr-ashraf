<?php

namespace App\Console\Commands;

use App\Services\CatalogGenerationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * One catalog generation attempt at most (CatalogGenerationService::processNext), then exits.
 * Meant for a direct cron entry every minute; overlapping runs are harmless (global lock +
 * fenced row leases). Uses no subprocess.
 */
class GenerateCatalogs extends Command
{
    protected $signature = 'catalogs:generate';

    protected $description = 'Generate at most one queued supplier catalog PDF (private storage).';

    public function handle(CatalogGenerationService $generation): int
    {
        // Direct cron entry (not the scheduler): skip new attempts while the application is in
        // maintenance mode (deploys / migrations). A run already in progress keeps its lease.
        if (app()->isDownForMaintenance()) {
            Log::info('catalog.skipped_maintenance', ['command' => $this->getName()]);
            $this->info('Catalog generation skipped: maintenance mode.');

            return self::SUCCESS;
        }

        $summary = $generation->processNext();

        $this->info('Catalog generation: '.json_encode($summary, JSON_UNESCAPED_SLASHES));

        return in_array($summary['status'], ['retry', 'failed', 'lease_lost', 'renderer_not_configured', 'pdf_validator_unavailable', CatalogGenerationService::IMAGE_LIBRARY_UNAVAILABLE], true)
            ? self::FAILURE
            : self::SUCCESS;
    }
}
