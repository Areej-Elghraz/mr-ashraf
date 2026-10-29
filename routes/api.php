<?php

use App\Http\Controllers\Admin\DashboardStatisticController;
use App\Http\Controllers\Admin\GovernorateController;
use App\Http\Controllers\Admin\ProductImageController;
use App\Http\Controllers\Admin\TrashedCountsController;
use App\Http\Controllers\Admin\ValidationLimitController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Public\AboutController;
use App\Http\Controllers\Public\CategoryController;
use App\Http\Controllers\Public\NestedProductController;
use App\Http\Controllers\Public\NotificationController;
use App\Http\Controllers\Public\PlatformContent\AppLinkController;
use App\Http\Controllers\Public\PlatformContent\ContactInformationController;
use App\Http\Controllers\Public\PlatformContent\FaqController;
use App\Http\Controllers\Public\PlatformContent\HeroController;
use App\Http\Controllers\Public\PlatformContent\PlatformStatisticController;
use App\Http\Controllers\Public\PlatformContent\SocialLinkController;
use App\Http\Controllers\Public\ProductController;
use App\Http\Controllers\Public\SupplierCatalogController;
use App\Http\Controllers\Public\SupplierController;
use App\Http\Controllers\SessionAuthController;
use App\Http\Middleware\CatalogResponseHeaders;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::prefix('auth')->group(function () {
        // Independent per-IP budgets (login 5, forgot-password 3, verify-otp 5, reset-password 5
        // per minute): named limiters in AppServiceProvider (AUTH_RATE_LIMITS).
        Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:auth-forgot-password');
        Route::post('verify-otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:auth-verify-otp');
        Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:auth-reset-password');

        // // Legacy Bearer tokens (temporary compatibility): never reachable by the SPA session
        // // (`auth.bearer-only`), and a token pair is issued only after the Email OTP (login → login/verify).
        // Route::middleware('auth.bearer-only')->group(function () {
        //     Route::post('login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
        //     Route::post('login/verify', [AuthController::class, 'loginVerify'])->middleware('throttle:auth-otp');
        //     Route::post('login/resend', [AuthController::class, 'loginResend'])->middleware('throttle:auth-otp-resend');
        // });

        // Route::middleware(['auth:sanctum', 'auth.bearer-only', 'abilities:refresh'])->group(function () {
        //     Route::post('refresh', [AuthController::class, 'refresh']);
        // });

        // Route::middleware(['auth:sanctum', 'auth.bearer-only', 'abilities:access'])->group(function () {
        //     Route::post('logout', [AuthController::class, 'logout']);
        // });

        // Admin SPA session (Sanctum stateful, exact Admin origin, CSRF on every write). The
        // whole group shares one per-IP budget (`auth-spa`): these routes may create sessions.
        Route::middleware(['admin.spa', 'throttle:auth-spa'])->group(function () {
            Route::get('csrf', [SessionAuthController::class, 'csrf']);

            Route::prefix('session')->group(function () {
                Route::get('/', [SessionAuthController::class, 'show']);
                Route::post('login', [SessionAuthController::class, 'login'])->middleware('throttle:auth-session-login');
                // Email OTP: 5 attempts per code, 2-minute resend cooldown, per-account lockout.
                Route::post('otp/verify', [SessionAuthController::class, 'verifyOtp'])->middleware('throttle:auth-otp');
                Route::post('otp/resend', [SessionAuthController::class, 'resendOtp'])->middleware('throttle:auth-otp-resend');
                Route::post('logout', [SessionAuthController::class, 'logout']);

                Route::middleware(['auth:sanctum', 'admin.access'])->group(function () {
                    Route::post('confirm/otp', [SessionAuthController::class, 'sendStepUpOtp'])->middleware('throttle:auth-otp-resend');
                    Route::post('confirm', [SessionAuthController::class, 'confirm'])->middleware('throttle:auth-session-confirm');
                    Route::post('logout-all', [SessionAuthController::class, 'logoutAll'])->middleware('throttle:auth-sensitive');
                });
            });
        });

        // Both credentials: a Bearer `access` token or a full (Email-OTP-verified) SPA session.
        Route::middleware(['auth:sanctum', 'admin.access'])->group(function () {
            Route::get('me', [AuthController::class, 'me']);

            // Wrong current passwords are limited per account (AuthService::checkCurrentPassword).
            Route::post('change-password', [AuthController::class, 'changePassword']);

            // Initiation
            Route::post('change-email', [AuthController::class, 'changeEmailInitiate']);
            Route::post('change-phone', [AuthController::class, 'changePhoneInitiate']);

            // Verification
            Route::post('change-email/verify', [AuthController::class, 'changeEmailVerify']);
            Route::post('change-phone/verify', [AuthController::class, 'changePhoneVerify']);
        });
    });

    // Public Routes
    Route::prefix('public')->group(function () {
        // Public read API: one per-IP budget (named limiter `public-api`, AppServiceProvider)
        // across these routes. The catalog routes below are outside it: they keep their own
        // per-endpoint limits only.
        Route::middleware('throttle:public-api')->group(function () {
            Route::prefix('platform')->group(function () {
                Route::get('about', [AboutController::class, 'show']);
                Route::get('contact-information', [ContactInformationController::class, 'show']);
                Route::get('statistics', [PlatformStatisticController::class, 'index']);
                Route::get('social-links', [SocialLinkController::class, 'index']);
                Route::get('app-links', [AppLinkController::class, 'index']);
                Route::get('faqs', [FaqController::class, 'index']);
                Route::get('hero', [HeroController::class, 'show']);
            });

            Route::prefix('suppliers')->group(function () {
                Route::get('/', [SupplierController::class, 'index']);
                Route::get('{supplier}', [SupplierController::class, 'show']);
                Route::get('{supplier}/products', [NestedProductController::class, 'indexBySupplier']);
                Route::get('{supplier}/categories', [NestedProductController::class, 'categoriesBySupplier']);
            });

            Route::prefix('categories')->group(function () {
                Route::get('/', [CategoryController::class, 'index']);
                Route::get('{category}', [CategoryController::class, 'show']);
                Route::get('{category}/children', [CategoryController::class, 'children']);
                // Route::get('{category}/products', [NestedProductController::class, 'indexByCategory']);
                // Route::get('{category}/suppliers', [NestedProductController::class, 'suppliersByCategory']);
            });

            Route::prefix('products')->group(function () {
                Route::get('/', [ProductController::class, 'index']);
                Route::get('{product}', [ProductController::class, 'show']);
                Route::get('{product}/similar-products', [NestedProductController::class, 'similarProducts']);
                Route::get('{product}/supplier-other-products', [NestedProductController::class, 'supplierOtherProducts']);
            });

            Route::prefix('notifications')->group(function () {
                Route::get('/', [NotificationController::class, 'index']);
                Route::get('new-count', [NotificationController::class, 'newCount']);
            });
        });

        Route::prefix('suppliers')->group(function () {
            // Supplier catalog PDF (S7 / S7.1): eligibility, request, Smart Polling status, verified download.
            // {supplier} is a plain numeric id (no model binding): without SubstituteBindings the
            // middleware priority keeps CatalogResponseHeaders outside the throttle, so it also
            // marks 429 responses no-store and adds their Retry-After header.
            Route::middleware(CatalogResponseHeaders::class)->withoutMiddleware(SubstituteBindings::class)->group(function () {
                Route::get('{supplier}/catalog/eligibility', [SupplierCatalogController::class, 'eligibility'])
                    ->whereNumber('supplier')->middleware('throttle:catalog-eligibility');
                Route::post('{supplier}/catalog', [SupplierCatalogController::class, 'store'])
                    ->whereNumber('supplier')->middleware('throttle:catalog-request');
                Route::get('{supplier}/catalog', [SupplierCatalogController::class, 'show'])
                    ->whereNumber('supplier')->middleware('throttle:catalog-status');
                Route::get('{supplier}/catalog/download', [SupplierCatalogController::class, 'download'])
                    ->whereNumber('supplier')->middleware('throttle:catalog-download');
            });
        });
    });

    // Admin Routes
    Route::prefix('admin')->middleware(['auth:sanctum', 'admin.access'])->group(function () {
        Route::get('dashboard/statistics', [DashboardStatisticController::class, 'index']);

        Route::get('governorates', [GovernorateController::class, 'index']);

        Route::get('trashed-counts', [TrashedCountsController::class, 'index']);

        Route::get('validation-limits', [ValidationLimitController::class, 'index']);

        Route::prefix('platform')->group(function () {
            Route::get('about', [App\Http\Controllers\Admin\AboutController::class, 'show']);
            Route::patch('about', [App\Http\Controllers\Admin\AboutController::class, 'update']);

            Route::get('hero', [App\Http\Controllers\Admin\PlatformContent\HeroController::class, 'show']);
            Route::patch('hero', [App\Http\Controllers\Admin\PlatformContent\HeroController::class, 'update']);

            Route::get('contact-information', [App\Http\Controllers\Admin\PlatformContent\ContactInformationController::class, 'show']);
            Route::put('contact-information', [App\Http\Controllers\Admin\PlatformContent\ContactInformationController::class, 'update']);

            Route::get('social-links', [App\Http\Controllers\Admin\PlatformContent\SocialLinkController::class, 'index']);
            Route::put('social-links/{social_link}', [App\Http\Controllers\Admin\PlatformContent\SocialLinkController::class, 'update']);

            Route::get('app-links', [App\Http\Controllers\Admin\PlatformContent\AppLinkController::class, 'index']);
            Route::put('app-links/{app_link}', [App\Http\Controllers\Admin\PlatformContent\AppLinkController::class, 'update']);

            Route::apiResource('faqs', App\Http\Controllers\Admin\PlatformContent\FaqController::class);
        });

        Route::prefix('categories')->group(function () {
            Route::get('trashed', [App\Http\Controllers\Admin\CategoryController::class, 'trashed']);
            // Route::get('trashed/{id}', [App\Http\Controllers\Admin\CategoryController::class, 'showTrashed'])->whereNumber('id');
            Route::post('{id}/restore', [App\Http\Controllers\Admin\CategoryController::class, 'restore']);
            Route::delete('{id}/force', [App\Http\Controllers\Admin\CategoryController::class, 'forceDelete']);
            Route::get('{id}/delete-impact', [App\Http\Controllers\Admin\CategoryController::class, 'deleteImpact']);
            Route::post('{category}/hide', [App\Http\Controllers\Admin\CategoryController::class, 'hide']);
            Route::post('{category}/show', [App\Http\Controllers\Admin\CategoryController::class, 'showEndpoint']);
            Route::get('{category}/children', [App\Http\Controllers\Admin\CategoryController::class, 'children']);
        });
        Route::apiResource('categories', App\Http\Controllers\Admin\CategoryController::class);

        Route::prefix('suppliers')->group(function () {
            Route::get('trashed', [App\Http\Controllers\Admin\SupplierController::class, 'trashed']);
            // Route::get('trashed/{id}', [App\Http\Controllers\Admin\SupplierController::class, 'showTrashed'])->whereNumber('id');
            Route::post('{id}/restore', [App\Http\Controllers\Admin\SupplierController::class, 'restore']);
            Route::delete('{id}/force', [App\Http\Controllers\Admin\SupplierController::class, 'forceDelete']);
            Route::get('{id}/delete-impact', [App\Http\Controllers\Admin\SupplierController::class, 'deleteImpact']);
            Route::post('{supplier}/hide', [App\Http\Controllers\Admin\SupplierController::class, 'hide']);
            Route::post('{supplier}/show', [App\Http\Controllers\Admin\SupplierController::class, 'showEndpoint']);
            Route::post('{supplier}/verify', [App\Http\Controllers\Admin\SupplierController::class, 'verify']);
            Route::post('{supplier}/unverify', [App\Http\Controllers\Admin\SupplierController::class, 'unverify']);
        });
        Route::apiResource('suppliers', App\Http\Controllers\Admin\SupplierController::class);

        Route::prefix('products')->group(function () {
            Route::get('trashed', [App\Http\Controllers\Admin\ProductController::class, 'trashed']);
            // Route::get('trashed/{id}', [App\Http\Controllers\Admin\ProductController::class, 'showTrashed'])->whereNumber('id');
            Route::post('{id}/restore', [App\Http\Controllers\Admin\ProductController::class, 'restore']);
            Route::delete('{id}/force', [App\Http\Controllers\Admin\ProductController::class, 'forceDelete']);
            Route::get('{id}/delete-impact', [App\Http\Controllers\Admin\ProductController::class, 'deleteImpact']);
            Route::post('{id}/hide', [App\Http\Controllers\Admin\ProductController::class, 'hide']);
            Route::post('{id}/show', [App\Http\Controllers\Admin\ProductController::class, 'showProduct']);
            Route::post('{id}/cancel-featured', [App\Http\Controllers\Admin\ProductController::class, 'cancelFeatured']);

            // Image Endpoints
            Route::post('{id}/images', [ProductImageController::class, 'store']);
            Route::delete('{id}/images/{image}', [ProductImageController::class, 'destroy']);
            Route::patch('{product}/images/{image}/set-primary', [ProductImageController::class, 'setPrimary']);
            Route::post('{product}/images/change-primary', [ProductImageController::class, 'changePrimary']);
        });
        Route::apiResource('products', App\Http\Controllers\Admin\ProductController::class);
    });
});
