# MR Ashraf API — دليل ربط الفرونت إند (Overview)

> الدليل ده متكتب من **الكود الفعلي** (routes, middleware, controllers, Form Requests, Resources, services, exception handler, config).
> كل الـ JSON examples اتسجلت من requests حقيقية اتنفذت على نسخة test (in-memory SQLite)؛ القيم (ids, tokens, file names, timestamps) أمثلة بس.
> لو لقيت أي اختلاف بين الدليل وسلوك السيرفر، **الكود هو المرجع** — بلّغ الباك إند.

## الملفات

| الملف | المحتوى |
|---|---|
| [00-overview.md](00-overview.md) | الصورة العامة، base URL، الـ headers، أنواع الـ auth |
| [01-authentication.md](01-authentication.md) | Login / Refresh / Logout / Me / Forgot & Reset Password / Change Password / Email / Phone (12 endpoint) |
| [02-categories.md](02-categories.md) | التصنيفات Public + Admin (15 endpoint) |
| [03-products.md](03-products.md) | المنتجات Public + Admin + الصور (20 endpoint) |
| [04-suppliers.md](04-suppliers.md) | الموردين Public + Admin، ومعاهم منتجات/تصنيفات المورد (17 endpoint) |
| [05-platform-content.md](05-platform-content.md) | About, Contact, Social links, App links, FAQs, Statistics, Dashboard, Governorates, Trashed counts, Validation limits (23 endpoint) |
| [06-hero.md](06-hero.md) | الـ Hero (الواجهة الرئيسية) Public + Admin (3 endpoint) |
| [07-complete-frontend-flows.md](07-complete-frontend-flows.md) | السيناريوهات الكاملة خطوة بخطوة |
| [08-errors-and-shared-rules.md](08-errors-and-shared-rules.md) | شكل الـ response، الأخطاء، الـ pagination، حدود البحث والفلاتر، الـ rate limits، الملفات، التواريخ … |
| [12-notifications.md](12-notifications.md) | الإشعارات العامة: الـ feed وعدد الجديد + FCM (2 endpoint) |
| [13-react-handoff.md](13-react-handoff.md) | دليل تسليم **React** (الموقع العام + لوحة التحكم): النطاق والترتيب وروابط العقود |
| [14-flutter-handoff.md](14-flutter-handoff.md) | دليل تسليم **Flutter** (التطبيق العام + الإشعارات + FCM): النطاق والترتيب وروابط العقود |
| [../catalog-api.md](../catalog-api.md) | كتالوج المورد PDF: eligibility / request / status / download (4 endpoint، بالإنجليزي) |
| [09-route-coverage-and-open-questions.md](09-route-coverage-and-open-questions.md) | 🕰️ **سجل تاريخي** (2026-10-08، 89 route وقتها): جرد الـ routes والأسئلة المفتوحة |
| [10-contract-review-and-ui-mapping.md](10-contract-review-and-ui-mapping.md) | 🕰️ **سجل تاريخي** (2026-10-09): مراجعة الـ contract وربطه بالـ UI |
| [11-final-verification-report.md](11-final-verification-report.md) | 🕰️ **سجل تاريخي** (2026-10-09): تقرير التحقق وقت التسليم |

