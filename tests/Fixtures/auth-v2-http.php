<?php

use App\Mail\OtpMail;
use App\Models\About;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\NotificationService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

foreach (getenv() as $key => $value) {
    $_ENV[$key] = $value;
    if (! str_starts_with($key, 'HTTP_')) {
        $_SERVER[$key] = $value;
    }
}

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
try {
    $app->make(Kernel::class)->bootstrap();
} catch (Throwable $exception) {
    file_put_contents(getenv('AUTHV2_HTTP_DIRECTORY').'/bootstrap-exception.txt', $exception::class.' '.$exception->getMessage());
    throw $exception;
}
$directory = realpath((string) getenv('AUTHV2_HTTP_DIRECTORY'));
$allowed = realpath(__DIR__.'/../../storage/framework/testing');
$database = realpath((string) config('database.connections.sqlite.database'));
if (! $directory || ! $allowed || ! str_starts_with($directory, $allowed.DIRECTORY_SEPARATOR.'auth-v2-http-')
    || ! $app->environment('testing') || $app->configurationIsCached()
    || config('database.default') !== 'sqlite' || $database !== $directory.DIRECTORY_SEPARATOR.'disposable.sqlite'
    || (string) config('database.connections.sqlite.url') !== ''
    || config('mail.default') !== 'array' || config('services.fcm.enabled')
    || (string) config('services.cloudflare_browser_run.token') !== ''
    || ! str_starts_with(realpath(storage_path()), $directory)) {
    file_put_contents(getenv('AUTHV2_HTTP_DIRECTORY').'/isolation.json', json_encode([
        'directory' => $directory, 'allowed' => $allowed, 'database' => $database,
        'environment' => $app->environment(), 'driver' => config('database.default'),
        'mail' => config('mail.default'), 'storage' => realpath(storage_path()),
    ], JSON_THROW_ON_ERROR));
    throw new RuntimeException('HTTP regression isolation refused.');
}

Http::preventStrayRequests();
Mail::fake();
if (getenv('AUTHV2_HTTP_UNSAFE') === '1') {
    $app->instance('env', 'production');
}
$app->make(ExceptionHandler::class)->reportable(function (Throwable $exception) use ($directory): void {
    file_put_contents($directory.'/exception.txt', $exception::class.' '.$exception->getMessage());
});
$handler = $app->make(ExceptionHandler::class);
$handler->renderable(function (Throwable $exception) use ($directory): void {
    file_put_contents($directory.'/exception.txt', $exception::class.' '.$exception->getMessage());
});
$property = new ReflectionProperty($handler, 'renderCallbacks');
$callbacks = $property->getValue($handler);
array_unshift($callbacks, array_pop($callbacks));
$property->setValue($handler, $callbacks);

if (PHP_SAPI === 'cli') {
    if (($argv[1] ?? '') === 'provision') {
        if (filesize($database) !== 0) {
            throw new RuntimeException('Refusing to provision a populated database.');
        }
        Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]);
        Artisan::call('db:seed', ['--force' => true, '--no-interaction' => true]);
        About::create(['name' => 'HTTP regression', 'bio' => 'Disposable fixture', 'experience_start_year' => 2020]);
        $parent = Category::factory()->create(['name' => 'HTTP Parent', 'image' => 'http-fixture.jpg']);
        $child = Category::factory()->create(['name' => 'HTTP Child', 'parent_id' => $parent->id, 'image' => null]);
        $supplier = Supplier::factory()->create(['name' => 'HTTP Supplier', 'manager' => 'HTTP Manager', 'logo' => 'http-fixture.jpg', 'cover' => 'http-fixture.jpg']);
        Storage::disk('public')->put('http-fixture.jpg', file_get_contents(__DIR__.'/../../postman/fixtures/valid.jpg'));
        for ($index = 1; $index <= 10; $index++) {
            $product = Product::factory()->create(['name' => 'HTTP Product '.$index, 'supplier_id' => $supplier->id, 'category_id' => $child->id]);
            $product->images()->create(['path' => 'http-fixture.jpg', 'is_primary' => true]);
        }
        foreach (['HTTP Supplier Two', 'HTTP Supplier Three'] as $name) {
            $extra = Supplier::factory()->create(['name' => $name, 'manager' => 'HTTP Manager', 'logo' => 'http-fixture.jpg', 'cover' => 'http-fixture.jpg', 'verification_seq' => 1]);
            $product = Product::factory()->create(['name' => $name.' Product', 'supplier_id' => $extra->id, 'category_id' => $child->id]);
            $product->images()->create(['path' => 'http-fixture.jpg', 'is_primary' => true]);
            DB::transaction(fn () => app(NotificationService::class)->recordSupplierVerified($extra));
        }
        echo "Isolated HTTP database provisioned; existing databases untouched.\n";
    }
    exit;
}

$request = Request::capture();
if (getenv('AUTHV2_HTTP_CLIENT_IPS') === '1' && filter_var($request->header('X-AuthV2-Test-IP'), FILTER_VALIDATE_IP)) {
    $request->server->set('REMOTE_ADDR', $request->header('X-AuthV2-Test-IP'));
}
$response = $app->handle($request);
$mail = [];
foreach (Mail::sent(OtpMail::class) as $message) {
    $mail[$message->purpose] = $message->otp;
}
if ($mail !== []) {
    $previous = is_file($directory.'/mail.json') ? json_decode(file_get_contents($directory.'/mail.json'), true) : [];
    file_put_contents($directory.'/mail.json', json_encode(array_merge($previous, $mail), JSON_THROW_ON_ERROR), LOCK_EX);
}
$response->send();
$app->make(Illuminate\Contracts\Http\Kernel::class)->terminate($request, $response);
$mail = [];
foreach (Mail::sent(OtpMail::class) as $message) {
    $mail[$message->purpose] = $message->otp;
}
if ($mail !== []) {
    $previous = is_file($directory.'/mail.json') ? json_decode(file_get_contents($directory.'/mail.json'), true) : [];
    file_put_contents($directory.'/mail.json', json_encode(array_merge($previous, $mail), JSON_THROW_ON_ERROR), LOCK_EX);
}
