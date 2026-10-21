<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Starts future Featured activations and publishes notifications whose subject became
// publicly visible. Idempotent; the overlap lock expires after 5 minutes if a run dies.
Schedule::command('notifications:sync')->everyMinute()->withoutOverlapping(5);

// Pushes published notifications to FCM (after the sync above, in the same run). A no-op
// unless FCM_ENABLED=true; bounded (45 s deadline, 20 per run); at most once per notification.
Schedule::command('notifications:push')->everyMinute()->withoutOverlapping(10);

// Safe orphan image cleanup (quarantine + purge). Registered last so the 02:30 notification
// runs go first; foreground (bounded by a 120 s deadline). Runs only when
// ORPHAN_CLEANUP_ENABLED=true, and does nothing destructive before the first approved manual run.
Schedule::command('files:clean-orphans')
    ->dailyAt('02:30')
    ->timezone('UTC')
    ->withoutOverlapping(15)
    ->when(fn () => (bool) config('mr_ashraf.orphan_cleanup.enabled'));
