    {{-- P1: cover — catalog-templates/html/cover.html --}}
    <section class="catalog-page cover bleed">
        <div class="bleed__bg" style="background-image: url('{{ $images['cover'] }}')"></div>
        <div class="bleed__overlay"></div>

        <div class="bleed__content">
@include('catalog.partials.header')

            <div class="cover__body">
                <h1 class="cover__title">كتالوج منتجات المورد</h1>
                <h2 class="cover__subtitle">اختيارات مميزة لمساحات أكثر أناقة</h2>
                <p class="cover__desc">اكتشف مجموعة مختارة من الأثاث الذي يجمع بين الجودة والتصميم المميز.</p>
            </div>

            <footer class="cover__footer">
                <span class="cover__year">{{ $year }}</span>
                <div class="cover__presented">
                    <span class="cover__presented-label">Presented by</span>
                    <span class="cover__presented-name">{{ $supplierName }}</span>
                </div>
            </footer>
        </div>
    </section>
