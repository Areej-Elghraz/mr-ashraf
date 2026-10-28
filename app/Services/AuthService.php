<?php

namespace App\Services;

use App\Exceptions\AuthFlowException;
use App\Models\User;
use App\Support\AccountLock;
use App\Support\Auth\ExactIdentifier;
use App\Support\AuthPolicy;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Credentials, the legacy Bearer token pair and account-wide revocation. Every rotation /
 * revocation runs under AccountLock (users row, then personal_access_tokens / sessions), so
 * concurrent logins / refreshes / revocations are serialized.
 *
 * Bearer tokens are issued ONLY after the Email OTP (login → otp_token → completeBearerOtp): there is no
 * password-only path to a token. The SPA session flow lives in SessionAuthController.
 */
class AuthService
{
    /**
     * bcrypt hash of a random, discarded value: checked when the identifier matches no account
     * so an unknown identifier costs the same bcrypt work as a known one (no timing oracle).
     */
    private const DUMMY_HASH = '$2y$12$WcjGJsrRphLYA9uRfXe4guc3oQgs.mVsibjYDLLQcGjnYm7HgX6..';

    public function __construct(private LoginOtpService $otp) {}

    /**
     * Resolve the Admin for an identifier + password, or fail with the single generic 422.
     * The identifier must match the stored email / phone EXACTLY (ExactIdentifier: no case,
     * digit-script or collation folding). Failed attempts count per ACCOUNT when the identifier
     * matches one (email and phone share the budget, any IP), otherwise per normalized text, on
     * top of the per-IP route limiter. A non-matching spelling never touches the account budget,
     * and it costs the same bcrypt work as a real account (DUMMY_HASH).
     *
     * @throws ValidationException|AuthFlowException
     */
    public function verifyCredentials(string $identifier, string $password): User
    {
        $user = ExactIdentifier::find($identifier);
        $throttleKey = $user
            ? 'login-account|'.$user->getKey()
            : 'login-identifier|'.hash('sha256', mb_strtolower(trim($identifier)));

        if (RateLimiter::tooManyAttempts($throttleKey, AuthPolicy::loginIdentifierMaxAttempts())) {
            throw AuthFlowException::tooManyAttempts('LOGIN_LOCKED', RateLimiter::availableIn($throttleKey));
        }

        // Password check outside any lock (no bcrypt work while holding it).
        $valid = Hash::check($password, $user?->password ?? self::DUMMY_HASH) && $user !== null;

        if (! $valid) {
            RateLimiter::hit($throttleKey, AuthPolicy::loginIdentifierDecaySeconds());

            throw ValidationException::withMessages([
                'identifier' => ['بيانات الدخول غير صحيحة.'],
            ]);
        }

        RateLimiter::clear($throttleKey);

        return $user;
    }

    /**
     * Legacy Bearer login, step 1: the password never yields tokens by itself. It issues an Email
     * OTP bound to a single-use challenge token (`otp_token`) and mails the code to the account email.
     *
     * @return array{otp_required: true, otp_token: string, otp_token_expires_in: int, otp_expires_in: int, resend_after_seconds: int, masked_email: string}
     *
     * @throws AuthFlowException
     */
    public function login(string $identifier, string $password): array
    {
        $user = $this->verifyCredentials($identifier, $password);
        $token = Str::random(64);
        $issued = $this->otp->issue($user, LoginOtpService::BEARER, $token);

        return [
            'otp_required' => true,
            'otp_token' => $token,
            'otp_token_expires_in' => $issued['expires_in'],
            'otp_expires_in' => $issued['expires_in'],
            'resend_after_seconds' => $issued['resend_after_seconds'],
            'masked_email' => LoginOtpService::maskEmail((string) $user->email),
        ];
    }

    /**
     * Legacy Bearer login, resend: a new code for the same challenge (cooldown, resend cap).
     *
     * @return array{otp_expires_in: int, resend_after_seconds: int}
     *
     * @throws AuthFlowException
     */
    public function resendBearerOtp(string $otpToken): array
    {
        $user = $this->otp->userForBinding(LoginOtpService::BEARER, $otpToken)
            ?? throw AuthFlowException::unauthorized('LOGIN_CHALLENGE_INVALID');
        $issued = $this->otp->issue($user, LoginOtpService::BEARER, $otpToken);

        return ['otp_expires_in' => $issued['expires_in'], 'resend_after_seconds' => $issued['resend_after_seconds']];
    }

