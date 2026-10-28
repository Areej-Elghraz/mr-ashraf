<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

/**
 * CSRF for the Admin SPA session (Sanctum stateful pipeline, `sanctum.middleware`):
 *
 * - Every non-read request needs the session's token in `X-CSRF-TOKEN` (from GET /auth/csrf or
 *   the latest auth response). No Sec-Fetch-Site shortcut: a token is always required.
 * - No XSRF-TOKEN cookie: the dashboard is on another host and could not read it anyway; the
 *   token travels only in JSON bodies and request headers.
 * - Enforced in automated tests too (the framework skips CSRF while running unit tests), so the
 *   tests prove the protection instead of bypassing it.
 */
class ValidateAdminCsrfToken extends ValidateCsrfToken
{
    protected $addHttpCookie = false;

    protected function runningUnitTests()
    {
        return false;
    }

    protected function hasValidOrigin($request)
    {
        return false;
    }
}
