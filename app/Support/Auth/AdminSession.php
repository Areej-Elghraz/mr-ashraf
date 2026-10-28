<?php

namespace App\Support\Auth;

use App\Models\User;
use App\Services\LoginOtpService;
use App\Support\AuthPolicy;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Sanctum\TransientToken;

/**
 * The Admin SPA session lifecycle (Sanctum stateful, `web` session guard). States:
 *
 * - guest:   no user, maybe a CSRF token.
 * - pending: password verified, NOT authenticated (no Auth::login), waiting for the Email OTP
 *            of its challenge (bound to `pending_id`). Expires quickly.
 * - full:    Auth::login after the Email OTP. Carries the policy: remember flag, fixed `issued_at`
 *            (absolute lifetime), sliding `last_seen_at` (idle timeout), the account `epoch`
 *            (revocation), `confirmed_at` (recent password + Email OTP confirmation) and `sid`
 *            (random id this session's step-up challenge is bound to).
 *
 * Every transition regenerates the session id and the CSRF token. Nothing here is trusted
 * without evaluate(): a full session is valid only while its epoch matches the account and
 * both timeouts hold.
 */
final class AdminSession
{
    public const PENDING = 'admin_auth_pending';

    public const AUTH = 'admin_auth';

    /** Request attribute: this API request may persist a new guest session (see persistGuest). */
    public const PERSIST = 'admin_session_persist';

    public static function isSessionRequest(Request $request): bool
    {
        return $request->attributes->get('sanctum') === true && $request->hasSession();
    }

    /** The request is authenticated through the SPA session (not a Bearer token). */
    public static function isSessionAuthenticated(Request $request): bool
    {
        return self::isSessionRequest($request)
            && $request->user()?->currentAccessToken() instanceof TransientToken;
    }

    public static function startPending(Request $request, User $user, bool $remember): int
    {
        $session = $request->session();
        $session->invalidate();
        $session->regenerateToken();

        $lifetime = AuthPolicy::pendingSessionSeconds();
        $pendingId = Str::random(40);
        $session->put(self::PENDING, [
            'user_id' => $user->id,
            'pending_id' => $pendingId,
            'remember' => $remember,
            'epoch' => (int) $user->auth_epoch,
            'expires_at' => now()->getTimestamp() + $lifetime,
        ]);

        return $lifetime;
    }

    /**
     * Keep this request's (guest) session although it holds only a CSRF token: the response
     * hands that token to the SPA. Any other API request persists a session only with state.
     */
    public static function persistGuest(Request $request): void
    {
        $request->attributes->set(self::PERSIST, true);
    }

    /**
     * @return array{user_id: int, pending_id: string, remember: bool, epoch: int, expires_at: int}|null
     */
    public static function pending(Request $request): ?array
    {
        $pending = $request->session()->get(self::PENDING);

        if (! is_array($pending) || ! is_int($pending['expires_at'] ?? null) || $pending['expires_at'] <= now()->getTimestamp()) {
            return null;
        }

        return $pending;
    }

    public static function updatePending(Request $request, array $pending): void
    {
        $request->session()->put(self::PENDING, $pending);
    }

    public static function forgetPending(Request $request): void
    {
        $pendingId = $request->session()->get(self::PENDING.'.pending_id');

        if (is_string($pendingId)) {
            app(LoginOtpService::class)->discard(LoginOtpService::LOGIN, $pendingId);
        }

        $request->session()->forget(self::PENDING);
    }

    /**
     * Full authentication (after the Email OTP): a NEW session id and CSRF token, the fixed absolute
     * start and the current account epoch.
     */
    public static function complete(Request $request, User $user, bool $remember): void
    {
        $session = $request->session();
        $session->forget(self::PENDING);

        // login() migrates the session id; the CSRF token is regenerated explicitly.
        Auth::guard('web')->login($user);
        $session->regenerateToken();

        $now = now()->getTimestamp();
        $session->put(self::AUTH, [
            'remember' => $remember,
            'issued_at' => $now,
            'last_seen_at' => $now,
            'epoch' => (int) $user->auth_epoch,
            'confirmed_at' => $now,
            'sid' => Str::random(40),
        ]);
    }

