<?php

namespace App\Console\Commands;

use App\Support\Auth\AdminSessionConfig;
use Illuminate\Console\Command;

/**
 * Deploy check for the Admin SPA session configuration (read-only). Exit 1 when the production
 * rules of AdminSessionConfig are not met; in production the SPA session is then disabled.
 */
class CheckSessionConfig extends Command
{
    protected $signature = 'auth:check-session-config';

    protected $description = 'Check that the Admin SPA session and Email OTP mail configuration is production-safe.';

    public function handle(): int
    {
        $problems = AdminSessionConfig::problems();

        if ($mail = AdminSessionConfig::mailProblem(ignoreEnvironment: true)) {
            $problems[] = $mail;
        }

        $enforced = AdminSessionConfig::enforced() ? 'enforced (production)' : 'reported only (not production)';

        if ($problems === []) {
            $this->info("Admin session configuration is production-safe [{$enforced}].");

            return self::SUCCESS;
        }

        $this->error("Admin session configuration is NOT production-safe [{$enforced}]:");
        foreach ($problems as $problem) {
            $this->line(" - {$problem}");
        }

        return self::FAILURE;
    }
}
