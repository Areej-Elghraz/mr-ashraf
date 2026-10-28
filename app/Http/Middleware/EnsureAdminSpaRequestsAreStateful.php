<?php

namespace App\Http\Middleware;

use App\Support\Auth\AdminSession;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

/**
 * Sanctum's stateful pipeline (cookies, session, CSRF) — but ONLY for an EXACT Admin SPA Origin.
 * Sanctum's own check matches the host while ignoring the scheme and also trusts a Referer, so
 * `http://manage8…` or a Referer-only request would otherwise get a session.
 */
class EnsureAdminSpaRequestsAreStateful extends EnsureFrontendRequestsAreStateful
{
    public static function fromFrontend($request)
    {
        return AdminSession::allowsOrigin($request->headers->get('Origin'));
    }
}
