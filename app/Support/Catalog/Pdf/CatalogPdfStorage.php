<?php

namespace App\Support\Catalog\Pdf;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Private catalog PDF files on the `catalogs` disk (never served by URL):
 *
 *   tmp/{random}.pdf.part          a render in progress (written by the HTTP client)
 *   pdfs/{supplier}/{h16}-{random}.pdf  an immutable candidate / published file
 *
 * A published path is never written again: every render gets a new unpredictable name (16 hex
 * of the content hash + 128 random bits) and is moved there with one rename on the same
 * filesystem, refusing an existing target. Paths read back from the database are accepted only
 * in exactly this form (no traversal).
 *
 * Cleanup (catalogs:clean): a file that is not referenced by supplier_catalogs.pdf_path and was
 * last modified before the grace period is deleted. The worker touches the previous PDF right
 * before replacing it, so the grace period of a replaced file starts when it stops being
 * current (a download that just started can finish).
 */
class CatalogPdfStorage
{
    private const PUBLISHED = '#^pdfs/[1-9][0-9]{0,19}/[0-9a-f]{16}-[0-9a-f]{32}\.pdf$#D';

    private const TEMPORARY = '#^tmp/[0-9a-f]{32}\.pdf\.part$#D';

    public function disk(): Filesystem
    {
        return Storage::disk((string) config('mr_ashraf.catalog.storage.disk'));
    }

    /** A new, unused temporary file path (absolute); the directory exists. */
    public function temporaryPath(): string
    {
        $relative = 'tmp/'.bin2hex(random_bytes(16)).'.pdf.part';
        $this->ensureDirectory('tmp');

        return $this->disk()->path($relative);
    }

    /**
     * Moves a validated temporary file to a new immutable path; returns the relative path.
     *
     * @throws RuntimeException when the file cannot be moved
     */
    public function publish(string $temporaryAbsolute, int $supplierId, string $contentHash): string
    {
        if (! preg_match('/^[0-9a-f]{64}$/D', $contentHash) || $supplierId <= 0) {
            throw new RuntimeException('Invalid catalog file identity.');
        }

        $directory = 'pdfs/'.$supplierId;
        $this->ensureDirectory($directory);
        $relative = $directory.'/'.substr($contentHash, 0, 16).'-'.bin2hex(random_bytes(16)).'.pdf';
        $target = $this->disk()->path($relative);

        if (file_exists($target)) {
            throw new RuntimeException('Could not store the catalog PDF.');
        }
        if (! @rename($temporaryAbsolute, $target)) {
            // catalogs:clean may have removed the (empty) directory in between: once more.
            $this->ensureDirectory($directory);
            if (! is_file($temporaryAbsolute) || file_exists($target) || ! @rename($temporaryAbsolute, $target)) {
                throw new RuntimeException('Could not store the catalog PDF.');
            }
        }

        return $relative;
    }

    public static function isPublishedPath(?string $relative): bool
    {
        return $relative !== null && preg_match(self::PUBLISHED, $relative) === 1;
    }

    /** Absolute path of a published file, or null when the path is not one of ours or the file is gone. */
    public function absolutePath(?string $relative): ?string
    {
        if (! self::isPublishedPath($relative)) {
            return null;
        }
        $path = $this->disk()->path($relative);

        return is_file($path) ? $path : null;
    }

    /** Restarts the grace period of a file that is about to stop being current. */
    public function touch(?string $relative): void
    {
        if (($path = $this->absolutePath($relative)) !== null) {
            @touch($path);
        }
    }

    public function delete(?string $relative): void
    {
        if (($path = $this->absolutePath($relative)) !== null) {
            @unlink($path);
        }
    }

    /**
     * Deletes unreferenced files older than the grace period (published-path and temp-file names
     * only; anything else is left alone and counted as `ignored`).
     *
     * @param  array<string, true>  $referenced  relative paths currently in supplier_catalogs.pdf_path
     * @return array{deleted_pdfs: int, deleted_tmp: int, kept_referenced: int, kept_recent: int, ignored: int}
     */
    public function clean(array $referenced, int $now): array
    {
        $cutoff = $now - max(0, (int) config('mr_ashraf.catalog.storage.grace_minutes')) * 60;
        $report = ['deleted_pdfs' => 0, 'deleted_tmp' => 0, 'kept_referenced' => 0, 'kept_recent' => 0, 'ignored' => 0];
        $disk = $this->disk();

        foreach ($disk->allFiles() as $relative) {
            $relative = str_replace('\\', '/', $relative);
            $temporary = preg_match(self::TEMPORARY, $relative) === 1;
            if (! $temporary && ! self::isPublishedPath($relative)) {
                $report['ignored']++;

                continue;
            }
            if (isset($referenced[$relative])) {
                $report['kept_referenced']++;

                continue;
            }

            $path = $disk->path($relative);
            clearstatcache(true, $path);
            $mtime = @filemtime($path);
            if ($mtime === false || $mtime >= $cutoff) {
                $report['kept_recent']++;

                continue;
            }
            if (@unlink($path)) {
                $report[$temporary ? 'deleted_tmp' : 'deleted_pdfs']++;
            }
        }

        foreach ($disk->directories('pdfs') as $directory) {
            if ($disk->allFiles($directory) === []) {
                @rmdir($disk->path($directory));
            }
        }

        return $report;
    }

    private function ensureDirectory(string $relative): void
    {
        $path = $this->disk()->path($relative);
        if (! is_dir($path) && ! @mkdir($path, 0775, true) && ! is_dir($path)) {
            throw new RuntimeException('The catalog storage is not writable.');
        }
    }
}
