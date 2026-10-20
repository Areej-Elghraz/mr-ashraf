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
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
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
