# 03 — Products (20 endpoint)

| # | Method | Path | Auth |
|---|---|---|---|
| 1 | GET | `/api/v1/public/products` | none |
| 2 | GET | `/api/v1/public/products/{product}` | none |
| 3 | GET | `/api/v1/public/products/{product}/similar-products` | none |
| 4 | GET | `/api/v1/public/products/{product}/supplier-other-products` | none |
| 5 | GET | `/api/v1/admin/products` | access |
| 6 | POST | `/api/v1/admin/products` | access |
| 7 | GET | `/api/v1/admin/products/{product}` | access |
| 8 | PUT/PATCH | `/api/v1/admin/products/{product}` | access |
| 9 | DELETE | `/api/v1/admin/products/{product}` | access |
| 10 | GET | `/api/v1/admin/products/trashed` | access |
| 11 | POST | `/api/v1/admin/products/{id}/restore` | access |
| 12 | DELETE | `/api/v1/admin/products/{id}/force` | access |
| 13 | GET | `/api/v1/admin/products/{id}/delete-impact` | access |
| 14 | POST | `/api/v1/admin/products/{id}/hide` | access |
| 15 | POST | `/api/v1/admin/products/{id}/show` | access |
| 16 | POST | `/api/v1/admin/products/{id}/cancel-featured` | access |
| 17 | POST | `/api/v1/admin/products/{id}/images` | access |
| 18 | DELETE | `/api/v1/admin/products/{id}/images/{image}` | access |
| 19 | PATCH | `/api/v1/admin/products/{product}/images/{image}/set-primary` | access |
| 20 | POST | `/api/v1/admin/products/{product}/images/change-primary` | access |

> منتجات مورد معين: `GET /api/v1/public/suppliers/{supplier}/products` — موثّق في [04-suppliers.md](04-suppliers.md).
> منتجات تصنيف: `GET /api/v1/public/products?category_ids[]={id}` (الـ route `public/categories/{category}/products` **متعطل**).

---

## ProductResource

### Public
```json
{
  "id": 1,
  "name": "دولاب خشب زان 4 ضلفة",
  "price": 18500,
  "description": "دولاب خشب زان طبيعي بتشطيب عالي الجودة",
  "delivery": {
    "available": true,
    "areas": [ { "id": 1, "name": "القاهرة" }, { "id": 2, "name": "الجيزة" } ],
    "all_governorates": false,
    "period": { "from_days": 3, "to_days": 7 }
  },
  "specifications": {
    "base_material": "خشب زان",
    "color": "بيج / بني / أوف وايت",
    "size": "180×200 سم",
    "pieces_count": "5 قطع كاملة",
    "manufacturing_origin_country": "مصر"
  },
  "is_new": true,
  "is_featured": false,
  "mainImage":     { "id": 2, "url": "http://…/storage/product_images/….jpg", "is_primary": true },
  "galleryImages": [ { "id": 6, "url": "…", "is_primary": false } ],
  "images":        [ { "id": 2, "url": "…", "is_primary": true } ],
  "supplier": { /* SupplierResource */ },
  "category": { /* CategoryResource (+ parent لو Child) */ }
}
```

### Admin (نفس اللي فوق +)
```json
{
  "specifications": {
    "base_material": { "value": "خشب زان", "visible": true },
    "color":         { "value": "بيج / بني / أوف وايت", "visible": true },
    "size":          { "value": "180×200 سم", "visible": true },
    "style_pattern": { "value": "مودرن", "visible": false },
    "pieces_count":  { "value": "5 قطع كاملة", "visible": true },
    "manufacturing_origin_country": { "value": "مصر", "visible": true }
  },
  "is_visible": true,
  "featured_from": null,
  "featured_until": null,
  "featured_cancelled_at": null,
  "deleted_at": null
}
```

### ملاحظات مهمة على الحقول

| Field | ملاحظة |
|---|---|
| `price` | number (JSON), **اختياري**. ممكن يبقى int (`18500`) أو float (`18500.5`) — اتعامل معاه كـ number. ده سعر "يبدأ من". **Public: لو المنتج مالوش سعر معلن (متخزن `NULL` أو `0`) المفتاح بيختفي خالص** (مش `null` ولا `0`). **Admin (`/admin/*`): المفتاح موجود دايماً بالقيمة المتخزنة: `null` (مش متحدد) أو `0` أو السعر** — الفورم يعرض فاضي لـ `null`: اختبر `'price' in product` واخفي سطر السعر (أو اعرض "السعر عند الطلب" لو التصميم عايز) — ممنوع `price \|\| 0` أو `format(undefined)` |
| `description` | string أو `null` |
| `delivery.available` | boolean |
| `delivery.period` | `null` لو التوصيل مش متاح. لو متاح ⇒ **دايماً** `{from_days, to_days}` بأرقام صحيحة (عمرها ما بتبقى `null` جوه). **`{"from_days": 0, "to_days": 0}` بالظبط = المدة "غير محدد"** (الأدمن ما حددهاش) — اعرض "غير محدد". أي قيمة تانية مدة حقيقية، حتى `0..3` (من نفس اليوم لـ 3 أيام) |
| `delivery.areas` | ⚠️ لو `available=false` ⇒ دايماً `[]`. لو `available=true` ⇒ **المفتاح بيظهر بس لو طلبت `includes[]=deliveryAreas`** (وإلا مش موجود خالص). Admin store/update بيرجّعه دايماً |
| `delivery.all_governorates` | boolean، **موجود دايماً** جوه `delivery` في كل المسارات (Public/Admin/Trashed، show، collections، nested، والمنتجات جوه المورد أو التصنيف)، **من غير** أي include. `true` بس لو `available=true` **و** المنتج مربوط بكل المحافظات الموجودة في السيستم دلوقتي. `false` لو التوصيل مش متاح، أو لو مفيش محافظات في السيستم خالص، أو لو ناقصه ولو محافظة واحدة. لو اتضافت محافظة جديدة، المنتجات اللي كانت `true` بتبقى `false` لوحدها. **مش بديل** لـ `delivery.areas`: القايمة الكاملة لسه بترجع في `areas` بنفس قواعد الـ include اللي فوق. مثال للعرض: لو `true` اكتب "كل المحافظات"، وإلا اعرض `areas` |
| `specifications` (Public) | **دايماً JSON object**: فيه بس الحقول اللي `visible=true` وقيمتها مش null. لو مفيش ولا حقل ظاهر ⇒ `{}` — في كل المسارات (show، cursor lists، `paginate=0`، similar، supplier-other، supplier products، nested includes) |
| `specifications` (Admin) | الستة حقول دايماً بشكل `{value, visible}` |
| `color` / `size` / `pieces_count` | **نص حر** (max 40 حرف زي باقي المواصفات)، مش array. مثال `"بيج / بني"` — اعرضه زي ما هو |
| `is_new` | محسوب: آخر 72 ساعة من الإنشاء (ويتجدد لو المنتج اتعدل وهو لسه new) |
| `is_featured` | محسوب: الوقت جوه `featured_from..featured_until` ومش ملغي |
| `images` / `mainImage` / `galleryImages` / `supplier` / `category` | **مش موجودين** إلا بـ `includes[]` (استثناء: Admin store/update بيرجعوا `images`,`supplier`,`category` دايماً) |
| `mainImage` | الصورة الرئيسية (object). `galleryImages` = الباقي (array) |
| مفيش `supplier_id` / `category_id` في الـ response | استخدم `supplier.id` / `category.id` |

