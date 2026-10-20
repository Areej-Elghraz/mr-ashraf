<?php

namespace App\Support\Catalog\Pdf;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use JsonException;
use Throwable;

/**
 * Cloudflare Browser Run REST `/pdf` (the request validated in S1): the catalog HTML is sent
 * inline (all images are data URIs, nothing is fetched), A4 page size from the CSS, backgrounds
 * printed. Exactly one request per call, no automatic retry, no redirect.
 *
 * The response body is streamed to the target file (never held in memory); a body larger than
 * catalog.storage.max_pdf_bytes aborts the transfer. Error bodies are read only for Cloudflare's
 * numeric error code. Cloudflare does not keep the PDF for us: the file written here is the only
 * copy. The options below are part of CatalogAssetFingerprint::RENDERER — bump it when they change.
 */
class CloudflarePdfRenderer implements CatalogPdfRenderer
{
    private const ENDPOINT = 'https://api.cloudflare.com/client/v4/accounts/%s/browser-run/pdf';

    /** JSON escaping on top of the HTML limit (CatalogHtmlBuilder enforces max_html_bytes). */
    private const PAYLOAD_OVERHEAD_BYTES = 4 * 1024 * 1024;

    private const ERROR_BODY_BYTES = 8192;

    public function configured(): bool
    {
        return trim((string) config('services.cloudflare_browser_run.account_id')) !== ''
            && trim((string) config('services.cloudflare_browser_run.token')) !== '';
    }

    public function render(string $html, string $targetPath): PdfRenderResult
    {
        try {
            $payload = json_encode([
                'html' => $html,
                'viewport' => ['width' => 794, 'height' => 1123],
                'gotoOptions' => ['waitUntil' => 'networkidle0', 'timeout' => 45000],
                'pdfOptions' => ['preferCSSPageSize' => true, 'printBackground' => true],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return new PdfRenderResult(PdfRenderResult::PERMANENT, 'payload_encoding', sent: false);
        }
        unset($html);

        if (strlen($payload) > (int) config('mr_ashraf.catalog.max_html_bytes') + self::PAYLOAD_OVERHEAD_BYTES) {
            return new PdfRenderResult(PdfRenderResult::PERMANENT, 'payload_too_large', sent: false);
        }

        $maxBytes = (int) config('mr_ashraf.catalog.storage.max_pdf_bytes');
        $oversized = false;
        $renderer = config('mr_ashraf.catalog.renderer');

        // Only the HTTP exchange: an upper bound of the browser time it can have used.
        $started = hrtime(true);
        $elapsed = static fn (): int => (int) ceil((hrtime(true) - $started) / 1e6);

        try {
            $response = Http::withToken((string) config('services.cloudflare_browser_run.token'))
                ->accept('application/pdf')
                ->withBody($payload, 'application/json')
                ->withoutRedirecting()
                ->connectTimeout((int) $renderer['connect_timeout'])
                ->timeout((int) $renderer['timeout'])
                ->sink($targetPath)
                ->withOptions(['progress' => function ($downloadTotal, $downloaded) use ($maxBytes, &$oversized) {
                    if ($downloadTotal > $maxBytes || $downloaded > $maxBytes) {
                        $oversized = true;
                        throw new PdfValidationException(PdfValidationException::TOO_LARGE);
                    }
                }])
                ->post($this->endpoint());
        } catch (ConnectionException $e) {
            if ($oversized) {
                return new PdfRenderResult(PdfRenderResult::PERMANENT, PdfValidationException::TOO_LARGE, durationMs: $elapsed());
            }

            return new PdfRenderResult(PdfRenderResult::TRANSIENT, $this->transportCode($e), durationMs: $elapsed());
        } catch (Throwable) {
            return new PdfRenderResult($oversized ? PdfRenderResult::PERMANENT : PdfRenderResult::TRANSIENT, $oversized ? PdfValidationException::TOO_LARGE : 'exception', durationMs: $elapsed());
        } finally {
            unset($payload);
        }

        $status = $response->status();
        $browserMs = $this->intHeader($response->header('x-browser-ms-used'));
        $duration = $elapsed();

        if ($status === 200) {
            if (! str_starts_with(strtolower($response->header('Content-Type')), 'application/pdf')) {
                return new PdfRenderResult(PdfRenderResult::TRANSIENT, 'unexpected_content_type', $status, $browserMs, durationMs: $duration);
            }

            return new PdfRenderResult(PdfRenderResult::OK, 'ok', $status, $browserMs, durationMs: $duration);
        }

        $code = 'http_'.$status.$this->providerCode($targetPath);

        return match (true) {
            $status === 429 => new PdfRenderResult(PdfRenderResult::RATE_LIMITED, $code, $status, $browserMs, $this->retryAfter($response->header('Retry-After')), $duration),
            $status === 401 || $status === 403 => new PdfRenderResult(PdfRenderResult::AUTH, $code, $status, $browserMs, durationMs: $duration),
            $status === 408 || $status >= 500 || $status < 400 => new PdfRenderResult(PdfRenderResult::TRANSIENT, $code, $status, $browserMs, durationMs: $duration),
            default => new PdfRenderResult(PdfRenderResult::PERMANENT, $code, $status, $browserMs, durationMs: $duration),
        };
    }

    protected function endpoint(): string
    {
        return sprintf(self::ENDPOINT, rawurlencode(trim((string) config('services.cloudflare_browser_run.account_id'))));
    }

    private function transportCode(ConnectionException $e): string
    {
        return preg_match('/cURL error (\d+)/', $e->getMessage(), $match) ? 'network:'.$match[1] : 'network';
    }

    /** ":<code>" of the first Cloudflare error in a JSON error body (written to the sink), or "". */
    private function providerCode(string $targetPath): string
    {
        $body = @file_get_contents($targetPath, false, null, 0, self::ERROR_BODY_BYTES);
        $json = is_string($body) ? json_decode($body, true) : null;
        $code = is_array($json) ? ($json['errors'][0]['code'] ?? null) : null;

        return is_int($code) ? ':'.$code : '';
    }

    private function intHeader(string $value): ?int
    {
        return preg_match('/^\s*(\d{1,9})(\.\d+)?\s*$/', $value, $match) ? (int) $match[1] : null;
    }

    /** Retry-After as seconds (delta or HTTP date), 1..3600; null when absent or unreadable. */
    private function retryAfter(string $value): ?int
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{1,9}$/', $value)) {
            return max(1, min(3600, (int) $value));
        }

        try {
            $seconds = (int) ceil(CarbonImmutable::now()->diffInSeconds(CarbonImmutable::parse($value), false));
        } catch (Throwable) {
            return null;
        }

        return max(1, min(3600, $seconds));
    }
}
