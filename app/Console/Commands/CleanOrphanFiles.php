<?php

namespace App\Console\Commands;

use App\Services\OrphanImageCleaner;
use Illuminate\Console\Command;

/**
 * Safe orphan image cleanup (OrphanImageCleaner): unreferenced public images at least 24 hours
 * old are moved to a private quarantine and purged after its retention. Disabled by default
 * (ORPHAN_CLEANUP_ENABLED); --dry-run works while disabled and changes nothing. The first real
 * run, and any run beyond the candidate ratio, needs --approve with the fingerprint of a
 * dry-run of exactly the same selection.
 */
class CleanOrphanFiles extends Command
{
    protected $signature = 'files:clean-orphans
        {--dry-run : Report what would happen; no lock, no move, no purge, no state write}
        {--approve= : Fingerprint printed by a dry-run of exactly this selection (first run / candidate anomaly)}';

    protected $description = 'Quarantine unreferenced public images (24 h minimum age) and purge expired quarantine batches.';

    public function handle(OrphanImageCleaner $cleaner): int
    {
        $approval = $this->option('approve');
        $report = $cleaner->run((bool) $this->option('dry-run'), is_string($approval) && $approval !== '' ? $approval : null);

        $this->line(json_encode(
            array_diff_key($report, ['selection' => true, 'missing_references' => true]),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ));

        if ($report['dry_run']) {
            foreach ($report['selection'] ?? [] as $path) {
                $this->line("would quarantine: {$path}");
            }
            foreach ($report['missing_references'] ?? [] as $path) {
                $this->line("referenced but missing: {$path}");
            }
            if (isset($report['fingerprint'])) {
                $this->info("Fingerprint: {$report['fingerprint']}");
            }
        }

        return in_array($report['status'], ['ok', 'dry_run'], true) ? self::SUCCESS : self::FAILURE;
    }
}
