<?php

namespace Tests\Concerns;

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * A minimal browser for the Admin SPA session: each "device" keeps its own session cookie and
 * CSRF token and always sends the Admin Origin. Requests go through the real Sanctum stateful
 * pipeline (cookie encryption, session, CSRF — enforced in tests by ValidateAdminCsrfToken).
 * Production-like cookie settings: `__Host-` name, Secure, database sessions.
 */
trait InteractsWithAdminSpa
{
    use InteractsWithAdminOtp;

    protected string $spaOrigin = 'https://manage8.mrashraf.test';

    protected function configureAdminSpa(): void
    {
        config([
            'mr_ashraf.admin_session.enabled' => true,
            'mr_ashraf.admin_session.origins' => [$this->spaOrigin],
            'sanctum.stateful' => [parse_url($this->spaOrigin, PHP_URL_HOST)],
            'cors.allowed_origins' => ['https://mrashraf.test', $this->spaOrigin],
            'session.driver' => 'database',
            'session.cookie' => '__Host-mra_admin',
            'session.secure' => true,
        ]);
    }

    /**
     * @return array{cookie: ?string, csrf: ?string, origin: string, last: ?TestResponse}
     */
    protected function device(?string $origin = null): array
    {
        return ['cookie' => null, 'csrf' => null, 'origin' => $origin ?? $this->spaOrigin, 'last' => null];
    }

    protected function spa(array &$device, string $method, string $uri, array $data = [], array $headers = []): TestResponse
    {
        // A fresh request like a real browser's: nothing cached from the previous request (the
        // test application keeps guards and the session store between requests).
        $this->app['auth']->forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->app->forgetInstance('auth.driver');
        $this->flushHeaders();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->withCredentials();

        $headers = array_merge(['Origin' => $device['origin']], $device['csrf'] ? ['X-CSRF-TOKEN' => $device['csrf']] : [], $headers);

        if ($device['cookie'] !== null) {
            $this->withCookie((string) config('session.cookie'), $device['cookie']);
        }

        $response = $this->withHeaders($headers)->json($method, $uri, $data);

        $this->flushHeaders();
        $this->defaultCookies = [];

        if ($cookie = $this->sessionCookie($response)) {
            $device['cookie'] = $response->getCookie((string) config('session.cookie'))->getValue();
        }

        if (is_string($token = $response->json('data.csrf_token'))) {
            $device['csrf'] = $token;
        }

        $device['last'] = $response;

        return $response;
    }

    protected function sessionCookie(TestResponse $response): ?Cookie
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === config('session.cookie')) {
                return $cookie;
            }
        }

        return null;
    }

    /** GET /auth/csrf (also creates the guest session). */
    protected function csrf(array &$device): TestResponse
    {
        return $this->spa($device, 'GET', '/api/v1/auth/csrf')->assertOk();
    }

    /**
     * Full SPA login: csrf → password (code mailed) → Email OTP.
     */
    protected function spaLogin(array &$device, User $user, string $password = 'password', bool $remember = false): TestResponse
    {
        $this->fakeMail();
        $this->csrf($device);
        $this->spa($device, 'POST', '/api/v1/auth/session/login', [
            'identifier' => $user->email,
            'password' => $password,
            'remember' => $remember,
        ])->assertOk()->assertJsonPath('data.otp_required', true);

        return $this->spa($device, 'POST', '/api/v1/auth/session/otp/verify', ['code' => $this->lastOtp()])->assertOk();
    }
}
