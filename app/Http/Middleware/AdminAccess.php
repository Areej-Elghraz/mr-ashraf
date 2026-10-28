<?php

namespace App\Http\Middleware;

use App\Exceptions\AuthFlowException;
use App\Support\Auth\AdminSession;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Laravel\Sanctum\Contracts\HasAbilities;
use Laravel\Sanctum\Exceptions\MissingAbilityException;
use Laravel\Sanctum\TransientToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin authorization for BOTH credentials (replaces `abilities:access`; runs after
 * `auth:sanctum`). Sanctum gives a session user a TransientToken whose can() is true for ANY
 * ability, so ability middleware alone would let a session reach token-only routes. Here:
 *
 * - Bearer token: must carry the `access` ability (unchanged; the `refresh` token gets 403).
 * - SPA session: only through Sanctum's stateful pipeline, from an exact Admin origin, as a
 *   FULL session (after the Email OTP) whose epoch and timeouts hold. Pending-OTP sessions are not
 *   authenticated at all. Successful, non-passive requests extend the idle timeout.
 * - Anything else (e.g. a session user outside the stateful pipeline) is rejected.
 */
class AdminAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            throw new AuthenticationException;
        }

        $token = $user->currentAccessToken();

        if ($token instanceof TransientToken) {
            if (! AdminSession::isSessionRequest($request)) {
                throw new AuthenticationException;
            }

            if (! AdminSession::allowsOrigin($request->headers->get('Origin'))) {
                throw AuthFlowException::forbidden('ORIGIN_NOT_ALLOWED');
            }

            if ($code = AdminSession::evaluate($request, $user)) {
                AdminSession::end($request);

                throw AuthFlowException::unauthorized($code);
            }

            $response = $next($request);

            if ($response->getStatusCode() < 400 && ! $request->headers->has('X-Passive-Request')) {
                AdminSession::touch($request);
            }

            return $response;
        }

        if (! $token instanceof HasAbilities || ! $token->can('access')) {
            throw new MissingAbilityException(['access']);
        }

        return $next($request);
    }
}