---

## Query params للـ collections (index / trashed / supplier products)

| Param | Type | Rules | المعنى |
|---|---|---|---|
| `search` | string | nullable، **max 100 حرف** (Unicode code points) | بيدور (contains، literal) في: اسم المنتج، اسم المورد، مسؤول المورد (`manager`)، اسم التصنيف، واسم التصنيف الأب. **مش** في الوصف |
| `category_ids[]` | int[] | **max 50 عنصر** | OR. Parent ⇒ هو + أبناؤه المباشرين. Child ⇒ هو بس |
| `supplier_ids[]` | int[] | **max 50 عنصر** | OR |
| `price_ranges[i][min]` / `price_ranges[i][max]` | number ≥ 0 | `max ≥ min`، **max 50 range** | كل range: `min ≤ price ≤ max`؛ الـ ranges بينهم OR. ينفع range بـ min بس أو max بس. **أي فلتر سعر بيستبعد المنتجات اللي مالهاش سعر معلن** (`NULL` أو `0`)، حتى `min=0` |
| `new` | boolean | | `1` جديد بس، `0` غير الجديد بس |
| `featured` | boolean | | `1` المميز حالياً بس، `0` غير المميز بس |
| `includes[]` | | `supplier`, `category`, `images`, `mainImage`, `galleryImages`, `deliveryAreas` | |
| `limit` | int | 1..16 | default 4 |
| `paginate` | boolean | | default true (cursor). `0` ⇒ أول `limit` عنصر بدون cursor |
| `cursor` | string | | من `meta.next_cursor` |
| `featured_reference_time` | int (unix seconds) | **required لو `cursor` موجود** | راجع تحت |

الفلاتر كلها **AND** بين بعض (وجوه كل فلتر array = OR).

