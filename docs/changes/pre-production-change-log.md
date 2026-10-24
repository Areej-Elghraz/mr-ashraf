# سجل التغييرات قبل الإنتاج: كل الـ commits اللي لسه ما اترفعتش

> **المرجع:** `git log bb40c28..HEAD` على `main`. الأرقام دي اتطلعت من git نفسه يوم 2026-10-24، مش من أوصاف المهام القديمة.

## الملخص

| البند | القيمة |
|---|---|
| الفرع | `main` (بيتابع `origin/main`) |
| الـ merge base / `origin/main` | `bb40c28386eca6036ea086926c4d170305cf7d15`: `fix: make production admin seeding safe and idempotent` |
| GitHub دلوقتي | `refs/heads/main` = `bb40c28` (اتأكدت بـ `git ls-remote`، قراءة بس) ومفيش أي branch تاني |
| الـ commits اللي قدام | **52** (منهم merge واحد: `ac4485d`)، و**0** ورا ⇒ ينفع **fast-forward** |
| النطاق | `bb40c28..9b7e2df` + الـ commit اللي جاي من الـ audit ده (القسم 4) |
| فروع محلية تانية | `feature/fcm-push` = `b332cb7` (worktree في `../mr-ashraf-fcm`): **موجود كله جوه `main`** (commit #5 + الـ merge #7) |
| الـ migrations | 32 على GitHub + **8 جديدة** = 40. **ما اتعدلش ولا migration من الـ 32** (`git diff bb40c28 HEAD -- database/migrations`: إضافات بس). اتنين من الـ 8 اتعدلوا في commits لاحقة (`1337141`، `3b0a359`)، لكن الاتنين **ما اترفعوش قبل كده**، فما يتحسبوش تعديل لـ migration تاريخية |

**نوع كل commit:** `feat` = خاصية جديدة، `fix` = تصليح، `perf` = أداء، `test`، `docs`، `chore`. **"آمن للنشر"** معناه إن التغيير متغطي بتستات ومش محتاج حاجة على السيرفر غير الموثق في [`deployment.md`](../deployment.md) و[الـ runbook](../deployment/hostinger-production-runbook.md).

## الجرد الكامل (من الأقدم للأحدث)

| # | Commit | التاريخ | النوع | التغيير الفعلي (من الكود) | التأثير | التستات | آمن للنشر / يعتمد على |
|---|---|---|---|---|---|---|---|
| 1 | `bca9e1f` | 10-16 | fix | `admin/categories/{id}/delete-impact`: `categories_count` بقى يعد **الأقسام الفرعية بس** (من غير القسم نفسه)، و`products_count` = منتجات القسم + منتجات فروعه (بالمحذوف) | API (قيمة رقمية) | `CategoryTest` | آمن |
| 2 | `2dbd5e5` | 10-16 | feat | `suppliers.description` بقى إجباري وما ينفعش يبقى فاضي في Create/Update، + migration بتخلّي العمود NOT NULL | DB، validation | `SupplierDescriptionTest` (جديد) | آمن. الـ migration بترفض لو فيه مورد وصفه فاضي (على داتابيز فاضية مفيش مشكلة) |
| 3 | `01daa32` | 10-16 | feat | `delivery.all_governorates` في كل response للمنتج (true لو المنتج بيوصّل لكل المحافظات الموجودة) | API (حقل جديد) | `ProductAllGovernoratesTest` | آمن (إضافة حقل) |
| 4 | `a41eae9` | 10-16 | feat | feed الإشعارات العام (`public/notifications`، `new-count`)، و`NotificationService` كاتب وحيد، وأرقام activation، و`notifications:sync` | DB (جدولين + أعمدة)، API جديد | `PlatformNotificationTest` | آمن |
| 5 | `b332cb7` | 10-16 | feat | FCM HTTP v1 لـ topic (`notifications:push`)، و`google/auth`، وحالة الـ push | DB، composer، config | `NotificationPushTest`، `FcmTransportTest` | آمن (مقفول افتراضياً). يعتمد على #4 |
| 6 | `9045e2d` | 10-16 | fix (security) | **رفض SVG** في كل رفع صور، و`.htaccess` بيحمي أي SVG قديم | validation، أمان | `ImageSystemTest`، `HeroTest` | آمن |
| 7 | `ac4485d` | 10-16 | merge | دمج `feature/fcm-push` (حل تعارض في `config/mr_ashraf.php` و`deployment.md`) | — | — | — |
| 8 | `445821f` | 10-16 | feat | `image_url` في الإشعار + صورة الـ push (HTTPS بس)، و**`featured_from` / `featured_until` لازم ISO 8601 بـ `Z` أو offset** (`TimezoneAwareDateTime`) | API، validation | Notification* و`ProductNewFeaturedTest` | آمن. **⚠️ breaking للفرونت:** التاريخ من غير timezone بيرجع 422 |
| 9 | `82a77aa` | 10-16 | fix | تحويل 50 عمود `TIMESTAMP` في 20 جدول لـ `DATETIME` (UTC، من غير مشكلة 2038)، + `DB_TIMEZONE` | DB | `DateTimeStorageTest` | آمن **بالترتيب** (DB_TIMEZONE بعد الـ migrate) |
| 10 | `97c4163` | 10-16 | docs | مفاتيح FCM الاختيارية في `.env.example` | — | — | آمن |
| 11 | `b5f0326` | 10-16 | fix | **الأقسام الفاضية ما تظهرش للعامة** (`withPublicProducts`) في القوائم والـ children والإحصائيات | API (نتايج أقل) | `PublicEmptyCategoryTest` (جديد) + 10 تستات | آمن |
| 12 | `a768a3c` | 10-17 | fix | عرض قسم عام فاضي ⇒ 404 | API | `PublicEmptyCategoryTest` | آمن |
| 13 | `450babf` | 10-17 | feat | `new=1` العام بيترتب بـ `created_at` | ترتيب | `PublicNewProductOrderingTest` | آمن (اتغطى تاني في #27) |
| 14 | `89e10f2` | 10-17 | feat | حدود طول من الـ config، ووصف المورد 180، وHero 30/70 | validation | `ContentLengthLimitTest` | آمن |
| 15 | `2d7bb27` | 10-18 | feat | قيم المواصفات 40، واسم القسم 20، و`MaxLengthUnlessUnchanged` (القيم القديمة اللي ما اتغيرتش بتعدي)، و`GET admin/validation-limits`، و`content:audit-limits` | validation، API جديد | 4 تستات جديدة | آمن |
| 16 | `759a331` | 10-18 | feat | الموردين العام بيترتبوا بعدد المنتجات المؤهلة، + فلتر `verified=1` عام | ترتيب، API | `PublicSupplierOrderingTest` | آمن. **الترتيب اتغير** (القديم: الموثّق الأول) |
| 17 | `a7990c1` | 10-18 | feat | catalog cover **إجباري** للموردين والأقسام الرئيسية + migration | DB، validation | `CatalogCoverTest` | **⚠️ اتلغى جزئياً في #43** (بقى اختياري للمورد، واتشال من القسم) |
| 18 | `b4257fd` | 10-19 | feat | اسم المنتج 50، ووصفه 180، واسم المورد 50 | validation | `ProductAndSupplierNameDescriptionLimitTest` | آمن |
| 19 | `46fc2fe` | 10-19 | feat | قوالب HTML/CSS للكتالوج + الخطوط + اللوجو + صور معاينة | assets | — | آمن |
| 20 | `71effb6` | 10-19 | feat | قاعدة رقم التليفون/واتساب (`PhoneNumber`: أرقام ASCII و`+` في الأول اختياري، أقصى طول 20) | validation | `PhoneNumberValidationTest` | آمن. **⚠️ الفرونت:** المسافات والشرطات بترجع 422 |
| 21 | `e0669d7` | 10-19 | feat | جاهزية الكتالوج وsnapshot ثابت | — | `CatalogSnapshotTest` | آمن |
| 22 | `3298289` | 10-19 | feat | تخطيط صفحات الكتالوج (deterministic) | — | `CatalogPlannerTest` | آمن |
| 23 | `56623eb` | 10-19 | feat | HTML الكتالوج + نسخ صور GD + كاش خاص + `catalog:preview-html` | — | 6 تستات | آمن |
| 24 | `d8ffa33` | 10-19 | feat | content key (SHA-256) + `validUntil` + فحص مسارات الصور | — | 4 تستات | آمن |
| 25 | `4ed476d` | 10-20 | feat | worker الكتالوج (`catalogs:generate` / `clean`)، وCloudflare، وdisk خاص، وجدول `supplier_catalogs`، و`setasign/fpdi` | DB، composer | `CatalogGeneration*`، `CatalogPdfInspectorTest` | آمن (مقفول) |
| 26 | `63ce994` | 10-20 | feat | API الكتالوج العام (eligibility / POST / status / download) + حدود طلبات + `no-store` | API جديد | `SupplierCatalogApiTest` | آمن (مقفول) |
| 27 | `c50b8b9` | 10-21 | feat | **ترتيب المنتجات العام = الأحدث** (المميز ما بقاش الأول)، و`search_relevance` عام، و**cursor guard** (`INVALID_CURSOR`) | ترتيب، API (422 جديد) | `CursorGuardTest`، `PublicSearchRelevanceTest`، `PublicProductOrderingTest` | آمن. **⚠️ الفرونت:** لازم يتعامل مع `INVALID_CURSOR` |
| 28 | `0d4df15` | 10-21 | feat | تنظيف الصور اليتيمة بـ quarantine (مقفول) + `files:restore-quarantine` | storage | `OrphanImageCleanerTest`، `OrphanQuarantineTest` | آمن (مقفول) |
| 29 | `087da80` | 10-21 | feat | `maintenance:prune-cache`، و`sanctum:prune-expired` في الجدول، وأوامر الكتالوج بتقف في maintenance mode | scheduler | `MaintenanceHygieneTest` | آمن |
| 30 | `fefb1d7` | 10-21 | fix | تأمين للاستضافة المحدودة (`disable_functions`، `getmypid`، قدرات GD) | — | 4 تستات | آمن |
| 31 | `2b6e310` | 10-21 | docs | استرجاع الـ cursor بيشيل `featured_reference_time` | — | — | آمن |
| 32 | `1337141` | 10-21 | fix | توافق قيود الإشعارات مع MariaDB 11.8 (CHECK على `type` بس). **عدّل migration #4** (ما اترفعتش قبل كده) | DB | `PlatformNotificationTest` | آمن |
| 33 | `df9db2c` | 10-21 | test | تستات MariaDB 11.8 (isolation و SQL portable) | — | 4 ملفات | — |
| 34 | `52552fd` | 10-21 | fix (security) | limiter `public-api` (120 في الدقيقة لكل IP)، و`search` أقصاه 100، والـ filter arrays أقصاها 50 | rate limit، validation | `PublicApiLimitsTest` | آمن. **⚠️** 429 ممكن يحصل لو فيه proxy (الخطوة 20 في الـ runbook) |
| 35 | `f85fa32` | 10-21 | docs | مزامنة الـ contracts و`deployment.md` | — | — | آمن |
| 36 | `ed1b1be` | 10-22 | test | Postman collection (611 request) + generator + verify | — | — | آمن (مفيش أسرار؛ متغيرات الـ secret فاضية) |
| 37 | `261cdea` | 10-22 | docs | auth و error contract للفرونت | — | — | آمن |
| 38 | `31341dd` | 10-22 | docs | handoff لـ React و Flutter (13 و 14) | — | — | آمن |
| 39 | `d024096` | 10-22 | fix (security) | كل endpoint auth له limiter مستقل (`auth-*`: 5 / 3 / 5 / 5)، والقديم كان عداد واحد مشترك | rate limit | `AuthRateLimitTest` | آمن |
| 40 | `73787b8` | 10-22 | docs | 409 بتاع الكتالوج وانتهاء الـ OTP | — | — | آمن |
| 41 | `96e8f9b` | 10-23 | feat | `config('mr_ashraf.validation')` مركزي، و**`CatalogSafeImage`** (6000×6000، 16MP، من غير CMYK، ICC أقصاه 128KB)، ومفاتيح جديدة في validation-limits | validation | `ImageUploadLimitsTest`، `PlatformContentLimitsTest` | آمن. **⚠️** صور كبيرة جداً اتقبلت قبل كده بقت بترجع 422 |
| 42 | `3b8b419` | 10-23 | feat | **الأدمن: الأحدث الأول** (المنتجات والأقسام والموردين)، والسلة بـ `deleted_at`، وبحث الأدمن بالـ relevance، و`verified` 1/0 للأدمن، والـ FAQ الأحدث الأول | ترتيب، API | `AdminOrderingAndSearchTest` + 9 | آمن. **⚠️** الـ cursors القديمة بترجع `INVALID_CURSOR` |
| 43 | `3b0a359` | 10-23 | feat | catalog cover المورد **اختياري** (لو مش موجود: الغلاف الافتراضي)، و`remove_catalog_cover`، و**شيل catalog cover القسم** (صورة القسم الرئيسي هي غلافه)، وmigration `2026_10_24` بتشيل العمود القديم، واللوجو مرة واحدة في الـ HTML | DB، API (حقل اتشال)، كتالوج | `DropLegacy…MigrationTest` + 20 | آمن. **⚠️** `catalog_cover_url` بتاع القسم اتشال |
| 44 | `b76dc03` | 10-23 | chore | `DevDataSeeder` اختياري (ما بيشتغلش في production، ومش جوه `DatabaseSeeder`) | — | `DevDataSeederTest` | آمن |
| 45 | `240b197` | 10-23 | docs | `CLAUDE.md` والـ docs و Postman على السلوك النهائي | — | — | آمن |
| 46 | `18461ef` | 10-24 | docs | مثال الـ cursor الحالي (`created_at` / `id`) | — | — | آمن |
| 47 | `eb781a9` | 10-24 | perf | `withPublicProducts` وعدّ الـ dashboard بقوا lookup-ين بالـ index بدل `OR` (أسرع 3.5 لـ 6.8 مرة على 10k، والـ response متطابق byte-by-byte) | أداء | التستات الموجودة + مقارنة 2,926 response | آمن |
| 48 | `1fc14f4` | 10-24 | test | quoting الـ `users` بيشتغل على SQLite و MariaDB | — | — | — |
| 49 | `8dd1dca` | 10-24 | chore (security) | شيل 12 سكريبت debug من الجذر، وتجاهل ملفات Firebase | deploy | — | آمن |
| 50 | `a6e5fac` | 10-24 | feat (security) | **CORS مقفول على `CORS_ALLOWED_ORIGINS`** (الافتراضي: الموقع واللوحة) | CORS | `ProductionHttpPolicyTest` | آمن. **⚠️ محلياً:** لازم السطر ده في `.env` |
| 51 | `8011cce` | 10-24 | test | تست الـ migration كان بيعدّل 0 صف (`whereKey` على Query Builder) | — | — | — |
| 52 | `9b7e2df` | 10-24 | docs | runbook Hostinger، وعدد الـ migrations = 40 | — | — | آمن |

**الـ commit #53 (الـ audit ده، بموافقتك):** تصليح 6 تستات MariaDB، وتست CORS لـ Vercel، و**`collections` في `admin/validation-limits`** (metadata بس، وكل الـ validation زي ما هو)، والـ docs دي. التفاصيل في [security-performance-and-deployment.md](security-performance-and-deployment.md#mariadb-test-portability).

## التصنيف

- **خصائص جديدة:**
  - feed الإشعارات (#4، #8) وFCM push (#5)؛
  - كتالوج PDF كامل (#19، #21–#26، #43)؛
  - endpoint الحدود (#15)؛
  - فلتر `verified` (#16، #42)؛
  - `delivery.all_governorates` (#3)؛
  - تنظيف الصور (#28)؛
  - dev seeder (#44).
- **تصليحات:** delete-impact (#1)، والأقسام الفاضية (#11، #12)، وتوافق MariaDB (#32)، والاستضافة المحدودة (#30).
- **تغييرات في السلوك:** ترتيب المنتجات العام (#27)، وترتيب الأدمن (#42)، وترتيب الموردين العام (#16)، والـ catalog cover (#17 اتلغى جزئياً بـ #43).
- **Validation:**
  - حدود الطول (#14، #15، #18)، والتليفون (#20)، والتوقيت (#8)، وSVG (#6)؛
  - الصور الآمنة (#41)؛
  - حدود البحث والفلاتر (#34)؛
  - وصف المورد إجباري (#2).
- **أداء:** #47 (وبرضه اللوجو مرة واحدة في #43: الـ HTML أصغر 27%).
- **أمان:**
  - SVG (#6)، والـ rate limits (#34، #39)، وCORS (#50)؛
  - شيل السكريبتات (#49)؛
  - ملف الـ FCM برّه المشروع (#5)؛
  - الكتالوج `no-store` وdisk خاص (#25، #26).
- **الداتابيز (8 migrations):**
  - `2026_10_15_000000` (وصف المورد NOT NULL)؛
  - `2026_10_15_100000` / `200000` (الإشعارات)؛
  - `2026_10_16_000000` (حالة الـ push)؛
  - `2026_10_16_100000` (TIMESTAMP لـ DATETIME)؛
  - `2026_10_18_000000` (`suppliers.catalog_cover`)؛
  - `2026_10_19_000000` (`supplier_catalogs`)؛
  - `2026_10_24_000000` (شيل `categories.catalog_cover` القديم).
- **تغييرات في الـ API contract:** [frontend-impact](README.md#api-contract-changes-affecting-react--flutter).
- **التستات:** 79 ملف تست اتضاف أو اتعدل (منهم 54 جديد)؛ الإجمالي على SQLite 1250 تست.
- **التوثيق:** `docs/frontend-api/*` و`catalog-api.md` و`deployment.md` والـ runbook و Postman.
- **تجهيز النشر:** #29، #30، #49، #50، #52.
