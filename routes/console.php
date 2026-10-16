<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('files:clean-orphans')->daily();

// Starts future Featured activations and publishes notifications whose subject became
// publicly visible. Idempotent; the overlap lock expires after 5 minutes if a run dies.
Schedule::command('notifications:sync')->everyMinute()->withoutOverlapping(5);

// Pushes published notifications to FCM (after the sync above, in the same run). A no-op
// unless FCM_ENABLED=true; bounded (45 s deadline, 20 per run); at most once per notification.
Schedule::command('notifications:push')->everyMinute()->withoutOverlapping(10);
