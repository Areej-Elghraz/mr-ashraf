<?php

namespace Tests\Feature;

use App\Support\Catalog\Images\CatalogImageCache;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class CatalogImageCacheTest extends TestCase
{
    private CatalogImageCache $cache;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->cache = new CatalogImageCache;
    }

    private function key(string $seed): string
    {
        return hash('sha256', $seed);
    }

    private function usage(): int
    {
        return (int) file_get_contents($this->cache->directory().'/.usage');
    }

    private function entry(string $seed, int $bytes, int $mtime): string
    {
        $this->cache->put($this->key($seed), 'jpg', str_repeat('x', $bytes));
        $path = $this->cache->path($this->key($seed), 'jpg');
        touch($path, $mtime);

        return $path;
    }

    public function test_put_get_and_touch_on_hit(): void
    {
        $key = $this->key('a');
        $this->assertNull($this->cache->get($key, 'jpg'));
        $this->assertTrue($this->cache->put($key, 'jpg', 'bytes-a'));

        $path = $this->cache->path($key, 'jpg');
        $this->assertStringContainsString('/'.substr($key, 0, 2).'/', str_replace('\\', '/', $path));
        touch($path, time() - 3600);

        $this->assertSame('bytes-a', $this->cache->get($key, 'jpg'));
        clearstatcache(true, $path);
        $this->assertGreaterThan(time() - 60, filemtime($path), 'a hit records the use');
        $this->assertSame(7, $this->usage());
    }

    public function test_get_skips_entries_over_the_size_bound_and_forget_keeps_usage_exact(): void
    {
        $this->cache->put($this->key('a'), 'jpg', str_repeat('a', 300));
        $this->cache->put($this->key('b'), 'jpg', str_repeat('b', 200));

        $this->assertNull($this->cache->get($this->key('a'), 'jpg', 299));
        $this->assertSame(300, strlen((string) $this->cache->get($this->key('a'), 'jpg', 300)));

        $this->cache->forget($this->key('a'), 'jpg');
        $this->cache->forget($this->key('missing'), 'jpg');

        $this->assertFileDoesNotExist($this->cache->path($this->key('a'), 'jpg'));
        $this->assertNull($this->cache->get($this->key('a'), 'jpg'));
        $this->assertSame(200, $this->usage());
        $this->assertTrue($this->cache->put($this->key('a'), 'jpg', 'new'), 'a forgotten key can be stored again');
        $this->assertSame(203, $this->usage());
    }

    public function test_budget_is_enforced_on_write_and_counted_once_per_key(): void
    {
        config(['mr_ashraf.catalog.images.cache_max_bytes' => 1000]);

        $this->assertTrue($this->cache->put($this->key('a'), 'jpg', str_repeat('a', 600)));
        $this->assertFalse($this->cache->put($this->key('b'), 'jpg', str_repeat('b', 600)), 'would exceed the budget');
        $this->assertFileDoesNotExist($this->cache->path($this->key('b'), 'jpg'));

        // The same key again (another worker): no second file, no double count.
        $this->assertTrue($this->cache->put($this->key('a'), 'jpg', str_repeat('a', 600)));
        $this->assertSame(600, $this->usage());

        $this->assertTrue($this->cache->put($this->key('c'), 'png', str_repeat('c', 400)));
        $this->assertSame(1000, $this->usage());
        $this->assertSame([], glob($this->cache->directory().'/*/*.tmp-*'), 'no temp files left');
    }

    public function test_temp_names_are_random_and_independent_of_the_process_id(): void
    {
        $recording = new class extends CatalogImageCache
        {
            /** @var list<string> */
            public array $temporary = [];

            protected function publish(string $tmp, string $final): bool
            {
                $this->temporary[] = basename($tmp);

                return parent::publish($tmp, $final);
            }
        };

        $this->assertTrue($recording->put($this->key('a'), 'jpg', 'one'));
        $this->assertTrue($recording->put($this->key('b'), 'jpg', 'two'));

        foreach ($recording->temporary as $name) {
            $this->assertMatchesRegularExpression('/\.jpg\.tmp-[0-9a-f]{32}$/', $name);
            $this->assertStringNotContainsString('-'.getmypid().'-', $name);
        }
        $this->assertNotSame(substr($recording->temporary[0], -32), substr($recording->temporary[1], -32));
        $this->assertSame([], glob($recording->directory().'/*/*.tmp-*'), 'no temp file left');

        // prune() still recognizes a leftover temp file of the new form.
        $leftover = $recording->directory().'/ab/x.jpg.tmp-'.str_repeat('0', 32);
        @mkdir(dirname($leftover), 0775, true);
        file_put_contents($leftover, 'tmp');
        touch($leftover, time() - 3 * 3600);
        $this->assertSame(1, $recording->prune()['deleted_tmp']);
    }

    public function test_temp_file_is_removed_when_publishing_fails(): void
    {
        $failing = new class extends CatalogImageCache
        {
            protected function publish(string $tmp, string $final): bool
            {
                return false;
            }
        };

        try {
            $failing->put($this->key('a'), 'jpg', 'bytes');
            $this->fail('publishing must fail');
        } catch (RuntimeException) {
        }

        $this->assertSame([], glob($failing->directory().'/*/*'));
    }

    public function test_prune_applies_ttl_lru_budget_grace_and_temp_rules(): void
    {
        config(['mr_ashraf.catalog.images.cache_max_bytes' => 1_000_000]);
        $now = time();
        $expired = $this->entry('expired', 1000, $now - 31 * 86400);
        $old = $this->entry('old', 4000, $now - 10 * 86400);
        $older = $this->entry('older', 4000, $now - 20 * 86400);
        $recent = $this->entry('recent', 4000, $now - 30 * 60);
        $newest = $this->entry('newest', 1000, $now - 10 * 60);

        $dir = dirname($old);
        file_put_contents($oldTmp = $dir.'/x.jpg.tmp-1-old', 'tmp');
        touch($oldTmp, $now - 2 * 3600);
        file_put_contents($newTmp = $dir.'/y.jpg.tmp-1-new', 'tmp');

        config(['mr_ashraf.catalog.images.cache_max_bytes' => 10_000]);
        $report = (new CatalogImageCache)->prune($now);

        // expired (>30 days idle) goes; then usage 13000 > 10000: LRU removes "older" (20 days).
        $this->assertSame(['deleted_tmp' => 1, 'deleted_expired' => 1, 'deleted_for_budget' => 1, 'protected_over_budget' => 0, 'usage_bytes' => 9000], $report);
        $this->assertFileDoesNotExist($expired);
        $this->assertFileDoesNotExist($older);
        $this->assertFileExists($old);
        $this->assertFileExists($recent);
        $this->assertFileExists($newest);
        $this->assertFileDoesNotExist($oldTmp);
        $this->assertFileExists($newTmp);
        $this->assertSame(9000, $this->usage());
    }

    public function test_recently_used_entries_are_never_pruned_even_over_budget(): void
    {
        config(['mr_ashraf.catalog.images.cache_max_bytes' => 100_000]);
        $now = time();
        $a = $this->entry('a', 3000, $now - 5 * 60);
        $b = $this->entry('b', 3000, $now - 119 * 60);

        config(['mr_ashraf.catalog.images.cache_max_bytes' => 1000]);
        $report = $this->cache->prune($now);

        $this->assertSame(2, $report['protected_over_budget']);
        $this->assertSame(0, $report['deleted_for_budget']);
        $this->assertFileExists($a);
        $this->assertFileExists($b);

        // ...but new writes are refused while over budget.
        $this->assertFalse($this->cache->put($this->key('c'), 'jpg', 'x'));
    }

    public function test_usage_is_recomputed_when_the_counter_is_missing(): void
    {
        $this->cache->put($this->key('a'), 'jpg', str_repeat('a', 300));
        $this->cache->put($this->key('b'), 'jpg', str_repeat('b', 200));
        unlink($this->cache->directory().'/.usage');

        config(['mr_ashraf.catalog.images.cache_max_bytes' => 700]);
        $this->assertFalse($this->cache->put($this->key('c'), 'jpg', str_repeat('c', 300)), '500 on disk + 300 > 700');
        $this->assertTrue($this->cache->put($this->key('d'), 'jpg', str_repeat('d', 200)));
        $this->assertSame(700, $this->usage());
    }
}
