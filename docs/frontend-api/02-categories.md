# 02 — Categories (15 endpoint)

التصنيفات **مستويين بس**: Parent (رئيسي) ← Child (فرعي). مفيش مستوى تالت.

| # | Method | Path | Auth |
|---|---|---|---|
| 1 | GET | `/api/v1/public/categories` | none |
| 2 | GET | `/api/v1/public/categories/{category}` | none |
| 3 | GET | `/api/v1/public/categories/{category}/children` | none |
| 4 | GET | `/api/v1/admin/categories` | access |
| 5 | POST | `/api/v1/admin/categories` | access |
| 6 | GET | `/api/v1/admin/categories/{category}` | access |
| 7 | PUT/PATCH | `/api/v1/admin/categories/{category}` | access |
| 8 | DELETE | `/api/v1/admin/categories/{category}` | access |
| 9 | GET | `/api/v1/admin/categories/{category}/children` | access |
| 10 | POST | `/api/v1/admin/categories/{category}/hide` | access |
| 11 | POST | `/api/v1/admin/categories/{category}/show` | access |
| 12 | GET | `/api/v1/admin/categories/trashed` | access |
| 13 | POST | `/api/v1/admin/categories/{id}/restore` | access |
| 14 | DELETE | `/api/v1/admin/categories/{id}/force` | access |
| 15 | GET | `/api/v1/admin/categories/{id}/delete-impact` | access |

> `PUT|PATCH` route واحد في `route:list` (الاتنين شغالين). الفرونت يستخدم `PATCH`.

---

## CategoryResource (الشكل الموحد)

```json
{
  "id": 2,
  "name": "دواليب",
  "image_url": null,
  "is_visible": true,
  "created_at": "2026-10-08T20:15:07.000000Z",
  "updated_at": "2026-10-08T20:15:07.000000Z",
  "deleted_at": null,
  "children_count": 0,
  "products_count": 2,
  "children": [ /* CategoryResource — لو includes[]=children */ ],
  "parent":   { /* CategoryResource أو null — لو includes[]=parent أو في سياقات معينة */ },
  "products": [ /* ProductResource — لو includes[]=products */ ]
}
```

| Field | ملاحظات |
|---|---|
| `image_url` | URL كامل أو `null`. الـ Parent لازم له صورة؛ الـ Child صورته اختيارية (`null` = اعرض placeholder من عندك) |
| `catalog_cover_url` | **Admin و Trashed بس** (مش موجود في الـ public). غلاف الكتالوج: URL كامل أو `null`. دايماً `null` للـ Child. قسم Parent قديم ممكن يرجع `null` لحد ما الأدمن يرفع غلاف |
| `is_visible` | في الـ public دايماً `true` |
| `deleted_at` | `null` إلا في سلة المحذوفات |
| `children_count` | Parent: عدد الأبناء المباشرين حسب السياق. Child: دايماً `0` |
| `products_count` | Parent: منتجاته المباشرة + منتجات أبنائه. Child: منتجاته بس. حسب السياق (تحت) |
| `children` / `parent` / `products` | **مش موجودين خالص** في الـ JSON إلا لو طلبتهم في `includes[]` (أو في سياق بيحمّلهم) |
| `products[].delivery.all_governorates` | نفس الحقل اللي في ProductResource (03-products): boolean **موجود دايماً**، و`true` بس لو التوصيل متاح والمنتج مربوط بكل المحافظات الموجودة في السيستم. `false` لو التوصيل مش متاح أو مفيش محافظات. **مش بديل** لـ `delivery.areas`، و`areas` ماشية على نفس قواعد الـ include |

**مفيش `parent_id` في الـ response** — استخدم `parent` (object) أو `parent === null`.

### العدّ حسب السياق

| السياق | `children_count` / `products_count` بيعد |
|---|---|
| Public | الأبناء الظاهرين **اللي فيهم منتجات** + المنتجات **publicly eligible** بس |
| Admin | كل غير المحذوف — **بما فيه المخفي** |
| Trashed | provenance-aware (العناصر اللي اتحذفت مع الأب بتتعد) |

