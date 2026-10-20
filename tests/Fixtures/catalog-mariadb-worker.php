<?php

use App\Services\CatalogGenerationService;
use App\Support\Catalog\Pdf\CatalogPdfInspector;
use App\Support\Catalog\Pdf\CatalogPdfRenderer;
use App\Support\Catalog\Pdf\FpdiPdfInspector;
use App\Support\Catalog\Pdf\PdfRenderResult;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Support\MariaDbGate;
use Tests\Support\MinimalPdf;

/*
 * Worker process for CatalogGenerationMariaDbTest (opt-in, isolated MariaDB scratch instance only):
 *   php catalog-mariadb-worker.php <resultFile> <startAtUnixSeconds> <maxRuns> <renderDelayMs>
 * Boots the application from the environment, passes MariaDbGate, waits for the shared start time,
 * then calls CatalogGenerationService::processNext() up to <maxRuns> times. Rendering is a local
 * stub (no HTTP: stray requests are refused) that waits <renderDelayMs> to make workers overlap;
 * PDFs are validated by the real FPDI parser. Writes one JSON result file:
 * {pid, runs: [summaries], events: [catalog.* log events], peak_bytes}. Hard limit: 30 s.
 */

set_time_limit(30);
[, $resultFile, $startAt, $maxRuns, $delayMs] = $argv;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

MariaDbGate::assert();

$disks = (string) getenv('WORKER_DISK_ROOT');
if ($disks === '' || ! is_dir($disks)) {
    fwrite(STDERR, "WORKER_DISK_ROOT missing\n");
    exit(2);
}
config([
    'mr_ashraf.catalog.enabled' => true,
    // Only so that configured() is true; the renderer below is a stub and HTTP is blocked.
    'services.cloudflare_browser_run.account_id' => 'stub-account',
    'services.cloudflare_browser_run.token' => 'stub-token',
    'mr_ashraf.catalog.renderer.min_interval_seconds' => 0,
    'filesystems.disks.public.root' => $disks.'/public',
    'filesystems.disks.local.root' => $disks.'/local',
    'filesystems.disks.catalogs.root' => $disks.'/catalogs',
]);
Http::preventStrayRequests();

app()->instance(CatalogPdfInspector::class, new FpdiPdfInspector);
app()->instance(CatalogPdfRenderer::class, new class((int) $delayMs) implements CatalogPdfRenderer
{
    public function __construct(private int $delayMs) {}

    public function configured(): bool
    {
        return true;
    }

    public function render(string $html, string $targetPath): PdfRenderResult
    {
        usleep($this->delayMs * 1000);
        file_put_contents($targetPath, MinimalPdf::pages(substr_count($html, '<section class="catalog-page '), MinimalPdf::CHROME_A4));

        return new PdfRenderResult(PdfRenderResult::OK, 'ok', 200, browserMs: 100, durationMs: $this->delayMs);
    }
});

$events = [];
Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$events) {
    if (str_starts_with($event->message, 'catalog.')) {
        $events[] = [
            'message' => $event->message,
            'context' => array_intersect_key($event->context, array_flip(['supplier_id', 'lease_token', 'attempt', 'code', 'failed'])),
            'at' => microtime(true),
        ];
    }
});

while (microtime(true) < (float) $startAt) {
    usleep(5000);
}

$runs = [];
$deadline = microtime(true) + 25;
for ($i = 0; $i < (int) $maxRuns && microtime(true) < $deadline; $i++) {
    $summary = app(CatalogGenerationService::class)->processNext();
    $runs[] = $summary;
    if (in_array($summary['status'], ['nothing_to_do', 'busy'], true)) {
        break;
    }
}

file_put_contents($resultFile, json_encode([
    'pid' => getmypid(),
    'runs' => $runs,
    'events' => $events,
    'peak_bytes' => memory_get_peak_usage(true),
], JSON_UNESCAPED_SLASHES));
