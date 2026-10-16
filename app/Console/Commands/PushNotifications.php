<?php

namespace App\Console\Commands;

use App\Services\NotificationPushService;
use Illuminate\Console\Command;

class PushNotifications extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'notifications:push {--dry-run : Show what would be sent; no token, no HTTP request, no database write}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Push published, publicly visible notifications to the configured FCM topic (at most once each).';

    /**
     * Execute the console command.
     */
    public function handle(NotificationPushService $push): int
    {
        if ($this->option('dry-run')) {
            $preview = $push->dryRun();

            $this->info("Dry run (nothing sent or changed). Status: {$preview['status']}, topic: {$preview['topic']}.");
            $this->line("Would recover as unknown: {$preview['would_recover_unknown']}, would expire: {$preview['would_expire']}, candidates: ".count($preview['candidates']).'.');

            foreach ($preview['candidates'] as $candidate) {
                $this->line(json_encode($candidate, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }

            return self::SUCCESS;
        }

        $summary = $push->run();

        $this->info('Notification push: '.json_encode($summary, JSON_UNESCAPED_SLASHES));

        return in_array($summary['status'], ['ok', 'disabled'], true) ? self::SUCCESS : self::FAILURE;
    }
}
