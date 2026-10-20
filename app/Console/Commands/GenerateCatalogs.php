<?php

namespace App\Console\Commands;

use App\Services\CatalogGenerationService;
use Illuminate\Console\Command;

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
        $summary = $generation->processNext();

        $this->info('Catalog generation: '.json_encode($summary, JSON_UNESCAPED_SLASHES));

        return in_array($summary['status'], ['retry', 'failed', 'lease_lost', 'renderer_not_configured', 'pdf_validator_unavailable'], true)
            ? self::FAILURE
            : self::SUCCESS;
    }
}
