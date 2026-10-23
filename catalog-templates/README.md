# Supplier Catalog — PDF Templates (Backend Guide)

Static HTML/CSS templates for the per-supplier catalog PDF. The frontend deliverable is
**markup + styling only**; every value you see is a **placeholder**. The backend turns these
into Blade views (P6), injects real data, loops the collections, and renders the final PDF.

These files are **not** part of the React app. Treat `catalog-templates/` as a standalone handoff.
P4-A prepared them for dynamic data and PDF rendering without changing the design; the changes
are listed in §11.

---

## 1. File structure

```
catalog-templates/
├── css/
│   ├── catalog.css   # @font-face + design tokens + shared chrome + all per-page styles
│   └── print.css     # @page A4 rules, page breaks, print-color-adjust
├── html/
│   ├── cover.html            # P1  Supplier cover
│   ├── toc.html              # P2  Table of contents (6 categories per page)
│   ├── category-cover.html   # P3  Parent-category divider
│   ├── products.html         # P4  Regular product cards (4 per page)
│   ├── featured.html         # P5  Featured product (1 per page)
│   └── closing.html          # P6  Closing / thank-you + supplier contact
├── assets/
│   ├── fonts/                # self-hosted fonts + their OFL licenses (see assets/README.md)
│   ├── images/               # platform logo; preview/ = preview-only placeholder images (see §8)
│   └── README.md             # font / asset provenance
└── README.md                 # this file
```

Each `html/*.html` is a **standalone preview** (opens in a browser, one A4 sheet). In production
they become Blade partials composed into one document.

---

## 2. Global conventions (do not break these)

- **Page size:** A4 portrait. Geometry lives in `catalog.css` `:root`
  (`--page-w:794px`, `--page-h:1123px`, `--page-pad:64px`). 794×1123px = A4 @96dpi.
- **Full-bleed:** `@page { size: A4 portrait; margin: 0 }`. The 64px safe area is inner padding
  (`.catalog-content` / `.bleed__content`), never `@page` margin.
- **One page = one `.catalog-page` element.** `print.css` sets `break-after: page` on each.
  Do not put two `.catalog-page` on one sheet, and do not split one `.catalog-page` across sheets.
- **Direction:** `dir="rtl"` on `<html>`. Latin/number runs that must stay LTR (phone numbers,
  page numbers) are flipped locally with `direction: ltr` — already handled in CSS.
- **Fonts:** IBM Plex Sans Arabic (400/500/700) + Playfair Display (400, numerals), **self-hosted**
  in `assets/fonts/` through `@font-face` in `catalog.css`. The document makes **no external
  request**. The numerals styled `font-style: italic` (page numbers, TOC and category indexes)
  are the regular Playfair face slanted by the browser — exactly how the approved design
  rendered with the original Google Fonts import (only the regular face was loaded). Do not add
  the genuine italic face: its glyphs differ visibly.
- **Colors/tokens:** use the `:root` variables (`--primary #FE5404`, `--cream #FAF9F7`,
  `--dark #1F1F1F`, `--muted #686E77`, `--white`). Don't hardcode new hexes.
- **Escaping:** every dynamic value is text — output it escaped (`{{ }}`), never `{!! !!}`.

### Shared chrome (reused on every page — keep DRY)
- **Header** `.catalog-header` = platform logo `logo.png` (left) + house icon + supplier name
  (right). Identical markup on all 6 pages. Only the supplier name changes.
- **Footer** `.catalog-footer` = page number + catalog title, separated by a top border.
  Variants: `.catalog-footer--on-dark` (P3, over photo), `.catalog-footer--no-border` (P4).
- **Full-bleed pattern** `.bleed` / `.bleed__bg` / `.bleed__overlay` / `.bleed__content`
  (shared by P1 cover and P3 category cover).
- **Section title** `.catalog-section-title` (P2, P4).

---

## 3. Document assembly order

