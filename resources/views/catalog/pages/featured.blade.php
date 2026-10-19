    {{-- P5: featured product — catalog-templates/html/featured.html (gallery 0–4, four spec cards) --}}
    <section class="catalog-page featured">
        <div class="catalog-content">
@include('catalog.partials.header')

            <div class="catalog-content__main featured__main">
                <div class="featured__top">
                    <div class="featured__hero"><img src="{{ $images['hero'] }}" alt="{{ $page->product->name }}" /></div>
                    <div class="featured__info">
                        <span class="featured__badge">منتج مميز</span>
                        <h1 class="featured__title">{{ $page->product->name }}</h1>
                        <span class="featured__bar"></span>
                        <div class="featured__price">
                            <span class="featured__price-label">السعر يبدأ من</span>
                            <span class="featured__price-value">{{ \App\Support\Catalog\Html\CatalogFormatter::price($page->product->price) }} <span class="featured__price-currency">جنيه</span></span>
                        </div>
                    </div>
                </div>

@if ($images['gallery'] !== [])
                <div class="featured__gallery">
@foreach ($images['gallery'] as $shot)
                    <div class="featured__shot"><img src="{{ $shot }}" alt="" /></div>
@endforeach
                </div>
@endif

                <div class="featured__specs">
@foreach ($page->product->specCards as $card)
                    <div class="featured__spec">
                        <span class="featured__spec__icon">@include('catalog.partials.spec-icon', ['icon' => $card->icon])</span>
                        <span class="featured__spec__label">{{ $card->label }}</span>
                        <span class="featured__spec__value">{{ $card->text }}</span>
                    </div>
@endforeach
                </div>
            </div>

@include('catalog.partials.footer', ['number' => $page->number, 'variant' => ''])
        </div>
    </section>
