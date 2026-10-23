# 04 — Suppliers (17 endpoint)

المورد = معرض/بيزنس (`name`) + المسؤول (`manager`). **مفيش حساب للمورد**، ومفيش إيميل/عنوان/سوشيال.

| # | Method | Path | Auth |
|---|---|---|---|
| 1 | GET | `/api/v1/public/suppliers` | none |
| 2 | GET | `/api/v1/public/suppliers/{supplier}` | none |
| 3 | GET | `/api/v1/public/suppliers/{supplier}/products` | none |
| 4 | GET | `/api/v1/public/suppliers/{supplier}/categories` | none |
| 5 | GET | `/api/v1/admin/suppliers` | access |
| 6 | POST | `/api/v1/admin/suppliers` | access |
| 7 | GET | `/api/v1/admin/suppliers/{supplier}` | access |
| 8 | PUT/PATCH | `/api/v1/admin/suppliers/{supplier}` | access |
| 9 | DELETE | `/api/v1/admin/suppliers/{supplier}` | access |
| 10 | GET | `/api/v1/admin/suppliers/trashed` | access |
| 11 | POST | `/api/v1/admin/suppliers/{id}/restore` | access |
| 12 | DELETE | `/api/v1/admin/suppliers/{id}/force` | access |
| 13 | GET | `/api/v1/admin/suppliers/{id}/delete-impact` | access |
| 14 | POST | `/api/v1/admin/suppliers/{supplier}/hide` | access |
| 15 | POST | `/api/v1/admin/suppliers/{supplier}/show` | access |
| 16 | POST | `/api/v1/admin/suppliers/{supplier}/verify` | access |
| 17 | POST | `/api/v1/admin/suppliers/{supplier}/unverify` | access |

---

## SupplierResource

```json
{
  "id": 1,
  "manager": "أحمد علي",
  "name": "معرض النور للأثاث",
  "logo": "http://localhost:8000/storage/suppliers/logos/E8UH….png",
  "cover": "http://localhost:8000/storage/suppliers/covers/kCgy….jpg",
  "description": "معرض أثاث منزلي",
  "is_visible": true,
  "is_verified": true,
  "joined_at": "2026-10-08T20:15:07.000000Z",
  "membership_years": 0,
  "created_at": "2026-10-08T20:15:07.000000Z",
  "updated_at": "2026-10-08T20:15:07.000000Z",
  "deleted_at": null,
  "phone": "01012345678",
  "whatsapp": "01012345678",
  "products_count": 3,
  "parent_categories_count": 1,
  "categories": [ /* CategoryResource — لو includes[]=categories */ ],
  "products":   [ /* ProductResource — لو includes[]=products */ ]
}
```

| Field | ملاحظات |
|---|---|
| `logo` / `cover` | URL كامل (أو `null` نظرياً — الاتنين required في الإنشاء) |
| `catalog_cover` | **Admin و Trashed بس** (مش موجود في الـ public). غلاف الكتالوج **المخصص**، منفصل عن `cover`: URL كامل، أو **`null` = المورد بيستخدم الغلاف الافتراضي المعتمد** (الكتالوج بيتعمل عادي بالغلاف ده؛ مفيش endpoint بيرجّع صورته) |
| `description` | string — **required** في الإنشاء ومينفعش يتمسح (موردين قدام قبل التعديل ممكن يرجعوا `null` لحد ما الأدمن يكتب لهم وصف) |
| `is_verified` | علامة "موثّق" ✔ — **مش** شرط للظهور العام |
| `joined_at` | = وقت الإنشاء |
| `membership_years` | سنين كاملة من `joined_at` (int ≥ 0) — "عضو منذ X سنة" |
| `phone` / `whatsapp` | رقم واحد لكل واحد (string) |
| `products_count` | Public: المنتجات المؤهلة. Admin: غير المحذوفة بما فيها المخفية |
| `parent_categories_count` | عدد التصنيفات **الرئيسية** المميّزة المستنتجة من منتجاته |
| `categories` | التصنيفات الرئيسية المستنتجة من المنتجات (منتج على Child ⇒ أبوه). الـ counts جواها **عامة** مش خاصة بالمورد. كل عنصر فيه `"parent": null` |

