<?php

namespace Tests\Feature;

use App\Support\Catalog\Content\CatalogAssetFingerprint;
use App\Support\Catalog\Html\CatalogAssets;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * S5: the asset fingerprint covers every rendering dependency, is cached under a signature of the
 * inputs' identities (never reused for changed inputs) and fails closed on missing design files.
 */
class CatalogAssetFingerprintTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = base_path('storage/framework/testing/catalog-assets-'.Str::random(6));
        File::ensureDirectoryExists($this->dir);
        foreach (['catalog.css' => 'a{}', 'print.css' => 'b{}', 'font.woff2' => 'FONT', 'logo.png' => 'PNG', 'view.blade.php' => '<p>{{ $x }}</p>', 'Code.php' => '<?php'] as $name => $content) {
            file_put_contents("{$this->dir}/{$name}", $content);
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    /** Fingerprint over the temp files (all required except Code.php). */
    private function fingerprint(): CatalogAssetFingerprint
    {
        $dir = $this->dir;

        return new CatalogAssetFingerprint(new class($dir) extends CatalogAssets
        {
            public function __construct(private string $dir) {}

            public function requiredFiles(): array
            {
                return array_map(fn ($f) => "{$this->dir}/{$f}", ['catalog.css', 'print.css', 'font.woff2', 'logo.png', 'view.blade.php']);
            }

            public function fileList(): array
            {
                $files = glob($this->dir.'/*') ?: [];
                sort($files);

                return $files;
            }
        });
    }

    private function rewrite(string $name, string $content): void
    {
        $path = "{$this->dir}/{$name}";
        file_put_contents($path.'.new', $content);
        rename($path.'.new', $path); // a deploy writes new files
    }

    public function test_the_real_assets_are_complete_and_fingerprinted(): void
    {
        $assets = app(CatalogAssets::class);
        $required = $assets->requiredFiles();

        $this->assertCount(4, array_filter($required, fn ($f) => str_contains($f, '/assets/fonts/')), 'the four fonts catalog.css references');
        $this->assertCount(10, array_filter($required, fn ($f) => str_ends_with($f, '.blade.php')));
        $normalize = fn (string $path) => str_replace('\\', '/', $path);
        $listed = array_map($normalize, $assets->fileList());
        foreach ($required as $file) {
            $this->assertFileExists($file);
            $this->assertContains($normalize($file), $listed, 'every required file is fingerprinted');
        }
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', app(CatalogAssetFingerprint::class)->hash());
        $this->assertSame(app(CatalogAssetFingerprint::class)->hash(), app(CatalogAssetFingerprint::class)->hash());
    }

    public function test_file_changes_change_the_fingerprint(): void
    {
        $base = $this->fingerprint()->hash();

        foreach (['view.blade.php' => '<p>{!! $x !!}</p>', 'catalog.css' => 'a{color:red}', 'font.woff2' => 'FONT2', 'logo.png' => 'PNG2', 'Code.php' => '<?php //'] as $name => $content) {
            $this->rewrite($name, $content);
            $changed = $this->fingerprint()->hash();
            $this->assertNotSame($base, $changed, $name);
            $base = $changed;
        }

        // Same size, same content length, new file: still a new identity and a new hash.
        $before = $this->fingerprint()->hash();
        $this->rewrite('view.blade.php', '<p>{!! $y !!}</p>');
        $this->assertNotSame($before, $this->fingerprint()->hash());

        // A new file in the list changes it as well.
        file_put_contents("{$this->dir}/Extra.php", '<?php');
        $this->assertNotSame($this->fingerprint()->hash(), $before);
    }

    public function test_output_relevant_settings_and_versions_change_it_and_others_do_not(): void
    {
        $base = $this->fingerprint()->hash();

        foreach (['mr_ashraf.catalog.images.jpeg_quality' => 90, 'mr_ashraf.catalog.images.scale' => 1.5, 'mr_ashraf.catalog.timezone' => 'UTC', 'mr_ashraf.catalog.featured_max_images' => 4, 'mr_ashraf.catalog.max_html_bytes' => 1] as $key => $value) {
            $original = config($key);
            config([$key => $value]);
            $this->assertNotSame($base, $this->fingerprint()->hash(), $key);
            config([$key => $original]);
        }

        foreach (['mr_ashraf.catalog.enabled' => true, 'mr_ashraf.catalog.min_products' => 3, 'mr_ashraf.catalog.images.cache_max_bytes' => 1, 'mr_ashraf.catalog.images.memory_limit_bytes' => 1, 'mr_ashraf.catalog.images.max_pixels' => 1] as $key => $value) {
            config([$key => $value]);
            $this->assertSame($base, $this->fingerprint()->hash(), $key);
        }

        $settings = $this->fingerprint()->settings();
        $this->assertSame(GD_VERSION, $settings['gd']);
        $this->assertSame(PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION, $settings['php']);
        $this->assertSame(CatalogAssetFingerprint::RENDERER, $settings['renderer']);
        $this->assertNotSame('', $settings['framework']);
    }

    public function test_the_hash_is_cached_under_the_signature_and_never_reused_for_changed_inputs(): void
    {
        $fingerprint = $this->fingerprint();
        $signature = $fingerprint->signature();
        $hash = $fingerprint->hash();
        $this->assertSame($hash, Cache::get(CatalogAssetFingerprint::cacheKey($signature)));

        // A changed file gives another signature: the stored value of the old one is not used.
        $this->rewrite('catalog.css', 'a{color:blue}');
        $this->assertNotSame($signature, $this->fingerprint()->signature());
        $this->assertNotSame($hash, $this->fingerprint()->hash());
    }

    public function test_missing_required_files_fail_closed(): void
    {
        foreach (['font.woff2', 'catalog.css', 'logo.png', 'view.blade.php'] as $name) {
            $content = file_get_contents("{$this->dir}/{$name}");
            unlink("{$this->dir}/{$name}");
            try {
                $this->fingerprint()->hash();
                $this->fail("{$name}: expected a failure");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('Missing catalog rendering file', $e->getMessage());
                $this->assertStringContainsString($name, $e->getMessage());
            }
            file_put_contents("{$this->dir}/{$name}", $content);
        }
    }
}
