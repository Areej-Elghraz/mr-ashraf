            {{-- partial: header (logo + brand) — catalog-templates/html/*.html --}}
            <header class="catalog-header">
                <img class="catalog-header__logo" src="{{ $logo }}" alt="Mr Ashraf" />
                <div class="catalog-header__brand">
                    <span class="catalog-header__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24"><path d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z" /></svg>
                    </span>
                    <span class="catalog-header__title">{{ $supplierName }}</span>
                </div>
            </header>