    /**
     * Null when the full session is valid, otherwise the error code. Never extends anything.
     */
    public static function evaluate(Request $request, User $user): ?string
    {
        $auth = $request->session()->get(self::AUTH);

        if (! is_array($auth) || ! is_int($auth['issued_at'] ?? null) || ! is_int($auth['last_seen_at'] ?? null)) {
            return 'UNAUTHENTICATED';
        }

        if ((int) ($auth['epoch'] ?? -1) !== (int) $user->auth_epoch) {
            return 'SESSION_REVOKED';
        }

        $remember = (bool) ($auth['remember'] ?? false);
        $now = now()->getTimestamp();

        if ($now - $auth['issued_at'] >= AuthPolicy::sessionAbsoluteSeconds($remember)
            || $now - $auth['last_seen_at'] >= AuthPolicy::sessionIdleSeconds($remember)) {
            return 'SESSION_EXPIRED';
        }

        return null;
    }

    /** Sliding idle expiration: called only after genuine, successful authenticated activity. */
    public static function touch(Request $request): void
    {
        $auth = $request->session()->get(self::AUTH);

        if (is_array($auth) && Auth::guard('web')->check()) {
            $auth['last_seen_at'] = now()->getTimestamp();
            $request->session()->put(self::AUTH, $auth);
        }
    }

    /** Random id of this full session (the binding of its step-up Email OTP challenge). */
    public static function sid(Request $request): ?string
    {
        $sid = $request->session()->get(self::AUTH.'.sid');

        return is_string($sid) && $sid !== '' ? $sid : null;
    }

    public static function confirm(Request $request): int
    {
        $auth = (array) $request->session()->get(self::AUTH);
        $auth['confirmed_at'] = now()->getTimestamp();
        $request->session()->put(self::AUTH, $auth);

        return AuthPolicy::recentAuthSeconds();
    }

    public static function recentlyConfirmed(Request $request): bool
    {
        $confirmed = $request->session()->get(self::AUTH.'.confirmed_at');

        return is_int($confirmed) && now()->getTimestamp() - $confirmed < AuthPolicy::recentAuthSeconds();
    }

    /**
     * End THIS session only: the user is logged out of it, its data is destroyed, and the id
     * and CSRF token are replaced (users.remember_token is never touched: other devices stay).
     */
    public static function end(Request $request): void
    {
        if (! $request->hasSession()) {
            return;
        }

        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logoutCurrentDevice();
        }

        // `auth:sanctum` cached the user on its guard (the default guard for this request); the
        // replacement guest session must not be stamped with the Admin's user_id.
        Auth::guard('sanctum')->forgetUser();

        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    /**
     * Public session metadata (no secrets).
     *
     * @return array{remember: bool, idle_timeout_seconds: int, idle_expires_at: string, absolute_expires_at: string}
     */
    public static function describe(Request $request): array
    {
        $auth = (array) $request->session()->get(self::AUTH);
        $remember = (bool) ($auth['remember'] ?? false);
        $idle = AuthPolicy::sessionIdleSeconds($remember);
        $absoluteEnd = (int) ($auth['issued_at'] ?? 0) + AuthPolicy::sessionAbsoluteSeconds($remember);
        $idleEnd = min((int) ($auth['last_seen_at'] ?? 0) + $idle, $absoluteEnd);

        return [
            'remember' => $remember,
            'idle_timeout_seconds' => $idle,
            'idle_expires_at' => now()->setTimestamp($idleEnd)->toIso8601ZuluString(),
            'absolute_expires_at' => now()->setTimestamp($absoluteEnd)->toIso8601ZuluString(),
        ];
    }

    /**
     * Session cookie expiry: Remember Me ON ⇒ the earlier of the idle and the absolute end;
     * OFF, pending or guest ⇒ 0 (a browser-session cookie, gone when the browser closes).
     */
    public static function cookieExpiry(Session $session): int
    {
        $auth = $session->get(self::AUTH);

        if (! is_array($auth) || ! ($auth['remember'] ?? false) || ! is_int($auth['issued_at'] ?? null)) {
            return 0;
        }

        return min(
            (int) $auth['last_seen_at'] + AuthPolicy::sessionIdleSeconds(true),
            $auth['issued_at'] + AuthPolicy::sessionAbsoluteSeconds(true),
        );
    }

    public static function allowsOrigin(?string $origin): bool
    {
        return $origin !== null
            && (bool) config('mr_ashraf.admin_session.enabled')
            && in_array($origin, (array) config('mr_ashraf.admin_session.origins'), true)
            && AdminSessionConfig::safe();
    }
}
