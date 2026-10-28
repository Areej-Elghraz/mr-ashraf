<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\BearerOtpResendRequest;
use App\Http\Requests\Auth\BearerOtpVerifyRequest;
use App\Http\Requests\Auth\ChangeEmailRequest;
use App\Http\Requests\Auth\ChangeEmailVerifyRequest;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\ChangePhoneRequest;
use App\Http\Requests\Auth\ChangePhoneVerifyRequest;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\VerifyOtpRequest;
use App\Http\Resources\AdminResource;
use App\Models\User;
use App\Services\AuthService;
use App\Services\OtpService;
use App\Support\AccountLock;
use App\Support\Auth\AdminSession;
use App\Support\Auth\ExactIdentifier;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class AuthController extends Controller
{
    use ApiResponseTrait;

    private AuthService $authService;

    private OtpService $otpService;

    public function __construct(AuthService $authService, OtpService $otpService)
    {
        $this->authService = $authService;
        $this->otpService = $otpService;
    }

    /**
     * Legacy Bearer login, step 1 (password): an Email OTP challenge (code mailed), never tokens.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $data = $this->authService->login($request->validated('identifier'), $request->validated('password'));

        return $this->successResponse($data, 'تم إرسال رمز التحقق إلى بريدك الإلكتروني.');
    }

    /**
     * Legacy Bearer login, step 2 (Email OTP): the token pair, same shape as the former login.
     */
    public function loginVerify(BearerOtpVerifyRequest $request): JsonResponse
    {
        $data = $this->authService->completeBearerOtp($request->validated('otp_token'), $request->validated('code'));

        return $this->successResponse([
            'access_token' => $data['access_token'],
            'remember_token' => $data['remember_token'],
            'user' => new AdminResource($data['user']),
        ], 'تم تسجيل الدخول بنجاح.');
    }

    /**
     * Legacy Bearer login, resend: a new code for the same challenge token.
     */
    public function loginResend(BearerOtpResendRequest $request): JsonResponse
    {
        return $this->successResponse(
            $this->authService->resendBearerOtp($request->validated('otp_token')),
            'تم إرسال رمز تحقق جديد إلى بريدك الإلكتروني.'
        );
    }

    public function refresh(Request $request): JsonResponse
    {
        if (! $request->user()->tokenCan('refresh')) {
            return $this->errorResponse('صلاحية الرمز غير صالحة.', null, 403);
        }

        $data = $this->authService->refresh($request->user(), $request->user()->currentAccessToken()->id);

        return $this->successResponse([
            'access_token' => $data['access_token'],
            'remember_token' => $data['remember_token'],
            'user' => new AdminResource($data['user']),
        ], 'تم تجديد الرمز بنجاح.');
    }

    public function me(Request $request): JsonResponse
    {
        if (! $request->user()->tokenCan('access')) {
            return $this->errorResponse('صلاحية الرمز غير صالحة.', null, 403);
        }

        return $this->successResponse([
            'user' => new AdminResource($request->user()),
        ], 'تم جلب البيانات بنجاح.');
    }

    public function logout(Request $request): JsonResponse
    {
        // Single-session: revoke the access AND the refresh token of the session.
        $this->authService->logout($request->user());

        return $this->successResponse([], 'تم تسجيل الخروج بنجاح.');
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        if (! $request->user()->tokenCan('access')) {
            return $this->errorResponse('صلاحية الرمز غير صالحة.', null, 403);
        }

        $this->authService->changePassword(
            $request->user(),
            $request->validated('current_password'),
            $request->validated('password')
        );

        // Every session and token was revoked, this one included.
        AdminSession::end($request);

        return $this->successResponse([], 'تم تغيير كلمة المرور بنجاح.');
    }

    public function changeEmailInitiate(ChangeEmailRequest $request): JsonResponse
    {
        $user = $request->user();
        if (! $this->authService->checkCurrentPassword($user, $request->validated('current_password'))) {
            return $this->errorResponse('البيانات المدخلة غير صحيحة.', ['current_password' => ['كلمة المرور الحالية غير صحيحة.']], 422);
        }

        $newEmail = $request->validated('new_email');
        if ($newEmail === $user->email) {
            return $this->errorResponse('البيانات المدخلة غير صحيحة.', ['new_email' => ['يجب أن يكون البريد الإلكتروني الجديد مختلفًا عن البريد الحالي.']], 422);
        }

        // Cooldown (429) / delivery failure propagate to the global API handler BEFORE the
        // pending change is touched: a blocked request never alters an issued OTP's target.
        // The target is also bound to the issued code itself (applied on verification).
        $expiresIn = $this->otpService->generateAndSendOtp($user, 'change_email', $newEmail, $newEmail);
        Cache::put("pending_email_{$user->id}", $newEmail, now()->addMinutes(10));

        return $this->successResponse(
            $this->verificationIssuedPayload($user, 'change_email', $expiresIn),
            'تم إرسال رمز التحقق.'
        );
    }

    public function changeEmailVerify(ChangeEmailVerifyRequest $request): JsonResponse
    {
        $user = $request->user();

        // One account-locked unit: consume the code, apply its target, revoke the session.
        return AccountLock::run($user, function () use ($user, $request) {
            $pendingEmail = Cache::get("pending_email_{$user->id}");

            if (! $pendingEmail) {
                return $this->errorResponse('لم يتم العثور على طلب تغيير البريد الإلكتروني أو أنه قد انتهت صلاحيته.', null, 400);
            }

            $verified = $this->otpService->consumeOtp($user, $request->validated('otp'), 'change_email');

            if (! $verified) {
                return $this->errorResponse('رمز التحقق غير صحيح أو منتهي الصلاحية.', null, 400);
            }

            $newEmail = $verified['context'] ?? $pendingEmail;

            // Re-check uniqueness
            if (User::where('email', $newEmail)->where('id', '!=', $user->id)->exists()) {
                return $this->errorResponse('البيانات المدخلة غير صحيحة.', ['new_email' => ['هذا البريد الإلكتروني مستخدم بالفعل.']], 422);
            }

            $user->email = $newEmail;
            $user->save();

            Cache::forget("pending_email_{$user->id}");
            // Every session and token is revoked, this one included.
            $this->authService->revokeAllAccess($user);
            AdminSession::end($request);

            return $this->successResponse([
                'reauthentication_required' => true,
            ], 'تم تحديث البيانات بنجاح.');
        });
    }

    public function changePhoneInitiate(ChangePhoneRequest $request): JsonResponse
    {
        $user = $request->user();
        if (! $this->authService->checkCurrentPassword($user, $request->validated('current_password'))) {
            return $this->errorResponse('البيانات المدخلة غير صحيحة.', ['current_password' => ['كلمة المرور الحالية غير صحيحة.']], 422);
        }

        $newPhone = $request->validated('new_phone');
        if ($newPhone === $user->phone) {
            return $this->errorResponse('البيانات المدخلة غير صحيحة.', ['new_phone' => ['يجب أن يكون رقم الهاتف الجديد مختلفًا عن الرقم الحالي.']], 422);
        }

        // Sent to the CURRENT email. Cooldown (429) / delivery failure propagate before the
        // pending change is touched (see changeEmailInitiate).
        $expiresIn = $this->otpService->generateAndSendOtp($user, 'change_phone', null, $newPhone);
        Cache::put("pending_phone_{$user->id}", $newPhone, now()->addMinutes(10));

        return $this->successResponse(
            $this->verificationIssuedPayload($user, 'change_phone', $expiresIn),
            'تم إرسال رمز التحقق.'
        );
    }

    public function changePhoneVerify(ChangePhoneVerifyRequest $request): JsonResponse
    {
        $user = $request->user();

        // One account-locked unit: consume the code, apply its target, revoke the session.
        return AccountLock::run($user, function () use ($user, $request) {
            $pendingPhone = Cache::get("pending_phone_{$user->id}");

            if (! $pendingPhone) {
                return $this->errorResponse('لم يتم العثور على طلب تغيير رقم الهاتف أو أنه قد انتهت صلاحيته.', null, 400);
            }

            $verified = $this->otpService->consumeOtp($user, $request->validated('otp'), 'change_phone');

            if (! $verified) {
                return $this->errorResponse('رمز التحقق غير صحيح أو منتهي الصلاحية.', null, 400);
            }

            $newPhone = $verified['context'] ?? $pendingPhone;

            // Re-check uniqueness
            if (User::where('phone', $newPhone)->where('id', '!=', $user->id)->exists()) {
                return $this->errorResponse('البيانات المدخلة غير صحيحة.', ['new_phone' => ['رقم الهاتف هذا مستخدم بالفعل.']], 422);
            }

            $user->phone = $newPhone;
            $user->save();

            Cache::forget("pending_phone_{$user->id}");
            // Every session and token is revoked, this one included.
            $this->authService->revokeAllAccess($user);
            AdminSession::end($request);

            return $this->successResponse([
                'reauthentication_required' => true,
            ], 'تم تحديث البيانات بنجاح.');
        });
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        // Enumeration resistant: same status/body/cooldown/work whether or not the account
        // exists (the account is resolved by the queued job, not here). The identifier
        // cooldown (429) is rendered by the global API handler. resend_after_seconds is the
        // identifier cooldown, identical for existing and unknown accounts.
        $issued = $this->otpService->requestPasswordResetOtp($request->validated('identifier'));

        return $this->successResponse([
            'expires_in' => $issued['expires_in'],
            'resend_after_seconds' => $issued['resend_after_seconds'],
        ], 'إذا كان حسابك موجودًا، فقد تم إرسال رمز التحقق.');
    }

    public function verifyOtp(VerifyOtpRequest $request): JsonResponse
    {
        $identifier = $request->validated('identifier');
        $user = ExactIdentifier::find($identifier);

        // Unknown account and wrong / expired / exhausted code: one identical response.
        $verified = $user ? $this->otpService->consumeOtp($user, $request->validated('otp'), 'password_reset') : null;

        if (! $verified) {
            return $this->errorResponse('رمز التحقق غير صحيح أو منتهي الصلاحية.', null, 400);
        }

        return $this->successResponse([
            'token' => $verified['token'],
            'reset_grant_expires_in_seconds' => $verified['grant_expires_in_seconds'],
        ], 'تم التحقق من الرمز بنجاح.');
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $identifier = $request->validated('identifier');
        $user = ExactIdentifier::find($identifier);

        // One account-locked unit: the grant is consumed exactly once, and the new password and
        // the session revocation commit together with it (a concurrent refresh is rejected).
        $reset = $user && AccountLock::run($user, function () use ($user, $identifier, $request) {
            if (! $this->otpService->consumeGrant($user, $request->validated('token'), 'password_reset')) {
                return false;
            }

            $this->authService->resetPassword($identifier, $request->validated('password'));

            return true;
        });

        if (! $reset) {
            return $this->errorResponse('رمز استعادة كلمة المرور غير صحيح أو منتهي الصلاحية.', null, 400);
        }

        return $this->successResponse([], 'تمت استعادة كلمة المرور بنجاح.');
    }

    /**
     * Issued change-email / change-phone verification: the existing fields plus the ACTUAL
     * remaining OTP lifetime and resend cooldown (authenticated owner only).
     *
     * @return array<string, mixed>
     */
    private function verificationIssuedPayload(User $user, string $purpose, int $expiresIn): array
    {
        return [
            'verification_required' => true,
            'expires_in' => $expiresIn,
            'otp_expires_in_seconds' => $this->otpService->otpRemainingSeconds($user, $purpose),
            'resend_after_seconds' => $this->otpService->resendAfterSeconds($user, $purpose),
        ];
    }
}