```
P1 Cover                         (1 page)
P2 Table of Contents             (ceil(parent_categories / 6) pages)
  └─ for each parent category (TOC order):
       P3 Category Cover         (1 page)
       P4 / P5 interleaved:      P4 grid (up to 4 regular products) → P5 (1 featured product)
                                 → P4 → P5 → …
P6 Closing                       (1 page)
```

- **Parent categories only.** Products of a child category are listed under its parent; child
  categories never get their own divider or TOC row.
- **Interleaving** follows the approved catalog spec (B.4): a grid page of up to 4 regular
  products, then one featured page, and so on. The page planner (P6) owns the exact sequence,
  including what follows when one kind runs out.
- A partial grid page (1–3 cards) is fine — cards keep their size, empty cells stay empty.

---

## 4. Page-by-page data mapping

Placeholders below show the Arabic sample text currently in the files.

### All pages — header
| Element | Source | Notes |
|---|---|---|
| `.catalog-header__logo` | `assets/images/logo.png` | platform logo, static |
| `.catalog-header__icon` | static house icon | always shown |
| `.catalog-header__title` | `supplier.name` | wraps, never truncated (see §6 layout limits) |

### P1 — Cover (`cover.html`)
| Element | Placeholder | Source |
|---|---|---|
| `.cover__title` | كتالوج اسم المورد | `كتالوج {supplier.name}`; wraps; names over 18 / 32 characters get `.cover__title--long` / `--xlong` (smaller font) |
| `.cover__subtitle` | اختيارات مميزة لمساحات أكثر أناقة | static |
| `.cover__desc` | اكتشف مجموعة مختارة… | static |
| `.cover__year` | 2026 | placeholder — its source (static vs. generation year) is decided in P6 |
| `.cover__presented-name` | معرض النخبة للأثاث | `supplier.name` (wraps) |
| `.bleed__bg` background | `assets/images/preview/cover.jpg` (preview only) | **`supplier.catalog_cover`**, or the default `assets/images/default-supplier-cover.webp` when the supplier has none, set inline: `<div class="bleed__bg" style="background-image: url('…')">` |

### P2 — Table of Contents (`toc.html`)
- `.catalog-section-title` = **محتويات الكتالوج** (static, repeated on every TOC page).
- `.toc-list` = one `.toc-row` per **parent category**, **6 rows per page**. For 7+ categories
  repeat the whole `.catalog-page` section (same header, title and footer) with the next 6 rows.
  - `.toc-row__num` = running index `01, 02…` (continues across TOC pages)
  - `.toc-row__name` = `category.name` (wraps)
  - `.toc-row__thumb img` = **`category.image`**
  - **No page numbers** beside the category names.

### P3 — Category Cover (`category-cover.html`)
- `.cat-cover__num` = category index; `.cat-cover__title` = `category.name` (wraps).
- `.cat-cover__subtitle` / `.cat-cover__desc` = **static** texts, identical for every category
  (categories have no description field).
- `.bleed__bg` background = **`category.image`** (parent category; the same image as its TOC row), set inline like P1.

### P4 — Regular products (`products.html`)
- `.catalog-section-title` = the parent category name.
- Repeat `.product-card` (4 per page):
  - `.product-card__media img` = the product's primary image
  - `.product-card__name` = `product.name` — **2 lines, then an ellipsis** (valid names of up to
    50 characters fit in 2 lines; longer legacy names are clamped)
  - `.product-card__price` = formatted price (§6) + **`ج.م`**

### P5 — Featured product (`featured.html`)
- Images: the product's images ordered **`is_primary DESC, id ASC`**, at most **5**:
  - `.featured__hero img` = image 1 (primary).
  - `.featured__gallery` = images 2–5 (**up to 4** `.featured__shot`), one adaptive row; 1–2
    shots stay centered and capped. With a single image **omit the whole `.featured__gallery`
    block**; the spec band stays at the bottom of the page.
