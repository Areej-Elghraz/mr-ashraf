            {{-- partial: footer (page no + title) --}}
            <footer class="catalog-footer{{ $variant ? ' '.$variant : '' }}">
                <span class="catalog-footer__page">{{ \App\Support\Catalog\Html\CatalogFormatter::number($number) }}</span>
                <span class="catalog-footer__title">كتالوج منتجات المورد</span>
            </footer>
