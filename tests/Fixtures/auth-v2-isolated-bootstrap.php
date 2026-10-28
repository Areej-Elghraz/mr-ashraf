<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || $app->configurationIsCached()
    || config('database.default') !== 'sqlite'
    || config('database.connections.sqlite.database') !== ':memory:'
    || (string) config('database.connections.sqlite.url') !== ''
    || config('mail.default') !== 'array' || config('cache.default') !== 'array'
    || config('queue.default') !== 'sync' || config('session.connection') !== 'sqlite'
    || config('services.fcm.enabled')
    || (string) config('services.cloudflare_browser_run.token') !== ''
    || (string) config('services.cloudflare_browser_run.account_id') !== '') {
    throw new RuntimeException('Auth V2 regression isolation refused. No tests were started.');
}

foreach (['local', 'public', 'catalogs'] as $disk) {
    $root = str_replace('\\', '/', (string) config("filesystems.disks.{$disk}.root"));
    if (! str_starts_with($root, str_replace('\\', '/', storage_path()).'/')) {
        throw new RuntimeException('Auth V2 regression storage isolation refused.');
    }
}

Http::preventStrayRequests();
restore_error_handler();
restore_exception_handler();
fwrite(STDOUT, "Isolation verified: sqlite :memory:, isolated storage, array mail/cache, sync queue, external HTTP blocked.\n");
