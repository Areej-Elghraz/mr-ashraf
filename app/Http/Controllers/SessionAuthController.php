<?php

namespace App\Http\Controllers;

use App\Exceptions\AuthFlowException;
use App\Http\Requests\Auth\OtpCodeRequest;
use App\Http\Requests\Auth\SessionConfirmRequest;
use App\Http\Requests\Auth\SessionLoginRequest;
use App\Http\Resources\AdminResource;
use App\Models\User;
use App\Services\AuthService;
use App\Services\LoginOtpService;
use App\Support\Auth\AdminSession;
use App\Support\AuthPolicy;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Admin SPA session authentication (React dashboard). Every route runs behind `admin.spa`
 * (Sanctum stateful pipeline, exact Admin origin, CSRF on writes, per-IP limit). Flow:
 *
 *   GET csrf → POST session/login (password; mails the Email OTP) → pending session
 *            → POST session/otp/verify (code) → full session
 *   (POST session/otp/resend replaces the code after the cooldown)
 *   Step-up: POST session/confirm/otp (mail a code) → POST session/confirm (password + code)
 *
 * A pending session is NOT authenticated: every protected route answers 401. The code, its
 * attempts and its single use live in `admin_login_challenges` (LoginOtpService), bound to the
 * pending login's `pending_id` and checked under AccountLock, so parallel requests can neither
 * exceed the attempt limit nor complete the login twice.
 */
