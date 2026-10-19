<?php

namespace App\Console\Commands;

use App\Support\Catalog\CatalogPlanner;
use App\Support\Catalog\CatalogReadiness;
use App\Support\Catalog\Content\CatalogContentFingerprint;
use App\Support\Catalog\Html\CatalogHtmlBuilder;
use App\Support\Catalog\Images\ImagePreparationException;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

/**
 * Local HTML-only preview of a supplier catalog: readiness + snapshot (read-only transaction),
 * planner, HTML builder, then writes the HTML file. No PDF, no Cloudflare, no database writes
 * (only image derivatives are written to the private cache). --force renders while the catalog is
 * disabled, and is refused in production; it never bypasses readiness or image safety checks.
 */
class CatalogPreviewHtml extends Command
{
    protected $signature = 'catalog:preview-html {supplier : Supplier id} {--out= : Output file (default storage/app/private/catalog-preview/supplier-{id}.html)} {--at= : Evaluation time (ISO 8601), default now} {--force : Render although CATALOG_ENABLED=false (not in production)}';

    protected $description = 'Write a local HTML preview of a supplier catalog (no PDF, no Cloudflare, read-only database access).';

    public function handle(CatalogReadiness $readiness, CatalogPlanner $planner, CatalogHtmlBuilder $builder, CatalogContentFingerprint $fingerprint): int
    {
        if ($this->option('force') && app()->environment('production')) {
            $this->error('--force is not available in production.');

            return self::FAILURE;
        }

        $enabled = (bool) config('mr_ashraf.catalog.enabled');
        if (! $enabled && ! $this->option('force')) {
            $this->error('The catalog is disabled (CATALOG_ENABLED=false). Use --force outside production for a local preview.');

            return self::FAILURE;
        }

        $at = $this->evaluationTime($this->option('at'));
        if ($at === null) {
            $this->error('Invalid --at value: expected an ISO 8601 date-time, e.g. 2026-10-19T12:00:00+03:00.');

            return self::FAILURE;
        }
        $supplierId = (int) $this->argument('supplier');

        config(['mr_ashraf.catalog.enabled' => true]);
        try {
            $result = $readiness->evaluate($supplierId, $at);
        } finally {
            config(['mr_ashraf.catalog.enabled' => $enabled]);
        }

        if (! $result->available) {
            $this->error('Catalog not available: '.implode(', ', $result->reasons));
            foreach ($result->missingParentCovers as $category) {
                $this->line("  missing catalog cover: category {$category['id']}");
            }
            foreach ($result->missingFiles as $file) {
                $this->line("  missing file: {$file['context']}");
            }
            foreach ($result->invalidPaths as $file) {
                $this->line("  invalid image path: {$file['context']}");
            }

            return self::FAILURE;
        }

        try {
            $plan = $planner->plan($result->snapshot);
            $key = $fingerprint->key($result->snapshot, $plan);
            $html = $builder->build($plan);
        } catch (ImagePreparationException $e) {
            $this->error("Image {$e->reason}: {$e->path}");

            return self::FAILURE;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $out = (string) ($this->option('out') ?: storage_path("app/private/catalog-preview/supplier-{$supplierId}.html"));
        if (! $this->write($out, $html->html)) {
            $this->error("Could not write {$out}.");

            return self::FAILURE;
        }

        foreach (array_merge($result->warnings, $html->warnings) as $warning) {
            $this->warn("  warning: {$warning['context']} ({$warning['path']})");
        }
        $this->info(sprintf('Wrote %s: %d pages, %d images, %.2f MB HTML, peak memory %.1f MB.', $out, $html->pageCount, $html->imageCount, $html->bytes() / 1048576, memory_get_peak_usage(true) / 1048576));
        $this->line("Content key: {$key->hash} (schema {$key->schema}, supplier {$key->supplierId})");
        $this->line('Valid until: '.($key->validUntil?->setTimezone((string) config('mr_ashraf.catalog.timezone'))->toIso8601String() ?? '-')
            .' (upper bound only: database or file changes can make it stale earlier)');

        return self::SUCCESS;
    }

    /** ISO 8601 date or date-time (calendar-valid), default now; null when invalid. */
    private function evaluationTime(mixed $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return CarbonImmutable::now();
        }

        $value = (string) $value;
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})([T ]\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:?\d{2})?)?$/', $value, $m)
            || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    /** Writes the whole file or nothing: temp file in the same directory, then rename. */
    private function write(string $out, string $html): bool
    {
        $dir = dirname($out);
        if (is_dir($out) || (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir))) {
            return false;
        }

        $tmp = $out.'.tmp-'.getmypid().'-'.bin2hex(random_bytes(4));
        try {
            return @file_put_contents($tmp, $html) === strlen($html) && @rename($tmp, $out);
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }
}
