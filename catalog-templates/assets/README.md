# Catalog Template — Assets

Static assets of the catalog templates. Nothing here runs any logic, JS or API call. The page
structure and data contract are documented in `../README.md`.

## Folder layout
```
assets/
  fonts/
    IBMPlexSansArabic-Regular.woff2   # 400
    IBMPlexSansArabic-Medium.woff2    # 500
    IBMPlexSansArabic-Bold.woff2      # 700
    PlayfairDisplay-wght.ttf          # variable (wght 400-900), used at 400
    OFL-IBMPlexSansArabic.txt
    OFL-PlayfairDisplay.txt
  images/
    logo.png      # platform logo used by the headers (480x112, 4x of the 120x28 slot)
    preview/      # preview placeholders: cover.jpg, category-cover.jpg, thumb-01..05.jpg
```

## Fonts

Same families and weights the design used through Google Fonts
(`IBM Plex Sans Arabic` 400/500/700, `Playfair Display` 400), now self-hosted so the PDF renderer
never fetches anything. All files are **unmodified upstream binaries** (no subsetting or
conversion — both licenses reserve the font names for modified versions), licensed under the
**SIL Open Font License 1.1**, which allows bundling and embedding in documents/PDFs; the license
texts sit next to the files.

| File | Source (pinned) | SHA-256 |
|---|---|---|
| `IBMPlexSansArabic-Regular.woff2` | IBM/plex `@ibm/plex-sans-arabic@1.1.0` (commit `1da12f02587b630c07e92692d21492d722f53614`), `packages/plex-sans-arabic/fonts/complete/woff2/` | `74112e1b7bf2e2c547989a4e947a60cba6cd1f9156e0065670134636e717199d` |
| `IBMPlexSansArabic-Medium.woff2` | same | `c72f6986f50ded745d06e71e508096209c52a55a6b3a81029954e33c52ba1dd2` |
| `IBMPlexSansArabic-Bold.woff2` | same | `db6650a05969c144ab5ab9bb6c3beca6ca4dbb3537bb5f2311c878dd293875b4` |
| `OFL-IBMPlexSansArabic.txt` | same folder, `license.txt` (trailing spaces trimmed) | `db1e3a7a5b94313662e967f1db27ecbced0955a52427f8e63a27ebd4d36c11ad` |
| `PlayfairDisplay-wght.ttf` | google/fonts commit `8b0a1d0f5983c89bc2b93f1b5fb55f9e252744b5`, `ofl/playfairdisplay/PlayfairDisplay[wght].ttf` | `c40f2293766a503bc70cce9e512ef844a4ccb7cbcde792fe2ea31d191917d8d6` |
| `OFL-PlayfairDisplay.txt` | same folder, `OFL.txt` (trailing spaces trimmed) | `0bb2b43ffd21233963b5d0c0eb6f1abffa776ec53c56131b5818708f2730ffd6` |

Each font file's git blob hash was checked against the upstream repository listing; the license
texts differ from upstream only by trimmed trailing spaces (wording identical).

- Rendering was compared against the original Google Fonts import: identical except for logo
  anti-aliasing.
- Playfair is used only for numerals (cover year, page numbers, TOC and category indexes). The
  italic numerals are the regular face slanted by the browser, as in the original rendering; the
  genuine `PlayfairDisplay-Italic` face changes the glyph shapes and is intentionally not
  included.
- Size: ~520 KB in total. When the HTML is sent to the PDF renderer (P5) decide whether the fonts
  are inlined or served by URL.

## Logo

The frontend's `logo.svg` (1.1 MB) is a 132×31 SVG that only wraps a 2172×724 PNG (base64),
cropped by a pattern transform. `logo.png` is that exact visible result rasterized at 4× the
120×28 header slot (480×112, transparent background, 46.7 KB). It is visually identical at the
display size and at 3× print density (max channel difference at 3×: < 0.3% of pixels above 40).

## Preview images (`images/preview/`)

Preview content only — the backend replaces them with the real supplier / category / product
images; they are never part of a generated catalog. They are lightweight copies of the frontend's
demo artwork (same images, same aspect ratios):

| File | Made from | Size |
|---|---|---|
| `thumb-01.jpg`, `thumb-04.jpg` | `thumb-0N.svg` (200×192 SVG wrapping a 1024² PNG), rendered by Chrome at 4× → 800×768, JPEG q85 | 76 KB, 84 KB |
| `thumb-02.jpg`, `thumb-03.jpg` | `thumb-0N.svg` (262×256), at 3× → 786×768, JPEG q85 | 75 KB, 115 KB |
| `thumb-05.jpg` | `thumb-05.svg` (592×500), at 1.5× → 888×750, JPEG q85 | 113 KB |
| `cover.jpg`, `category-cover.jpg` | the identical 1024×1024 `cover.jpg` / `category-cover.jpg`, re-encoded JPEG q85 | 169 KB each |

The originals totalled ~10.4 MB (each `thumb-*.svg` 1.5–2 MB); the copies ~0.8 MB. Rendered
templates differ from the originals by < 0.4% of pixels (JPEG noise inside the photos only).
The original handoff files (`thumb-*.svg`, the original JPEGs, `feature-1..6.jpg`, `logo.svg`)
are not committed to the repository.
