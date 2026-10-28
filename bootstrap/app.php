<?php

use App\Exceptions\AuthFlowException;
use App\Exceptions\InvalidCursorException;
use App\Http\Middleware\AdminAccess;
use App\Http\Middleware\AdminSpa;
use App\Http\Middleware\BearerOnly;
use App\Http\Middleware\EnsureAdminSpaRequestsAreStateful;
use App\Http\Middleware\HandleCors;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\HandleCors as BaseHandleCors;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
            'admin.access' => AdminAccess::class,
            'admin.spa' => AdminSpa::class,
            'auth.bearer-only' => BearerOnly::class,
        ]);

        // Admin SPA session authentication (Sanctum stateful pipeline: cookies, session, CSRF)
        // for requests from an exact ADMIN_SPA_ORIGINS origin only; Bearer requests unchanged.
        $middleware->api(prepend: [EnsureAdminSpaRequestsAreStateful::class]);
        $middleware->replace(BaseHandleCors::class, HandleCors::class);
        $middleware->api(append: [SecurityHeaders::class]);

        $middleware->redirectGuestsTo(fn (Request $request) => ($request->is('api/*') || $request->expectsJson()) ? null : route('login')
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {

                $status = 500;
                $message = 'حدث خطأ غير متوقع. يرجى المحاولة مرة أخرى لاحقًا.';
                $errors = (object) [];

                // Authentication-flow outcomes carry a machine-readable errors.code.
                if ($e instanceof AuthFlowException) {
                    return response()->json([
                        'success' => false,
                        'message' => $e->getMessage(),
                        'errors' => $e->errors(),
                    ], $e->getStatusCode(), $e->getHeaders());
                }

                if ($e instanceof ValidationException) {
                    $status = 422;
                    $message = 'البيانات المدخلة غير صحيحة.';
                    $errors = $e->errors();

                    // Machine-readable marker so the client restarts the collection from page 1.
                    if ($e instanceof InvalidCursorException) {
                        $errors['code'] = InvalidCursorException::CODE;
                    }
                } elseif ($e instanceof AuthenticationException) {
                    $status = 401;
                    $message = 'يجب تسجيل الدخول أولاً.';
                } elseif ($e instanceof AccessDeniedHttpException || $e instanceof AuthorizationException) {
                    $status = 403;
                    $message = 'ليس لديك صلاحية لتنفيذ هذا الإجراء.';
                } elseif ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
                    $status = 404;
                    $message = 'غير موجود.';
                } elseif ($e instanceof ConflictHttpException) {
                    $status = 409;
                    $message = $e->getMessage() ?: 'يوجد تعارض في الحالة الحالية.';
                } elseif ($e instanceof ThrottleRequestsException) {
                    $status = 429;
                    $message = 'تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.';
                } elseif ($e instanceof MethodNotAllowedHttpException) {
                    $status = 405;
                    $message = 'طريقة الطلب غير مسموح بها لهذا المسار.';
                } elseif ($e instanceof PostTooLargeException) {
                    // Whole request body exceeded post_max_size (before validation could run).
                    $status = 413;
                    $message = 'حجم البيانات المرفوعة يتجاوز الحد المسموح به.';
                } elseif ($e instanceof BadRequestHttpException) {
                    $status = 400;
                    $message = 'الطلب غير صالح.';
                } elseif ($e instanceof HttpException) {
                    $status = $e->getStatusCode();
                    if ($status < 500) {
                        // App-thrown 4xx carry specific Arabic messages (e.g. OTP cooldown 429);
                        // framework messages are English (e.g. 419 "CSRF token mismatch.").
                        $message = preg_match('/\p{Arabic}/u', $e->getMessage())
                            ? $e->getMessage()
                            : match ($status) {
                                403 => 'ليس لديك صلاحية لتنفيذ هذا الإجراء.',
                                419 => 'انتهت صلاحية الجلسة. يرجى إعادة المحاولة.',
                                429 => 'تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.',
                                default => 'الطلب غير صالح.',
                            };
                    }

                    // SPA CSRF failure: fetch GET /auth/csrf once and retry the request once.
                    if ($status === 419) {
                        $errors = ['code' => 'CSRF_TOKEN_MISMATCH'];
                    }
                }

                // 429 (route throttle or OTP cooldown): the ACTUAL remaining wait in seconds,
                // taken from the exception's Retry-After (IP-, identifier- or own-account-keyed;
                // never reveals another account's state). Omitted when unknown.
                if ($status === 429 && $e instanceof HttpException) {
                    $retryAfter = $e->getHeaders()['Retry-After'] ?? null;

                    if (is_numeric($retryAfter)) {
                        $errors = ['retry_after_seconds' => max(0, (int) $retryAfter)];
                    }
                }

                return response()->json([
                    'success' => false,
                    'message' => $message,
                    'errors' => $errors,
                ], $status, $status === 429 && $e instanceof HttpException ? $e->getHeaders() : []);
            }
        });
    })->create();
