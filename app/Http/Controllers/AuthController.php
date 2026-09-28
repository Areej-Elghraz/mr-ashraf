<?php

namespace App\Http\Controllers;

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
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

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

    public function login(LoginRequest $request): JsonResponse
    {
        $data = $this->authService->login($request->validated('identifier'), $request->validated('password'));

        return $this->successResponse([
            'access_token' => $data['access_token'],
            'remember_token' => $data['remember_token'],
            'user' => new AdminResource($data['user']),
        ], 'تم تسجيل الدخول بنجاح.');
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
        $request->user()->currentAccessToken()->delete();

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

        return $this->successResponse([], 'تم تغيير كلمة المرور بنجاح.');
    }

    public function changeEmailInitiate(ChangeEmailRequest $request): JsonResponse
    {
        $user = $request->user();
        if (! Hash::check($request->validated('current_password'), $user->password)) {
            return $this->errorResponse('البيانات المدخلة غير صحيحة.', ['current_password' => ['كلمة المرور الحالية غير صحيحة.']], 422);
        }

        $newEmail = $request->validated('new_email');
        if ($newEmail === $user->email) {
            return $this->errorResponse('البيانات المدخلة غير صحيحة.', ['new_email' => ['يجب أن يكون البريد الإلكتروني الجديد مختلفًا عن البريد الحالي.']], 422);
        }

        Cache::put("pending_email_{$user->id}", $newEmail, now()->addMinutes(10));

        try {
            $this->otpService->generateAndSendOtp($user, 'change_email', $newEmail);
        } catch (\Exception $e) {
            Cache::forget("pending_email_{$user->id}");

            return $this->errorResponse($e->getMessage(), null, 429);
        }

        return $this->successResponse([
            'verification_required' => true,
            'expires_in' => config('mr_ashraf.otp_expiration_minutes', 5) * 60,
        ], 'تم إرسال رمز التحقق.');
    }

    public function changeEmailVerify(ChangeEmailVerifyRequest $request): JsonResponse
    {
        $user = $request->user();
        $newEmail = Cache::get("pending_email_{$user->id}");

        if (! $newEmail) {
            return $this->errorResponse('لم يتم العثور على طلب تغيير البريد الإلكتروني أو أنه قد انتهت صلاحيته.', null, 400);
        }

        $grantToken = $this->otpService->verifyOtp($user, $request->validated('otp'), 'change_email');

        if (! $grantToken) {
            return $this->errorResponse('رمز التحقق غير صحيح أو منتهي الصلاحية.', null, 400);
        }

        // Re-check uniqueness
        if (User::where('email', $newEmail)->where('id', '!=', $user->id)->exists()) {
            return $this->errorResponse('البيانات المدخلة غير صحيحة.', ['new_email' => ['هذا البريد الإلكتروني مستخدم بالفعل.']], 422);
        }

        $user->email = $newEmail;
        $user->save();

        Cache::forget("pending_email_{$user->id}");
        $user->tokens()->delete();

        return $this->successResponse([
            'reauthentication_required' => true,
        ], 'تم تحديث البيانات بنجاح.');
    }

    public function changePhoneInitiate(ChangePhoneRequest $request): JsonResponse
    {
        $user = $request->user();
        if (! Hash::check($request->validated('current_password'), $user->password)) {
            return $this->errorResponse('البيانات المدخلة غير صحيحة.', ['current_password' => ['كلمة المرور الحالية غير صحيحة.']], 422);
        }

        $newPhone = $request->validated('new_phone');
        if ($newPhone === $user->phone) {
            return $this->errorResponse('البيانات المدخلة غير صحيحة.', ['new_phone' => ['يجب أن يكون رقم الهاتف الجديد مختلفًا عن الرقم الحالي.']], 422);
        }

        Cache::put("pending_phone_{$user->id}", $newPhone, now()->addMinutes(10));

        try {
            // Send to current email
            $this->otpService->generateAndSendOtp($user, 'change_phone');
        } catch (\Exception $e) {
            Cache::forget("pending_phone_{$user->id}");

            return $this->errorResponse($e->getMessage(), null, 429);
        }

        return $this->successResponse([
            'verification_required' => true,
            'expires_in' => config('mr_ashraf.otp_expiration_minutes', 5) * 60,
        ], 'تم إرسال رمز التحقق.');
    }

    public function changePhoneVerify(ChangePhoneVerifyRequest $request): JsonResponse
    {
        $user = $request->user();
        $newPhone = Cache::get("pending_phone_{$user->id}");

        if (! $newPhone) {
            return $this->errorResponse('لم يتم العثور على طلب تغيير رقم الهاتف أو أنه قد انتهت صلاحيته.', null, 400);
        }

        $grantToken = $this->otpService->verifyOtp($user, $request->validated('otp'), 'change_phone');

        if (! $grantToken) {
            return $this->errorResponse('رمز التحقق غير صحيح أو منتهي الصلاحية.', null, 400);
        }

        // Re-check uniqueness
        if (User::where('phone', $newPhone)->where('id', '!=', $user->id)->exists()) {
            return $this->errorResponse('البيانات المدخلة غير صحيحة.', ['new_phone' => ['رقم الهاتف هذا مستخدم بالفعل.']], 422);
        }

        $user->phone = $newPhone;
        $user->save();

        Cache::forget("pending_phone_{$user->id}");
        $user->tokens()->delete();

        return $this->successResponse([
            'reauthentication_required' => true,
        ], 'تم تحديث البيانات بنجاح.');
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $identifier = $request->validated('identifier');
        $field = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';
        $user = User::where($field, $identifier)->first();

        if ($user) {
            try {
                $this->otpService->generateAndSendOtp($user, 'password_reset');
            } catch (\Exception $e) {
                return $this->errorResponse($e->getMessage(), null, 429);
            }
        }

        return $this->successResponse([], 'إذا كان حسابك موجودًا، فقد تم إرسال رمز التحقق.');
    }

    public function verifyOtp(VerifyOtpRequest $request): JsonResponse
    {
        $identifier = $request->validated('identifier');
        $field = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';
        $user = User::where($field, $identifier)->first();

        if (! $user) {
            return $this->errorResponse('رمز التحقق غير صحيح.', null, 400);
        }

        $grantToken = $this->otpService->verifyOtp($user, $request->validated('otp'), 'password_reset');

        if (! $grantToken) {
            return $this->errorResponse('رمز التحقق غير صحيح أو منتهي الصلاحية.', null, 400);
        }

        return $this->successResponse([
            'token' => $grantToken,
        ], 'تم التحقق من الرمز بنجاح.');
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $identifier = $request->validated('identifier');
        $field = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';
        $user = User::where($field, $identifier)->first();

        if (! $user || ! $this->otpService->consumeGrant($user, $request->validated('token'), 'password_reset')) {
            return $this->errorResponse('رمز استعادة كلمة المرور غير صحيح أو منتهي الصلاحية.', null, 400);
        }

        $this->authService->resetPassword($identifier, $request->validated('password'));

        return $this->successResponse([], 'تمت استعادة كلمة المرور بنجاح.');
    }
}
