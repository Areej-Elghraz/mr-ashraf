<?php

namespace App\Support\Storage;

use App\Support\Catalog\CatalogImagePath;
use FilesystemIterator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

/**
 * Private quarantine of orphan public images (files:clean-orphans) on the `local` disk:
 *
 *   orphan-quarantine/state.json                          first approved run + environment owner hash
 *   orphan-quarantine/{Ymd}-{His}-{hex16}/manifest.json   one batch: the moved entries and their identities
 *   orphan-quarantine/{Ymd}-{His}-{hex16}/{original path} a quarantined file (moved by rename)
 *
 * The public root additionally carries OWNER_MARKER (the same owner hash), so a second
 * environment pointed at this PUBLIC storage is detected. It must live in the storage it
 * protects: a marker in private storage would not be seen by an environment that shares only
 * the public storage. The hash is keyed with APP_KEY, so the (possibly web-served) marker
 * reveals nothing. This class decides nothing about WHAT to
 * move or purge (OrphanImageCleaner does); it lays out batches, validates and atomically writes
 * manifests and state, and performs contained, identity-checked filesystem operations. A batch's
 * age comes from its name (rename keeps the original file times).
 */
final class OrphanQuarantine
{
    public const DIRECTORY = 'orphan-quarantine';

    public const MANIFEST = 'manifest.json';

    public const STATE = 'state.json';

    public const OWNER_MARKER = '.orphan-cleanup-owner';

    private const BATCH = '/^(\d{8}-\d{6})-[0-9a-f]{16}$/D';

    private const TEMPORARY = '/\.tmp-[0-9a-f]{16}$/D';

    private const HASH = '/^[0-9a-f]{64}$/D';

    /** Real path of the quarantine root (the configured path while it does not exist yet). */
    public function root(): string
    {
        $configured = $this->configuredRoot();
        $real = realpath($configured);

        return self::normalize($real !== false ? $real : $configured);
    }

    /** The existing directory whose device the quarantine uses (the root, or the local disk root before it exists). */
    public function deviceAnchor(): string
    {
        return is_dir($this->root()) ? $this->root() : self::normalize(rtrim(Storage::disk('local')->path(''), '/\\'));
    }

    /** False when the root exists but is a symlink or not a directory. */
    public function rootIsUsable(): bool
    {
        $configured = $this->configuredRoot();

        return ! is_link($configured) && (! file_exists($configured) || is_dir($configured));
    }

    private function configuredRoot(): string
    {
        return self::normalize(Storage::disk('local')->path(self::DIRECTORY));
    }

    public function ensureRoot(): bool
    {
        $root = $this->root();

        return is_dir($root) || @mkdir($root, 0775, true) || is_dir($root);
    }

    // ---------------------------------------------------------------- State and owner marker

    /** @return array{status: 'missing'|'invalid'|'ok', owner?: string, initialized_at?: string} */
    public function state(): array
    {
        $path = $this->root().'/'.self::STATE;
        if (! file_exists($path) && ! is_link($path)) {
            return ['status' => 'missing'];
        }

        $data = is_link($path) ? null : json_decode((string) @file_get_contents($path), true);
        if (! is_array($data) || ($data['version'] ?? null) !== 1 || ! is_string($data['owner'] ?? null)
            || ! preg_match(self::HASH, $data['owner']) || ! is_string($data['initialized_at'] ?? null)) {
            return ['status' => 'invalid'];
        }

        return ['status' => 'ok', 'owner' => $data['owner'], 'initialized_at' => $data['initialized_at']];
    }