**الترتيب:** Public: `products_count` (المنتجات المؤهلة — نفس الرقم اللي في الـ response) الأكبر ← `created_at` الأحدث ← `id` الأكبر. التوثيق **مش** بيأثر على الترتيب؛ والمورد اللي ملوش منتجات مؤهلة بيظهر في الآخر. Admin: الأحدث ← `id`. Trash: الأحدث حذفاً (`deleted_at`) ← `id`.

**Public مع `search` (مش فاضي):** الأقرب الأول: الاسم = الكلمة بالظبط ← الاسم بيبدأ بيها ← الاسم فيه الكلمة ← `manager` فيه الكلمة ← المطابقة عن طريق أسماء تصنيفات منتجاته. ولو متساويين: نفس الترتيب العادي (`products_count` ← `created_at` ← `id`). اللي بيطابق ما اتغيرش.

**Admin / Trash مع `search` (مش فاضي):** نفس درجات الأقرب، ولو متساويين: الترتيب العادي للسياق (الأحدث، أو الأحدث حذفاً في السلة) ← `id`.

## Query params (index / trashed)

| Param | Rules | المعنى |
|---|---|---|
| `search` | string، **max 100 حرف** (Unicode code points) | contains في: `name`، `manager`، وأسماء التصنيفات (والأب) لمنتجات المورد |
| `category_ids[]` | int[]، **max 50 عنصر**، كل id لازم موجود (تصنيف محذوف soft-delete بيعدّي) | موردين عندهم منتجات في التصنيفات دي (Parent ⇒ + أبناؤه). id مش موجود ⇒ 422 `errors["category_ids.N"]: ["إن التصنيف المحدد غير صالح."]` |
| `includes[]` | `categories`, `products` | |
| `categories_limit` / `products_limit` | 1..16 (default 4) | حجم الـ preview جوه كل مورد |
| `limit` | 1..16 (default 4) | |
| `paginate` | boolean | default cursor |
| `cursor` | | |
| `verified` | boolean (`1`/`0`) — **Public index بس** | `1` ⇒ الموثّقين بس (بنفس الترتيب، و`total_count` بيحسب الفلتر). `0` أو من غيره ⇒ من غير فلتر. أي قيمة تانية ⇒ 422. مفيش فلتر لغير الموثّقين في الـ Public |
| `verified` (Admin) | boolean (`1`/`0`) — `admin/suppliers` و `admin/suppliers/trashed` | **3 حالات:** `1` ⇒ الموثّقين بس، `0` ⇒ **غير الموثّقين بس**، من غيره (أو فاضي) ⇒ الكل. بنفس الترتيب، و`total_count` بيحسب الفلتر (`total_trashed` بيفضل عدد السلة كلها). أي قيمة تانية (زي `true` كنص أو `yes`) ⇒ 422. ⚠️ معنى `0` هنا **عكس** الـ Public |

