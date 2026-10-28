<?php

namespace App\Http\Middleware;

use App\Exceptions\AuthFlowException;
use App\Support\Auth\AdminSession;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\TransientToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Legacy Bearer endpoints (`auth/login`, `auth/login/verify`, `auth/login/resend`, `auth/refresh`, `auth/logout`):
 * never usable by the SPA session. A request from an Admin SPA origin or authenticated by a
 * session cannot obtain, rotate or drop Bearer tokens (TransientToken::can() would pass
 * `abilities:refresh`).
 */
class BearerOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if (AdminSession::allowsOrigin($request->headers->get('Origin'))
            || AdminSession::isSessionRequest($request)
            || $request->user()?->currentAccessToken() instanceof TransientToken) {
            throw AuthFlowException::forbidden('BEARER_NOT_ALLOWED');
        }

        return $next($request);
    }
}
