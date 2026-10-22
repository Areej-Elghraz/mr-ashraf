<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Catalog\Pdf\CatalogPdfInspector;
use App\Support\Catalog\Pdf\CatalogPdfRenderer;
use App\Support\Catalog\Pdf\CloudflarePdfRenderer;
use App\Support\Catalog\Pdf\FpdiPdfInspector;
use App\Support\LikeSearch;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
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
     * Register any application services.
     */
    public function register(): void
    {
        // Catalog PDFs: structure validation (setasign/fpdi) and rendering (Cloudflare Browser Run).
        $this->app->bind(CatalogPdfInspector::class, FpdiPdfInspector::class);
        $this->app->bind(CatalogPdfRenderer::class, CloudflarePdfRenderer::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        JsonResource::withoutWrapping();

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
