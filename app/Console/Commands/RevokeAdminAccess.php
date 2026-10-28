<?php

namespace App\Console\Commands;

use App\Services\AuthService;
use App\Support\Auth\ExactIdentifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Emergency account-wide revocation (server access only; no API endpoint can do this for a lost
 * mailbox). Part of the lost-mailbox runbook (docs/auth-v2/LOST-MAILBOX-RUNBOOK.md): it signs the
 * Admin out of every device and invalidates every token and pending Email OTP login.
 */
class RevokeAdminAccess extends Command
{
    protected $signature = 'auth:revoke-all-access {identifier : The Admin email or phone} {--force : Skip the confirmation prompt}';

    protected $description = 'Revoke every session, token and pending login of the Admin (lost mailbox runbook).';

    public function handle(AuthService $auth): int
    {
        $user = ExactIdentifier::find((string) $this->argument('identifier'));

        if (! $user) {
            $this->error('No Admin matches that identifier.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Revoke every session and token of {$user->email}?")) {
            $this->info('Cancelled.');

            return self::FAILURE;
        }

        $auth->revokeAllAccess($user);

        Log::warning('auth.revoke_all_access_command', ['user_id' => $user->id]);
        $this->info('Every session, token and pending login was revoked.');

        return self::SUCCESS;
    }
}