    public function writeState(string $owner, int $now): bool
    {
        return $this->ensureRoot() && self::writeAtomically($this->root().'/'.self::STATE, json_encode([
            'version' => 1,
            'initialized_at' => Carbon::createFromTimestamp($now, 'UTC')->toIso8601ZuluString(),
            'owner' => $owner,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /** @return array{status: 'missing'|'invalid'|'ok', owner?: string} */
    public function ownerMarker(string $publicRoot): array
    {
        $path = $publicRoot.'/'.self::OWNER_MARKER;
        if (! file_exists($path) && ! is_link($path)) {
            return ['status' => 'missing'];
        }

        $owner = is_link($path) ? '' : trim((string) @file_get_contents($path, false, null, 0, 128));

        return preg_match(self::HASH, $owner) ? ['status' => 'ok', 'owner' => $owner] : ['status' => 'invalid'];
    }

    public function writeOwnerMarker(string $publicRoot, string $owner): bool
    {
        return self::writeAtomically($publicRoot.'/'.self::OWNER_MARKER, $owner."\n");
    }

    // ---------------------------------------------------------------- Batches and manifests

    /** @return list<string> batch names, oldest first (anything else in the root is ignored) */
    public function batches(): array
    {
        $names = [];
        foreach (@scandir($this->root()) ?: [] as $name) {
            $path = $this->root().'/'.$name;
            if (preg_match(self::BATCH, $name) && is_dir($path) && ! is_link($path)) {
                $names[] = $name;
            }
        }
        sort($names);

        return $names;
    }

    public static function isBatchName(string $name): bool
    {
        return preg_match(self::BATCH, $name) === 1;
    }

    /** UTC creation time encoded in the batch name. */
    public static function batchCreatedAt(string $name): ?int
    {
        if (! preg_match(self::BATCH, $name, $match)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Ymd-His', $match[1], 'UTC')->getTimestamp();
        } catch (Throwable) {
            return null;
        }
    }

    public function batchPath(string $batch): string
    {
        return $this->root().'/'.$batch;
    }

    public function createBatch(int $now): ?string
    {
        if (! $this->ensureRoot()) {
            return null;
        }

        $name = Carbon::createFromTimestamp($now, 'UTC')->format('Ymd-His').'-'.bin2hex(random_bytes(8));

        return @mkdir($this->batchPath($name), 0775) ? $name : null;
    }

    /**
     * @param  list<array{path: string, size: int, inode: int, mtime: int, ctime: int}>  $entries
     */
    public function writeManifest(string $batch, string $runId, int $createdAt, string $status, array $entries): bool
    {
        return self::writeAtomically($this->batchPath($batch).'/'.self::MANIFEST, json_encode([
            'version' => 1,
            'run_id' => $runId,
            'created_at' => Carbon::createFromTimestamp($createdAt, 'UTC')->toIso8601ZuluString(),
            'status' => $status,
            'entries' => array_values($entries),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /**
     * The validated manifest, or null when it is missing, a symlink, unparsable or does not match
     * the schema (such a batch is never purged automatically).
     *
     * @return array{run_id: string, status: string, entries: list<array{path: string, size: int, inode: int, mtime: int, ctime: int}>}|null
     */
    public function readManifest(string $batch): ?array
    {
        $path = $this->batchPath($batch).'/'.self::MANIFEST;
        if (is_link($path) || ! is_file($path)) {
            return null;
        }

        $data = json_decode((string) @file_get_contents($path), true);
        if (! is_array($data) || ($data['version'] ?? null) !== 1 || ! is_string($data['run_id'] ?? null)
            || ! in_array($data['status'] ?? null, ['pending', 'complete'], true) || ! is_array($data['entries'] ?? null)
            || ! array_is_list($data['entries'])) {
            return null;
        }

        $seen = [];
        foreach ($data['entries'] as $entry) {
            if (! is_array($entry) || ! is_string($entry['path'] ?? null) || ! CatalogImagePath::isAllowed($entry['path'])
                || isset($seen[$entry['path']])) {
                return null;
            }
            foreach (['size', 'inode', 'mtime', 'ctime'] as $key) {
                if (! is_int($entry[$key] ?? null) || $entry[$key] < 0) {
                    return null;
                }
            }
            $seen[$entry['path']] = true;
        }

        return ['run_id' => $data['run_id'], 'status' => $data['status'], 'entries' => $data['entries']];
    }

    /**
     * Regular files inside a batch (relative to it), our own temporary manifests, and whether
     * anything unexpected (a symlink or special file) is present. Never follows symlinks.
     *
     * @return array{files: array<string, true>, temporary: list<string>, unsafe: bool}
     */
    public function inventory(string $batch): array
    {
        $base = $this->batchPath($batch);
        $result = ['files' => [], 'temporary' => [], 'unsafe' => false];

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS),
                RecursiveIteratorIterator::SELF_FIRST,
            );
            foreach ($iterator as $info) {
                $relative = substr(self::normalize($info->getPathname()), strlen($base) + 1);
                if ($info->isLink()) {
                    $result['unsafe'] = true;
                } elseif ($info->isDir()) {
                    continue;
                } elseif (! $info->isFile()) {
                    $result['unsafe'] = true;
                } elseif ($relative === self::MANIFEST) {
                    continue;
                } elseif (! str_contains($relative, '/') && preg_match(self::TEMPORARY, $relative) && str_starts_with($relative, self::MANIFEST)) {
                    $result['temporary'][] = $relative;
                } else {
                    $result['files'][$relative] = true;
                }
            }
        } catch (Throwable) {
            $result['unsafe'] = true;
        }

        return $result;
    }

    /** Removes our own leftover temporary manifest files of a batch (never anything else). */
    public function removeTemporaryFiles(string $batch, array $temporary): void
    {
        foreach ($temporary as $name) {
            $path = $this->batchPath($batch).'/'.$name;
            if (preg_match(self::TEMPORARY, $name) && ! is_link($path) && is_file($path)) {
                @unlink($path);
            }
        }
    }

    /** Deletes the manifest and the then-empty directories of a batch (rmdir only removes empty ones). */
    public function removeBatch(string $batch): bool
    {
        $base = $this->batchPath($batch);
        $manifest = $base.'/'.self::MANIFEST;
        if (is_file($manifest) && ! is_link($manifest)) {
            @unlink($manifest);
        }

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($iterator as $info) {
                if ($info->isDir() && ! $info->isLink()) {
                    @rmdir($info->getPathname());
                }
            }
        } catch (Throwable) {
        }

        return @rmdir($base);
    }

    // ---------------------------------------------------------------- Contained file operations

    /**
     * Identity of a regular file (lstat: a symlink is never followed), or null.
     *
     * @return array{size: int, inode: int, mtime: int, ctime: int}|null
     */
    public static function identity(string $absolute): ?array
    {
        clearstatcache(true, $absolute);
        $stat = @lstat($absolute);
        if ($stat === false || ($stat['mode'] & 0170000) !== 0100000) {
            return null;
        }

        return ['size' => (int) $stat['size'], 'inode' => (int) $stat['ino'], 'mtime' => (int) $stat['mtime'], 'ctime' => (int) $stat['ctime']];
    }

    /** True when the real path of $absolute is exactly $expected (no symlinked component). */
    public static function resolvesTo(string $absolute, string $expected): bool
    {
        $real = realpath($absolute);

        return $real !== false && self::normalize($real) === $expected;
    }

    /**
     * Moves a public file into a batch at its original relative path. The batch is a fresh,
     * private directory used only under the cleanup lock, so the existence check before the
     * rename cannot race with another writer of the application.
     */
    public function moveIn(string $batch, string $relative, string $source): bool
    {
        $target = $this->batchPath($batch).'/'.$relative;

        if (! self::ensureContainedDirectory($this->batchPath($batch), dirname($relative)) || file_exists($target) || is_link($target)) {
            return false;
        }

        return @rename($source, $target);
    }

    /**
     * Creates $relativeDirectory below $root one segment at a time, verifying BEFORE each
     * creation that every existing segment is a real directory resolving exactly to its expected
     * path (no symlink or junction anywhere), so nothing is ever created outside $root.
     */
    public static function ensureContainedDirectory(string $root, string $relativeDirectory): bool
    {
        if (! is_dir($root) || is_link($root) || ! self::resolvesTo($root, $root)) {
            return false;
        }
        if ($relativeDirectory === '.' || $relativeDirectory === '') {
            return true;
        }

        $current = $root;
        foreach (explode('/', $relativeDirectory) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
            $current .= '/'.$segment;

            if (is_link($current)) {
                return false;
            }
            if (! file_exists($current) && ! @mkdir($current, 0775) && ! is_dir($current)) {
                return false;
            }
            if (! is_dir($current) || is_link($current) || ! self::resolvesTo($current, $current)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Permanently deletes a quarantined entry after verifying containment and identity.
     *
     * @param  array{path: string, size: int, inode: int}  $entry
     * @return 'deleted'|'missing'|'identity_mismatch'|'unsafe'|'failed'
     */
    public function deleteEntry(string $batch, array $entry): string
    {
        $path = $this->batchPath($batch).'/'.$entry['path'];
        if (! file_exists($path) && ! is_link($path)) {
            return 'missing';
        }

        $identity = self::identity($path);
        if ($identity === null || ! self::resolvesTo($path, $path)) {
            return 'unsafe';
        }
        if ($identity['inode'] !== $entry['inode'] || $identity['size'] !== $entry['size']) {
            return 'identity_mismatch';
        }

        return @unlink($path) ? 'deleted' : 'failed';
    }

    /**
     * Moves a quarantined entry back to its original public path without ever overwriting.
     *
     * No-clobber: rename() replaces an existing target on POSIX, so the file is first
     * hard-linked to the target — link() fails atomically when the target exists, even when it
     * appeared a moment ago — and only then unlinked from the quarantine. Without link() (disabled
     * or unsupported by the filesystem) nothing is moved ('no_clobber_unavailable'); restore by
     * hand with `mv -n`. If the quarantine name cannot be removed afterwards, both names point to
     * the same file ('restored_copy_kept'; the entry stays listed, a later purge only removes
     * that second name).
     *
     * @param  array{path: string, size: int, inode: int}  $entry
     * @return 'restored'|'restored_copy_kept'|'missing'|'identity_mismatch'|'unsafe'|'exists'|'failed'|'no_clobber_unavailable'
     */
    public function restoreEntry(string $batch, array $entry, string $publicRoot): string
    {
        $source = $this->batchPath($batch).'/'.$entry['path'];
        if (! file_exists($source) && ! is_link($source)) {
            return 'missing';
        }

        $identity = self::identity($source);
        if ($identity === null || ! self::resolvesTo($source, $source)) {
            return 'unsafe';
        }
        if ($identity['inode'] !== $entry['inode'] || $identity['size'] !== $entry['size']) {
            return 'identity_mismatch';
        }
        if (! function_exists('link')) {
            return 'no_clobber_unavailable';
        }

        // Containment is verified before any directory is created.
        if (! self::ensureContainedDirectory($publicRoot, dirname($entry['path']))) {
            return 'unsafe';
        }

        $target = $publicRoot.'/'.$entry['path'];
        if (! @link($source, $target)) {
            return file_exists($target) || is_link($target) ? 'exists' : 'failed';
        }

        return @unlink($source) ? 'restored' : 'restored_copy_kept';
    }

    public static function normalize(string $path): string
    {
        return rtrim(str_replace('\\', '/', $path), '/');
    }

    /** Temporary file + rename on the same directory; the previous content stays intact on failure. */
    private static function writeAtomically(string $path, string|false $content): bool
    {
        if ($content === false || is_link($path)) {
            return false;
        }

        $temporary = $path.'.tmp-'.bin2hex(random_bytes(8));
        if (@file_put_contents($temporary, $content) !== strlen($content) || ! @rename($temporary, $path)) {
            @unlink($temporary);

            return false;
        }

        return true;
    }
}
