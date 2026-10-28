<?php

namespace App\Http\Middleware;

use App\Exceptions\AuthFlowException;
use App\Support\Auth\AdminSession;
use App\Support\Auth\AdminSessionConfig;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Admin SPA session endpoints (`auth/csrf`, `auth/session/*`): reachable only through
 * Sanctum's stateful pipeline (session + CSRF) from an EXACT configured Admin origin
 * (Sanctum's own stateful check ignores the scheme and also accepts a Referer). Disabled
 * feature ⇒ 404; unsafe production session configuration ⇒ 503 (fail closed). Never cached.
 * Only `csrf` and `logout` persist a new guest session (AdminSession::persistGuest); the login
 * and Email OTP steps persist through the state they store.
 */
class AdminSpa
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('mr_ashraf.admin_session.enabled')) {
            abort(404);
        }

        if (! AdminSessionConfig::safe()) {
            throw new AuthFlowException('SESSION_CONFIG_UNSAFE', 503);
        }

        if (! AdminSession::isSessionRequest($request) || ! AdminSession::allowsOrigin($request->headers->get('Origin'))) {
            throw AuthFlowException::forbidden('ORIGIN_NOT_ALLOWED');
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
