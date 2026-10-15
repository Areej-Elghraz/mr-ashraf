<?php

namespace App\Console\Commands;

use App\Services\NotificationService;
use Illuminate\Console\Command;

class SyncNotifications extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'notifications:sync';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Record started Featured / verification activations and publish recorded notifications that are publicly visible (idempotent).';

    /**
     * Execute the console command.
     */
    public function handle(NotificationService $notifications): int
    {
        $result = $notifications->sync();

        $this->info("Notifications recorded: {$result['recorded']}, published: {$result['published']}.");

        return self::SUCCESS;
    }
}
