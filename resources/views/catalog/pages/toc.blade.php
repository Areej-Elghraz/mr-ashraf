    {{-- P2: table of contents — catalog-templates/html/toc.html (up to 6 rows, no page numbers) --}}
    <section class="catalog-page toc">
        <div class="catalog-content">
@include('catalog.partials.header')

            <div class="catalog-content__main">
                <h1 class="catalog-section-title">محتويات الكتالوج</h1>

                <nav class="toc-list">
@foreach ($page->entries as $i => $entry)
                    <div class="toc-row">
                        <div class="toc-row__label">
                            <span class="toc-row__num">{{ \App\Support\Catalog\Html\CatalogFormatter::number($entry->index) }}</span>
                            <span class="toc-row__name">{{ $entry->name }}</span>
                        </div>
                        <div class="toc-row__thumb"><img src="{{ $images['entries'][$i] }}" alt="{{ $entry->name }}" /></div>
                    </div>
@endforeach
                </nav>
            </div>

@include('catalog.partials.footer', ['number' => $page->number, 'variant' => ''])
        </div>
    </section>
