    {{-- P4: ordinary products (1–4 cards) — catalog-templates/html/products.html --}}
    <section class="catalog-page products">
        <div class="catalog-content">
@include('catalog.partials.header')

            <div class="catalog-content__main">
                <h1 class="catalog-section-title">{{ $page->categoryName }}</h1>

                <div class="products-grid">
@foreach ($page->products as $i => $product)
                    <article class="product-card">
                        <div class="product-card__media"><img src="{{ $images['products'][$i] }}" alt="{{ $product->name }}" /></div>
                        <div class="product-card__body">
                            <h3 class="product-card__name">{{ $product->name }}</h3>
@if ($product->price !== null)
                            <span class="product-card__price">{{ \App\Support\Catalog\Html\CatalogFormatter::price($product->price) }} ج.م</span>
@endif
                        </div>
                    </article>
@endforeach
                </div>
            </div>

@include('catalog.partials.footer', ['number' => $page->number, 'variant' => 'catalog-footer--no-border'])
        </div>
    </section>
