<?php

namespace App\Support\Catalog\Images;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Private, reusable cache of catalog image derivatives on the local (private) disk:
 * {cache_directory}/{ab}/{key}.{ext}. Entries are written once (temp file + rename) and never
 * edited in place; a hit is read into memory and touched (mtime = last use, for LRU / TTL).
 *
 * Budget (cache_max_bytes) is enforced on every write, not only by prune(): writes are serialized
 * by an exclusive lock on {dir}/.lock and checked against a running total in {dir}/.usage; a write
 * that would exceed the budget is not stored (the caller still gets its derivative). prune()
 * recomputes the exact usage, so the running total cannot drift for long.
 */
class CatalogImageCache
{
    private const USAGE = '.usage';

    private const LOCK = '.lock';

    public function directory(): string
    {
        return Storage::disk('local')->path(trim((string) config('mr_ashraf.catalog.images.cache_directory'), '/'));
    }

    public function path(string $key, string $extension): string
    {
        return $this->directory().'/'.substr($key, 0, 2).'/'.$key.'.'.$extension;
    }

    /**
     * Bytes of a cached derivative (read immediately, then touched), or null on a miss. An entry
     * larger than $maxBytes is not read (no entry that large is ever written).
     */
    public function get(string $key, string $extension, ?int $maxBytes = null): ?string
    {
        $path = $this->path($key, $extension);
        clearstatcache(true, $path);
        $size = @filesize($path);
        if ($size === false || $size === 0 || ($maxBytes !== null && $size > $maxBytes)) {
            return null;
        }

        $bytes = @file_get_contents($path, false, null, 0, $size);
        if ($bytes === false || $bytes === '') {
            return null;
        }

        @touch($path);

        return $bytes;
    }

    /** Removes an entry (e.g. one found invalid) and keeps the running usage total exact. */
    public function forget(string $key, string $extension): void
    {
        $path = $this->path($key, $extension);
        if (! is_file($path)) {
            return;
        }

        $this->locked(function () use ($path) {
            clearstatcache(true, $path);
            $size = @filesize($path);
            if ($size !== false && @unlink($path)) {
                $this->writeUsage($this->readUsage() - $size);
            }
        });
    }

    /**
     * Stores a derivative unless that would exceed the budget. Returns whether it is now cached.
     * The temp file is always removed.
     */
    public function put(string $key, string $extension, string $bytes): bool
    {
        $final = $this->path($key, $extension);
        $dir = dirname($final);
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException('Catalog image cache directory is not writable.');
        }

        // 128 random bits make concurrent writers' names distinct; no getmypid() (often disabled
        // on shared hosting, where calling a disabled function throws in PHP 8). prune() keys on
        // the `.tmp-` marker, unchanged.
        $tmp = $final.'.tmp-'.bin2hex(random_bytes(16));
        try {
            if (@file_put_contents($tmp, $bytes) !== strlen($bytes)) {
                throw new RuntimeException('Could not write a catalog image cache entry.');
            }

            return $this->locked(function () use ($tmp, $final, $bytes) {
                if (is_file($final)) {
                    return true; // another worker stored the identical derivative
                }

                $usage = $this->readUsage();
                if ($usage + strlen($bytes) > (int) config('mr_ashraf.catalog.images.cache_max_bytes')) {
                    return false;
                }

                if (! $this->publish($tmp, $final)) {
                    throw new RuntimeException('Could not publish a catalog image cache entry.');
                }
                $this->writeUsage($usage + strlen($bytes));

                return true;
            });
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    /**
     * Deletes temp files older than tmp_max_age_minutes, entries idle for cache_ttl_days, then the
     * least recently used entries until usage fits cache_max_bytes. Entries used within
     * cache_grace_minutes are never deleted (an active render may need them).
     *
     * @return array{deleted_tmp: int, deleted_expired: int, deleted_for_budget: int, protected_over_budget: int, usage_bytes: int}
     */
    public function prune(?int $now = null): array
    {
        $now ??= time();
        $config = config('mr_ashraf.catalog.images');
        $graceCutoff = $now - (int) $config['cache_grace_minutes'] * 60;
        $ttlCutoff = $now - (int) $config['cache_ttl_days'] * 86400;
        $tmpCutoff = $now - (int) $config['tmp_max_age_minutes'] * 60;
        $report = ['deleted_tmp' => 0, 'deleted_expired' => 0, 'deleted_for_budget' => 0, 'protected_over_budget' => 0, 'usage_bytes' => 0];

        if (! is_dir($this->directory())) {
            return $report;
        }

        return $this->locked(function () use ($config, $graceCutoff, $ttlCutoff, $tmpCutoff, $report) {
            $entries = [];
            foreach ($this->files() as $file) {
                clearstatcache(true, $file);
                $mtime = (int) @filemtime($file);
                $size = (int) @filesize($file);

                if (str_contains(basename($file), '.tmp-')) {
                    if ($mtime < $tmpCutoff && @unlink($file)) {
                        $report['deleted_tmp']++;
                    }

                    continue;
                }
                if ($mtime < $ttlCutoff && $mtime < $graceCutoff && @unlink($file)) {
                    $report['deleted_expired']++;

                    continue;
                }
                $entries[] = [$file, $mtime, $size];
            }

            usort($entries, fn ($a, $b) => [$a[1], $a[0]] <=> [$b[1], $b[0]]);
            $usage = array_sum(array_column($entries, 2));
            $budget = (int) $config['cache_max_bytes'];

            foreach ($entries as [$file, $mtime, $size]) {
                if ($usage <= $budget) {
                    break;
                }
                if ($mtime >= $graceCutoff) {
                    $report['protected_over_budget']++;

                    continue;
                }
                if (@unlink($file)) {
                    $usage -= $size;
                    $report['deleted_for_budget']++;
                }
            }

            $this->writeUsage($usage);
            $report['usage_bytes'] = $usage;

            return $report;
        });
    }

    /** Atomic on the same filesystem. */
    protected function publish(string $tmp, string $final): bool
    {
        return @rename($tmp, $final);
    }

    /** @return list<string> */
    private function files(): array
    {
        $files = [];
        foreach (glob($this->directory().'/*', GLOB_ONLYDIR) ?: [] as $shard) {
            foreach (glob($shard.'/*') ?: [] as $file) {
                if (is_file($file)) {
                    $files[] = $file;
                }
            }
        }
        sort($files);

        return $files;
    }

    private function locked(callable $callback): mixed
    {
        $dir = $this->directory();
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException('Catalog image cache directory is not writable.');
        }
        $handle = fopen($dir.'/'.self::LOCK, 'c');
        if ($handle === false || ! flock($handle, LOCK_EX)) {
            throw new RuntimeException('Could not lock the catalog image cache.');
        }

        try {
            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** Running total; recomputed from disk when missing (first use / after a manual cleanup). */
    private function readUsage(): int
    {
        $raw = @file_get_contents($this->directory().'/'.self::USAGE);
        if ($raw !== false && preg_match('/^\d+$/', trim($raw))) {
            return (int) trim($raw);
        }

        $usage = 0;
        foreach ($this->files() as $file) {
            if (! str_contains(basename($file), '.tmp-')) {
                $usage += (int) @filesize($file);
            }
        }

        return $usage;
    }

    private function writeUsage(int $bytes): void
    {
        file_put_contents($this->directory().'/'.self::USAGE, (string) max(0, $bytes), LOCK_EX);
    }
}
