    {{-- P6: closing — catalog-templates/html/closing.html --}}
    <section class="catalog-page closing">
        <div class="catalog-content">
@include('catalog.partials.header')

            <div class="catalog-content__main closing__main">
                <div class="closing__hero">
                    <h1 class="closing__title">شكرًا لاهتمامك</h1>
                    <span class="closing__bar"></span>
                    <p class="closing__lead">اكتشف المزيد من منتجاتنا وتواصل معنا لمعرفة التفاصيل المتاحة حول كل منتج. نحن هنا لمساعدتك في اختيار ما يناسب ذوقك ومنزلك.</p>
                </div>

                <div class="closing__cards">
                    <article class="closing-card">
                        <h2 class="closing-card__title">عن المورد</h2>
                        <div class="about__head">
                            <img class="about__logo" src="{{ $images['logo'] }}" alt="شعار المورد" />
                            <div class="about__id">
                                <span class="about__name">
                                    <span class="about__name-text">{{ $supplier->name }}</span>
@if ($supplier->isVerified)
                                    <span class="about__verified" aria-label="مورد معتمد"><svg viewBox="0 0 14 14"><path d="M7 14C8.85652 14 10.637 13.2625 11.9497 11.9497C13.2625 10.637 14 8.85652 14 7C14 5.14348 13.2625 3.36301 11.9497 2.05025C10.637 0.737498 8.85652 0 7 0C5.14348 0 3.36301 0.737498 2.05025 2.05025C0.737498 3.36301 0 5.14348 0 7C0 8.85652 0.737498 10.637 2.05025 11.9497C3.36301 13.2625 5.14348 14 7 14ZM10.0898 5.71484L6.58984 9.21484C6.33281 9.47188 5.91719 9.47188 5.66289 9.21484L3.91289 7.46484C3.65586 7.20781 3.65586 6.79219 3.91289 6.53789C4.16992 6.28359 4.58555 6.28086 4.83984 6.53789L6.125 7.82305L9.16016 4.78516C9.41719 4.52812 9.83281 4.52812 10.0871 4.78516C10.3414 5.04219 10.3441 5.45781 10.0871 5.71211L10.0898 5.71484Z" /></svg></span>
@endif
                                </span>
                                <span class="about__meta">عضو منذ {{ \App\Support\Catalog\Html\CatalogFormatter::membership($supplier->membershipYears) }} · تحت إدارة {{ $supplier->manager }}</span>
                            </div>
                        </div>
@if ($supplier->description !== null && $supplier->description !== '')
                        <p class="about__desc">{{ $supplier->description }}</p>
@endif
                    </article>

                    <article class="closing-card">
                        <h2 class="closing-card__title">تواصل معنا</h2>
                        <div class="contact__list">
@if ($supplier->phone !== null && $supplier->phone !== '')
                            <div class="contact__row">
                                <span class="contact__icon contact__icon--phone"><svg viewBox="0 0 24 24"><path d="M6.5 3.5 9 4l1 3.5-1.8 1.6a12 12 0 0 0 5.7 5.7L15.5 14l3.5 1 .5 2.5a2 2 0 0 1-2 2.4A15.5 15.5 0 0 1 3.1 5.5a2 2 0 0 1 2.4-2z" /></svg></span>
                                <div class="contact__text">
                                    <span class="contact__label">رقم الهاتف</span>
                                    <span class="contact__value">{{ $supplier->phone }}</span>
                                </div>
                            </div>
@endif
@if ($supplier->whatsapp !== null && $supplier->whatsapp !== '')
                            <div class="contact__row">
                                <span class="contact__icon contact__icon--wa"><svg viewBox="0 0 24 24"><path d="M21 11.5a8.5 8.5 0 0 1-12.6 7.5L3 21l2-5.3A8.5 8.5 0 1 1 21 11.5z" /></svg></span>
                                <div class="contact__text">
                                    <span class="contact__label">واتساب</span>
                                    <span class="contact__value">{{ $supplier->whatsapp }}</span>
                                </div>
                            </div>
@endif
                        </div>
                    </article>
                </div>
            </div>

@include('catalog.partials.footer', ['number' => $page->number, 'variant' => ''])
        </div>
    </section>
