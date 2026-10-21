<?php

namespace App\Console\Commands;

use App\Services\OrphanImageCleaner;
use Illuminate\Console\Command;

/**
 * Moves quarantined images (files:clean-orphans) back to their original public paths. Never
 * overwrites an existing file and never deletes anything; allowed while cleanup is disabled.
 */
class RestoreQuarantinedFiles extends Command
{
    protected $signature = 'files:restore-quarantine
        {batch : Batch directory name under storage/app/private/orphan-quarantine}
        {--path=* : Original path(s) to restore; omitted = the whole batch}
        {--dry-run : Report what would be restored; nothing is moved}';

    protected $description = 'Restore quarantined orphan images to their original public paths (no overwrite).';

    public function handle(OrphanImageCleaner $cleaner): int
    {
        $report = $cleaner->restore((string) $this->argument('batch'), array_values((array) $this->option('path')), (bool) $this->option('dry-run'));

        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return $report['status'] === 'ok' ? self::SUCCESS : self::FAILURE;
    }
}
