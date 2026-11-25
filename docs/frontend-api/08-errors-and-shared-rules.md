# 08 — Errors & Shared Rules

## 1. Base URL & Headers

```
{BASE_URL}/api/v1/...
Accept: application/json                ← دايماً
Authorization: Bearer <token>            ← المحمي
Content-Type: application/json           ← JSON
Content-Type: multipart/form-data        ← ملفات (سيبه للـ browser)
```

| Token | يستخدم في |
|---|---|
| `access_token` (ساعتين) | كل `/admin/*` + `auth/me`, `auth/logout`, `auth/change-password`, `auth/change-email*`, `auth/change-phone*` |
| `remember_token` / refresh (14 يوم) | `POST /api/v1/auth/refresh` بس |

### CORS (الإعداد الحالي)

`config/cors.php` (middleware `HandleCors`):

| Setting | القيمة |
|---|---|
| `paths` | `api/*`, `sanctum/csrf-cookie` |
| `allowed_origins` | من `CORS_ALLOWED_ORIGINS` (مفصولة بـ `,`). لو مش متحدد: `https://mrashraf.net` و `https://manage8.mrashraf.net` بس |
| `allowed_methods` | `*` |
| `allowed_headers` | `*` |
| `exposed_headers` | `[]` |
| `supports_credentials` | `false` |
| `max_age` | `0` |

- بس الـ origins اللي في القايمة (مطابقة بالظبط: scheme + host + port) تقدر تكلّم الـ API من الـ browser بـ `Authorization: Bearer …`. أي origin تاني (منهم `https://www.mrashraf.net` — بيتحوّل لـ `https://mrashraf.net` قبل ما الصفحة تفتح) الـ browser بيمنعه.
- التطوير المحلي: ضيف الـ origin بتاعك في `.env` بتاع الـ backend، مثلاً `CORS_ALLOWED_ORIGINS=http://localhost:5173,http://localhost:5174`. الموبايل مالوش علاقة بالـ CORS.
- الإنتاج (Hostinger): `CORS_ALLOWED_ORIGINS=https://mrashraf.net,https://manage8.mrashraf.net,https://mr-ashraf.vercel.app`. نسخة Vercel للاختبار بتكلم الـ API الحقيقي (`baseURL = https://api.mrashraf.net/api/v1`)، فلازم تتحط صراحة. من غير localhost ومن غير `*`. الـ CORS مش authentication: الأدمن لسه محتاج Bearer token.
- ⚠️ **متبعتش `withCredentials: true`** (axios) / `credentials: 'include'` (fetch) — مش محتاجينه (مفيش cookies، الـ auth بالـ Bearer)، ومع `supports_credentials: false` الـ browser هيرفض الـ response.
- مفيش response headers مكشوفة غير الافتراضية (مثلاً `Retry-After` مش متاح — ومش موجود أصلاً؛ استخدم `errors.retry_after_seconds`).

---

## 2. Response Envelope

### نجاح — عنصر واحد
```json
{ "success": true, "message": "تم جلب المورد بنجاح.", "data": { "id": 1, "…": "…" } }
```

### نجاح — من غير بيانات (logout, change-password, reset, force delete, FAQ delete)
```json
{ "success": true, "message": "تم تسجيل الخروج بنجاح.", "data": {} }
```
`data` هنا **object فاضي `{}`**.

### نجاح — Collection (products / suppliers / categories / trashed / nested)
```json
{
  "success": true,
  "message": "…",
  "data": [ ],
  "meta": { "path": "…", "per_page": 4, "next_cursor": "…", "prev_cursor": null, "total_count": 10, "count": 4 },
  "links": { "first": null, "last": null, "prev": null, "next": "…" }
}
```
- `data` **دايماً array** (حتى لو فاضي `[]`). مفيش wrappers زي `data.products`.
- `meta` و `links` في الـ root.

### نجاح — قوايم ثابتة (social-links, app-links, faqs, governorates)
```json
{ "success": true, "message": "…", "data": [ … ] }
```
مفيش `meta` ولا `links`.

