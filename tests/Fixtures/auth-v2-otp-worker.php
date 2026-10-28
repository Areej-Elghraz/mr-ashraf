<?php

use App\Models\User;
use App\Services\LoginOtpService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Http;
use Tests\Support\MariaDbGate;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
MariaDbGate::assert();
Http::preventStrayRequests();
[$script, $id, $binding, $start] = $argv;
$code = getenv('INTEGRATION_SYNTHETIC_OTP');
if (! is_string($code) || ! preg_match('/^[0-9]{6}$/D', $code)) {
    throw new RuntimeException('Missing synthetic test OTP');
}
while (microtime(true) < (float) $start) {
    usleep(1000);
}
$user = User::query()->findOrFail((int) $id);
[$status] = app(LoginOtpService::class)->verify($user, LoginOtpService::BEARER, $binding, $code);
echo json_encode(['status' => $status], JSON_THROW_ON_ERROR);