**إجمالي الـ endpoints الشغالة: 96** (12 auth + 24 public + 60 admin) — مطابق لـ `php artisan route:list --path=api/v1`. الـ 24 public = 20 route عامة (بتتشارك رصيد 120 طلب/دقيقة لكل IP) + 4 routes للكتالوج (ليها حدودها الخاصة) — [08](08-errors-and-shared-rules.md#rate_limits). التوزيع: 01 (12) + 02 (15) + 03 (20) + 04 (17) + 05 (23) + 06 (3) + 12 (2) + الكتالوج (4).

الملفات 09–11 تقارير اتعملت يومي 8–9 أكتوبر 2026 ومحفوظة كسجل؛ أرقامها (89 route، عدد التستات) وقتها. المرجع الحالي هو 00–08 و12 وcatalog-api.md.

## Base URL

```
{BASE_URL}/api/v1
```

- `{BASE_URL}` = قيمة `APP_URL` على السيرفر (مثلاً `https://api.example.com`). على الـ local كانت `http://localhost:8000`.
- كل الـ paths في الدليل مكتوبة كاملة: `/api/v1/...`.

## مجموعات الـ routes

| Prefix | مين يستخدمه | الـ Auth |
|---|---|---|
| `/api/v1/auth/*` | شاشة دخول الأدمن + إعدادات الحساب | بعضها بدون token، `refresh` بالـ refresh token، والباقي بالـ access token |
| `/api/v1/public/*` | موقع/تطبيق الزوار | **بدون أي token** |
| `/api/v1/admin/*` | لوحة التحكم | **access token** إجباري (`auth:sanctum` + `abilities:access`) |

<a id="consumers"></a>
## مين بيستخدم إيه (React / Flutter)

فيه عميلين: **React** (الموقع العام + لوحة التحكم) و**Flutter** (تطبيق الموبايل العام بس). مش كل endpoint عام لازم العميلين ينفذوه.

| المجموعة | الـ routes | React Public | React Admin | Flutter |
|---|---|---|---|---|
| Auth الأدمن ([01](01-authentication.md)) | الـ 12 route تحت `/auth/*` | — | ✅ | ❌ (مفيش حسابات عملاء) |
| Admin ([02](02-categories.md)–[06](06-hero.md)) | الـ 60 route تحت `/admin/*` | — | ✅ | ❌ |
| التصنيفات العامة | `public/categories`، `/{category}`، `/{category}/children` | ✅ | — | ✅ مشترك |
| المنتجات العامة | `public/products`، `/{product}`، `/similar-products`، `/supplier-other-products` | ✅ | — | ✅ مشترك |
| الموردين العامين | `public/suppliers`، `/{supplier}`، `/{supplier}/products`، `/{supplier}/categories` | ✅ | — | ✅ مشترك |
| محتوى المنصة | `public/platform/about`، `contact-information`، `statistics`، `social-links`، `faqs`، `hero` | ✅ | — | حسب تصميم التطبيق |
| روابط التطبيق | `public/platform/app-links` | ✅ لو تصميم الموقع محتاجها | — | ❌ **مش مستخدم** |
| الإشعارات ([12](12-notifications.md)) | `public/notifications`، `/new-count` | ❌ **مش مستخدم** | — | ✅ (+ FCM push) |
| كتالوج المورد PDF ([catalog-api](../catalog-api.md)) | `public/suppliers/{supplier}/catalog` (eligibility / POST / status / download) | حسب الـ UI | — | حسب الـ UI |

- **المجموع:** 12 + 60 + 20 public + 4 كتالوج = 96.
- `GET /sanctum/csrf-cookie` (برا `/api/v1`) **مش** لأي عميل — الـ API بالـ Bearer بس ([01](01-authentication.md#frontend_integration)).
- مفيش endpoints داخلية؛ الـ commands المجدولة (`notifications:sync`، `notifications:push`، `catalogs:*`) مش HTTP.
- التفاصيل لكل عميل: [13 — React](13-react-handoff.md)، [14 — Flutter](14-flutter-handoff.md).

## الحسابات

- في V1 فيه **أدمن واحد بس** (`User`). مفيش حسابات عملاء ولا موردين ولا roles.
- الزائر مش بيعمل login خالص — كل الـ public endpoints مفتوحة.

## الـ Headers

| Header | إمتى | القيمة |
|---|---|---|
| `Accept` | **دايماً** | `application/json` |
| `Authorization` | الـ endpoints المحمية | `Bearer <token>` |
| `Content-Type` | JSON body | `application/json` |
| `Content-Type` | رفع ملفات | `multipart/form-data` (سيبه للـ browser/axios يحطه بالـ boundary) |

> ⚠️ ابعت `Accept: application/json` في كل request. ده اللي بيخلّي أخطاء الـ validation والـ auth ترجع JSON بالـ envelope الموحّد بدل redirect/HTML.

## نوعين من الـ tokens

| Token | الـ ability | العمر | بيُستخدم في |
|---|---|---|---|
| `access_token` | `access` | ساعتين | كل `/admin/*` + `auth/me`, `auth/logout`, `auth/change-*` |
| `remember_token` (الـ refresh token) | `refresh` | 14 يوم | `POST /api/v1/auth/refresh` **بس** |

- استخدام الـ refresh token في endpoint محتاج access (أو العكس) ⇒ **403** `ليس لديك صلاحية لتنفيذ هذا الإجراء.`
- token منتهي/ملغي/غلط ⇒ **401** `يجب تسجيل الدخول أولاً.`
- **جلسة واحدة بس**: أي login ناجح بيلغي كل الـ tokens القديمة (أي جهاز تاني هيطلع).
- التفاصيل في [01-authentication.md](01-authentication.md).

## شكل الـ Response (مختصر)

```json
// نجاح
{ "success": true, "message": "…", "data": { } }

// collection
{ "success": true, "message": "…", "data": [ ], "meta": { }, "links": { } }

// خطأ
{ "success": false, "message": "…", "errors": { } }
```

- `message` دايماً بالعربي وجاهزة تتعرض للمستخدم.
- `errors` الفاضي = `{}`، و`data` الفاضي في عملية من غير بيانات (logout، force delete …) = `{}`، والـ collection الفاضية = `[]`. التفاصيل في [08-errors-and-shared-rules.md](08-errors-and-shared-rules.md).

## اللي **مش موجود** في الـ API (متدورش عليه)

- مفيش cart / checkout / orders / payments / حسابات عملاء / رسائل.
- مفيش device tokens ولا endpoint لتسجيل الأجهزة للإشعارات (الـ push بيتبعت لـ FCM topic — [12](12-notifications.md)).
- (الكتالوج PDF والإشعارات **متنفذين**: [catalog-api.md](../catalog-api.md) و[12-notifications.md](12-notifications.md).)
- 5 routes **متعطلة عن قصد** (موجودة كـ comments في `routes/api.php`) — مش من الـ 96، وبترجع 404 لو اتطلبت:
  - `GET /api/v1/public/categories/{category}/products`
  - `GET /api/v1/public/categories/{category}/suppliers`
  - `GET /api/v1/admin/categories/trashed/{id}`
  - `GET /api/v1/admin/suppliers/trashed/{id}`
  - `GET /api/v1/admin/products/trashed/{id}`

  البديل: لمنتجات تصنيف استخدم `GET /api/v1/public/products?category_ids[]={id}`؛ ولتفاصيل عنصر محذوف استخدم بياناته من قايمة `trashed`.

## مصطلحات

| المصطلح | المعنى |
|---|---|
| Parent / Child category | التصنيفات مستويين بس: رئيسي ← فرعي |
| Hidden (`is_visible=false`) | مخفي من الـ public بس موجود في الأدمن |
| Soft-deleted / Trashed | في سلة المحذوفات (`deleted_at` مش null) وممكن يترجع |
| Force delete | حذف نهائي + مسح الملفات — مفيش رجوع |
| Publicly eligible product | منتج ظاهر وغير محذوف + مورده ظاهر وغير محذوف + تصنيفه (والتصنيف الأب لو فرعي) ظاهر وغير محذوف |
| Featured | منتج مميز في فترة (`featured_from` → `featured_until`) ومش ملغي تمييزه |
| New | منتج اتعمل (أو اتعدل وهو لسه جديد) خلال آخر 72 ساعة — بيتحسب أوتوماتيك |
