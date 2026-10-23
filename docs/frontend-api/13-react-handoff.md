# 13 — دليل تسليم React (الموقع العام + لوحة التحكم)

React مسؤول عن **الموقع العام** و**لوحة تحكم الأدمن**. الدليل ده خريطة للنطاق والترتيب بس — **العقود التفصيلية** (الحقول، القواعد، الأمثلة) في الملفات اللي متربطة تحت؛ متعتمدش على نسخة مكررة منها.

**خارج نطاق React:** الإشعارات (`public/notifications*`) و FCM — دول لـ Flutter بس ([14](14-flutter-handoff.md)).

مصفوفة الـ routes لكل عميل: [00 — مين بيستخدم إيه](00-overview.md#consumers).

---

## 1. الأساسيات المشتركة

- Base URL و الـ headers: [00](00-overview.md#base-url). دايماً `Accept: application/json`.
- شكل الـ response والأخطاء (`success` / `message` / `data` / `errors` — `errors` دايماً object): [08](08-errors-and-shared-rules.md#2-response-envelope).
- اعتمد على **HTTP status** + `success`، مش على نص الرسالة. اعرض `message` للمستخدم، و `errors.<field>[0]` تحت الحقول.
- Booleans في الـ query و الـ multipart: `1` / `0` بس ([08](08-errors-and-shared-rules.md#5-query-arrays--booleans)).
- التواريخ: ISO-8601 UTC؛ مدخلات التمييز لازم بمنطقة زمنية صريحة ([08](08-errors-and-shared-rules.md#8-data-types)).
- الصور: URLs كاملة جاهزة للعرض؛ `null` ⇒ placeholder من عندك ([08](08-errors-and-shared-rules.md#7-files--images)).

## 2. الموقع العام (بدون login)

| الشاشة | الـ endpoints | المرجع |
|---|---|---|
| الهوم: الواجهة الرئيسية، الإحصائيات، التصنيفات، أحدث/مميز المنتجات | `public/platform/hero`، `statistics`، `public/categories?parent_only=1&includes[]=children`، `public/products?featured=1` / `new=1` | [06](06-hero.md)، [05](05-platform-content.md)، [02](02-categories.md)، [03](03-products.md) |
| قايمة المنتجات + البحث والفلاتر | `public/products` | [03](03-products.md)، [07 §9](07-complete-frontend-flows.md#9-public-browsing--search--filter--pagination) |
| صفحة المنتج + منتجات مشابهة / أخرى للمورد | `public/products/{product}`، `/similar-products`، `/supplier-other-products` | [03](03-products.md) |
| التصنيف وأبناؤه | `public/categories/{category}`، `/children`، و `public/products?category_ids[]=` | [02](02-categories.md) |
| الموردين وصفحة المورد | `public/suppliers`، `/{supplier}`، `/{supplier}/products`، `/{supplier}/categories` | [04](04-suppliers.md) |
| About / Contact / FAQ / Social | `public/platform/*` | [05](05-platform-content.md) |
| روابط التطبيق (لو التصميم بيعرضها) | `public/platform/app-links` | [05](05-platform-content.md) |
| كتالوج المورد PDF (لو الـ UI فيه زرار) | `public/suppliers/{supplier}/catalog…` | [catalog-api.md](../catalog-api.md) |

- **Pagination بالـ cursor بس** (مفيش page numbers): استخدم `links.next` زي ما هو؛ في المنتجات بيحمل `featured_reference_time` كمان ([03](03-products.md)).
- **`INVALID_CURSOR` (422):** ابدأ من أول صفحة مرة واحدة بنفس الفلاتر ([08](08-errors-and-shared-rules.md#invalid_cursor)). أي تغيير في البحث/الفلتر = traversal جديد من غير `cursor`.
- **حدود الفلاتر:** `search` ≤ 100 حرف (عدّ `[...value].length`)، وكل array ≤ 50 ([08](08-errors-and-shared-rules.md#filter_limits)).
- **Rate limit:** الـ 20 route العامة بتتشارك 120 طلب/دقيقة لكل IP؛ في 429 استنى `errors.retry_after_seconds` ([08](08-errors-and-shared-rules.md#rate_limits)). الكتالوج ليه حدوده الخاصة.
- **404 العامة:** `القسم غير متاح.` / `المورد غير متاح.` = موجود بس مش متاح للعامة؛ اعرض "غير متاح".

## 3. لوحة التحكم (Admin)

**الـ auth** — اقرا [01 — دليل الربط للفرونت](01-authentication.md#frontend_integration) قبل أي حاجة:
- Login بـ `{ identifier, password }` بس؛ بيرجّع `access_token` (ساعتين) و `remember_token` (= refresh token، 14 يوم). مفيش `remember_me` في الباك إند — Remember Me اختيار تخزين في الفرونت (والـ XSS risk في المتصفح متشرح هناك).
- كل request: `Authorization: Bearer <access_token>`. 401 ⇒ refresh **واحد مشترك** بالـ refresh token ثم إعادة الـ request مرة واحدة ([07 §1](07-complete-frontend-flows.md#1-login--refresh-admin)). 403 = token غلط (bug)، مش انتهاء جلسة.
- **جلسة واحدة:** login من مكان تاني أو تغيير الباسورد/الإيميل/الموبايل ⇒ 401 فوراً ⇒ صفحة الدخول.
- **مفيش CSRF ولا cookies:** متناديش `/sanctum/csrf-cookie` ومتبعتش `withCredentials`.
- استعادة الباسورد والإيميل والموبايل بالـ OTP: [01](01-authentication.md)، [07 §2–5](07-complete-frontend-flows.md#2-forgot-password--reset).

| الشاشة | المرجع |
|---|---|
| الداشبورد (إحصائيات، عدّادات السلة) | [05](05-platform-content.md) |
| حدود الإدخال للفورمز (`maxlength`، عدّ الحروف) — اقرأها من `GET admin/validation-limits` | [05](05-platform-content.md) |
| التصنيفات: Parent / Child، الصورة (هي كمان غلاف القسم في الكتالوج)، قواعد التحويل | [02](02-categories.md) |
| الموردين: التوثيق، التليفونات، الصور | [04](04-suppliers.md) |
| المنتجات: الإنشاء بالصور، التعديل، التمييز، الصور (إضافة/حذف/رئيسية/استبدال) | [03](03-products.md)، [07 §6–7](07-complete-frontend-flows.md#6-create-product-مع-الصور) |
| الإخفاء/الإظهار، الحذف، السلة، الاستعادة، الحذف النهائي | [07 §8](07-complete-frontend-flows.md#8-deletions-soft--trash--restore--force)، [02](02-categories.md)، [03](03-products.md)، [04](04-suppliers.md) |
| المحتوى: About، Contact، Social/App links، FAQs | [05](05-platform-content.md) |
| الواجهة الرئيسية (Hero) | [06](06-hero.md)، [07 §10](07-complete-frontend-flows.md#10-hero-configuration-admin) |

نقاط بتتنسي:
- رفع ملف مع تعديل ⇒ `POST` + `_method=PATCH` (multipart)؛ من غير ملفات ⇒ `PATCH` JSON ([08](08-errors-and-shared-rules.md#6-patch--multipart)).
- PATCH `{ is_visible: true }` ممكن يرجع 200 والعنصر لسه مخفي — اتشيّك على `data.is_visible`؛ `POST …/show` بيرجع 409 بالسبب (`blocking_dependencies`).
- الحذف و الحذف النهائي محتاجين `confirm`؛ اعرض `delete-impact` قبلهم.
- بعد أي restore اعمل refetch للسلة و `admin/trashed-counts` (الأبناء/المنتجات المحذوفة لوحدها بتفضل في السلة).

## 4. Postman

- Import: `postman/mr-ashraf-api.postman_collection.json` + `postman/environments/local.postman_environment.json`، واختار الـ environment، وحط الـ working directory على فولدر `postman/` (للملفات). التفاصيل والأمان في [`postman/README.md`](../../postman/README.md).
- الفولدرات المفيدة لـ React: **01 Auth** (فحوصات آمنة)، **02 Public**، **03 Catalog read-only**، **04 Admin read-only** — كلهم read-only (غير الـ login).
- ⚠️ **الـ Admin login في Postman بيلغي أي جلسة تانية** لنفس الأدمن (منها الداشبورد المفتوح).
- فولدرات الكتابة (10–14، 20، 21، 90–92) **مقفولة بـ flags** في الـ environment وبتشتغل على fixtures مؤقتة بس — على قاعدة بيانات اختبار معزولة ([`postman/README.md`](../../postman/README.md#test-database-prerequisite--needs-separate-approval)).
- الحالة: الـ static verification عدّت، والـ 611 request اتنفذوا runtime على قاعدة بيانات اختبار معزولة (MariaDB 11.8.9) وعدّوا — التفاصيل في [`postman/README.md`](../../postman/README.md#runtime-verification-2026-10-22).
