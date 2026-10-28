<?php

namespace App\Support\Auth;

use Illuminate\Support\Facades\Log;

/**
 * Production-safe Admin session configuration (G2.5 F-6 / F-7). In APP_ENV=production the SPA
 * session FAILS CLOSED (no request becomes stateful; the SPA routes answer 503
 * SESSION_CONFIG_UNSAFE) unless every rule holds:
 *
 * - SESSION_DRIVER=database: a destroyed session can never be written back by a request that was
 *   already in flight (the handler UPDATEs a deleted row: 0 rows), and Logout All deletes rows;
 * - a `__Host-` cookie name, SESSION_SECURE_COOKIE=true and no SESSION_DOMAIN: host-only, HTTPS
 *   only, immune to cookie tossing from sibling subdomains;
 * - SESSION_ENCRYPT=true: the session payload is encrypted at rest;
 * - every ADMIN_SPA_ORIGINS entry is https://.
 *
 * Other environments only report the problems (`php artisan auth:check-session-config`).
 */
final class AdminSessionConfig
{
    private static bool $logged = false;

    /**
     * @return list<string>
     */
    public static function problems(): array
    {
        $problems = [];

        if (config('session.driver') !== 'database') {
            $problems[] = 'SESSION_DRIVER must be "database".';
        }
        if (! str_starts_with((string) config('session.cookie'), '__Host-')) {
            $problems[] = 'SESSION_COOKIE must start with "__Host-" (e.g. __Host-mra_admin).';
        }
        if (config('session.secure') !== true && config('session.secure') !== 'true') {
            $problems[] = 'SESSION_SECURE_COOKIE must be true.';
        }
        if (! filter_var(config('session.encrypt'), FILTER_VALIDATE_BOOL)) {
            $problems[] = 'SESSION_ENCRYPT must be true.';
        }
        if (! in_array(config('session.domain'), [null, '', 'null'], true)) {
            $problems[] = 'SESSION_DOMAIN must be empty (host-only cookie).';
        }
        foreach ((array) config('mr_ashraf.admin_session.origins') as $origin) {
            if (! str_starts_with((string) $origin, 'https://')) {
                $problems[] = "ADMIN_SPA_ORIGINS entry {$origin} must use https://.";
            }
        }

        return $problems;
    }

    /**
     * Production must deliver the Email OTP by real mail: the `log` / `array` mailers would leave
     * the code in a log file (or nowhere). There is no bypass: issuing a code simply fails closed.
     */
    public static function mailProblem(bool $ignoreEnvironment = false): ?string
    {
        if (! $ignoreEnvironment && ! self::enforced()) {
            return null;
        }

        $mailer = (string) config('mail.default');

        return in_array($mailer, ['log', 'array', ''], true)
            ? 'MAIL_MAILER must deliver real email in production (smtp/ses/postmark/...), not "'.$mailer.'".'
            : null;
    }

    public static function enforced(): bool
    {
        return app()->environment('production');
    }

    /** False only in production with an unsafe configuration (logged once per process). */
    public static function safe(): bool
    {
        if (! self::enforced() || ($problems = self::problems()) === []) {
            return true;
        }

        if (! self::$logged) {
            self::$logged = true;
            Log::critical('auth.session_config_unsafe', ['problems' => $problems]);
        }

        return false;
    }
}