- `.featured__badge` = منتج مميز (static).
- `.featured__title` = `product.name` — **up to 5 lines, then an ellipsis**.
- `.featured__price-value` = formatted price (§6) + **`جنيه`** (featured page intentionally differs).
- **Spec band:** always **exactly 4 cards**, fixed order and icons, each with its own fallback
  (§5). A card shows its value when the field is present (`value !== null`) and visible
  (`*_visible`); otherwise that card alone shows its fallback:

| Slot | Field | Card when present | Fallback card |
|---|---|---|---|
| 1 | `base_material` | leaf · الخامة الأساسية · {value} | leaf · خامة طبيعية · متانة تدوم لسنوات |
| 2 | `size` | ruler · المقاس · {value} | ruler · مقاسات متعددة · لتناسب مساحتك |
| 3 | `color` | drop · اللون · {value} | **shield** · ضمان على التصنيع · جودة نضمنها لك |
| 4 | `style_pattern` | star · النمط · {value} | star · تشطيبات فاخرة · تفاصيل تصنع الفرق |

  `pieces_count` and `manufacturing_origin_country` are not shown in the catalog. Values are shown
  **complete** (wrapped, never clipped); the approved limit is 40 characters.

### P6 — Closing (`closing.html`)
- Header/footer = shared. Title, lead text and card titles are static.
- **About card:** `supplier.logo`, `supplier.name` (inside `.about__name-text`, wraps; the
  verified badge stays beside it), verified badge `@if is_verified` (blue `#3B82F6`),
  `.about__meta` = `عضو منذ {membership} · تحت إدارة {manager}`, `supplier.description` (shown in
  full, no clamp).
  - `{membership}` = completed years since `created_at` (there is no `joined_at` column); **under one year ⇒
    `أقل من سنة`** (e.g. `عضو منذ أقل من سنة`).
- **Contact card:** `supplier.phone`, `supplier.whatsapp` — full values (wrap, no ellipsis).
  **No email** — the supplier model has no email field.

---

## 5. Conditional markers

The templates contain HTML comments marking where Blade conditionals go:

- `featured.html` spec band — one marker block **per card**:
  ```html
  <!-- slot 3: color — @if (value present) -->
  <div class="featured__spec"> …value card… </div>
  <!-- @else: fallback (inert in the static preview) -->
  <template class="featured__spec-fallback"><div class="featured__spec"> …fallback card… </div></template>
  <!-- @endif -->
  ```
  The fallback card is wrapped in `<template>` only so the static preview shows the value case;
  in Blade, render the `<div class="featured__spec">` of the chosen branch and drop the
  `<template>` wrapper. There are no `style="display:none"` branches any more.
- `featured.html` gallery: omit the whole block when the product has only one image.
- `closing.html`: `<!-- @if is_verified -->`.

Rule of thumb everywhere: **never leave empty frames or `null` text.**

---

## 6. Business rules and formatting (locked decisions)

- **Catalog eligibility:** a catalog exists only when the supplier has **≥ 8 publicly eligible
  products**; only parent categories with publicly eligible products appear.
- **Featured state** is evaluated once per catalog (one reference time), not per page.
- **Currency label:** regular cards use **`ج.م`**; the featured page uses **`جنيه`**. This
  difference is intentional — don't unify it.
- **Price format:** Latin digits, thousands separators, up to two decimals; a whole amount drops
  `.00` (`25,000`), a fractional amount keeps both decimals (`2,500.50`, `1,250.75`). Never round
  away a real fraction. Display-only — stored values (`decimal(10,2)`) are unchanged.
- **Page numbers:** the `02 / 03 / 04 / 05 / 06` in the footers are **placeholders**. Recompute
  real page numbers across the assembled document.

### Content limits (admin validation) and layout behavior
| Content | Validation limit | Layout |
|---|---|---|
| Supplier name | 50 | wraps in the header, cover and closing card; never truncated |
| Supplier description | 180 | shown in full (~3 lines) |
| Category name | 20 | wraps on the TOC, divider and grid title |
| Product name | 50 | grid: 2 lines + ellipsis; featured: 5 lines + ellipsis |
| Spec value | 40 | complete, wrapped |
| Phone / WhatsApp | 50 | complete, wrapped |

