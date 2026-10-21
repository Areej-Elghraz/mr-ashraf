<?php

namespace Tests\Support;

use App\Services\OrphanImageCleaner;
use App\Support\Catalog\CatalogImagePath;
use App\Support\ImageStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Runs files:clean-orphans the way an operator does (enabled, dry-run, then the approved run with
 * its fingerprint) on faked `public` and `local` disks, so no real file is ever touched.
 */
trait RunsOrphanCleanup
{
    /** @var list<string> directory links created by a test (removed before the disks are reset) */
    private array $orphanCleanupLinks = [];

    protected function fakeOrphanCleanupDisks(): void
    {
        Storage::fake('public');
        Storage::fake('local');
    }

    /**
     * A directory link at $link pointing to $target (both absolute, inside faked disks): a
     * symlink, or on Windows (where symlinks need a privilege) a directory junction.
     * False when neither can be created.
     */
    protected function makeDirectoryLink(string $target, string $link): bool
    {
        $link = str_replace('/', DIRECTORY_SEPARATOR, $link);
        $target = str_replace('/', DIRECTORY_SEPARATOR, $target);
        $created = @symlink($target, $link);
        if (! $created && PHP_OS_FAMILY === 'Windows') {
            exec('cmd /c mklink /J "'.$link.'" "'.$target.'"', $output, $code);
            $created = $code === 0;
        }
        if ($created) {
            $this->orphanCleanupLinks[] = $link;
        }

        return $created;
    }

    /**
     * Removes the links only (a junction is removed with rmdir, never through its target). PHP
     * reports a Windows junction as neither a link nor a directory (file_exists only), and
     * Storage::fake cannot delete it, so it must be removed here.
     */
    protected function removeDirectoryLinks(): void
    {
        foreach ($this->orphanCleanupLinks as $link) {
            if (file_exists($link) || is_link($link)) {
                PHP_OS_FAMILY === 'Windows' ? @rmdir($link) : @unlink($link);
            }
        }
        $this->orphanCleanupLinks = [];
    }

    /**
     * Factories store image paths without files; create the referenced files so the missing-
     * reference checks see a consistent installation.
     */
    protected function materializeReferencedFiles(): void
    {
        $disk = Storage::disk('public');
        foreach (ImageStorage::referenceColumns() as [$table, $column]) {
            foreach (DB::table($table)->whereNotNull($column)->pluck($column) as $path) {
                if (CatalogImagePath::isAllowed((string) $path) && ! $disk->exists($path)) {
                    $disk->put($path, 'referenced');
                }
            }
        }
    }

    /**
     * Enabled, referenced files present, $hours later: dry-run, then the approved real run.
     *
     * @return array<string, mixed> the real run report
     */
    protected function runApprovedOrphanCleanup(int $hours = 25): array
    {
        config(['mr_ashraf.orphan_cleanup.enabled' => true]);
        Storage::fake('local');
        $this->materializeReferencedFiles();
        $this->travel($hours)->hours();

        $cleaner = app(OrphanImageCleaner::class);
        $preview = $cleaner->run(dryRun: true);

        return $cleaner->run(approval: $preview['fingerprint'] ?? 'missing');
    }
}
