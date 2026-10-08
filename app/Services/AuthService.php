<?php

namespace App\Services;

use App\Models\User;
use App\Support\AccountLock;
use App\Support\AuthPolicy;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Single-session token lifecycle. Every rotation / revocation runs under AccountLock
 * (users row, then personal_access_tokens), so concurrent logins / refreshes / password
 * changes are serialized and at most one access + refresh pair is ever valid.
 */
class AuthService
{
    public function login(string $identifier, string $password): array
    {
        $field = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';
        $user = User::where($field, $identifier)->first();

        // Password check outside the lock (no bcrypt work while holding it).
        if (! $user || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'identifier' => ['بيانات الدخول غير صحيحة.'],
            ]);
        }

        // Enforce single active session
        return AccountLock::run($user, function () use ($user) {
            $user->tokens()->delete();

            return $this->issueTokenPair($user);
        });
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

            // Enforce single active session
            $user->tokens()->delete();

            return $this->issueTokenPair($user);
        });
    }

    /**
     * Revoke the whole (single) session: the access AND the refresh token.
     */
    public function logout(User $user): void
    {
        AccountLock::run($user, fn () => $user->tokens()->delete());
    }

    public function changePassword(User $user, string $currentPassword, string $newPassword): void
    {
        if (! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['كلمة المرور الحالية غير صحيحة.'],
            ]);
        }

        AccountLock::run($user, function () use ($user, $newPassword) {
            $user->password = Hash::make($newPassword);
            $user->save();

            $user->tokens()->delete();
        });
    }

    public function resetPassword(string $identifier, string $newPassword): void
    {
        $field = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';
        $user = User::where($field, $identifier)->first();

        if ($user) {
            AccountLock::run($user, function () use ($user, $newPassword) {
                $user->password = Hash::make($newPassword);
                $user->save();
                $user->tokens()->delete();
            });
        }
    }

    public function changeEmail(User $user, string $newEmail): void
    {
        $user->email = $newEmail;
        $user->save();
    }

    public function changePhone(User $user, string $newPhone): void
    {
        $user->phone = $newPhone;
        $user->save();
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
