# كتالوج PDF و Cloudflare Browser Rendering: التوثيق التقني الكامل

> **الـ contract للفرونت:** [`docs/catalog-api.md`](../catalog-api.md) (الحالات، والـ polling، والأمثلة). **التشغيل:** [`deployment.md`](../deployment.md#supplier-catalog-pdf-s6-worker-s7-public-api) والـ [runbook](../deployment/hostinger-production-runbook.md) الخطوة 19. **القوالب:** [`catalog-templates/README.md`](../../catalog-templates/README.md).
>
> **Commits:**
> - `46fc2fe` القوالب؛
> - `e0669d7` الجاهزية والـ snapshot؛
> - `3298289` الـ planner؛
> - `56623eb` الـ HTML والصور؛
> - `d8ffa33` الـ content key؛
> - `4ed476d` الـ worker وCloudflare؛
> - `63ce994` الـ API العام؛
> - `fefb1d7` الاستضافة المحدودة؛
> - `a7990c1` ← `3b0a359` الأغلفة (القرار النهائي).

**الحالة:** الكود كامل، و**الخاصية مقفولة** (`CATALOG_ENABLED=false`). وهي مقفولة، كل الـ endpoints بترجع `temporarily_unavailable`، ومفيش أي طلب لـ Cloudflare.

## 1. الـ Endpoints (عامة بس، من غير حساب)
| Endpoint | الغرض | الحد (لكل IP + مورد / لكل IP) |
|---|---|---|
| `GET /api/v1/public/suppliers/{supplier}/catalog/eligibility` | هل المورد ينفع يتعمله كتالوج؟ | 30 / 120 في الدقيقة |
| `POST /api/v1/public/suppliers/{supplier}/catalog` | طلب الكتالوج (بيتسجل في `supplier_catalogs`) | 6 / 20 |
| `GET /api/v1/public/suppliers/{supplier}/catalog` | الحالة (Smart Polling) | 120 / 240 |
| `GET /api/v1/public/suppliers/{supplier}/catalog/download` | الـ PDF (streamed) أو JSON حالة | 10 / 30 |

- كل الـ responses `Cache-Control: private, no-store`. `{supplier}` رقم (من غير model binding).
- الـ endpoints دي **برّه** limiter الـ `public-api`. والـ 429 فيه `Retry-After`.
- **مفيش endpoints للأدمن للكتالوج.** والتوليد **ما بيحصلش أبداً بسبب تعديل من الأدمن**.

## 2. الجاهزية (`CatalogReadiness`، على snapshot واحد متسق)
- **الشروط:**
  - الخاصية شغالة؛
  - المورد عام، وعنده **8 منتجات مؤهلة على الأقل** (`catalog.min_products`)؛
  - لوجو المورد موجود، وكل قسم رئيسي في الكتالوج ليه صورة؛
  - كل الصور الإجبارية موجودة ومساراتها صحيحة؛
  - `catalog_cover` مخصص **لو متحدد بس** (لو مش متحدد، الغلاف الافتراضي).
- **أسباب الرفض:** `catalog_disabled`، `supplier_unavailable`، `not_enough_products`، `missing_image_files`، `invalid_image_paths`، والملفات الناقصة.
- **ملف تصميم ناقص** (الـ CSS، أو خط، أو اللوجو، أو الغلاف الافتراضي): **fail closed**، يعني `temporarily_unavailable` + `catalog.assets_unavailable` في الـ log.

## 3. المحتوى والتصميم: **النسخة الحالية هي النسخة النهائية المعتمدة** (2026-10-24)

التصميم ده اتعتمد زي ما هو، ومش هيتعدل: الغلاف، وحاوية صورة المورد، والزوايا، والـ overlay، والخطوط، والمقاسات، والكروت، وصور الأقسام والموردين، وضغط الصور، وتوليد الـ PDF. الجدول بيسجل **القيم الفعلية** قصاد الطلبات القديمة. **التجارب البصرية القديمة مش مرجع.**


| الطلب القديم | الحالة الفعلية (الدليل) |
|---|---|
| غلاف المورد: مخصص أو افتراضي | **IMPLEMENTED AND VERIFIED**: `catalog_cover` اختياري، والافتراضي `default-supplier-cover.webp` (173,462 bytes، fingerprinted) |
| صورة القسم الرئيسي = غلاف القسم + صورة الفهرس | **IMPLEMENTED AND VERIFIED** (`CatalogSnapshotLoader` ← `CategorySection::image`). catalog cover القسم **SUPERSEDED** (`3b0a359`) |
| تنسيق عنوان الغلاف | **IMPLEMENTED**: `كتالوج {اسم المورد}` بـ 54/68px، ولو أطول من 18 حرف 44/56px، ولو أطول من 32 حرف 36/48px (`cover.blade.php` + `catalog.css`) |
| خط الفهرس (طلب قديم: 28px / 40px) | **المعتمد:** صفوف الفهرس (`.toc-row__num` و`.toc-row__name`) **24px / 32px**. الـ 28px / 40px مستخدم في **`.featured__title`** (عنوان المنتج المميز) |
| مقاس عنوان المنتج المميز | **IMPLEMENTED**: `.featured__title` بـ 28px / 40px، bold، `IBM Plex Sans Arabic` |
| الخطوط | **IMPLEMENTED**: IBM Plex Sans Arabic (Regular / Medium / Bold، woff2) + Playfair Display (الأرقام والسنة)، مدمجين في الـ HTML (4 مراجع، والـ builder بيتأكد من العدد) |
| كارت المنتج | **IMPLEMENTED**: شبكة **4 منتجات في الصفحة** (`GRID_PRODUCTS_PER_PAGE`)، ومساحة صورة 240px (`object-fit: cover`)، وفهرس **6 صفوف في الصفحة** |
| سعر غير معلن | **IMPLEMENTED AND TESTED** (`CatalogOptionalPriceTest`): منتج سعره `NULL` أو `0` ⇒ سطر السعر بيختفي من كارته أو من صفحة المميز بتاعته بس (باقي الكارت والصفحة زي ما هما، وباقي المنتجات بأسعارها). الـ content key schema بقى **3** (السعر `null` لما مايتعرضش) |
| المنتجات المميزة | **IMPLEMENTED**: صفحة لكل منتج مميز حالياً، بالصورة الأولى فقط (صورة كبيرة بعرض الصفحة؛ بدون معرض صور) |
| الـ overlay | **IMPLEMENTED**: `.bleed__overlay` بـ gradient-ين. أفقي `rgba(0,0,0,.4)` ثم `.15` ثم `0`، ورأسي `.78` ثم `.45` ثم `.38` ثم `.35` (`catalog.css:147–166`) |
| حاوية لوجو المورد | **IMPLEMENTED**: `.about__logo` بـ 56×56، و`padding: 8px`، و`border-radius: 14px`، وخلفية cream، و`object-fit: cover` (من غير تشويه) |
| جودة الصور وضغطها | **IMPLEMENTED**: نسخ GD مقصوصة على مقاس كل slot (لحد 2×)، و**JPEG بجودة 82** (لو كبيرة: 72)، ولكل نسخة أقصاها 1.5MB. اللوجو ×6 والفهرس ×3. EXIF orientation وICC RGB متحفظين |
| مقارنة بصرية | **اتعملت محلياً بس** في QA (scratchpad)، مش في الـ repo: render Cloudflare مقارنة بـ Chrome المحلي، والفرق **0.14% بكسل** (حواف حروف)، ونفس عدد الصور ونفس الخطوط. مفيش تست بصري آلي في المشروع |
| اللوجو في الـ header | **IMPLEMENTED** (`3b0a359`): مدمج مرة واحدة كـ CSS، والـ HTML أصغر 27% في كتالوج 200 منتج |

## 4. الكاش والتجديد
- **الـ content key** (`d8ffa33`): SHA-256 versioned بيغطي:
  - المورد وكل قيمة بتتعرض، وهيكل الصفحات؛
  - هوية كل صورة (path وsize وmtime وctime وinode)؛
  - fingerprint للقوالب والـ CSS والخطوط واللوجو وكود الكتالوج والإعدادات وإصدارات الـ runtime.
- **إعادة الاستخدام:** الـ PDF بيتعاد استخدامه **طول ما الـ key ما اتغيرش**.
  - أي تعديل في الداتا ⇒ key جديد ⇒ الطلب الجاي يعمل كتالوج جديد (**on demand**).
  - **التحميل بيحسب الـ key من جديد** قبل ما يبعت الملف، فعمره ما يبعت PDF قديم.
- **`validUntil`:** وقت التغيير الجاي اللي معتمد على الوقت (بداية أو نهاية تمييز، أو ذكرى انضمام، أو سنة القاهرة).
- **الكاش الخاص بالصور:** `storage/app/private/catalog-cache/images`. أقصاه 512MB، وTTL 30 يوم، وكتابة atomic، وفحص integrity.

## 5. التوليد والتخزين
- **`catalogs:generate`** (cron مباشر كل دقيقة، **مش** من الـ scheduler):
  - محاولة **واحدة** لكل run، تحت global lock (`catalog-pdf-worker`، 900 ثانية) و row lease (600 ثانية).
  - لحد **4 محاولات** بـ backoff 60 ثم 300 ثم 900 ثانية، وبعدين cooldown ساعة لو فشل.
  - بيقف في maintenance mode.
  - **السعة:** حوالي كتالوج واحد في الدقيقة.
- **التحقق قبل النشر** (`CatalogPdfValidator`): عدد الصفحات = المتوقع **بالظبط**، وكل صفحة A4 (595.28×841.89 ±3pt)، والـ PDF أقصاه 50MB، والـ HTML أقصاه 20MB.
- **التخزين:** disk `catalogs` = `storage/app/private/catalogs`. **مفيش URL عام.** التحميل عن طريق التطبيق بس.
- **`catalogs:clean`** (cron كل ساعة): بيمسح الملفات اللي مفيش صف بيشاور عليها وعدّى عليها أكتر من 60 دقيقة، والكاش القديم.

## 6. Cloudflare Browser Rendering
- **الطلب:** `POST https://api.cloudflare.com/client/v4/accounts/{CLOUDFLARE_ACCOUNT_ID}/browser-run/pdf` بـ Bearer `CLOUDFLARE_BROWSER_RUN_TOKEN`.
  - **الإعدادات:** `waitUntil: networkidle0` (45 ثانية)، و`preferCSSPageSize`، و`printBackground`، وviewport 794×1123.
  - **الـ timeouts:** اتصال 10 ثواني، وطلب 120.
- **صلاحية التوكن:** Account ← Browser Rendering (ممكن تظهر باسم Browser Run) ← **Edit** بس. 🔍 اسم الصلاحية في الـ dashboard محتاج يتأكد.
- **الحماية:**

  | البند | القيمة |
  |---|---|
  | معدل الطلبات | طلب كل 10 ثواني على الأقل |
  | **ميزانية يومية** | **540 ثانية** وقت متصفح (`CATALOG_RENDER_DAILY_BUDGET_SECONDS`)، والـ Free = 600 |
  | الحجز قبل الطلب | `2000 + 200 × الصفحات` ms، وبعده بيتسجل الفعلي من `X-Browser-Ms-Used` في `catalog_render_usage` |

- **الأعطال:**

  | العطل | الإجراء |
  |---|---|
  | `429` | backoff من 60 لحد 3600 ثانية (بيحترم `Retry-After`) |
  | `401` / `403` | إيقاف ساعة |
  | `408` / `5xx` / timeout | retry بالـ backoff اللي فوق |
  | غيرها | فشل نهائي |
  | الميزانية خلصت | إيقاف لحد اليوم الجديد بتوقيت UTC + 5 دقايق، والعميل بيشوف `delayed` |

- **قياسات حقيقية** (من الـ logs + اختبار واحد مسموح، 2026-10-22 لـ 10-23):
  - **14 render ناجح**، من غير أي 429 أو أعطال.
  - كتالوجات 13 لـ 39 صفحة: 1.0 لـ 3.7 ثانية وقت متصفح.
  - **88 صفحة** (200 منتج، 13.8MiB HTML): **10.6 ثانية** متصفح، و43 ثانية ذهاب وعودة.
  - **السعة:** حوالي 45 كتالوج كبير في اليوم مع هامش 20%، أو أكتر من 128 متوسط.
- **NOT VERIFIED:** ردود 401 و403 و429 الحقيقية، والتجديد اليومي (mocks بس).

## 7. الأمان والأداء
- **الأمان:**
  - التوكن في `.env` بس، وعمره ما بيتسجل.
  - الـ PDF خاص.
  - التحميل بيتحقق من الـ key.
  - مسارات الصور بتتحقق بـ `realpath` جوه مجلدات الرفع.
  - الـ endpoints عليها حدود طلبات مزدوجة، و`no-store`.
- **الأداء:** بناء HTML لـ 200 منتج 0.94 ثانية بكاش صور جاهز (22 ثانية أول مرة)، وحوالي 54–66MB ذاكرة. محتاج `memory_limit` كفاية على الـ CLI.

## 8. التستات
| الجزء | الحالة |
|---|---|
| الجاهزية، والـ planner، والـ HTML، والصور، والـ content key، والـ worker، والـ API | IMPLEMENTED AND VERIFIED (تستات Catalog* و`SupplierCatalogApiTest`) + `CatalogGenerationMariaDbTest`: **10/10 على MariaDB 11.8.9 بالـ gate** (اتعاد يوم 2026-10-24 بعد تعديل `3b0a359`)، فيه claims متوازية، وleases، وreservations للميزانية |
| Cloudflare | Mocks + 14 render حقيقي |
| الشكل البصري النهائي | QA يدوي محلي + مقارنة Cloudflare. مفيش تست آلي |

## 9. التفعيل (مختصر)
1. `CLOUDFLARE_ACCOUNT_ID` و`CLOUDFLARE_BROWSER_RUN_TOKEN` في `.env`.
2. افحص GD (JPEG/PNG/WebP) و curl CA على الـ CLI.
3. `CATALOG_ENABLED=true` وبعدين `config:cache`.
4. ضيف cron-ين (`catalogs:generate` كل دقيقة، و`catalogs:clean` كل ساعة).
5. جرّب **مورد واحد** وراقب `catalog.render_request` و`catalog_render_usage`.

## 10. الفرونت و Flutter
- **العملية:** `eligibility` ثم `POST` ثم polling على `GET`، باحترام `poll_after_seconds` (5 / 10 / 20 + jitter، ووقف بعد 10 دقايق)، ثم `download`.
- **الحالات:** `queued` / `generating` / `delayed` / `ready` / `unavailable` / `failed` / `temporarily_unavailable` (التفاصيل في `catalog-api.md`).
- **الـ download ممكن يرجع 202 أو 409 JSON** بدل الـ PDF، فلازم تتأكد من `Content-Type`. Flutter بيقرا `Content-Disposition` ويحفظ الملف.
