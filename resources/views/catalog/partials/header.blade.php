            {{-- partial: header (logo + brand) — catalog-templates/html/*.html --}}
            <header class="catalog-header">
                {{-- The logo image comes from the one CSS rule in partials/document-start (not repeated per page). --}}
                <span class="catalog-header__logo" role="img" aria-label="Mr Ashraf"></span>
                <div class="catalog-header__brand">
                    <span class="catalog-header__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24"><path d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z" /></svg>
                    </span>
                    <span class="catalog-header__title">{{ $supplierName }}</span>
                </div>
            </header>