حدود `search` و`category_ids[]` على الـ Public والـ Admin (index و`trashed`)؛ تخطيها ⇒ 422 ([08](08-errors-and-shared-rules.md#filter_limits)). `suppliers/{id}/products` بياخد params المنتجات وحدودها ([03](03-products.md))، و`suppliers/{id}/categories` params التصنيفات ([02](02-categories.md)). الـ public routes بتتحسب من رصيد الـ 120 طلب/دقيقة لكل IP، ما عدا routes الكتالوج ([08](08-errors-and-shared-rules.md#rate_limits)).

---

## 1) GET `/api/v1/public/suppliers`

**C.** `GET /api/v1/public/suppliers?includes[]=categories&limit=12`

**D. 200**
```json
{
  "success": true,
  "message": "تم جلب الموردين بنجاح.",
  "data": [ { "id": 1, "manager": "أحمد علي", "name": "معرض النور للأثاث", "…": "…", "categories": [ { "id": 1, "name": "غرف نوم", "…": "…", "parent": null } ] } ],
  "meta": { "path": "http://localhost:8000/api/v1/public/suppliers", "per_page": 4, "next_cursor": null, "prev_cursor": null, "total_count": 2, "count": 2 },
  "links": { "first": null, "last": null, "prev": null, "next": null }
}
```
- الموردين المخفيين/المحذوفين مش بيظهروا. مفيش `featured_reference_time` هنا.
- `GET /api/v1/public/suppliers?verified=1&limit=12` ⇒ الموثّقين بس، بنفس الترتيب.
- الـ cursor: ابعت `next_cursor`/`prev_cursor` زي ما هو مع نفس الـ params. الترتيب بيتحسب على البيانات الحالية وقت كل طلب (لو عدد منتجات مورد اتغير وانت بتقلّب، المورد ده بالذات ممكن يتكرر أو يتخطّى — اتجاهل الـ `id` المكرر).
- cursor اتعمل بترتيب تاني (الموثّق الأول القديم، أو البحث اتشغّل/اتشال بين الصفحات) ⇒ **422** `errors.code: "INVALID_CURSOR"` و `errors.cursor: ["مؤشر الصفحة لم يعد صالحًا، ابدأ من الصفحة الأولى."]` — ابدأ من غير `cursor` ([08](08-errors-and-shared-rules.md#invalid_cursor)).

**E.** 422 (limit، include، `category_ids.0` مش موجود، `verified` غلط، `cursor` قديم ⇒ `INVALID_CURSOR`).

## 2) GET `/api/v1/public/suppliers/{supplier}`

**C.** `GET /api/v1/public/suppliers/1?includes[]=categories&includes[]=products&products_limit=4`

**D. 200**:
```json
{
  "success": true,
  "message": "تم جلب المورد بنجاح.",
  "data": {
    "id": 1,
    "manager": "أحمد علي",
    "name": "معرض النور للأثاث",
    "logo": "http://localhost:8000/storage/suppliers/logos/….png",
    "cover": "http://localhost:8000/storage/suppliers/covers/….jpg",
    "description": "معرض أثاث منزلي",
    "is_visible": true,
    "is_verified": true,
    "joined_at": "2026-10-08T20:15:07.000000Z",
    "membership_years": 0,
    "created_at": "2026-10-08T20:15:07.000000Z",
    "updated_at": "2026-10-08T20:15:07.000000Z",
    "deleted_at": null,
    "phone": "01012345678",
    "whatsapp": "01012345678",
    "products_count": 3,
    "parent_categories_count": 1,
    "categories": [
      {
        "id": 1, "name": "غرف نوم", "image_url": "http://localhost:8000/storage/categories/….jpg", "is_visible": true,
        "created_at": "2026-10-08T20:15:07.000000Z", "updated_at": "2026-10-08T20:15:07.000000Z", "deleted_at": null,
        "children_count": 1, "products_count": 4, "parent": null
      }
    ],
    "products": [
      {
        "id": 2, "name": "سرير كابيتونيه", "price": 9500, "description": null,
        "delivery": { "available": false, "areas": [], "all_governorates": false, "period": null },
        "specifications": {}, "is_new": true, "is_featured": true
      }
    ]
  }
}
```
- `categories[].products_count` **عام** (كل منتجات التصنيف المؤهلة) مش منتجات المورد بس.
- `products` preview (max `products_limit`) — للقايمة الكاملة استخدم `/{supplier}/products`.

**E.**
| Status | متى | message |
|---|---|---|
| 404 | id مش موجود | `غير موجود.` |
| 404 | مخفي/محذوف | `المورد غير متاح.` |

**F.** صفحة المورد: Show (للهيدر) + `/{supplier}/products` (للجريد الكامل بالـ scroll) + `/{supplier}/categories` (للتابات/الفلاتر).

## 3) GET `/api/v1/public/suppliers/{supplier}/products`

**A.** منتجات المورد المؤهلة — نفس `GET /api/v1/public/products` بالظبط مع `supplier_ids=[{supplier}]` مفروض.

**B.** كل params الـ products index ([03](03-products.md)): `search`, `category_ids[]`, `price_ranges`, `new`, `featured`, `includes[]`, `limit`, `paginate`, `cursor`, `featured_reference_time`.

**D. 200** `message: "تم جلب المنتجات بنجاح."` + meta فيه `featured_reference_time` (cursor mode).

**E.** 404 `غير موجود.` لو المورد مش موجود أو مش متاح (⚠️ مش `المورد غير متاح.`). 422 زي products.

## 4) GET `/api/v1/public/suppliers/{supplier}/categories`

**A.** التصنيفات **الرئيسية** اللي عند المورد منتجات مؤهلة فيها (مباشرة أو في أبنائها).

**B.** params الـ categories index: `search`, `includes[]` (`children`,`parent`,`products`), limits, `limit`, `paginate`, `cursor`.

**D. 200 (`paginate=0`)**
```json
{
  "success": true,
  "message": "تم جلب أقسام المورد بنجاح.",
  "data": [ { "id": 1, "name": "غرف نوم", "image_url": "…", "is_visible": true, "created_at": "…", "updated_at": "…", "deleted_at": null, "children_count": 1, "products_count": 4 } ],
  "meta": { "total_count": 1, "count": 1 }
}
```
- `products_count` هنا **عام** (كل منتجات التصنيف) مش منتجات المورد بس.

**E.** 404 `غير موجود.` لو المورد مش متاح.

**F.** عشان تفلتر منتجات المورد بتصنيف: `/{supplier}/products?category_ids[]={categoryId}`.

---

## 5) GET `/api/v1/admin/suppliers`

نفس params. بيشمل المخفي. **200** `تم جلب الموردين بنجاح.`.

## 6) POST `/api/v1/admin/suppliers`

**B.** `multipart/form-data`.

| Field | Rules |
|---|---|
| `name` | required, string, max **50** حرف (اسم المعرض، `SUPPLIER_NAME_MAX_LENGTH`) ⇒ 422 `يجب ألا يكون طول الاسم أكبر من 50 حرفًا.` (مفيش قص تلقائي) |
| `manager` | required, string, max 255 |
| `logo` | required, صورة ≤ 2048KB (jpeg/jpg/png/gif/webp) |
| `cover` | required, صورة ≤ 2048KB (jpeg/jpg/png/gif/webp) |
| `catalog_cover` | **اختياري** — صورة ≤ 2048KB (jpeg/jpg/png/gif/webp، SVG مرفوض، وحدود الأبعاد في [08 §7](08-errors-and-shared-rules.md)) — غلاف الكتالوج المخصص (مقاس مقترح 1588×2246). من غيره ⇒ الكتالوج بيستخدم الغلاف الافتراضي |
| `phone` | required، أرقام إنجليزية `0-9` بس مع `+` اختيارية في الأول، **max 20 حرف والـ `+` بتتحسب** (`PHONE_MAX_LENGTH`). مثال: `01012345678` أو `+201012345678`. مسافات / شرط / أقواس / حروف / أرقام عربي ⇒ 422. مفيش تحويل ولا قص |
| `whatsapp` | نفس قاعدة `phone` |
| `description` | **required**, string غير فاضي (`null` / `""` / مسافات بس ⇒ 422 `حقل الوصف مطلوب.`)، max **180** حرف (`SUPPLIER_DESCRIPTION_MAX_LENGTH`) ⇒ 422 `يجب ألا يكون طول الوصف أكبر من 180 حرفًا.` (مفيش قص تلقائي) |
| `is_visible` | nullable boolean (default ظاهر) |
| `is_verified` | nullable boolean (default غير موثّق) |

**D. 201**:
```json
{
  "success": true,
  "message": "تم إنشاء المورد بنجاح.",
  "data": {
    "id": 1,
    "manager": "أحمد علي",
    "name": "معرض النور للأثاث",
    "logo": "http://localhost:8000/storage/suppliers/logos/….png",
    "cover": "http://localhost:8000/storage/suppliers/covers/….jpg",
    "description": "معرض أثاث منزلي",
    "is_visible": true,
    "is_verified": true,
    "joined_at": "2026-10-08T20:15:07.000000Z",
    "membership_years": 0,
    "created_at": "2026-10-08T20:15:07.000000Z",
    "updated_at": "2026-10-08T20:15:07.000000Z",
    "deleted_at": null,
    "phone": "01012345678",
    "whatsapp": "01012345678",
    "products_count": 0,
    "parent_categories_count": 0
  }
}
```
(update / hide / show / verify / unverify / restore / destroy بيرجّعوا نفس الشكل ده — destroy بـ `deleted_at` مليان.)

**E. 422 (حقيقي)**
```json
{
  "success": false,
  "message": "البيانات المدخلة غير صحيحة.",
  "errors": {
    "manager": ["حقل المسؤول مطلوب."],
    "description": ["حقل الوصف مطلوب."],
    "logo": ["حقل الشعار مطلوب."],
    "cover": ["حقل صورة الغلاف مطلوب."],
    "phone": ["حقل رقم الهاتف مطلوب."],
    "whatsapp": ["حقل واتساب مطلوب."]
  }
}
```

## 7) GET `/api/v1/admin/suppliers/{supplier}`

Query: `includes[]` (`categories`,`products`) + limits. **200** `تم جلب المورد بنجاح.`. 404 لو محذوف/مش موجود.

## 8) PUT / PATCH `/api/v1/admin/suppliers/{supplier}`

**B.** `PUT` و `PATCH` الاتنين شغالين وبنفس القواعد بالظبط (partial update في الحالتين — `PUT` **مش** محتاج كل الحقول). JSON، أو **`POST` + `_method=PUT`/`_method=PATCH`** multipart لو فيه `logo`/`cover`/`catalog_cover`.

| Field | omitted | قيمة فاضية/null |
|---|---|---|
| `name`, `manager`, `phone`, `whatsapp` | مفيش تغيير | ❌ 422 (`حقل رقم الهاتف مطلوب.`) — مينفعش يتمسحوا. `phone` / `whatsapp` الجديد أو المتعدل لازم يلتزم بقاعدة الأرقام (max 20)؛ رقم قديم متخزن بشكل مختلف لو اتبعت **زي ما هو بالظبط** بيعدّي. `name` الجديد أو المتعدل لازم ≤ 50 حرف؛ اسم قديم أطول من 50 لو اتبعت **زي ما هو بالظبط** بيعدّي |
| `logo`, `cover` | الصورة تفضل | null = مفيش تغيير (مينفعش تمسح اللوجو) |
| `catalog_cover` | الغلاف يفضل | null = مفيش تغيير. ملف جديد ⇒ يستبدل المخصص (القديم بيتمسح بعد الحفظ) |
| `remove_catalog_cover` (جديد) | مفيش تغيير | boolean: `1`/`true` ⇒ **يمسح الغلاف المخصص ويرجع للافتراضي** (`catalog_cover: null` في الرد، والملف القديم بيتمسح بعد الحفظ). ⚠️ مينفعش مع `catalog_cover` جديد في نفس الطلب ⇒ 422 `errors.catalog_cover: ["لا يمكن رفع غلاف كتالوج جديد وحذفه في نفس الطلب."]`. `0` أو من غيره ⇒ مفيش تغيير |
| `description` | مفيش تغيير (الوصف القديم يفضل، حتى لو أطول من 180) | ❌ 422 (`حقل الوصف مطلوب.`) — `null` / `""` / مسافات بس مرفوضين، مينفعش يتمسح؛ وأي قيمة جديدة أو متعدلة لازم ≤ 180 حرف، والوصف القديم الأطول من 180 لو اتبعت **زي ما هو بالظبط** بيعدّي (full payload مش بيقع) |
| `is_visible` | مفيش تغيير | `false` = hide؛ `true` = يشيل سبب الإخفاء اللي مصدره المورد (راجع الملاحظة تحت) |
| `is_verified` | مفيش تغيير | boolean |

**C.**
```
POST /api/v1/admin/suppliers/1  (multipart)
_method=PATCH
description=وصف محدث
whatsapp=01055555555
logo=<file>   (اختياري)
```

**D. 200** `تم تحديث المورد بنجاح.` — نفس شكل الـ 201 بتاع الإنشاء بالقيم الجديدة.

**E.** 422 `errors.phone: ["حقل رقم الهاتف مطلوب."]` لو بعت `phone: ""`، و `errors.description: ["حقل الوصف مطلوب."]` لو بعت `description` فاضي/null؛ 404.

**F.** في فورم التعديل اعرض الوصف كحقل required (مينفعش يتساب فاضي)، بس مش لازم تبعته في كل request — لو مبعتوش بيفضل زي ما هو.

**`is_visible` في PATCH للمورد:** في V1 المورد **مالوش** أي مصدر إخفاء خارجي (مفيش أب ولا dependency بيخفّيه) — سبب إخفائه الوحيد هو نفسه. عشان كده:
- PATCH `{ "is_visible": true }` بيظهّر المورد فعلاً (`data.is_visible: true`)، وبيظهّر منتجاته اللي كانت مخفية **بسببه** بس (المنتج اللي متخفي لوحده أو بسبب تصنيفه يفضل مخفي).
- ده **مختلف عن المنتجات والتصنيفات الفرعية**، اللي فيها PATCH ممكن يرجع 200 و `is_visible: false` (راجع [02](02-categories.md) و [03](03-products.md)).
- برضه اتشيّك على `data.is_visible` بعد الـ PATCH كقاعدة عامة في الفرونت.

## 9) DELETE `/api/v1/admin/suppliers/{supplier}`

**B.** `{ "confirm": true }`. **200** `تم حذف المورد بنجاح.` + resource بـ `deleted_at`.
- ⚠️ بيحذف (soft) **كل منتجات المورد** معاه. استخدم delete-impact قبلها.
- 422 `confirm`، 404.

## 10) GET `/api/v1/admin/suppliers/trashed`

الترتيب: الأحدث حذفاً (`deleted_at` تنازلي ثم `id` تنازلي). **200** (`?paginate=0`):
```json
{
  "success": true,
  "message": "تم جلب الموردين المحذوفين بنجاح.",
  "data": [
    {
      "id": 2,
      "manager": "محمود حسن",
      "name": "معرض الأمل",
      "logo": "http://localhost:8000/storage/suppliers/logos/….png",
      "cover": "http://localhost:8000/storage/suppliers/covers/….jpg",
      "description": null,
      "is_visible": true,
      "is_verified": false,
      "joined_at": "2026-10-08T20:15:07.000000Z",
      "membership_years": 0,
      "created_at": "2026-10-08T20:15:07.000000Z",
      "updated_at": "2026-10-08T20:15:07.000000Z",
      "deleted_at": "2026-10-08T20:15:07.000000Z",
      "phone": "01099999999",
      "whatsapp": "01099999999",
      "products_count": 1,
      "parent_categories_count": 1
    }
  ],
  "meta": { "total_trashed": 1, "total_count": 1, "count": 1 }
}
```

## 11) POST `/api/v1/admin/suppliers/{id}/restore`

**200** `تم استعادة المورد بنجاح.` (`data.deleted_at: null`) — بيرجّع المنتجات اللي اتحذفت **بسبب** المورد بس؛ المنتج اللي كان محذوف لوحده **يفضل في السلة** ⇒ اعمل refetch لسلة المنتجات و `trashed-counts`. 404 لو مش في السلة.

## 12) DELETE `/api/v1/admin/suppliers/{id}/force`

`{ "confirm": true }` ⇒ **200** `{ "success": true, "message": "تم الحذف النهائي للمورد بنجاح.", "data": {} }`. بيمسح المورد ومنتجاته وكل الصور نهائياً. شغال على نشط أو محذوف.

## 13) GET `/api/v1/admin/suppliers/{id}/delete-impact`

**200** `{ "success": true, "message": "بيانات تأثير الحذف.", "data": { "products_count": 1 } }`

## 14) POST `/api/v1/admin/suppliers/{supplier}/hide`

**200** `تم إخفاء المورد بنجاح.` — المورد ومنتجاته بيختفوا من الـ public.

## 15) POST `/api/v1/admin/suppliers/{supplier}/show`

**200** `تم إظهار المورد بنجاح.` + SupplierResource (نفس شكل الـ 201).
- الكود فيه فحص 409 عام (`blocking_dependencies`)، لكن في V1 **مفيش مصدر خارجي بيخفي المورد** — فعملياً الـ show بتاع المورد مبيرجعش 409.

## 16) POST `/api/v1/admin/suppliers/{supplier}/verify` — 17) `/unverify`

بدون body. **200** `تم توثيق المورد بنجاح.` / `تم إلغاء توثيق المورد بنجاح.` + SupplierResource (نفس شكل الـ 201) بـ `is_verified` الجديدة (`true` / `false`).