الحدود دي (`search` ≤ 100 حرف، وكل array ≤ 50) على كل collections المنتجات: Public index و`suppliers/{id}/products` و`similar-products` و`supplier-other-products`، والـ Admin index و`trashed`. تخطيها ⇒ 422 على مفتاح الـ param (`errors.search`, `errors.category_ids` …) — التفاصيل والرسائل في [08](08-errors-and-shared-rules.md#filter_limits). الـ public routes بتتحسب من رصيد الـ 120 طلب/دقيقة لكل IP ([08](08-errors-and-shared-rules.md#rate_limits)).

**أمثلة**
```
GET /api/v1/public/products?limit=12&includes[]=mainImage
GET /api/v1/public/products?category_ids[]=1&category_ids[]=7&supplier_ids[]=3&includes[]=mainImage
GET /api/v1/public/products?price_ranges[0][min]=1000&price_ranges[0][max]=5000&price_ranges[1][min]=20000
GET /api/v1/public/products?featured=1&paginate=0&limit=8&includes[]=mainImage
GET /api/v1/public/products?new=1&limit=8
GET /api/v1/public/products?search=دولاب%20زان
```

### الترتيب
**Public (كل قوائم المنتجات العامة):** الأحدث إنشاءً (`created_at` تنازلي) ← `id` تنازلي. ده بيطبق على `/public/products` بكل الفلاتر، و `/public/suppliers/{id}/products`، وفلتر `category_ids[]`، و `similar-products`، و `supplier-other-products`، و الـ `products` preview جوه المورد والتصنيف. المميّز **مش** بيطلع الأول؛ بيفضل `is_featured: true` عادي. `featured=1` بيرجع المميّز بس (الأحدث الأول)، و `new=1` نفس شروطه (72 ساعة من `new_started_at`) والترتيب بـ `created_at`. `meta.featured_reference_time` بيرجع زي ما هو (ابعته مع الـ cursor زي العادة) — لسه بيحدد `featured` و `is_featured` على مدار الصفحات.

**Public مع `search` (مش فاضي):** الأقرب للبحث الأول، ثم الأحدث ← `id`:
1. اسم المنتج = كلمة البحث بالظبط
2. اسم المنتج بيبدأ بيها
3. اسم المنتج فيه الكلمة
4. اسم التصنيف بتاع المنتج
5. اسم التصنيف الرئيسي (لو المنتج على Child)
6. اسم المورد
7. اسم المسؤول (`manager`)

اللي بيطابق البحث **نفسه** ما اتغيرش (نفس الحقول، `%` و `_` حرفية، ونفس حساسية الحروف) — الترتيب بس اللي اتغير. بيشتغل مع كل الفلاتر.

**Admin:** الأحدث ← `id` (حتى مع `new=1`)؛ المميّز **مش** بييجي الأول تاني (و`is_featured` وفلتر `featured` و`featured_reference_time` زي ما هم). **Trash:** الأحدث حذفاً (`deleted_at`) ← `id`.

**Admin / Trash مع `search` (مش فاضي):** نفس درجات الأقرب اللي فوق بالظبط، ولو متساويين: الترتيب العادي للسياق. اللي بيطابق ما اتغيرش (الأدمن بيشوف المخفي، والسلة المحذوف بس). أي cursor قديم من الترتيب اللي فات (المميّز الأول) ⇒ `INVALID_CURSOR` مرة واحدة ⇒ ابدأ من الأول.

**Cursor:** ابعت `links.next` / `next_cursor` مع **نفس** الـ params. لو قلبت البحث (شغّلته/شيلته) أو عندك cursor من قبل تغيير الترتيب ⇒ **422** `errors.code: "INVALID_CURSOR"` ⇒ ابدأ من الصفحة الأولى (من غير `cursor` ومن غير `featured_reference_time`، بنفس باقي الفلاتر؛ الصفحة الأولى بترجع `featured_reference_time` جديد). التفاصيل في [08](08-errors-and-shared-rules.md#invalid_cursor).

### `featured_reference_time` (مهم للـ cursor)
- الصفحة الأولى (من غير `cursor`) ⇒ السيرفر بيولّد وقت ويرجّعه في `meta.featured_reference_time` (unix seconds int).
- كل صفحة بعدها ⇒ ابعت `cursor` **و** نفس `featured_reference_time`. لو نسيته ⇒ 422:
  `errors.featured_reference_time: ["حقل وقت مرجع التمييز مطلوب عندما يكون cursor موجودًا."]`
- **الأسهل:** استخدم `links.next` زي ما هو — فيه الـ `cursor` و `featured_reference_time` وكل الفلاتر والـ `includes[]` و `limit` جاهزين، **أياً كانت الـ headers** (بـ `Content-Type: application/json` أو من غيره). ده متغطي بتستات على الـ 6 endpoints: `public/products`، `public/suppliers/{supplier}/products`، `similar-products`، `supplier-other-products`، `admin/products`، `admin/products/trashed`.
- لو بتبني الـ URL بنفسك: ابعت نفس `featured_reference_time` اللي رجع في `meta` مع الـ `cursor` (من غيره ⇒ 422).
- `paginate=0` مبيرجعش `featured_reference_time`.
- الـ Show مبيرجعوش.

---

## 1) GET `/api/v1/public/products`

**A.** قايمة المنتجات المؤهلة للعرض العام.

**D. 200 (cursor)**
```json
{
  "success": true,
  "message": "تم جلب المنتجات بنجاح.",
  "data": [
    {
      "id": 2, "name": "سرير كابيتونيه", "price": 9500, "description": null,
      "delivery": { "available": false, "areas": [], "all_governorates": false, "period": null },
      "specifications": {},
      "is_new": true, "is_featured": true,
      "mainImage": { "id": 3, "url": "http://localhost:8000/storage/product_images/Exiu….jpg", "is_primary": true }
    },
    {
      "id": 4, "name": "تسريحة", "price": 4200, "description": null,
      "delivery": { "available": false, "areas": [], "all_governorates": false, "period": null },
      "specifications": {}, "is_new": true, "is_featured": false,
      "mainImage": { "id": 5, "url": "…", "is_primary": true }
    }
  ],
  "meta": {
    "path": "http://localhost:8000/api/v1/public/products",
    "per_page": 2,
    "next_cursor": "eyJjcmVhdGVkX2F0IjoiMjAyNi0xMC0yMCAwOToxNTowMCIsImlkIjo0LCJfcG9pbnRzVG9OZXh0SXRlbXMiOnRydWV9",
    "prev_cursor": null,
    "featured_reference_time": 1791490507,
    "total_count": 4,
    "filterable_count": 3,
    "count": 2
  },
  "links": {
    "first": null,
    "last": null,
    "prev": null,
    "next": "http://localhost:8000/api/v1/public/products?limit=2&includes%5B0%5D=mainImage&featured_reference_time=1791490507&cursor=eyJj…"
  }
}
```

**D. 200 (`paginate=0`)**
```json
{ "success": true, "message": "تم جلب المنتجات بنجاح.", "data": [ … ], "meta": { "total_count": 4, "filterable_count": 3, "count": 4 } }
```

**D. 200 (فاضي)**
```json
{ "success": true, "message": "تم جلب المنتجات بنجاح.", "data": [], "meta": { "total_count": 0, "filterable_count": 0, "count": 0 } }
```

**E. 422**
| Field | message |
|---|---|
| `limit` | `يجب ألا يكون عدد العناصر أكبر من 16.` |
| `price_ranges.0.max` | `يجب أن يكون الحد الأقصى للسعر أكبر من أو يساوي 500.` (الرقم = الـ min) |
| `featured_reference_time` | `حقل وقت مرجع التمييز مطلوب عندما يكون cursor موجودًا.` |
| `includes.0` | `إن البيان المضمن المحدد غير صالح.` |

**F.** Infinite scroll: خزّن `links.next` واطلبه لما توصل للآخر؛ لما يبقى `null` خلاص. `meta.total_count` لعرض "X منتج".

**G. `meta.filterable_count`** (كل قوايم المنتجات: Public و Admin والـ Trash والـ nested): عدد المنتجات **اللي ليها سعر معلن (`price > 0`)** من **نفس** مجموعة النتايج اللي بيعدّها `total_count`. الاتنين:
- بيتحسبوا **بعد** البحث وكل الفلاتر (بما فيهم `price_ranges`) و**قبل** الـ pagination — مش عدد الصفحة، ومش بيتأثروا بـ `limit` ولا بالـ cursor (ثابتين طول الـ traversal).
- `total_count` بيعد كل المنتجات (بسعر ومن غير سعر)؛ `filterable_count ≤ total_count`.
- مع فلتر سعر: النتايج نفسها كلها بسعر معلن ⇒ `filterable_count = total_count`.
- استخدامه: مثلاً تعطيل/إخفاء فلتر السعر لو `filterable_count = 0`، أو "Y من X منتج بسعر معلن".
- `count` = عدد العناصر في الصفحة دي (زي ما هو). باقي الـ meta (`per_page`, `next_cursor`, `prev_cursor`, `featured_reference_time`, `total_trashed`) من غير تغيير.

**G.** فلتر/بحث جديد = traversal جديد (من غير cursor) ⇒ reference time جديد.

---

## 2) GET `/api/v1/public/products/{product}`

**B.** Query: `includes[]` (نفس القايمة).

**C.** صفحة المنتج:
```
GET /api/v1/public/products/1?includes[]=supplier&includes[]=category&includes[]=mainImage&includes[]=galleryImages&includes[]=deliveryAreas
```

**D. 200** — `message: "تم جلب تفاصيل المنتج بنجاح."` (شكل الـ Public resource فوق، بالـ includes).

**E.** 404 `غير موجود.` لو المنتج مش موجود **أو** مش مؤهل (مخفي/محذوف/مورده أو تصنيفه مخفي/محذوف). 422 include غلط.

---

## 3) GET `/api/v1/public/products/{product}/similar-products`

**A.** منتجات مؤهلة في **نفس التصنيف** (غير المنتج نفسه).

**B.** `limit`, `paginate`, `cursor`, `featured_reference_time`, `includes[]`. أي فلتر (`search`, `supplier_ids`, `category_ids`, `price_ranges`, `new`, `featured`) **بيتجاهل**.

**D. 200** — `message: "تم جلب المنتجات المشابهة بنجاح."`، collection زي الـ index (فيه `featured_reference_time` في الـ cursor mode).

**E.** 404 `غير موجود.` لو المنتج الأصلي مش مؤهل.

## 4) GET `/api/v1/public/products/{product}/supplier-other-products`

**A.** منتجات مؤهلة من **نفس المورد** لكن **تصنيف مختلف**.

نفس params وسلوك similar. **200** `message: "تم جلب منتجات أخرى للمورد بنجاح."`. 404 لو الأصلي مش مؤهل.

---

## 5) GET `/api/v1/admin/products`

نفس params الـ public. بيشمل المخفي وكل غير المحذوف. الـ resource بشكل Admin. **200** `تم جلب المنتجات بنجاح.` + `featured_reference_time` في cursor mode.

## 6) POST `/api/v1/admin/products`

**B.** `multipart/form-data`.

| Field | Type | Rules |
|---|---|---|
| `name` | string | required, max **50** حرف (`PRODUCT_NAME_MAX_LENGTH`) ⇒ 422 `يجب ألا يكون طول الاسم أكبر من 50 حرفًا.` (مفيش قص تلقائي) |
| `price` | number | **اختياري** (nullable)، 0 .. 99999999.99. مش مبعوت أو فاضي ⇒ منتج من غير سعر معلن (`NULL`). `0` لسه مقبول ومتخزن `0` بس بيتعامل كـ "مالوش سعر معلن" في العرض |
| `supplier_id` | int | required، مورد موجود وغير محذوف (مخفي مسموح) |
| `category_id` | int | required، تصنيف موجود وغير محذوف (Parent أو Child). لو Child وأبوه محذوف ⇒ 422 على `category_id` |
| `description` | string | nullable، max **180** حرف (`PRODUCT_DESCRIPTION_MAX_LENGTH`) ⇒ 422 `يجب ألا يكون طول الوصف أكبر من 180 حرفًا.`، وكمان حد بالـ bytes لعمود TEXT (~64KB) |
| `delivery_available` | boolean | nullable |
| `delivery_from_days` | int | nullable، ≥ 0، **اختياري**. الاتنين مع بعض أو ولا واحد. من غيرهم (أو `null`، أو `0` و `0`) ⇒ المدة "غير محدد" |
| `delivery_to_days` | int | nullable، ≥ `delivery_from_days`. لازم يتبعت مع `delivery_from_days`. لو `delivery_available` مش `1` الأيام بتتجاهل |
| `delivery_areas[]` | int[] | ids من `GET /api/v1/admin/governorates` |
| `base_material` | string | nullable, max 40 |
| `color` | string | nullable, max 40 (نص حر) |
| `size` | string | nullable, max 40 (نص حر) |
| `style_pattern` | string | nullable, max 40 |
| `pieces_count` | string | nullable, max 40 (نص حر، مش رقم) |
| `manufacturing_origin_country` | string | nullable, max 40 |

الـ 40 حرف هو `PRODUCT_SPECIFICATION_VALUE_MAX_LENGTH` وبيتطبق على **قيمة** كل مواصفة من الست (اسم المنتج والوصف ليهم حدودهم: 50 و 180). مفيش قص تلقائي. الحدود الحالية من `GET /api/v1/admin/validation-limits` (`product.name_max_length` و `product.description_max_length` و `product.specification_value_max_length`) — متكتبش الأرقام ثابتة في الفورم.
| `<spec>_visible` | boolean | nullable (default ظاهر) — لكل حقل من الستة: `base_material_visible`, `color_visible`, `size_visible`, `style_pattern_visible`, `pieces_count_visible`, `manufacturing_origin_country_visible` |
| `is_visible` | boolean | nullable — default ظاهر |
| `featured_from` | datetime | nullable، لازم مع `featured_until`. **ISO 8601 بمنطقة زمنية صريحة** (`Z` أو offset)، غير كده 422 |
| `featured_until` | datetime | nullable، ≥ `featured_from` (بتتقارن كلحظة UTC حقيقية). **ISO 8601 بمنطقة زمنية صريحة** |
| `images[i][file]` | file | required — 1..7 صور، كل صورة jpeg/jpg/png/gif/webp ≤ 2048KB |
| `images[i][is_primary]` | boolean | required — **صورة واحدة بالظبط** `1` |

**C. (FormData)**
```js
const fd = new FormData();
fd.append('name', 'دولاب خشب زان 4 ضلفة');
fd.append('price', '18500');
fd.append('supplier_id', '1');
fd.append('category_id', '2');
fd.append('delivery_available', '1');
fd.append('delivery_from_days', '3');
fd.append('delivery_to_days', '7');
fd.append('delivery_areas[]', '1');
fd.append('delivery_areas[]', '2');
fd.append('color', 'بيج / بني / أوف وايت');
fd.append('style_pattern', 'مودرن');
fd.append('style_pattern_visible', '0');
fd.append('images[0][file]', frontFile);
fd.append('images[0][is_primary]', '1');
fd.append('images[1][file]', sideFile);
fd.append('images[1][is_primary]', '0');
// featured (اختياري)
fd.append('featured_from', '2026-10-07T21:00:00Z');   // = 2026-10-08 00:00 بتوقيت +03:00
fd.append('featured_until', '2026-10-15T20:59:59Z');
```
> في multipart ابعت الـ booleans كـ `1`/`0` (مش `"true"`/`"false"`).

**D. 201** — Admin resource فيه دايماً `images`, `supplier`, `category` (+`category.parent` لو Child) و `delivery.areas` (الـ request بتاع المثال C):
```json
{
  "success": true,
  "message": "تم إضافة المنتج بنجاح.",
  "data": {
    "id": 1,
    "name": "دولاب خشب زان 4 ضلفة",
    "price": 18500,
    "description": "دولاب خشب زان طبيعي بتشطيب عالي الجودة",
    "delivery": {
      "available": true,
      "areas": [ { "id": 1, "name": "القاهرة" }, { "id": 2, "name": "الجيزة" } ],
      "all_governorates": false,
      "period": { "from_days": 3, "to_days": 7 }
    },
    "specifications": {
      "base_material": { "value": "خشب زان", "visible": true },
      "color": { "value": "بيج / بني / أوف وايت", "visible": true },
      "size": { "value": "180×200 سم", "visible": true },
      "style_pattern": { "value": "مودرن", "visible": false },
      "pieces_count": { "value": "5 قطع كاملة", "visible": true },
      "manufacturing_origin_country": { "value": "مصر", "visible": true }
    },
    "is_new": true,
    "is_featured": false,
    "images": [
      { "id": 1, "url": "http://localhost:8000/storage/product_images/….jpg", "is_primary": true },
      { "id": 2, "url": "http://localhost:8000/storage/product_images/….jpg", "is_primary": false }
    ],
    "supplier": {
      "id": 1, "manager": "أحمد علي", "name": "معرض النور للأثاث",
      "logo": "http://localhost:8000/storage/suppliers/logos/….png",
      "cover": "http://localhost:8000/storage/suppliers/covers/….jpg",
      "description": "معرض أثاث منزلي", "is_visible": true, "is_verified": true,
      "joined_at": "2026-10-08T20:15:07.000000Z", "membership_years": 0,
      "created_at": "2026-10-08T20:15:07.000000Z", "updated_at": "2026-10-08T20:15:07.000000Z", "deleted_at": null,
      "phone": "01012345678", "whatsapp": "01012345678",
      "products_count": 1, "parent_categories_count": 1
    },
    "category": {
      "id": 2, "name": "دواليب", "image_url": null, "is_visible": true,
      "created_at": "2026-10-08T20:15:07.000000Z", "updated_at": "2026-10-08T20:15:07.000000Z", "deleted_at": null,
      "children_count": 0, "products_count": 1,
      "parent": {
        "id": 1, "name": "غرف نوم", "image_url": "http://localhost:8000/storage/categories/….jpg", "is_visible": true,
        "created_at": "2026-10-08T20:15:07.000000Z", "updated_at": "2026-10-08T20:15:07.000000Z", "deleted_at": null,
        "children_count": 1, "products_count": 1
      }
    },
    "is_visible": true,
    "featured_from": null,
    "featured_until": null,
    "featured_cancelled_at": null,
    "deleted_at": null
  }
}
```

**E. 422 (أمثلة حقيقية)**
| Field | message |
|---|---|
| `images` | `حقل الصور مطلوب.` |
| `images` | `يجب رفع صورة واحدة على الأقل للمنتج.` |
| `images` | `لا يمكن رفع أكثر من 7 صور للمنتج.` |
| `images` | `يجب تحديد صورة رئيسية واحدة فقط من بين الصور المرفوعة.` (صفر أو أكتر من primary) |
| `images.N.file` | `حقل ملف الصورة مطلوب.` / حجم / نوع |
| `supplier_id` | `إن المورد المحدد غير صالح.` |
| `price` | `يجب أن يكون السعر رقمًا.` / `يجب أن يكون السعر على الأقل 0.` |
| `delivery_from_days` / `delivery_to_days` (الناقص منهم) | `يجب تحديد أقل مدة وأقصى مدة للتوصيل معاً، أو تركهما فارغتين (غير محدد).` (اتبعت واحد بس) |
| `delivery_to_days` | `يجب أن يكون أقصى مدة للتوصيل بالأيام أكبر من أو يساوي 5.` (الرقم = `delivery_from_days` المبعوت) |
| `delivery_from_days` / `delivery_to_days` | `يجب أن يكون أقل مدة للتوصيل بالأيام على الأقل 0.` / `يجب أن يكون أقل مدة للتوصيل بالأيام عددًا صحيحًا.` |
| `color` (وأي مواصفة) | `يجب ألا يكون طول اللون أكبر من 40 حرفًا.` |

**F.** الـ UI: 1..7 صور، radio لاختيار الرئيسية، اقفل الزرار لو مفيش primary.

**مدة التوصيل (اختيارية):**

| الطلب (`delivery_available=1`) | `data.delivery.period` |
|---|---|
| من غير `delivery_from_days` / `delivery_to_days` | `{"from_days": 0, "to_days": 0}` ⇒ "غير محدد" |
| `delivery_from_days=0` و `delivery_to_days=0` | `{"from_days": 0, "to_days": 0}` ⇒ "غير محدد" |
| `delivery_from_days=3` و `delivery_to_days=7` | `{"from_days": 3, "to_days": 7}` |
| `delivery_from_days=3` بس | 422 على `delivery_to_days` |
| `delivery_available=0` أو من غيره (+ أي أيام) | `null` — الأيام بتتجاهل |

```js
// "غير محدد": ما تبعتش حقلي الأيام (أو ابعت الاتنين فاضيين)
fd.append('delivery_available', '1');
```
- العرض (React / Flutter): `period === null` ⇒ "التوصيل غير متاح"؛ `period.from_days === 0 && period.to_days === 0` ⇒ "غير محدد"؛ غير كده اعرض المدة.
- فورم الأدمن: لو المدة `0..0` اعرض الحقلين فاضيين. لو بعتّها `0..0` تاني مش مشكلة (معناها برضه "غير محدد").

**G.** لو المورد أو التصنيف مخفي، المنتج بيتعمل بس بيبقى مخفي من الـ public (بيرث الإخفاء) — `is_visible` بيعكس ده.

---

## 7) GET `/api/v1/admin/products/{product}`

**B.** `includes[]`: `supplier`, `category`, `images`, `mainImage`, `galleryImages`, `deliveryAreas`.

**D. 200** `message: "تم جلب تفاصيل المنتج بنجاح."`. من غير includes بيرجع الحقول الأساسية بس (من غير `images`/`mainImage`/`galleryImages`).
```json
// ?includes[]=mainImage&includes[]=galleryImages
{
  "mainImage": { "id": 2, "url": "http://…/storage/product_images/….jpg", "is_primary": true },
  "galleryImages": [ { "id": 6, "url": "…", "is_primary": false } ]
}
```

**E.** 404 `غير موجود.` (بما فيه المحذوف). 422 include غلط.

**F.** شاشة التعديل: `?includes[]=images&includes[]=supplier&includes[]=category&includes[]=deliveryAreas` (`images` فيها كل الصور بـ `is_primary`، أو استخدم `mainImage` + `galleryImages` لو مفصولين أسهل).

---

## 8) PATCH `/api/v1/admin/products/{product}`

**B.** JSON (الصور مش بتتعدل هنا — استخدم endpoints الصور). كل الحقول `sometimes`/nullable:

| Field | omitted | `null` صريح |
|---|---|---|
| `name`, `supplier_id`, `category_id` | مفيش تغيير | ❌ غير مسموح (422) |
| `price` | مفيش تغيير | **يمسح السعر** (`NULL`) ⇒ رد الأدمن `"price": null`، والمفتاح بيختفي من الـ Public والكتالوج. في multipart ابعت `price=` فاضي. ولإضافة سعر لمنتج مالوش سعر ابعت القيمة عادي |
| `description` | مفيش تغيير | **يمسح الوصف** |

`name` (≤ 50) و `description` (≤ 180): قيمة جديدة أو متعدلة لازم تلتزم بالحد؛ قيمة قديمة أطول من الحد لو اتبعتت **زي ما هي بالظبط** بتعدّي (full payload مش بيقع)، ولو اتعدلت ولسه أطول من الحد ⇒ 422.
| spec fields (`color`, …) | مفيش تغيير | **يمسح القيمة**. قيمة جديدة أو متعدلة لازم ≤ 40 حرف؛ قيمة قديمة أطول من 40 لو اتبعتت **زي ما هي بالظبط** بتعدّي (full payload مش بيقع) |
| `<spec>_visible` | مفيش تغيير | — |
| `delivery_available` | مفيش تغيير | — . `false` ⇒ بيمسح المدة والمناطق. `true` من غير أيام على منتج كان التوصيل فيه مقفول ⇒ المدة "غير محدد" (`0..0`) |
| `delivery_from_days` / `delivery_to_days` | مفيش تغيير | `null` للاتنين (أو `0` و `0`) ⇒ "غير محدد". تقدر تبعت واحد بس: التاني بياخد القيمة المتخزنة، و**المدة النهائية** لازم تكون الاتنين أو ولا واحد و `from ≤ to`، غير كده 422. لو التوصيل مش متاح الأيام بتتجاهل |
| `delivery_areas[]` | مفيش تغيير | `[]` ⇒ يمسح المناطق |
| `featured_from` / `featured_until` | مفيش تغيير | `null` للاتنين ⇒ يلغي جدول التمييز. واحد بس null والتاني لا ⇒ 422 `featured` |
| `is_visible` | مفيش تغيير | مفيش تغيير. `false` = يضيف سبب إخفاء مصدره المنتج (زي `hide`)؛ `true` = يشيل سبب الإخفاء اللي مصدره المنتج بس — ⚠️ **مش زي `POST …/show`** (شوف تحت) |

**C.**
```json
{ "price": 19000, "size": "مقاسات متعددة حسب الطلب", "description": null }
```
```json
{ "featured_from": "2026-10-08T07:00:00Z", "featured_until": "2026-10-11T07:00:00Z" }
```

**D. 200** `message: "تم تحديث المنتج بنجاح."` — نفس شكل الـ 201 بتاع الإنشاء بالظبط (Admin resource فيه `images`, `supplier`, `category`, `delivery.areas`) بالقيم الجديدة.

**E. 422**
| Field | message |
|---|---|
| `price` | `يجب أن يكون السعر على الأقل 0.` |
| `delivery_from_days` / `delivery_to_days` (الناقص منهم) | `يجب تحديد أقل مدة وأقصى مدة للتوصيل معاً، أو تركهما فارغتين (غير محدد).` (مثلاً `{"delivery_from_days": null}` والمتخزن `3..7`) |
| `delivery_to_days` | `يجب أن يكون أقصى مدة للتوصيل بالأيام أكبر من أو يساوي 10.` (الرقم = `delivery_from_days` النهائي، مثلاً `{"delivery_from_days": 10}` والمتخزن `3..7`) |
| `color` (وأي مواصفة) | `يجب ألا يكون طول اللون أكبر من 40 حرفًا.` |
| `featured` | `يجب تحديد تاريخ بداية ونهاية فترة التمييز معاً.` |
| `featured_until` | `يجب أن يكون تاريخ نهاية التمييز بعد أو مساوياً لتاريخ البداية.` |
| `featured_from` / `featured_until` (من غير منطقة زمنية أو تاريخ بس) | `يجب أن يكون تاريخ بداية التمييز تاريخًا ووقتًا بصيغة ISO 8601 مع المنطقة الزمنية، مثل 2026-10-16T07:00:00Z أو 2026-10-16T10:00:00+03:00.` |
404 لو المنتج محذوف.

**`is_visible: true` في PATCH vs `POST …/show` (متجرب على الكود الحالي):**

| | PATCH `{ "is_visible": true }` | `POST /api/v1/admin/products/{id}/show` |
|---|---|---|
| بيشيل | سبب الإخفاء اللي مصدره المنتج بس | نفس الحاجة |
| لو المورد / التصنيف / التصنيف الأب مخفي | **200** `تم تحديث المنتج بنجاح.` و **`data.is_visible: false`** (المنتج يفضل مخفي) | **409** مثلاً `لا يمكن إظهار المنتج قبل إظهار المورد التابع له.` + `errors.blocking_dependencies: ["supplier"]` |
| مفيش مانع | بيظهر | بيظهر |

**F.** بعد PATCH فيه `is_visible: true` **اتشيّك على `data.is_visible`**؛ لو لسه `false` اعرض للمستخدم إن فيه حاجة تانية مانعة الظهور، أو اطلب `POST …/show` عشان تاخد السبب في `blocking_dependencies`.

**G.**
- تعديل جدول التمييز بيلغي أي `featured_cancelled_at` قديم (جدول جديد).
- لو المنتج لسه "جديد" وحصل تعديل فعلي ⇒ فترة الـ 72 ساعة بتبدأ من جديد.
- مدة التوصيل اختيارية: `{ "delivery_available": true }` من غير أيام ⇒ `period` = `{"from_days": 0, "to_days": 0}` ("غير محدد").
- `{ "delivery_from_days": null, "delivery_to_days": null }` ⇒ ترجع المدة "غير محدد"؛ و `{ "delivery_from_days": 2, "delivery_to_days": 4 }` ⇒ `{"from_days": 2, "to_days": 4}`.
- بعت المدة `0..0` تاني وهي أصلاً "غير محدد" مش بيعتبر تعديل (فترة "جديد" مش بتبدأ من جديد).
- منتجات قديمة متخزن فيها `0..0` (أو مدة ناقصة / مقلوبة من قبل التحديث ده) بترجع `0..0` ("غير محدد") ومش بتتعدل في الداتابيز لحد ما الأدمن يحدد مدة جديدة.

---

## 9) DELETE `/api/v1/admin/products/{product}` (Soft delete)

**B.** `{ "confirm": true }` (required, accepted).

**D. 200** `message: "تم حذف المنتج بنجاح."` — Admin resource بـ `deleted_at`.

**E.** 422 `errors.confirm: ["حقل التأكيد مطلوب."]`؛ 404.

## 10) GET `/api/v1/admin/products/trashed`

نفس params الـ index. **200** `message: "تم جلب المنتجات المحذوفة بنجاح."`

الترتيب: ⚠️ نفس ترتيب الـ index العادي (المميّز حالياً ← الأحدث **إنشاءً** ← `id`)، **مش** الأحدث حذفاً زي سلة التصنيفات والموردين (`deleted_at` تنازلي).
```json
{ "success": true, "message": "تم جلب المنتجات المحذوفة بنجاح.", "data": [ { "id": 3, "…": "…", "deleted_at": "2026-10-08T20:15:07.000000Z" } ], "meta": { "total_trashed": 1, "total_count": 1, "filterable_count": 1, "count": 1 } }
```

## 11) POST `/api/v1/admin/products/{id}/restore`

**D. 200** `message: "تم استعادة المنتج بنجاح."` — المنتج رجع فعلاً (`data.deleted_at: null`). لو المورد أو التصنيف أو الأب لسه محذوف ⇒ **409** (تحت)، مش 200. بعد النجاح اعمل refetch للسلة و `trashed-counts`.

**E.**
| Status | message (ديناميك) |
|---|---|
| 409 | `لا يمكن استعادة المنتج لأن العناصر التالية محذوفة: المورد.` — القايمة ممكن تبقى `المورد`, `التصنيف` أو `التصنيف الرئيسي` (مفصولة بـ ` و `) |
| 404 | مش في السلة: `غير موجود.` |

## 12) DELETE `/api/v1/admin/products/{id}/force`

**B.** `{ "confirm": true }`. **200** `{ "success": true, "message": "تم الحذف النهائي للمنتج بنجاح.", "data": {} }`. 422 confirm؛ 404.
شغال على منتج نشط أو محذوف.

## 13) GET `/api/v1/admin/products/{id}/delete-impact`

**200** `{ "success": true, "message": "بيانات تأثير الحذف.", "data": { "products_count": 1, "product_images_count": 1 } }`

## 14) POST `/api/v1/admin/products/{id}/hide`

بدون body. **200** — Admin resource من غير relations:
```json
{
  "success": true,
  "message": "تم إخفاء المنتج بنجاح.",
  "data": {
    "id": 3,
    "name": "كومودينو",
    "price": 2500,
    "description": null,
    "delivery": { "available": false, "areas": [], "all_governorates": false, "period": null },
    "specifications": {
      "base_material": { "value": null, "visible": true },
      "color": { "value": null, "visible": true },
      "size": { "value": null, "visible": true },
      "style_pattern": { "value": null, "visible": true },
      "pieces_count": { "value": null, "visible": true },
      "manufacturing_origin_country": { "value": null, "visible": true }
    },
    "is_new": true,
    "is_featured": false,
    "is_visible": false,
    "featured_from": null,
    "featured_until": null,
    "featured_cancelled_at": null,
    "deleted_at": null
  }
}
```
(`destroy`, `restore`, `show`, `cancel-featured` بيرجّعوا نفس الشكل ده — `destroy` بـ `deleted_at` مليان.)

## 15) POST `/api/v1/admin/products/{id}/show`

**200** `message: "تم إظهار المنتج بنجاح."`.
**409**
```json
{ "success": false, "message": "لا يمكن إظهار المنتج قبل إظهار المورد التابع له.", "errors": { "blocking_dependencies": ["supplier"] } }
```
الـ dependencies الممكنة: `supplier`, `category`, `parent_category` (الرسالة بتجمعهم بـ ` و`).

## 16) POST `/api/v1/admin/products/{id}/cancel-featured`

**A.** إنهاء التمييز بدري.

**D.**
- 200 `تم إلغاء تمييز المنتج بنجاح.` — `featured_cancelled_at` اتملى و `is_featured: false`.
- 200 `المنتج ملغى تمييزه مسبقاً.` — لو متلغي قبل كده (idempotent).

**E. 422 (`errors.featured`)**
- `المنتج غير مميز أو لا يملك فترة تمييز مكتملة.`
- `لا يمكن إلغاء تمييز منتج انتهت فترة تمييزه.`

**G.** إعادة التمييز = PATCH بجدول جديد.

---

## الصور

القواعد: 1..7 صور، **صورة رئيسية واحدة بالظبط** دايماً. مفيش ترتيب (reorder) — عشان تغيّر ترتيب: احذف وارفع تاني. كل الـ endpoints دي بترجع Admin ProductResource فيه `images` محدثة.

### 17) POST `/api/v1/admin/products/{id}/images`

multipart: `image` (file, required, ≤ 2048KB). الصورة الجديدة **مش** رئيسية.
- **201** `تم إضافة الصورة بنجاح.`
- 422 `errors.image: ["المنتج يحتوي بالفعل على الحد الأقصى من الصور وهو 7."]`
- 422 نوع/حجم: `["يجب أن يكون الصورة ملفًا من نوع: jpeg, jpg, png, gif, webp.", "يجب أن يكون الصورة صورة."]`

### 18) DELETE `/api/v1/admin/products/{id}/images/{image}`

- **200** `تم حذف الصورة بنجاح.`
- 422 `errors.image: ["لا يمكن حذف الصورة الرئيسية. قم بتعيين صورة أخرى كرئيسية أولاً."]`
- 422 `errors.image: ["لا يمكن حذف الصورة الوحيدة للمنتج."]`
- 404 صورة مش تبع المنتج.

### 19) PATCH `/api/v1/admin/products/{product}/images/{image}/set-primary`

بدون body.
- **200** `تم تعيين الصورة كصورة رئيسية بنجاح.`
- **200** `الصورة هي الصورة الرئيسية بالفعل.` (لو هي أصلاً رئيسية)

### 20) POST `/api/v1/admin/products/{product}/images/change-primary`

multipart: `image` (file). **بيستبدل ملف الصورة الرئيسية الحالية** بصورة جديدة (عدد الصور مبيزدش).
- **200** `تم تغيير الصورة الرئيسية بنجاح.`
- 404 `المنتج لا يحتوي على صورة رئيسية لتغييرها.`
- 422 ملف غلط.

> ⚠️ لاحظ عدم الاتساق في الـ path params: `{id}` في add/delete و `{product}` في set/change-primary — نفس القيمة (id المنتج).