    /**
     * Legacy Bearer login, step 2: a valid Email OTP for the challenge issues the token pair.
     * Single active Bearer session: previous tokens are revoked. A challenge dies after the
     * configured wrong codes, on expiry, or when the account was revoked meanwhile.
     *
     * @return array{access_token: string, remember_token: string, user: User}
     *
     * @throws AuthFlowException
     */
    public function completeBearerOtp(string $otpToken, string $code): array
    {
        $user = $this->otp->userForBinding(LoginOtpService::BEARER, $otpToken)
            ?? throw AuthFlowException::unauthorized('LOGIN_CHALLENGE_INVALID');

        // Outcomes are returned (not thrown) from the locked unit so attempt bookkeeping commits.
        [$status, $detail] = AccountLock::run($user, function () use ($user, $otpToken, $code) {
            [$status, $retry] = $this->otp->verify($user, LoginOtpService::BEARER, $otpToken, $code);

            if ($status !== 'ok') {
                return [$status, $retry];
            }

            $user->tokens()->delete();

            return ['ok', $this->issueTokenPair($user)];
        });

        return match ($status) {
            'ok' => $detail,
            'locked' => throw AuthFlowException::tooManyAttempts('OTP_LOCKED', $detail),
            'gone' => throw AuthFlowException::unauthorized('LOGIN_CHALLENGE_INVALID'),
            default => throw new AuthFlowException('OTP_INVALID', 422),
        };
    }

    /**
     * Rotate the pair. The presented refresh token must still exist when the lock is held:
     * a replayed, concurrently used or already revoked (logout / password reset / profile
     * change) refresh token is rejected (401) and never mints a new pair.
     *
     * @throws AuthenticationException
     */
    public function refresh(User $user, $currentAccessTokenId): array
    {
        return AccountLock::run($user, function () use ($user, $currentAccessTokenId) {
            if ($user->tokens()->whereKey($currentAccessTokenId)->delete() !== 1) {
                throw new AuthenticationException;
            }

            // Enforce single active Bearer session
            $user->tokens()->delete();

            return $this->issueTokenPair($user);
        });
    }

    /**
     * Legacy Bearer logout: revoke the Bearer session (access AND refresh token).
     */
    public function logout(User $user): void
    {
        AccountLock::run($user, fn () => $user->tokens()->delete());
    }

    /**
     * Revoke EVERYTHING of the account: every SPA session (server-side, through the epoch the
     * sessions are bound to, plus their rows) and every Bearer token. A session row written
     * back later by a request already in flight is still rejected by its stale epoch.
     */
    public function revokeAllAccess(User $user): void
    {
        AccountLock::run($user, function () use ($user) {
            User::query()->whereKey($user->id)->increment('auth_epoch');
            $user->forceFill(['auth_epoch' => (int) User::query()->whereKey($user->id)->value('auth_epoch')])
                ->syncOriginalAttribute('auth_epoch');

            $user->tokens()->delete();

            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))
                    ->table(config('session.table', 'sessions'))
                    ->where('user_id', $user->id)
                    ->delete();
            }
        });
    }

    /**
     * Current-password check for an authenticated Admin (change password / email / phone,
     * session confirmation). Wrong passwords count per account (any IP): a stolen session or
     * token cannot brute-force the password behind it. Validation errors never count.
     *
     * @throws AuthFlowException LOGIN_LOCKED (429)
     */
    public function checkCurrentPassword(User $user, string $password): bool
    {
        $key = "current-password|{$user->id}";

        if (RateLimiter::tooManyAttempts($key, AuthPolicy::loginIdentifierMaxAttempts())) {
            throw AuthFlowException::tooManyAttempts('LOGIN_LOCKED', RateLimiter::availableIn($key));
        }

        if (! Hash::check($password, $user->password)) {
            RateLimiter::hit($key, AuthPolicy::loginIdentifierDecaySeconds());

            return false;
        }

        RateLimiter::clear($key);

        return true;
    }

    public function changePassword(User $user, string $currentPassword, string $newPassword): void
    {
        if (! $this->checkCurrentPassword($user, $currentPassword)) {
            throw ValidationException::withMessages([
                'current_password' => ['كلمة المرور الحالية غير صحيحة.'],
            ]);
        }

        AccountLock::run($user, function () use ($user, $newPassword) {
            $user->password = Hash::make($newPassword);
            $user->save();

            $this->revokeAllAccess($user);
        });
    }

    public function resetPassword(string $identifier, string $newPassword): void
    {
        $user = ExactIdentifier::find($identifier);

        if ($user) {
            AccountLock::run($user, function () use ($user, $newPassword) {
                $user->password = Hash::make($newPassword);
                $user->save();

                $this->revokeAllAccess($user);
            });
        }
    }

    /**
     * @return array{access_token: string, remember_token: string, user: User}
     */
    protected function issueTokenPair(User $user): array
    {
        $accessToken = $user->createToken('admin_access', ['access'], now()->addMinutes(AuthPolicy::accessTokenLifetimeMinutes()));
        $rememberToken = $user->createToken('admin_remember', ['refresh'], now()->addDays(AuthPolicy::refreshTokenLifetimeDays()));

        return [
            'access_token' => $accessToken->plainTextToken,
            'remember_token' => $rememberToken->plainTextToken,
            'user' => $user,
        ];
    }
}
