<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Real memory_limit behaviour, in isolated PHP processes (the test process's own memory use
 * would make the numbers meaningless). The 16MP portrait JPEG (EXIF orientation 6) used to
 * exhaust a 128MB memory_limit with a fatal error inside imagerotate().
 */
class CatalogImagePreparerMemoryTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = storage_path('framework/testing/catalog-memory-'.bin2hex(random_bytes(4)));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function probe(string $memoryLimit, int $width, int $height, int $orientation): array
    {
        $process = new Process(
            [PHP_BINARY, '-d', "memory_limit={$memoryLimit}", base_path('tests/Fixtures/catalog-image-memory-probe.php'), $this->dir, (string) $width, (string) $height, (string) $orientation],
            base_path(),
            ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'CACHE_STORE' => 'array'],
            null,
            180,
        );
        $process->run();

        $this->assertStringNotContainsString('Allowed memory size', $process->getOutput().$process->getErrorOutput(), 'no memory_limit fatal');
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $lines = array_values(array_filter(explode("\n", trim($process->getOutput()))));

        return json_decode((string) end($lines), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_a_16_megapixel_portrait_photo_is_refused_safely_at_128mb_instead_of_a_fatal_error(): void
    {
        $result = $this->probe('128M', 4618, 3464, 6);

        $this->assertSame('refused', $result['status'], json_encode($result));
        $this->assertSame('insufficient_memory', $result['reason']);
    }

    public function test_a_16_megapixel_portrait_photo_is_prepared_when_memory_allows(): void
    {
        $result = $this->probe('256M', 4618, 3464, 6);

        $this->assertSame('prepared', $result['status'], json_encode($result));
        $this->assertSame([1588, 2246], [$result['width'], $result['height']], 'portrait cover after rotation');
    }

    public function test_a_12_megapixel_portrait_phone_photo_fits_in_128mb(): void
    {
        foreach ([6, 8, 1] as $orientation) {
            $result = $this->probe('128M', 4032, 3024, $orientation);

            $this->assertSame('prepared', $result['status'], "orientation {$orientation}: ".json_encode($result));
            $this->assertLessThan(128 * 1024 * 1024, $result['peak']);
            $this->assertSame([1588, 2246], [$result['width'], $result['height']], "orientation {$orientation}");
        }
    }
}