The templates are designed and tested for content within these limits (including 50-character
names that wrap the header to two lines). Development values above the limits are corrected
manually before delivery; the templates add no special layout or continuation pages for them —
product names are still clamped (2 / 5 lines), other legacy values are shown complete and a very
long one may not fit its page.

---

## 7. Product fields available (from the app's data model)

- **Supplier:** `name`, `logo`, `catalog_cover` (optional; default cover otherwise), `is_verified`, `manager`, membership
  (from `created_at`), `description`, `phone`, `whatsapp`. *(No email / address / social.)*
- **Product:** `name`, `price`, `images[]` (ordered `is_primary DESC, id ASC`), the spec values
  `base_material`, `size`, `color`, `style_pattern` with their `*_visible` flags.
- **Category (parent):** `name`, `image` (TOC thumbnail and divider background).

---

## 8. Images / assets

- `logo.png` = platform logo (Mr Ashraf) used by all headers — a 480×112 (4×) raster of the
  original `logo.svg`, visually identical at the 120×28 display size (the SVG wrapped a 1.1 MB
  PNG). The original `logo.svg` is a frontend handoff file and is not committed (see
  `assets/README.md`); `logo.png` is the only logo in the repository.
- `assets/images/preview/` holds the **preview placeholders**, replaced at render time:
  `cover.jpg` (P1 background / P5 hero demo), `category-cover.jpg` (P3), `thumb-01…05.jpg`
  (product and category thumbnails). They are lightweight copies of the frontend's demo artwork
  (see `assets/README.md`); the original handoff files are not committed.

Backgrounds take the real image inline on `.bleed__bg`; `<img>` elements take it in `src`.
Keep `object-fit: cover` / `background-size: cover` (already in CSS) so any aspect ratio crops
cleanly.

---

## 9. Renderer note

Chromium (headless) renders these templates — the PDF provider is Cloudflare Browser Rendering
(P5). Full CSS support is assumed: `object-fit`, flex/grid, `-webkit-line-clamp`,
`print-color-adjust: exact`. The design deliberately **avoids `filter: blur`** (uses
radial-gradients instead). Fonts and images must be reachable by the renderer; the templates
themselves request nothing external.

---

## 10. Backend TODO checklist (P6)

1. Convert each `html/*.html` into a Blade partial; extract shared header/footer/bleed into
   components.
2. Plan pages: TOC pages (6 rows each) → per parent category: P3 → interleaved P4/P5 → P6.
3. Inject real data; set backgrounds inline and image `src` values.
4. Implement the per-card spec conditionals (§5) and the gallery omission.
5. Recompute footer page numbers across the final document.
6. Format prices (§6) and membership (§4) in a presenter, not in the template.
7. QA with the stress cases (long names, 40-char specs, 1–5 images, 6/7/12 categories).

---

## 11. P4-A changes (design preserved)

- Fonts self-hosted (same families and weights); no runtime request.
- Header: supplier name wraps (was `nowrap`, ran off the page); 24px minimum gap to the logo.
- Cover / closing: supplier name wraps; the verified badge stays beside it.
- Category names wrap on the TOC, divider and grid title.
- Grid: rows keep their natural height and only shrink (image area) when two-line names or a
  wrapped header need room — previously two-line names pushed the cards 42px into the footer gap.
- Featured: title clamp 3 → 5 lines; one 4-card spec band with per-card fallback (was two
  whole-band variants); spec values wrap; the gallery may shrink instead of pushing the specs
  into the footer (40-character values overflowed by 5px); the spec band stays at the bottom when
  the gallery is omitted.
- TOC: row padding 24px → 21px so 6 rows fit (5 did).
- Closing: description no longer clamped to 4 lines; phone numbers wrap instead of an ellipsis.
- Logo: `logo.png` replaces the 1.1 MB `logo.svg` in the markup.
- Preview images: lightweight JPEG copies in `assets/images/preview/` (~10.4 MB → ~0.8 MB).
