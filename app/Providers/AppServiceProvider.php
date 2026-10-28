<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Session\AdminStartSession;
use App\Support\AuthPolicy;
use App\Support\Catalog\Pdf\CatalogPdfInspector;
use App\Support\Catalog\Pdf\CatalogPdfRenderer;
use App\Support\Catalog\Pdf\CloudflarePdfRenderer;
use App\Support\Catalog\Pdf\FpdiPdfInspector;
use App\Support\LikeSearch;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Requests per minute per client IP for the unauthenticated auth endpoints (named limiter
     * `auth-<endpoint>`, routes/api.php). Each endpoint counts separately.
     */
    public const AUTH_RATE_LIMITS = [
        'login' => 5,
        'forgot-password' => 3,
        'verify-otp' => 5,
        'reset-password' => 5,
    ];

    /**
     * Authentication V2 per-IP limiters (requests per minute), separate from AUTH_RATE_LIMITS:
     * the SPA password step, every Email OTP step (SPA `otp/verify`, Bearer `login/verify`), the
     * code resend steps and the recent-authentication confirmation. `auth-sensitive` is per authenticated Admin.
     */
    public const AUTH_V2_RATE_LIMITS = [
        'session-login' => 5,
        'otp' => 5,
        'otp-resend' => 3,
        'session-confirm' => 5,
        // Every Admin SPA session route (csrf, session status, login, Email OTP, logout): bounds the
        // sessions an unauthenticated client can create (G2.5 F-2).
        'spa' => 60,
    ];

    public const AUTH_SENSITIVE_PER_MINUTE = 10;

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Catalog PDFs: structure validation (setasign/fpdi) and rendering (Cloudflare Browser Run).
        $this->app->bind(CatalogPdfInspector::class, FpdiPdfInspector::class);
        $this->app->bind(CatalogPdfRenderer::class, CloudflarePdfRenderer::class);

        // Admin session cookie policy (also used by Sanctum's stateful pipeline).
        $this->app->singleton(StartSession::class, fn ($app) => new AdminStartSession(
            $app->make(SessionManager::class),
            fn () => $app->make(CacheFactory::class),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        JsonResource::withoutWrapping();

        // The session store must never drop a row before the Admin session policy would: its
        // lifetime (read by the handler and the GC) is at least the longest idle timeout
        // (Remember Me ON). Expiry itself is enforced per request by AdminAccess.
        config(['session.lifetime' => max(
            (int) config('session.lifetime'),
            intdiv(AuthPolicy::sessionIdleSeconds(true), 60),
        )]);

        Relation::enforceMorphMap([
            'user' => User::class,
            'category' => Category::class,
            'supplier' => Supplier::class,
            'product' => Product::class,
        ]);

        // Public catalog API (S7 / S7.1): two limits per endpoint, both must allow the request —
        // per client IP across all Suppliers (client_rate_limits) and per client IP + Supplier
        // (rate_limits). The IP is the connection's address (no trusted proxies are configured,
        // so X-Forwarded-For is ignored); {supplier} is numeric (route constraint), so the key
        // cannot be shaped by the client beyond that.
        foreach (['status', 'eligibility', 'request', 'download'] as $endpoint) {
            RateLimiter::for('catalog-'.$endpoint, fn (Request $request) => [
                Limit::perMinute(max(1, (int) config("mr_ashraf.catalog.public.client_rate_limits.{$endpoint}")))
                    ->by("catalog-{$endpoint}|{$request->ip()}"),
                Limit::perMinute(max(1, (int) config("mr_ashraf.catalog.public.rate_limits.{$endpoint}")))
                    ->by("catalog-{$endpoint}|{$request->ip()}|".(string) $request->route('supplier')),
            ]);
        }

        // Public read API (every public/* route except the catalog routes above): one budget per
        // client IP across those endpoints. Same IP source as the catalog limits (no trusted
        // proxies). The 429 is rendered by the global API handler (errors.retry_after_seconds).
        RateLimiter::for('public-api', fn (Request $request) => Limit::perMinute(
            max(1, (int) config('mr_ashraf.public_api.rate_limit_per_minute'))
        )->by('public-api|'.$request->ip()));

        // Unauthenticated auth endpoints: an independent per-IP budget each. A plain
        // `throttle:N,1` keys on domain + IP only, so those routes used to share one counter
        // (three failed logins also blocked forgot-password); each limiter has its own key.
        foreach (self::AUTH_RATE_LIMITS as $endpoint => $perMinute) {
            RateLimiter::for('auth-'.$endpoint, fn (Request $request) => Limit::perMinute($perMinute)
                ->by("auth-{$endpoint}|{$request->ip()}"));
        }

        foreach (self::AUTH_V2_RATE_LIMITS as $endpoint => $perMinute) {
            RateLimiter::for('auth-'.$endpoint, fn (Request $request) => Limit::perMinute($perMinute)
                ->by("auth-{$endpoint}|{$request->ip()}"));
        }

        // Session-wide actions per authenticated Admin (any IP): Logout All
        // (wrong current passwords are limited in AuthService::checkCurrentPassword).
        RateLimiter::for('auth-sensitive', fn (Request $request) => Limit::perMinute(self::AUTH_SENSITIVE_PER_MINUTE)
            ->by('auth-sensitive|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        Builder::macro('whereContains', function (string $column, ?string $term) {
            /** @var Builder $this */
            return LikeSearch::apply($this, $column, $term);
        });

        Builder::macro('orWhereContains', function (string $column, ?string $term) {
            /** @var Builder $this */
            return LikeSearch::apply($this, $column, $term, 'or');
        });
    }
}