### خطأ
```json
{ "success": false, "message": "…", "errors": { } }
```
- `errors` **دايماً object**: `{}` لو مفيش تفاصيل، أو `{ field: [messages] }` في الـ validation، أو مفاتيح خاصة (`retry_after_seconds`, `blocking_dependencies`، و `code: "INVALID_CURSOR"` مع `cursor` — [تحت](#invalid_cursor)).
- اعتمد على **HTTP status** + `success` — مش على نص الرسالة.

---

## 3. Status codes

| Status | message (ثابتة إلا لو مكتوب) | errors | إمتى | الفرونت يعمل إيه |
|---|---|---|---|---|
| 200 | حسب الـ endpoint | — | نجاح | |
| 201 | حسب الـ endpoint | — | إنشاء (category, supplier, product, product image, FAQ) | |
| 400 | **ديناميك** (مثلاً `رمز التحقق غير صحيح أو منتهي الصلاحية.`) أو `الطلب غير صالح.` | `{}` | OTP/grant غلط، طلب تغيير مش موجود | اعرض الـ message |
| 401 | `يجب تسجيل الدخول أولاً.` | `{}` | مفيش token / منتهي / ملغي | refresh مرة ⇒ لو فشل: login |
| 403 | `ليس لديك صلاحية لتنفيذ هذا الإجراء.` | `{}` | نوع token غلط (refresh مكان access أو العكس) | bug في الفرونت — اتشيّك على التوكن المبعوت |
| 404 | `غير موجود.` — أو ديناميك: `القسم غير متاح.` / `المورد غير متاح.` / `المنتج لا يحتوي على صورة رئيسية لتغييرها.` | `{}` | id مش موجود / مش متاح / route غلط أو متعطل | صفحة "غير متاح" |
| 405 | `طريقة الطلب غير مسموح بها لهذا المسار.` | `{}` | method غلط | bug |
| 409 | **ديناميك** | `{}` أو `{ blocking_dependencies: [...] }` | restore ممنوع، show ممنوع | اعرض الـ message |
| 413 | `حجم البيانات المرفوعة يتجاوز الحد المسموح به.` | `{}` | الـ request كله أكبر من حد السيرفر (`post_max_size`) | قلل حجم/عدد الصور |
| 419 | `انتهت صلاحية الجلسة. يرجى إعادة المحاولة.` | `{}` | (نظرياً — مش متوقع مع Bearer) | |
| 422 | `البيانات المدخلة غير صحيحة.` | `{ field: [msgs] }` | validation | اعرض تحت الحقول |
| 429 | `تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.` **أو** `يرجى الانتظار قبل طلب رمز تحقق جديد.` | `{ retry_after_seconds: N }` | throttle (auth، الـ public read API، الكتالوج) أو OTP cooldown — [تحت](#rate_limits) | عداد N ثانية |
| 500 | `حدث خطأ غير متوقع. يرجى المحاولة مرة أخرى لاحقًا.` | `{}` | خطأ سيرفر | رسالة عامة + retry |

### 422 — Validation
```json
{
  "success": false,
  "message": "البيانات المدخلة غير صحيحة.",
  "errors": {
    "supplier_id": ["إن المورد المحدد غير صالح."],
    "price": ["يجب أن يكون السعر رقمًا."],
    "images": ["حقل الصور مطلوب."]
  }
}
```
- كل حقل ⇒ **array** رسائل (ممكن أكتر من واحدة). اعرض `[0]` أو كلهم. استثناء: `errors.code` (string، بيظهر مع `INVALID_CURSOR` بس — [تحت](#invalid_cursor)) مش حقل؛ اتخطّاه في عرض الأخطاء.
- مفاتيح الـ arrays بالنقطة: `images.0.file`, `price_ranges.0.max`, `includes.0`, `category_ids.1`.
- فيه أخطاء على مفاتيح **مش حقول فورم**: `featured` (جدول التمييز)، `image` (عمليات الصور)، `identifier` (login غلط).

<a id="filter_limits"></a>
### حدود البحث والفلاتر (422)
| Param | الحد | الـ endpoints |
|---|---|---|
| `search` | **100 حرف** بالظبط كحد أقصى (Unicode code points — نفس عدّ `[...value].length`، شوف [05 — validation-limits](05-platform-content.md)) | Public: `products` و`suppliers` و`categories` و`categories/{id}/children` و`suppliers/{id}/categories` و`suppliers/{id}/products` و`products/{id}/similar-products` و`products/{id}/supplier-other-products`. Admin: index و`trashed` للمنتجات والموردين والتصنيفات، و`categories/{id}/children` |
| `category_ids[]` | **50 عنصر** كحد أقصى | المنتجات (Public + Admin + الـ nested products) والموردين (Public + Admin) |
| `supplier_ids[]` | **50 عنصر** | المنتجات (Public + Admin + الـ nested products) |
| `price_ranges[]` | **50 range** | المنتجات (Public + Admin + الـ nested products) |

```json
{
  "success": false,
  "message": "البيانات المدخلة غير صحيحة.",
  "errors": {
    "search": ["يجب ألا يكون طول البحث أكبر من 100 حرفًا."],
    "category_ids": ["يجب ألا يحتوي التصنيفات على أكثر من 50 عناصر."]
  }
}
```
- الخطأ على مفتاح الـ param نفسه (`search`, `category_ids`, `supplier_ids`, `price_ranges`)؛ الرسائل: `يجب ألا يحتوي الموردون على أكثر من 50 عناصر.` / `يجب ألا يحتوي نطاقات السعر على أكثر من 50 عناصر.`
- قيمة غلط في عنصر جوه الـ array بتفضل على مفتاح العنصر: `category_ids.3`، `supplier_ids.0`، `price_ranges.0.max`. في الموردين، `category_ids.N` لتصنيف مش موجود بترجع `إن التصنيف المحدد غير صالح.` (التصنيف المحذوف soft-delete بيعدّي).
- param شكله غلط (string مكان array، أو array مكان `search`) ⇒ نفس الـ 422.
- **الفرونت:** اقفل حقل البحث عند 100 بعدّ `[...value].length` (مش `value.length` ولا `maxlength`)، ومتسمحش باختيار أكتر من 50 في أي فلتر.

<a id="rate_limits"></a>
### 429
```json
{ "success": false, "message": "يرجى الانتظار قبل طلب رمز تحقق جديد.", "errors": { "retry_after_seconds": 90 } }
```
- `retry_after_seconds` = الوقت **الباقي فعلاً** (int ≥ 0). ممكن يكون غايب لو غير معروف.
- ⚠️ الـ 429 بتاع الـ auth والـ public read API **مفيهوش header `Retry-After`** (الـ exception handler بيبني response جديد) — اعتمد على `errors.retry_after_seconds` من الـ body بس. **استثناء:** routes الكتالوج الأربعة بتبعت `Retry-After` كمان (نفس القيمة) — [catalog-api.md](../catalog-api.md).
- الـ cooldown بتاع forgot-password مفتاحه الـ **identifier** (بعد trim + lowercase) مش الحساب، فـ identifier موجود ومجهول بياخدوا **نفس** الـ 200 ونفس الـ 429 بالظبط.
- Throttles (كلها لكل IP): login 5/دقيقة، forgot-password 3/دقيقة، verify-otp 5/دقيقة، **reset-password 5/دقيقة** — **كل endpoint ليه عدّاد مستقل** (محاولات login الفاشلة مبتستهلكش رصيد forgot-password ولا العكس). Cooldown الـ OTP (forgot, change-email, change-phone): 120 ثانية افتراضياً.
- **الـ public read API:** الـ 20 route العامة (`public/platform/*`، `public/suppliers` و`{id}` و`{id}/products` و`{id}/categories`، `public/categories/*`، `public/products/*`، `public/notifications/*`) بتتشارك **رصيد واحد: 120 طلب في الدقيقة لكل IP** (افتراضياً؛ قابل للتغيير من السيرفر). أي طلب من دول بيتحسب من نفس الرصيد. الرسالة: `تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.`
- **الكتالوج:** الـ 4 routes بتاعة `public/suppliers/{id}/catalog…` ليها حدودها الخاصة ([catalog-api.md](../catalog-api.md)) و**مش** بتسحب من رصيد الـ 120.
- الـ Admin routes ملهاش throttle.
- **الفرونت:** متعيدش الطلب أوتوماتيك قبل `retry_after_seconds`؛ اقفل الزرار/الـ load more واعرض عداد، وبعدها كمّل عادي. الـ IP بيتحسب من اتصال السيرفر (مستخدمين كتير ورا نفس الـ IP، زي شبكات الموبايل، بيتشاركوا نفس الرصيد).

### 409 — visibility blocked
```json
{ "success": false, "message": "لا يمكن إظهار المنتج قبل إظهار المورد التابع له.", "errors": { "blocking_dependencies": ["supplier"] } }
```
القيم: `supplier`, `category`, `parent_category`, `product`.

### 409 — restore blocked (من غير `blocking_dependencies`)
- `لا يمكن استعادة التصنيف الفرعي لأن التصنيف الرئيسي ما زال محذوفًا.`
- `لا يمكن استعادة المنتج لأن العناصر التالية محذوفة: المورد و التصنيف.` (القايمة ديناميك)

---

## 4. Pagination

### Cursor (الافتراضي)
- Params: `limit` (1..16، default 4)، `cursor`.
- `meta`: `path`, `per_page`, `next_cursor`, `prev_cursor`, `total_count`, `count` (+ `featured_reference_time` و `filterable_count` للمنتجات).
- `links`: `first: null`, `last: null`, `prev`, `next` (URLs كاملة بكل الـ query params).
- **مفيش page numbers** ولا `last_page` — الـ UI يبقى "تحميل المزيد"/infinite scroll.
- `total_count` = إجمالي المطابق للفلتر (مش الصفحة). في قوايم المنتجات بس: `filterable_count` = اللي ليهم سعر معلن (`price > 0`) من نفس المجموعة ([03 G](03-products.md)).

<a id="invalid_cursor"></a>
### Cursor مش صالح — `INVALID_CURSOR` (كل الـ collections: Public و Admin)
```json
{
  "success": false,
  "message": "البيانات المدخلة غير صحيحة.",
  "errors": {
    "cursor": ["مؤشر الصفحة لم يعد صالحًا، ابدأ من الصفحة الأولى."],
    "code": "INVALID_CURSOR"
  }
}
```
- **422** لما الـ `cursor` يتفك لكن مش تبع الترتيب الحالي: cursor من قبل تغيير الترتيب، البحث اتشغّل/اتشال بين الصفحات، أو cursor متعدّل.
- **الفرونت:** لو `errors.code === "INVALID_CURSOR"` ⇒ اعمل reset للقايمة وابدأ من الصفحة الأولى **مرة واحدة**: نفس الفلاتر الشغالة (`search`, `category_ids[]`, `supplier_ids[]`, `price_ranges[]`, `featured`, `new`, `verified`, `limit`, `includes[]` …) **من غير `cursor` ومن غير `featured_reference_time`** (الصفحة الأولى بترجع `featured_reference_time` جديد تكمّل بيه). لو رجع `INVALID_CURSOR` تاني في نفس الـ restart ⇒ اعرض رسالة خطأ عامة ومتعيدش تاني. ده مختلف عن أي 422 تاني.
- `errors.code` **string** (`"INVALID_CURSOR"`) — مش field ومش array رسائل زي باقي مفاتيح الـ validation. أي renderer بيعرض أخطاء الحقول من `errors` لازم **يتخطّاه** (زي `retry_after_seconds` و `blocking_dependencies`)؛ مكان الرسالة هو `errors.cursor`. أي 422 تاني ملوش `errors.code`، ولو الطلب فيه حقل تاني غلط مع cursor قديم، الـ 422 بيرجع على الحقل ده الأول من غير `code`.
- مش بيتغير: الـ cursor اللي جه من `links.next` / `next_cursor` / `prev_cursor` بنفس الـ params شغال عادي؛ cursor مش متفكش (نص عشوائي) ⇒ 200 بالصفحة الأولى زي الأول؛ `paginate=0` بيتجاهل الـ `cursor`.
- مش بيتكشف: نفس الـ cursor مع كلمة بحث **تانية** أو فلتر تاني (نفس نوع الترتيب) ⇒ 200 بس من مكان مش مظبوط. لما تغير البحث/الفلتر ابدأ دايماً من غير `cursor`.
- البيانات بتتحسب وقت كل طلب (مفيش snapshot): ترتيب المنتجات (الأحدث) ثابت، لكن ترتيب الموردين والتصنيفات بالعدد — عنصر عدده اتغير وانت بتقلّب ممكن يتكرر أو يتخطّى هو بس. اتجاهل أي `id` اتعرض قبل كده.

### `paginate=0`
- بيرجع أول `limit` عنصر (default 4، **max 16**) — **مش الكل**.
- `meta`: `{ total_count, count }` بس (والمنتجات: `{ total_count, filterable_count, count }`). مفيش `links`، مفيش cursor، مفيش `featured_reference_time`.
- ⚠️ لو `total_count > count` ⇒ فيه عناصر تانية مش راجعة؛ استخدم cursor أو search.

### Limits
| Param | Range | Default | أكبر من الحد |
|---|---|---|---|
| `limit` | 1..16 | 4 | 422 `يجب ألا يكون عدد العناصر أكبر من 16.` (مش بيتقص) |
| `children_limit`, `products_limit`, `categories_limit` | 1..16 | 4 | 422 |

### Products & `featured_reference_time`
راجع [03-products.md](03-products.md#query-params-للـ-collections-index--trashed--supplier-products). الأسهل: استخدم `links.next` كما هو — بيحتفظ بالـ `cursor` و `featured_reference_time` وكل الـ params، سواء الـ GET اتبعت بـ `Content-Type: application/json` أو من غيره (مش محتاج تشيل الـ header).

### Trash
`meta.total_trashed` = عدد المحذوفات المميز (قبل الفلاتر) — للـ badge.

---

## 5. Query arrays & booleans

```
category_ids[]=1&category_ids[]=5
includes[]=supplier&includes[]=mainImage
price_ranges[0][min]=1000&price_ranges[0][max]=5000
```
- axios: استخدم `paramsSerializer` بـ `qs.stringify(params, { arrayFormat: 'brackets' })` (أو `indices` — الاتنين مقبولين).
- Booleans في **query string و multipart**: ابعت `1`/`0` بس. الـ strings `"true"`/`"false"` **بترجع 422** (rule `boolean` في Laravel بيقبل `true, false, 1, 0, "1", "0"` بس).
- في JSON body: `true`/`false` (أو `1`/`0`).

### `includes[]`
- قيم غير مسموحة ⇒ 422 `includes.N: ["إن البيان المضمن المحدد غير صالح."]`.
- العلاقة غير المطلوبة **مش بتظهر خالص** في الـ JSON (مش `null`) — اتعامل معاها كـ optional (`product.supplier?.name`).

| Resource | includes |
|---|---|
| Product | `supplier`, `category`, `images`, `mainImage`, `galleryImages`, `deliveryAreas` |
| Category | `children`, `parent`, `products` |
| Supplier | `categories`, `products` |

### Search
- ابعت النص الخام. السيرفر بيعمل "contains" literal (الـ `%` و `_` بيتعاملوا كحروف عادية).
- Product: الاسم + اسم المورد + المسؤول + اسم التصنيف + اسم التصنيف الأب. **مش الوصف.**
- Supplier: الاسم + المسؤول + أسماء تصنيفات منتجاته.
- Category: الاسم + اسم الأب + أسماء الأبناء.

---

## 6. PATCH / multipart

- رفع ملف مع تعديل ⇒ **`POST` + `_method=PATCH`** في الـ FormData (PHP مبيقراش multipart في PATCH/PUT).
  ```js
  fd.append('_method', 'PATCH');
  api.post('/api/v1/admin/suppliers/1', fd);
  ```
- من غير ملفات ⇒ `PATCH` بـ JSON عادي.
- **omitted** = مفيش تغيير. **`null` صريح** = مسح (للحقول nullable)، أو 422 للحقول الإلزامية.
  - Category `parent_id: null` ⇒ يتحول Parent (مش "مفيش تغيير").
  - Product `description: null` ⇒ يمسح الوصف.
  - Hero: `null` مرفوض دايماً.
- في multipart مفيش طريقة تبعت `null` حقيقي (الحقل الفاضي `""` بيتحول `null` في Laravel) — خلي بالك: حقل فاضي في FormData = مسح.
- DELETE بـ body: `api.delete(url, { data: { confirm: true } })` أو `?confirm=1`.

---

## 7. Files & Images

| | |
|---|---|
| الأنواع | jpeg, jpg, png, gif, webp |
| الحجم | ≤ **2048 KB** لكل ملف |
| الأبعاد | **أقصى عرض 6000px وأقصى ارتفاع 6000px، وإجمالي البكسلات ≤ 16,000,000** (التلاتة لازم يتحققوا؛ مثلاً 4000×4000 بالظبط مقبولة، و4001×4000 مرفوضة) |
| الألوان | RGB والرمادي (grayscale) والشفافية (PNG / WebP / GIF) مقبولين. **JPEG بنظام CMYK مرفوض**، وكمان صورة فيها ملف ألوان ICC أكبر من 128 KB |
| صور المنتج | 1..7، رئيسية واحدة بالظبط |
| التخزين | السيرفر بيحفظ الملف الأصلي (من غير ضغط/resize) باسم random |

- كل الصور في الـ responses **URLs كاملة**: `{APP_URL}/storage/{dir}/{random}.{ext}` (dirs: `product_images`, `categories`, `suppliers/logos`, `suppliers/covers`, `about`, `heroes`).
- لو صورة اختيارية مش موجودة ⇒ `null` (مثلاً `image_url` لتصنيف فرعي) ⇒ placeholder من الفرونت.
- استبدال الصورة بيولّد URL جديد ⇒ مفيش مشاكل cache.
- **SVG مش مقبول** في أي endpoint (المنتج، والتصنيف، واللوجو والغلاف بتوع المورد، وعن المنصة، والواجهة الرئيسية). النوع بيتعرف من **محتوى** الملف، مش من الامتداد ولا من الـ MIME اللي المتصفح بيبعته: ملف SVG متسمّي `.png` أو `.jpg` مرفوض برضه، والرد 422 العادي برسالة النوع (`["يجب أن يكون الصورة ملفًا من نوع: jpeg, jpg, png, gif, webp.", "يجب أن يكون الصورة صورة."]`). في الفرونت متقبلش `image/svg+xml` ولا `.svg`. أي صورة SVG اترفعت قبل كده بتفضل بتظهر زي ما هي (الـ URL مبيتغيرش) لحد ما الأدمن يستبدلها بصورة بنوع مقبول.
- الحدود دي على **كل** حقول الصور (المنتج، والتصنيف، واللوجو والغلاف وغلاف الكتالوج بتوع المورد، وعن المنصة، والواجهة الرئيسية)، والسيرفر بيقراها من بيانات الصورة بس من غير ما يفتحها. الرد 422 العادي على الحقل برسالة عربي، مثلاً: `["يجب ألا تزيد أبعاد الصورة عن 6000×6000 بكسل (أبعادها 6001×100)."]` أو `["نظام ألوان الصورة (CMYK) غير مدعوم، احفظ الصورة بنظام RGB."]`.
- القيم كلها في `GET /api/v1/admin/validation-limits` ⇒ `images` (اقراها من هناك بدل ما تكتبها في الفرونت). **مفيش حد أدنى للأبعاد**؛ فيه بس **مقاسات مقترحة** (`images.recommendations`، معلومة مش validation).
- **مقترح للفرونت:** صغّر الصورة قبل الرفع لحد `recommendations.max_side` (2560px للضلع الأطول) بجودة حوالي 85 — ده بيخلي معظم الصور تحت 2MB وجوه حدود الأبعاد، والسيرفر مش بيعمل resize.
- اعمل validation للحجم والنوع والأبعاد في الفرونت قبل الرفع (أسرع للمستخدم)، بس السيرفر هو المرجع.
- 413 = مجموع الـ request أكبر من حد PHP على السيرفر (مثلاً 7 صور × 2MB) — بلّغ الباك إند لو حصل.

### أسماء حقول الصور
| Resource | الحقل |
|---|---|
| Category | `image_url` |
| Supplier | `logo`, `cover` |
| Product image | `url` (+ `id`, `is_primary`) |
| About / Hero | `image` |

---

## 8. Data types

| النوع | الشكل | مثال |
|---|---|---|
| Timestamps | ISO-8601 **UTC** بالمايكرو ثانية | `"2026-10-08T20:15:07.000000Z"` — حوّلها للتوقيت المحلي في العرض |
| Datetime input (`featured_from/until`) | **ISO 8601 بمنطقة زمنية صريحة (إجباري):** `Z` أو offset (`+03:00` / `+0300`). الثواني والكسور (لحد 6 أرقام) اختيارية | `2026-10-16T07:00:00Z`، `2026-10-16T07:00:00.000Z`، `2026-10-16T10:00:00+03:00`. من غير offset (`2026-10-16 10:00:00`) أو تاريخ بس (`2026-10-16`) ⇒ **422** |
| `featured_reference_time` | **unix seconds (int)** | `1791490507` |
| IDs | int | |
| `price` | number (int أو float)، **ممكن المفتاح يختفي** (منتج من غير سعر معلن) | `18500`, `9500.5` |
| Counts | int | |

**عقد التوقيت (Dashboard ⇐ Backend ⇐ Flutter/React):**
1. الأدمن بيختار التاريخ والوقت بتوقيته المحلي في الـ Dashboard.
2. الـ Dashboard بيحوّله لـ **ISO 8601 UTC بـ `Z`** قبل الإرسال (مثلاً في JavaScript: `new Date(localValue).toISOString()` ⇒ `2026-10-16T07:00:00.000Z`). Offset صريح (`+03:00`) مقبول برضه.
3. الباك إند بيرفض أي قيمة من غير منطقة زمنية (422)، وبيحوّل المقبول لـ UTC ويخزّنه UTC.
4. كل التواريخ في الـ responses **ISO 8601 UTC بـ `Z`**، زي `2026-10-16T07:28:53.000000Z`.
5. التطبيقات بتحوّل للتوقيت المحلي للمستخدم في العرض بس: Flutter `DateTime.parse(v).toLocal()` (بيفهم 6 أرقام كسور و`Z`)، وReact بمكتبة (`dayjs.utc(v).local()` أو `date-fns/parseISO`) عشان المتصفحات القديمة ممكن متفهمش 6 أرقام كسور.
6. التمييز (البداية والنهاية) والإشعارات بتتقارن بتوقيت UTC على السيرفر.
| Booleans | `true`/`false` | |
| Phones | **string** | `"01012345678"` (متخزنش كرقم) |
| OTP | **string** 6 حروف | `"012345"` |
| `membership_years`, `years_of_experience` | int (about ممكن `null`) | |

### null vs missing
| الحالة | معناها |
|---|---|
| الحقل `null` | القيمة فاضية (مثلاً `description: null`, `image_url: null`, `delivery.period: null`) |
| الحقل مش موجود | علاقة مش مطلوبة في `includes[]`، أو `delivery.areas` من غير `deliveryAreas` |
| `specifications: {}` (public) | مفيش مواصفات ظاهرة — دايماً object (في كل مسارات المنتجات) |

---

## 9. Public vs Admin — الفروق

| الحاجة | Public | Admin |
|---|---|---|
| المحتوى | المؤهل بس (ظاهر + غير محذوف + dependencies سليمة) | كل غير المحذوف + المخفي |
| Product `specifications` | `{ field: "value" }` للظاهر بس | `{ field: { value, visible } }` للستة |
| Product حقول إضافية | — | `is_visible`, `featured_from`, `featured_until`, `featured_cancelled_at`, `deleted_at` |
| Category/Supplier `is_visible` / `deleted_at` | موجودين (دايماً `true` / `null`) | حقيقيين |
| Counts | المؤهل | غير المحذوف (بما فيه المخفي) |
| Social/App links | الظاهر بس، `{platform, url}` | الكل، `{id, platform, url, is_visible}` |
| FAQs | الظاهر، `{id, question, answer}` | الكل + `is_visible` |
| About | `years_of_experience` | `experience_start_year` |
| ترتيب المنتجات | الأحدث ← `id` (مع `search`: الأقرب للبحث أولاً) | المميّز حالياً ← الأحدث ← `id` |
| ترتيب التصنيفات | الأكتر منتجات ← `id` تنازلي (مع `search`: الأقرب أولاً) | `id` تصاعدي |
| ترتيب الموردين | الأكتر منتجات ← الأحدث ← `id` (التوثيق مش بيأثر؛ مع `search`: الأقرب أولاً) | الأحدث ← `id` |

---

## 10. عدم اتساقات معروفة (اتعامل معاها)

1. `delivery.areas`: `[]` لو التوصيل مش متاح، لكن **غايب** لو متاح ومش طالب `deliveryAreas`.
2. ~~Public `specifications` الفاضية = `[]` بدل `{}`~~ — **اتصلح**: دايماً `{}`.
3. 404 الـ public: `غير موجود.` (id مش موجود) vs `القسم غير متاح.` / `المورد غير متاح.` (موجود بس مخفي). `/{supplier}/products` و `/{supplier}/categories` بيرجعوا `غير موجود.` في الحالتين.
4. Admin `GET /categories/{child}/children` ⇒ 404 `غير موجود.`؛ Public ⇒ 404 `القسم غير متاح.`.
5. `years_of_experience`: `null` في about، `0` في statistics.
6. `top_growing_categories` object مش array.
7. Path params الصور: `{id}` vs `{product}` (نفس القيمة).
8. ~~Admin product show بيتجاهل `includes[]=mainImage/galleryImages`~~ — **اتصلح**: بيرجّعهم زي الـ index.
9. Restore بيرجع 200 لما العنصر نفسه يرجع (والحالات المانعة بترجع 409)، لكن استعادة أب/مورد ممكن تسيب أبناء/منتجات كانوا محذوفين لوحدهم في السلة ⇒ refetch للسلة و `trashed-counts`.
12. ترتيب السلة: التصنيفات والموردين `deleted_at` تنازلي، لكن **المنتجات** بترتيب الـ index (المميّز ← الأحدث إنشاءً).
10. ~~رسائل الـ Hero لسه "البانر الرئيسي"~~ — **اتصلح**: بقت "الواجهة الرئيسية".
11. Collections بتستخدم مصطلح "التصنيفات" بينما الـ public show بيقول "القسم".
13. PATCH `{ "is_visible": true }` (منتج / تصنيف) بيرجع **200** حتى لو فيه مانع تاني (مورد / أب مخفي) والعنصر يفضل `is_visible: false`؛ بينما `POST …/show` بيرجع **409** بالسبب. اتشيّك على `data.is_visible` بعد الـ PATCH. (المورد استثناء: مالوش مانع خارجي.) — [02](02-categories.md)، [03](03-products.md)، [04](04-suppliers.md).
