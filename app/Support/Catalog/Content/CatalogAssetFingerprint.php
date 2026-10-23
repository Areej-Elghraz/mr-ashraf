<?php

namespace App\Support\Catalog\Content;

use App\Support\Catalog\Html\CatalogAssets;
use App\Support\Catalog\Images\CatalogImagePreparer;
use App\Support\Catalog\Images\SourceIdentity;
use Composer\InstalledVersions;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/**
 * One hash of every rendering dependency that is not catalog data: the files of
 * CatalogAssets::fileList() (stylesheets, fonts, platform logo, Blade views, all catalog code) by
 * relative path and content, the output-relevant catalog configuration, and the runtime /
 * renderer versions (derivative bytes depend on PHP + GD; escaping on the framework; the PDF on the
 * renderer, whose version cannot be observed — bump RENDERER when it changes).
 *
 * Known limitation: the JPEG / PNG / WebP libraries behind GD are not fingerprinted (GD_VERSION
 * stays the same for the bundled GD, and on Linux the system libraries can be updated without a
 * PHP release). Such an update may change derivative BYTES without changing this fingerprint;
 * content and layout stay the same, and the derivative cache key (also GD_VERSION) stays
 * consistent with it.
 *
 * Fails closed: a missing required file (CatalogAssets::requiredFiles()) throws, so no content key
 * — and no catalog — exists without its design.
 *
 * Caching: content hashes are stored under a SIGNATURE of the inputs — every file's relative path
 * and stat identity (size, mtime, ctime, inode), the settings and the versions. A deploy writes
 * files (new ctime / inode / size, or a different list), so its signature differs and the stored
 * value of an older deploy can never be returned, even from a persistent cache. Within a process
 * the value is memoized per signature. Cost per call: one stat() per file (~150); hashing (~0.8 MB)
 * only when the signature is new.
 */
class CatalogAssetFingerprint
{
    /** Cloudflare Browser Run PDF rendering (S6). Bump when the renderer or its options change. */
    public const RENDERER = 'cloudflare-browser-run/1';

    /** @var array<string, string> signature => hash */
    private static array $memo = [];

    public function __construct(private readonly CatalogAssets $assets) {}

    public function hash(): string
    {
        [$files, $settings, $signature] = $this->inputs();

        return self::$memo[$signature] ??= Cache::rememberForever(self::cacheKey($signature), function () use ($files, $settings) {
            $context = hash_init('sha256');
            hash_update($context, "mr-ashraf-catalog-assets\0");
            foreach ($files as $relative => [$absolute]) {
                $content = hash_file('sha256', $absolute);
                if ($content === false) {
                    throw new RuntimeException('Unreadable catalog rendering file: '.$relative);
                }
                hash_update($context, $relative."\0".$content."\n");
            }
            hash_update($context, json_encode($settings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

            return hash_final($context);
        });
    }

    /** Hash of the inputs' identities (file stats, settings, versions) — never of file contents. */
    public function signature(): string
    {
        return $this->inputs()[2];
    }

    public static function cacheKey(string $signature): string
    {
        return 'catalog:asset-fingerprint:'.$signature;
    }

    /** @return array{0: array<string, array{0: string, 1: string}>, 1: array<string, mixed>, 2: string} */
    private function inputs(): array
    {
        foreach ($this->assets->requiredFiles() as $file) {
            if (! is_file($file)) {
                throw new RuntimeException('Missing catalog rendering file: '.$this->relative($file));
            }
        }

        $files = [];
        foreach ($this->assets->fileList() as $file) {
            $identity = SourceIdentity::of($file);
            if ($identity === null) {
                throw new RuntimeException('Catalog rendering file disappeared: '.$this->relative($file));
            }
            $files[$this->relative($file)] = [$file, $identity->fingerprint()];
        }
        ksort($files, SORT_STRING);

        $settings = $this->settings();
        $signature = hash('sha256', json_encode([
            'files' => array_map(fn (array $f) => $f[1], $files),
            'settings' => $settings,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return [$files, $settings, $signature];
    }

    /**
     * Output-relevant configuration and versions. Excluded on purpose: catalog.enabled and
     * min_products (availability, not output); input limits, memory and cache settings (they decide
     * whether an image is prepared, never how — a refused image fails the build, it is not output).
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $catalog = config('mr_ashraf.catalog');
        $images = $catalog['images'];

        return [
            'timezone' => (string) $catalog['timezone'],
            'featured_max_images' => (int) $catalog['featured_max_images'],
            'max_html_bytes' => (int) $catalog['max_html_bytes'],
            'images' => [
                'jpeg_quality' => (int) $images['jpeg_quality'],
                'retry_quality' => (int) $images['retry_quality'],
                'scale' => (string) $images['scale'],
                'role_scale' => array_map('strval', $images['role_scale'] ?? []),
                'max_output_bytes' => (int) $images['max_output_bytes'], // decides the q72 retry
            ],
            'preparer' => CatalogImagePreparer::VERSION,
            'gd' => GD_VERSION,
            'php' => PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION,
            'framework' => $this->frameworkVersion(),
            'renderer' => self::RENDERER,
        ];
    }

    private function frameworkVersion(): string
    {
        try {
            return (string) InstalledVersions::getVersion('laravel/framework');
        } catch (Throwable) {
            return app()->version();
        }
    }

    private function relative(string $absolute): string
    {
        $base = rtrim(str_replace('\\', '/', base_path()), '/').'/';
        $path = str_replace('\\', '/', $absolute);

        return str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;
    }
}
