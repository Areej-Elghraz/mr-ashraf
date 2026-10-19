<?php

use App\Support\Catalog\ImageRef;
use App\Support\Catalog\Images\CatalogImagePreparer;
use App\Support\Catalog\Images\ImagePreparationException;
use App\Support\Catalog\Images\ImageRole;
use Illuminate\Contracts\Console\Kernel;

/*
 * Isolated-process probe for CatalogImagePreparerMemoryTest (run with an explicit memory_limit):
 *   php -d memory_limit=128M catalog-image-memory-probe.php <dir> <width> <height> <orientation>
 * Writes a JPEG fixture with the given EXIF orientation into <dir>/public/product_images (before the framework
 * is booted, so the fixture's own memory is released), then prepares it as a catalog Cover.
 * Prints one JSON line: {"status": "prepared"|"refused", ...}. A memory_limit fatal prints no JSON.
 */

[, $dir, $width, $height, $orientation] = $argv;

$image = imagecreatetruecolor((int) $width, (int) $height);
for ($x = 0; $x < (int) $width; $x += 64) {
    imagefilledrectangle($image, $x, 0, $x + 31, (int) $height - 1, imagecolorallocate($image, ($x * 7) % 256, 90, 160));
}
ob_start();
imagejpeg($image, null, 85);
$jpeg = (string) ob_get_clean();
$image = null;

$tiff = "MM\x00\x2A\x00\x00\x00\x08\x00\x01\x01\x12\x00\x03\x00\x00\x00\x01".pack('n', (int) $orientation)."\x00\x00\x00\x00\x00\x00";
$app1 = "\xFF\xE1".pack('n', strlen($tiff) + 8)."Exif\x00\x00".$tiff;
@mkdir("{$dir}/public/product_images", 0777, true);
file_put_contents("{$dir}/public/product_images/photo.jpg", "\xFF\xD8".$app1.substr($jpeg, 2));
$jpeg = null;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config([
    'filesystems.disks.public.root' => "{$dir}/public",
    'filesystems.disks.local.root' => "{$dir}/private",
    'mr_ashraf.catalog.images.memory_limit_bytes' => null, // the real memory_limit of this process
]);

clearstatcache();
$ref = new ImageRef('product_images/photo.jpg', true, filesize("{$dir}/public/product_images/photo.jpg"), filemtime("{$dir}/public/product_images/photo.jpg"));
memory_reset_peak_usage();
$baseline = memory_get_usage(true);

try {
    $prepared = app(CatalogImagePreparer::class)->prepare($ref, ImageRole::Cover);
    echo json_encode([
        'status' => 'prepared', 'width' => $prepared->width, 'height' => $prepared->height,
        'baseline' => $baseline, 'peak' => memory_get_peak_usage(true), 'limit' => ini_get('memory_limit'),
    ]), PHP_EOL;
} catch (ImagePreparationException $e) {
    echo json_encode(['status' => 'refused', 'reason' => $e->reason, 'message' => $e->getMessage(), 'baseline' => $baseline]), PHP_EOL;
}
