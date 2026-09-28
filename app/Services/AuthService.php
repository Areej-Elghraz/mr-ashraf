<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function login(string $identifier, string $password): array
    {
        $field = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';
        $user = User::where($field, $identifier)->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'identifier' => ['بيانات الدخول غير صحيحة.'],
            ]);
        }

        // Enforce single active session
        $user->tokens()->delete();

        $accessToken = $user->createToken('admin_access', ['access'], now()->addHours(2));
        $rememberToken = $user->createToken('admin_remember', ['refresh'], now()->addDays(14));

        return [
            'access_token' => $accessToken->plainTextToken,
            'remember_token' => $rememberToken->plainTextToken,
            'user' => $user,
        ];
    }

    public function refresh(User $user, $currentAccessTokenId): array
    {
        // Enforce single active session
        $user->tokens()->delete();

        $newAccessToken = $user->createToken('admin_access', ['access'], now()->addHours(2));
        $newRememberToken = $user->createToken('admin_remember', ['refresh'], now()->addDays(14));

        return [
            'access_token' => $newAccessToken->plainTextToken,
            'remember_token' => $newRememberToken->plainTextToken,
            'user' => $user,
        ];
    }

    public function changePassword(User $user, string $currentPassword, string $newPassword): void
    {
        if (! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['كلمة المرور الحالية غير صحيحة.'],
            ]);
        }

        $user->password = Hash::make($newPassword);
        $user->save();

        $user->tokens()->delete();
    }

    public function resetPassword(string $identifier, string $newPassword): void
    {
        $field = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';
        $user = User::where($field, $identifier)->first();

        if ($user) {
            $user->password = Hash::make($newPassword);
            $user->save();
            $user->tokens()->delete();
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
}
