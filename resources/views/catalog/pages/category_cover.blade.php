    {{-- P3: parent category cover — catalog-templates/html/category-cover.html --}}
    <section class="catalog-page cat-cover bleed">
        <div class="bleed__bg" style="background-image: url('{{ $images['cover'] }}')"></div>
        <div class="bleed__overlay"></div>

        <div class="bleed__content">
@include('catalog.partials.header')

            <div class="cat-cover__body">
                <div class="cat-cover__eyebrow">
                    <span class="cat-cover__num">{{ \App\Support\Catalog\Html\CatalogFormatter::number($page->index) }}</span>
                    <span class="cat-cover__line"></span>
                </div>
                <h1 class="cat-cover__title">{{ $page->name }}</h1>
                <span class="cat-cover__bar"></span>
                <h2 class="cat-cover__subtitle">تصاميم تجمع بين الراحة والأناقة</h2>
                <p class="cat-cover__desc">مجموعة مختارة من قطع الأثاث التي تمنح مساحتك طابعًا مميزًا وتناسب مختلف أنماط الديكور العصري والكلاسيكي.</p>
            </div>

@include('catalog.partials.footer', ['number' => $page->number, 'variant' => 'catalog-footer--on-dark'])
        </div>
    </section>