### طريقة ظهور `parent` تلقائياً (مُلاحظ)
- Admin store/update لتصنيف فرعي ⇒ الـ response فيه `parent`.
- منتج بـ `includes[]=category` ⇒ `category.parent` موجود لو التصنيف فرعي.
- Supplier بـ `includes[]=categories` ⇒ كل category فيها `"parent": null`.

---

## Query params المشتركة (index / children / trashed)

| Param | Type | Rules | الافتراضي |
|---|---|---|---|
| `search` | string | nullable، **max 100 حرف** (Unicode code points) — بيدور في اسم التصنيف **و** اسم الأب **و** أسماء الأبناء (literal, contains). أطول ⇒ 422 `errors.search` ([08](08-errors-and-shared-rules.md#filter_limits)) | — |
| `parent_only` | boolean | `1` ⇒ Parents بس. لو مش مبعوت ⇒ كل التصنيفات (Parents + Children) | — |
| `parent_id` | integer | لازم يكون id موجود ⇒ أبناء الـ Parent ده بس | — |
| `includes[]` | array | `children`, `parent`, `products` — أي حاجة تانية ⇒ 422 | — |
| `children_limit` | integer | 1..16 — عدد الأبناء جوه كل عنصر | 4 |
| `products_limit` | integer | 1..16 — عدد المنتجات جوه كل عنصر | 4 |
| `limit` | integer | 1..16 | 4 |
| `paginate` | boolean | `0` ⇒ بدون cursor (لكن **لسه محدود بـ `limit`**) | true |
| `cursor` | string | من `meta.next_cursor` | — |

⚠️ مفيش "هات الكل": `paginate=0` بيرجع أول `limit` عنصر (default 4، max 16). لو محتاج أكتر، امشي بالـ cursor.

نفس الـ params دي (ومنها حد الـ `search`) على `GET /api/v1/public/suppliers/{id}/categories` (شوف [04](04-suppliers.md)). الـ public routes بتتحسب من رصيد الـ 120 طلب/دقيقة لكل IP ([08](08-errors-and-shared-rules.md#rate_limits)).

### الترتيب
| السياق | الترتيب |
|---|---|
| Public | الأكتر منتجات (effective products count) ثم `id` تنازلي |
| Public مع `search` (مش فاضي) | الأقرب الأول: الاسم = الكلمة بالظبط ← بيبدأ بيها ← فيه الكلمة ← المطابقة عن طريق اسم الأب / الابن؛ ولو متساويين: الأكتر منتجات ثم `id` تنازلي. بيطبق على `/public/categories` و `/{id}/children` و `/public/suppliers/{id}/categories`. اللي بيطابق ما اتغيرش |
| Admin | `id` تصاعدي |
| Trashed | الأحدث حذفاً: `deleted_at` تنازلي ثم `id` تنازلي |

الـ cursor: ابعت `links.next` مع نفس الـ params. cursor من ترتيب تاني (البحث اتشغّل/اتشال بين الصفحات) ⇒ **422** `errors.code: "INVALID_CURSOR"` ⇒ ابدأ من الأول ([08](08-errors-and-shared-rules.md#invalid_cursor)). العدد بيتحسب على البيانات الحالية، فتصنيف عدده اتغير وانت بتقلّب ممكن يتكرر أو يتخطّى (اتجاهل الـ `id` المكرر).

### التصنيفات الفاضية مش بتظهر للزوار (Public)
- **Child** بيظهر بس لو فيه منتج واحد على الأقل مؤهل للعرض العام متربط بيه مباشرة.
- **Parent** بيظهر لو فيه منتج مؤهل عليه مباشرة **أو** على أي ابن من أبنائه.
- ده بيطبق على: `GET /public/categories`، `GET /public/categories/{id}/children`، `GET /public/suppliers/{id}/categories`، و `children` جوه أي تصنيف public، والبحث، و `children_count` في الـ public.
- وكمان على صفحة التصنيف الواحد `GET /public/categories/{category}` و `GET /public/categories/{category}/children`: لو التصنيف المطلوب نفسه فاضي بيرجع **404** `القسم غير متاح.` (نفس رد التصنيف المخفي).
- الشكل والترتيب والـ pagination زي ما هم؛ اللي بيتغير إن التصنيف الفاضي مش بيرجع، و `meta.total_count` بيعد اللي راجع بس.
- مش بيطبق على: الـ Admin (بيشوف كل حاجة)، و `category` / `category.parent` جوه المنتج (المنتج المؤهل بيرجع بقسمه وأبوه دايماً)، وفلتر المنتجات `category_ids[]`.

---

## 1) GET `/api/v1/public/categories`

**A.** قايمة التصنيفات للزوار (المؤهلة للعرض، **وفيها منتجات** — شوف "التصنيفات الفاضية" فوق).

**C.**
```
GET /api/v1/public/categories?parent_only=1&includes[]=children&paginate=0&limit=16
GET /api/v1/public/categories?search=دواليب&paginate=0
GET /api/v1/public/categories?parent_id=1&limit=8
```

**D. 200 (cursor — الافتراضي)**
```json
{
  "success": true,
  "message": "تم جلب التصنيفات بنجاح.",
  "data": [
    { "id": 1, "name": "غرف نوم", "image_url": "http://localhost:8000/storage/categories/Td4V….jpg", "is_visible": true, "created_at": "…", "updated_at": "…", "deleted_at": null, "children_count": 1, "products_count": 4 },
    { "id": 2, "name": "دواليب", "image_url": null, "is_visible": true, "created_at": "…", "updated_at": "…", "deleted_at": null, "children_count": 0, "products_count": 2 }
  ],
  "meta": { "path": "http://localhost:8000/api/v1/public/categories", "per_page": 2, "next_cursor": null, "prev_cursor": null, "total_count": 2, "count": 2 },
  "links": { "first": null, "last": null, "prev": null, "next": null }
}
```

**D. 200 (`paginate=0&parent_only=1&includes[]=children`)**
```json
{
  "success": true,
  "message": "تم جلب التصنيفات بنجاح.",
  "data": [
    {
      "id": 1, "name": "غرف نوم", "image_url": "…", "is_visible": true, "created_at": "…", "updated_at": "…", "deleted_at": null,
      "children_count": 1, "products_count": 4,
      "children": [
        { "id": 2, "name": "دواليب", "image_url": null, "is_visible": true, "created_at": "…", "updated_at": "…", "deleted_at": null, "children_count": 0, "products_count": 2 }
      ]
    }
  ],
  "meta": { "total_count": 1, "count": 1 }
}
```
- مع `paginate=0` مفيش `links` ومفيش cursor fields في `meta`.
- قايمة فاضية ⇒ `"data": []`.

**E.** 422 (`includes.0: ["إن البيان المضمن المحدد غير صالح."]`، `limit` > 16: `["يجب ألا يكون عدد العناصر أكبر من 16."]`، `parent_id` مش موجود).

**F.** للهوم/المنيو: `parent_only=1&includes[]=children&paginate=0&limit=16&children_limit=16`.

**G.** في الـ public الـ search ممكن يرجّع Parent لأن اسم ابنه مطابق (مُلاحظ: البحث عن "دواليب" رجّع "غرف نوم" + "دواليب").

---

## 2) GET `/api/v1/public/categories/{category}`

**B.** Query: `includes[]` (`children`, `parent`, `products`)، `children_limit`، `products_limit`.

**D. 200**
```json
{
  "success": true,
  "message": "تم جلب القسم بنجاح.",
  "data": {
    "id": 1, "name": "غرف نوم", "image_url": "…", "is_visible": true, "created_at": "…", "updated_at": "…", "deleted_at": null,
    "children_count": 1, "products_count": 4,
    "children": [ { "id": 2, "name": "دواليب", "…": "…" } ],
    "products": [
      { "id": 2, "name": "سرير كابيتونيه", "price": 9500, "description": null, "delivery": { "available": false, "areas": [], "all_governorates": false, "period": null }, "specifications": {}, "is_new": true, "is_featured": true }
    ]
  }
}
```

**E.**
| Status | متى | message |
|---|---|---|
| 404 | id مش موجود أصلاً | `غير موجود.` |
| 404 | موجود بس مخفي/أبوه مخفي، أو **فاضي** (Child من غير منتجات مؤهلة، أو Parent من غير منتجات مؤهلة عليه ولا على أبنائه) | `القسم غير متاح.` |
| 422 | include غلط | `includes.0` |

شكل الـ 404: `{ "success": false, "message": "القسم غير متاح.", "errors": {} }` (`errors` دايماً object، زي باقي الأخطاء — [08](08-errors-and-shared-rules.md)).

**F.** `products` هنا preview بس (max 16) — لصفحة التصنيف الكاملة استخدم `GET /api/v1/public/products?category_ids[]={id}`.

---

## 3) GET `/api/v1/public/categories/{category}/children`

**A.** أبناء Parent معين (الظاهرين **اللي فيهم منتجات**). Query زي الـ index. Parent مؤهل كل أبنائه فاضيين ⇒ 200 و `data: []`.

**D. 200** — collection، `message: "تم جلب التصنيفات الفرعية بنجاح."`، meta cursor عادي.

**E.** 404 `القسم غير متاح.` لو `{category}` نفسه Child أو مش متاح أو فاضي (مفيش منتجات مؤهلة عليه ولا على أبنائه)؛ 404 `غير موجود.` لو id مش موجود.

---

## 4) GET `/api/v1/admin/categories`

**A.** كل التصنيفات غير المحذوفة (بما فيها المخفي). نفس الـ params. ترتيب `id` تصاعدي.

**D. 200** — `is_visible` ممكن يبقى `false`، والعدّ بيشمل المخفي. مثال `?paginate=0&includes[]=children`:
```json
{
  "success": true,
  "message": "تم جلب التصنيفات بنجاح.",
  "data": [
    {
      "id": 1, "name": "غرف نوم", "image_url": "http://localhost:8000/storage/categories/….jpg", "is_visible": true,
      "created_at": "2026-10-08T20:15:07.000000Z", "updated_at": "2026-10-08T20:15:07.000000Z", "deleted_at": null,
      "children_count": 1, "products_count": 4,
      "children": [
        { "id": 2, "name": "دواليب", "image_url": null, "is_visible": true, "created_at": "2026-10-08T20:15:07.000000Z", "updated_at": "2026-10-08T20:15:07.000000Z", "deleted_at": null, "children_count": 0, "products_count": 2 }
      ]
    },
    {
      "id": 2, "name": "دواليب", "image_url": null, "is_visible": true,
      "created_at": "2026-10-08T20:15:07.000000Z", "updated_at": "2026-10-08T20:15:07.000000Z", "deleted_at": null,
      "children_count": 0, "products_count": 2, "children": []
    },
    {
      "id": 3, "name": "مطابخ", "image_url": "http://localhost:8000/storage/categories/….jpg", "is_visible": false,
      "created_at": "2026-10-08T20:15:07.000000Z", "updated_at": "2026-10-08T20:15:07.000000Z", "deleted_at": null,
      "children_count": 0, "products_count": 0, "children": []
    }
  ],
  "meta": { "total_count": 3, "count": 3 }
}
```
- من غير `parent_only=1` القايمة فيها الـ Parents **والـ Children** مع بعض (التصنيف `2` ظاهر جوه أبوه **وكمان** لوحده).
- مع `includes[]=children` الـ Child نفسه بيرجع `"children": []`.

**F.** في الـ dropdown بتاع "اختر تصنيف أب" استخدم `parent_only=1`.

---

## 5) POST `/api/v1/admin/categories`

**B.** `multipart/form-data` (عشان الصورة).

| Field | Type | Rules |
|---|---|---|
| `name` | string | required, max **20** حرف (`CATEGORY_NAME_MAX_LENGTH`، Parent و Child) ⇒ 422 `يجب ألا يكون طول الاسم أكبر من 20 حرفًا.` (مفيش قص تلقائي). الحد الحالي من `GET /api/v1/admin/validation-limits` |
| `parent_id` | integer | nullable — لازم يكون **Parent** صالح (مش Child، مش محذوف). لو مش مبعوت ⇒ التصنيف Parent |
| `image` | file | **required لو Parent**، اختياري لو Child. jpeg/jpg/png/gif/webp، max 2048 KB |
| `catalog_cover` | file | غلاف الكتالوج (منفصل عن `image`). **required لو Parent**، و**ممنوع** لو Child ⇒ 422. نفس سياسة الصور (jpeg/jpg/png/gif/webp، max 2048 KB، SVG مرفوض) |
| `is_visible` | boolean | nullable — لو مش مبعوت ⇒ ظاهر. في multipart ابعت `1`/`0` |

**C.**
```
POST /api/v1/admin/categories   (multipart)
name=غرف نوم
image=<file>
catalog_cover=<file>

POST /api/v1/admin/categories   (multipart أو JSON لو مفيش صورة)
name=دواليب
parent_id=1
```

**D. 201**
```json
{
  "success": true,
  "message": "تم إنشاء التصنيف بنجاح.",
  "data": {
    "id": 2, "name": "دواليب", "image_url": null, "is_visible": true, "created_at": "…", "updated_at": "…", "deleted_at": null,
    "children_count": 0, "products_count": 0,
    "parent": { "id": 1, "name": "غرف نوم", "image_url": "…", "is_visible": true, "created_at": "…", "updated_at": "…", "deleted_at": null, "children_count": 1, "products_count": 0 }
  }
}
```

**E.**
| Status | Body |
|---|---|
| 422 | Parent بدون صورة: `errors.image: ["حقل الصورة مطلوب."]` |
| 422 | Parent بدون غلاف كتالوج: `errors.catalog_cover: ["غلاف الكتالوج مطلوب للقسم الرئيسي."]` |
| 422 | Child معاه `catalog_cover`: `errors.catalog_cover: ["غلاف الكتالوج متاح للأقسام الرئيسية فقط."]` |
| 422 | `parent_id` = Child أو مش موجود: `errors.parent_id: ["إن التصنيف الرئيسي المحدد غير صالح."]` |
| 422 | صورة أكبر من 2MB: `errors.image: ["يجب ألا يكون حجم الصورة أكبر من 2048 كيلوبايت."]` |
| 422 | نوع ملف غلط: `["يجب أن يكون الصورة ملفًا من نوع: jpeg, jpg, png, gif, webp.", "يجب أن يكون الصورة صورة."]` |
| 413 | الـ request كله أكبر من حد السيرفر | `حجم البيانات المرفوعة يتجاوز الحد المسموح به.` |

**F.** اعمل الصورة required في الفورم لو مفيش parent مختار.

**G.** إنشاء تصنيف مخفي (`is_visible=0`) يرجع `is_visible: false`.

---

## 6) GET `/api/v1/admin/categories/{category}`

Query: `includes[]` + limits. **200** `message: "تم جلب التصنيف بنجاح."`. 404 `غير موجود.` لو مش موجود **أو محذوف** (المحذوف يظهر بس في trashed).

---

## 7) PATCH `/api/v1/admin/categories/{category}`

**B.** JSON، أو لو فيه صورة: **`POST` + `_method=PATCH`** multipart (PHP مبيقراش multipart في PATCH حقيقي).

| Field | Rules | omitted vs null |
|---|---|---|
| `name` | sometimes, string, max **20** حرف (Parent و Child) | omitted ⇒ مفيش تغيير. اسم قديم أطول من 20 حرف لو اتبعت **زي ما هو بالظبط** بيعدّي (عشان الـ full payload)؛ أي اسم جديد أو متعدل لازم ≤ 20 |
| `parent_id` | nullable, Parent صالح | **omitted ⇒ مفيش تغيير**؛ **`null` صريح ⇒ يتحول Parent**؛ رقم ⇒ يبقى Child تحت الأب ده |
| `image` | required **فقط** لو النتيجة النهائية Parent ومفيش صورة حالياً | omitted ⇒ الصورة تفضل |
| `catalog_cover` | اختياري لو القسم **فاضل** Parent (قسم Parent قديم من غير غلاف ينفع يتعدّل عادي). required لو بيتحول **Child ⇒ Parent** ومالوش غلاف متخزن. ممنوع لو النتيجة النهائية Child ⇒ 422 | omitted / `null` ⇒ الغلاف يفضل (مفيش مسح، التغيير بالرفع بس). Parent ⇒ Child: الغلاف بيفضل متخزن ومش بيظهر (`catalog_cover_url: null`)، ولو رجع Parent بيرجع يستخدمه |
| `is_visible` | nullable boolean | omitted/null ⇒ مفيش تغيير؛ `false` = يضيف سبب إخفاء مصدره التصنيف ده (زي `hide`)؛ `true` = يشيل سبب الإخفاء اللي مصدره التصنيف ده بس — ⚠️ **مش زي `POST …/show`** (شوف تحت) |

**C.**
```
POST /api/v1/admin/categories/2   (multipart)
_method=PATCH
name=دواليب ملابس
```
```json
// تحويل Child ⇒ Parent (لو هو أصلاً بدون صورة لازم تبعت image، ولو مالوش غلاف كتالوج لازم تبعت catalog_cover — multipart)
{ "parent_id": null }
```

**D. 200** — Child (فيه `parent`):
```json
{
  "success": true,
  "message": "تم تحديث التصنيف بنجاح.",
  "data": {
    "id": 2,
    "name": "دواليب ملابس",
    "image_url": null,
    "is_visible": true,
    "created_at": "2026-10-08T20:15:07.000000Z",
    "updated_at": "2026-10-08T20:15:07.000000Z",
    "deleted_at": null,
    "children_count": 0,
    "products_count": 2,
    "parent": {
      "id": 1,
      "name": "غرف نوم",
      "image_url": "http://localhost:8000/storage/categories/….jpg",
      "is_visible": true,
      "created_at": "2026-10-08T20:15:07.000000Z",
      "updated_at": "2026-10-08T20:15:07.000000Z",
      "deleted_at": null,
      "children_count": 1,
      "products_count": 4
    }
  }
}
```

**E.**
| Status | Body |
|---|---|
| 422 | تحويل لـ Parent بدون صورة: `errors.image: ["صورة القسم الرئيسي مطلوبة."]` |
| 422 | تحويل لـ Parent بدون غلاف كتالوج: `errors.catalog_cover: ["غلاف الكتالوج مطلوب للقسم الرئيسي."]`؛ رفع غلاف لـ Child: `["غلاف الكتالوج متاح للأقسام الرئيسية فقط."]` |
| 422 | `parent_id` غير صالح: `errors.parent_id: ["إن التصنيف الرئيسي المحدد غير صالح."]` |
| 404 | محذوف/مش موجود |

**`is_visible: true` في PATCH vs `POST …/show` (متجرب على الكود الحالي):**

| | PATCH `{ "is_visible": true }` | `POST /api/v1/admin/categories/{category}/show` |
|---|---|---|
| بيشيل | سبب الإخفاء اللي مصدره التصنيف ده بس | نفس الحاجة |
| لو فيه مانع تاني (مثلاً **Child أبوه مخفي**) | **200** `تم تحديث التصنيف بنجاح.` و **`data.is_visible: false`** (التصنيف يفضل مخفي) | **409** `لا يمكن إظهار التصنيف قبل إظهار التصنيف الرئيسي التابع له.` + `errors.blocking_dependencies: ["parent_category"]` |
| Parent (مالوش أب) | بيظهر عادي | بيظهر عادي |

**F.** بعد أي PATCH فيه `is_visible: true` **اتشيّك على `data.is_visible`** — ممكن يكون لسه `false`. لو عايز تعرف السبب، استخدم `POST …/show` (بيرجّع 409 بالـ `blocking_dependencies`).

**G.** في JSON مينفعش تبعت `null` لـ `parent_id` بالغلط وانت قصدك "مفيش تغيير" — شيل المفتاح خالص.

---

## 8) DELETE `/api/v1/admin/categories/{category}` (Soft delete)

**B.** body (JSON) أو query: `confirm` — **required**، لازم `true`/`1`.

```json
{ "confirm": true }
```

**D. 200**:
```json
{
  "success": true,
  "message": "تم حذف التصنيف بنجاح.",
  "data": {
    "id": 1, "name": "غرف نوم", "image_url": "http://localhost:8000/storage/categories/….jpg", "is_visible": true,
    "created_at": "2026-10-08T20:15:07.000000Z", "updated_at": "2026-10-08T20:15:07.000000Z",
    "deleted_at": "2026-10-08T20:15:07.000000Z",
    "children_count": 1, "products_count": 4
  }
}
```

**E.** 422 `errors.confirm: ["حقل التأكيد مطلوب."]` — 404.

**G.** حذف Parent ⇒ أبناؤه ومنتجاتهم بيتحذفوا معاه (cascade). استخدم delete-impact الأول عشان تعرض للمستخدم الأعداد.

---

## 9) GET `/api/v1/admin/categories/{category}/children`

نفس public children بس سياق Admin (المخفي يظهر). **200** `تم جلب التصنيفات الفرعية بنجاح.`. **404 `غير موجود.`** لو `{category}` Child.

---

## 10) POST `/api/v1/admin/categories/{category}/hide`

بدون body. **200**:
```json
{
  "success": true,
  "message": "تم إخفاء التصنيف بنجاح.",
  "data": {
    "id": 1,
    "name": "غرف نوم",
    "image_url": "http://localhost:8000/storage/categories/….jpg",
    "is_visible": false,
    "created_at": "2026-10-08T20:15:07.000000Z",
    "updated_at": "2026-10-08T20:15:07.000000Z",
    "deleted_at": null,
    "children_count": 1,
    "products_count": 4
  }
}
```
- إخفاء Parent ⇒ أبناؤه ومنتجاتهم بيختفوا من الـ public.

## 11) POST `/api/v1/admin/categories/{category}/show`

بدون body. **200** `message: "تم إظهار التصنيف بنجاح."`.

**409** لو فيه سبب تاني مانع الظهور:
```json
{
  "success": false,
  "message": "لا يمكن إظهار التصنيف قبل إظهار التصنيف الرئيسي التابع له.",
  "errors": { "blocking_dependencies": ["parent_category"] }
}
```
- `blocking_dependencies` ممكن تحتوي: `parent_category`, `category`, `supplier`, `product`.
- **F:** اعرض الـ message، ولو حابب اعمل زرار يودّي للعنصر المانع.
- Show بيشيل بس أسباب الإخفاء اللي مصدرها التصنيف ده نفسه — مش أي إخفاء تاني.

---

## 12) GET `/api/v1/admin/categories/trashed`

**A.** سلة محذوفات التصنيفات. نفس query params.

**D. 200 (`paginate=0`)**
```json
{
  "success": true,
  "message": "تم جلب التصنيفات المحذوفة بنجاح.",
  "data": [
    {
      "id": 1, "name": "غرف نوم", "image_url": "…", "is_visible": true, "created_at": "…", "updated_at": "…",
      "deleted_at": "2026-10-08T20:15:07.000000Z",
      "children_count": 1, "products_count": 4,
      "children": [
        { "id": 2, "name": "دواليب ملابس", "image_url": null, "is_visible": true, "deleted_at": "2026-10-08T20:15:07.000000Z", "children_count": 0, "products_count": 2, "created_at": "…", "updated_at": "…" }
      ],
      "parent": null
    }
  ],
  "meta": { "total_trashed": 2, "total_count": 1, "count": 1 }
}
```

| meta | المعنى |
|---|---|
| `total_trashed` | عدد التصنيفات المحذوفة **المميّزة** (كل تصنيف مرة واحدة) قبل أي فلتر |
| `total_count` | عدد عناصر الـ top-level المطابقة للفلتر الحالي |
| `count` | عدد العناصر في الصفحة دي |

**قواعد العرض (Cases A/B/C):**
- **A**: Child اتحذف بسبب حذف أبوه ⇒ يظهر **جوه** `children` بتاع الأب، مش لوحده.
- **B**: Child اتحذف لوحده والأب شغال ⇒ يظهر top-level (و`parent` فيه بيانات الأب).
- **C**: Child اتحذف مع الأب **و** لوحده ⇒ ممكن يظهر في المكانين.
- الـ trashed بيرجّع `children` و`parent` حتى من غير `includes[]` (مُلاحظ).

**G.** `total_trashed` (2) ممكن يبقى أكبر من `total_count` (1) لأن الأبناء nested.

---

## 13) POST `/api/v1/admin/categories/{id}/restore`

بدون body.

**D. 200**:
```json
{
  "success": true,
  "message": "تم استعادة التصنيف بنجاح.",
  "data": {
    "id": 1, "name": "غرف نوم", "image_url": "http://localhost:8000/storage/categories/….jpg", "is_visible": true,
    "created_at": "2026-10-08T20:15:07.000000Z", "updated_at": "2026-10-08T20:15:07.000000Z", "deleted_at": null,
    "children_count": 1, "products_count": 4
  }
}
```

- الـ 200 معناه إن **التصنيف نفسه رجع** (`data.deleted_at: null`). الحالات اللي ممكن تمنعه (زي إن الأب لسه محذوف) بترجع **409** مش 200. (الكود فيه branch دفاعي بيرجّع العنصر بـ `deleted_at` لو الداتا مش متسقة — مش متوقع عملياً؛ فحص `data.deleted_at` حماية رخيصة.)
- ⚠️ استعادة **Parent** بتشيل سبب الحذف بتاعه بس — Child كان محذوف لوحده (Case C) **يفضل في السلة**، ومنتجاته كمان. عشان كده بعد أي restore اعمل **refetch** للـ trash list و `GET /api/v1/admin/trashed-counts` بدل ما تشيل العنصر من الـ state بس.

**E.**
| Status | متى | message |
|---|---|---|
| 409 | Child والأب لسه محذوف | `لا يمكن استعادة التصنيف الفرعي لأن التصنيف الرئيسي ما زال محذوفًا.` (`errors: {}`) |
| 404 | id مش في السلة | `غير موجود.` |

**G.** استعادة Parent بتشيل سبب الحذف بتاعه بس؛ Child كان محذوف لوحده كمان هيفضل في السلة ويتعمله restore منفصل.

---

## 14) DELETE `/api/v1/admin/categories/{id}/force`

**B.** `{ "confirm": true }` (required).

**D. 200**
```json
{ "success": true, "message": "تم الحذف النهائي للتصنيف بنجاح.", "data": {} }
```
- بيمسح التصنيف + أبناؤه + منتجاتهم وصورهم نهائياً.
- شغال على عنصر محذوف **أو** عنصر نشط (الـ API مش بيشترط إنه يكون في السلة) — خلّي الـ UI يطلب تأكيد واضح.

**E.** 422 `confirm` — 404.

---

## 15) GET `/api/v1/admin/categories/{id}/delete-impact`

**D. 200**
```json
{ "success": true, "message": "بيانات تأثير الحذف.", "data": { "categories_count": 0, "products_count": 0 } }
```
- `categories_count` = عدد التصنيفات الفرعية (الأبناء) بس، من غير التصنيف نفسه. تصنيف من غير أبناء ⇒ `0`.
- `products_count` = منتجات التصنيف نفسه + منتجات أبنائه.
- **F:** اعرضها في dialog التأكيد قبل delete/force.