class SessionAuthController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private AuthService $auth, private LoginOtpService $otp) {}

    public function csrf(Request $request): JsonResponse
    {
        AdminSession::persistGuest($request);

        return $this->successResponse(['csrf_token' => $request->session()->token()], 'تم إنشاء رمز الحماية.');
    }

    /**
     * Passive status check (never extends the idle timeout): 200 for a valid full session,
     * otherwise 401 with the state code (UNAUTHENTICATED, SESSION_EXPIRED, SESSION_REVOKED,
     * OTP_REQUIRED — with the countdowns needed to resume the code step).
     */
    public function show(Request $request): JsonResponse
    {
        $user = Auth::guard('web')->user();

        if ($user instanceof User) {
            if ($code = AdminSession::evaluate($request, $user)) {
                AdminSession::end($request);

                throw AuthFlowException::unauthorized($code);
            }

            return $this->sessionResponse($request, $user, 'تم جلب بيانات الجلسة بنجاح.');
        }

        $pending = AdminSession::pending($request);
        $pendingUser = $pending ? User::find($pending['user_id']) : null;

        if (! $pending || ! $pendingUser || (int) $pendingUser->auth_epoch !== (int) $pending['epoch']) {
            throw AuthFlowException::unauthorized('UNAUTHENTICATED');
        }

        throw new AuthFlowException('OTP_REQUIRED', 401, [
            'masked_email' => LoginOtpService::maskEmail((string) $pendingUser->email),
            'pending_expires_in' => max(0, $pending['expires_at'] - now()->getTimestamp()),
            ...$this->otp->timers(LoginOtpService::LOGIN, $pending['pending_id']),
        ]);
    }

    /**
     * Password step: a new pending session (new id + CSRF token), never an authenticated one,
     * and the Email OTP mailed to the account email. The password must be right BEFORE any code
     * is sent, so an unknown identifier and a wrong password stay indistinguishable.
     */
    public function login(SessionLoginRequest $request): JsonResponse
    {
        $user = $this->auth->verifyCredentials($request->validated('identifier'), $request->validated('password'));
        $expiresIn = AdminSession::startPending($request, $user, $request->boolean('remember'));
        $pending = AdminSession::pending($request);

        // A delivery failure leaves the pending login in place: the client fetches /auth/csrf and resends.
        $issued = $this->otp->issue($user, LoginOtpService::LOGIN, $pending['pending_id']);

        return $this->successResponse([
            'otp_required' => true,
            'masked_email' => LoginOtpService::maskEmail((string) $user->email),
            'otp_expires_in' => $issued['expires_in'],
            'resend_after_seconds' => $issued['resend_after_seconds'],
            'pending_expires_in' => $expiresIn,
            'csrf_token' => $request->session()->token(),
        ], 'تم إرسال رمز التحقق إلى بريدك الإلكتروني.');
    }

    public function verifyOtp(OtpCodeRequest $request): JsonResponse
    {
        [$pending, $user] = $this->pendingUser($request);

        [$status, $retryAfter] = $this->otp->verify($user, LoginOtpService::LOGIN, $pending['pending_id'], $request->validated('code'));

        if ($status !== 'ok') {
            // The challenge is gone (or just died at the attempt limit): so is the pending login.
            if (in_array($status, ['gone', 'dead'], true)) {
                AdminSession::forgetPending($request);
            }

            throw match ($status) {
                'locked' => AuthFlowException::tooManyAttempts('OTP_LOCKED', $retryAfter),
                'gone' => AuthFlowException::unauthorized('LOGIN_CHALLENGE_INVALID'),
                default => new AuthFlowException('OTP_INVALID', 422),
            };
        }

        AdminSession::complete($request, $user, (bool) $pending['remember']);

        return $this->sessionResponse($request, $user, 'تم تسجيل الدخول بنجاح.');
    }

    /**
     * A new code for the same pending login (2-minute cooldown, capped resends): the previous
     * code stops working. The pending window restarts so the new code can still be used.
     */
    public function resendOtp(Request $request): JsonResponse
    {
        [$pending, $user] = $this->pendingUser($request);

        $issued = $this->otp->issue($user, LoginOtpService::LOGIN, $pending['pending_id']);

        $pending['expires_at'] = now()->getTimestamp() + AuthPolicy::pendingSessionSeconds();
        AdminSession::updatePending($request, $pending);

        return $this->successResponse([
            'otp_expires_in' => $issued['expires_in'],
            'resend_after_seconds' => $issued['resend_after_seconds'],
            'pending_expires_in' => AuthPolicy::pendingSessionSeconds(),
        ], 'تم إرسال رمز تحقق جديد إلى بريدك الإلكتروني.');
    }

    /**
     * Step-up, step 1: mail a fresh code for this full session (replaced on repeat, same cooldown).
     */
    public function sendStepUpOtp(Request $request): JsonResponse
    {
        $user = $this->sessionUser($request);

        $issued = $this->otp->issue($user, LoginOtpService::STEP_UP, $this->sessionBinding($request));

        return $this->successResponse([
            'masked_email' => LoginOtpService::maskEmail((string) $user->email),
            'otp_expires_in' => $issued['expires_in'],
            'resend_after_seconds' => $issued['resend_after_seconds'],
        ], 'تم إرسال رمز التحقق إلى بريدك الإلكتروني.');
    }

    /**
     * Step-up, step 2: current password + the emailed code ⇒ recent confirmation (Logout All).
     * The password is checked first, so a wrong password never burns the code's attempts.
     */
    public function confirm(SessionConfirmRequest $request): JsonResponse
    {
        $user = $this->sessionUser($request);

        if (! $this->auth->checkCurrentPassword($user, $request->validated('password'))) {
            throw ValidationException::withMessages(['password' => ['كلمة المرور الحالية غير صحيحة.']]);
        }

        [$status, $retryAfter] = $this->otp->verify($user, LoginOtpService::STEP_UP, $this->sessionBinding($request), $request->validated('code'));

        if ($status !== 'ok') {
            throw $status === 'locked'
                ? AuthFlowException::tooManyAttempts('OTP_LOCKED', $retryAfter)
                : new AuthFlowException('OTP_INVALID', 422);
        }

        return $this->successResponse([
            'confirmed_for_seconds' => AdminSession::confirm($request),
        ], 'تم تأكيد الهوية.');
    }

    /**
     * Logout THIS session only (idempotent: also answers 200 without a session).
     */
    public function logout(Request $request): JsonResponse
    {
        AdminSession::end($request);
        AdminSession::persistGuest($request);

        return $this->successResponse(['csrf_token' => $request->session()->token()], 'تم تسجيل الخروج بنجاح.');
    }

    /**
     * Logout EVERY session and token of the Admin, this one included (recent confirmation).
     */
    public function logoutAll(Request $request): JsonResponse
    {
        $user = $this->requireRecentConfirmation($request);

        $this->auth->revokeAllAccess($user);
        AdminSession::end($request);
        AdminSession::persistGuest($request);

        return $this->successResponse(['csrf_token' => $request->session()->token()], 'تم تسجيل الخروج من جميع الأجهزة.');
    }

    /**
     * @return array{0: array<string, mixed>, 1: User}
     */
    private function pendingUser(Request $request): array
    {
        $pending = AdminSession::pending($request);

        // None or expired.
        if (! $pending) {
            throw AuthFlowException::unauthorized('LOGIN_CHALLENGE_INVALID');
        }

        $user = User::find($pending['user_id']);

        // The account was revoked (password reset, Logout All...) after the password step.
        if (! $user || (int) $user->auth_epoch !== (int) $pending['epoch']) {
            AdminSession::forgetPending($request);

            throw AuthFlowException::unauthorized('LOGIN_CHALLENGE_INVALID');
        }

        return [$pending, $user];
    }

    /** These routes act on the session itself: a Bearer token is not accepted here. */
    private function sessionUser(Request $request): User
    {
        if (! AdminSession::isSessionAuthenticated($request)) {
            throw AuthFlowException::unauthorized('UNAUTHENTICATED');
        }

        return $request->user();
    }

    private function sessionBinding(Request $request): string
    {
        return AdminSession::sid($request) ?? throw AuthFlowException::unauthorized('SESSION_EXPIRED');
    }

    private function requireRecentConfirmation(Request $request): User
    {
        $user = $this->sessionUser($request);

        if (! AdminSession::recentlyConfirmed($request)) {
            throw AuthFlowException::forbidden('RECENT_AUTH_REQUIRED');
        }

        return $user;
    }

    private function sessionResponse(Request $request, User $user, string $message, array $extra = []): JsonResponse
    {
        return $this->successResponse([
            'user' => new AdminResource($user),
            'session' => AdminSession::describe($request),
            'csrf_token' => $request->session()->token(),
            ...$extra,
        ], $message);
    }
}
