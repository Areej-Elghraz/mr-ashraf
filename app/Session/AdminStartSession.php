<?php

namespace App\Session;

use App\Support\Auth\AdminSession;
use App\Support\AuthPolicy;
use Closure;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * StartSession with the Admin cookie policy (bound in AppServiceProvider, so Sanctum's stateful
 * pipeline uses it too):
 *
 * - Expiry from the session's own policy (AdminSession::cookieExpiry): Remember Me OFF, pending
 *   and guest sessions get a browser-session cookie; ON gets min(idle end, absolute end).
 * - SameSite from AuthPolicy (Sanctum forces `lax` into the session config on every request).
 * - Always HttpOnly. A `__Host-` cookie name forces Secure, Path=/ and no Domain (host-only).
 * - API requests persist a session (row + cookie) only when it is needed: an Admin SPA session
 *   route (`admin.spa` marks it) or a session that carries state. A cookie-less request from the
 *   Admin origin to any other API route (e.g. a 401 on /admin/*) creates nothing (G2.5 F-2).
 */
class AdminStartSession extends StartSession
{
    /** Session keys every started session has; holding only these is "no state". */
    private const BOOKKEEPING_KEYS = ['_token', '_previous', '_flash'];

    private ?Request $currentRequest = null;

    public function handle($request, Closure $next)
    {
        $this->currentRequest = $request;

        try {
            return parent::handle($request, $next);
        } finally {
            $this->currentRequest = null;
        }
    }

    protected function saveSession($request)
    {
        if ($this->shouldPersist($request->session())) {
            parent::saveSession($request);
        }
    }

    protected function addCookieToResponse(Response $response, Session $session)
    {
        $config = $this->manager->getSessionConfig();

        if (! $this->sessionIsPersistent($config) || ! $this->shouldPersist($session)) {
            return;
        }

        $hostPrefixed = str_starts_with($session->getName(), '__Host-');

        $response->headers->setCookie(new Cookie(
            $session->getName(),
            $session->getId(),
            AdminSession::cookieExpiry($session),
            $hostPrefixed ? '/' : $config['path'],
            $hostPrefixed ? null : $config['domain'],
            $hostPrefixed ? true : (bool) $config['secure'],
            true,
            false,
            AuthPolicy::sessionSameSite(),
            $config['partitioned'] ?? false,
        ));
    }

    private function shouldPersist(Session $session): bool
    {
        $request = $this->currentRequest;

        // Web routes keep the framework behaviour (out of the Admin API scope).
        if (! $request || ! $request->is('api/*') || $request->attributes->get(AdminSession::PERSIST) === true) {
            return true;
        }

        return array_diff(array_keys($session->all()), self::BOOKKEEPING_KEYS) !== [];
    }
}
