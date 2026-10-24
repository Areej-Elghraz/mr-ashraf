# 05 — Platform Content + Admin Utilities (23 endpoint)

| # | Method | Path | Auth |
|---|---|---|---|
| 1 | GET | `/api/v1/public/platform/about` | none |
| 2 | GET | `/api/v1/public/platform/contact-information` | none |
| 3 | GET | `/api/v1/public/platform/statistics` | none |
| 4 | GET | `/api/v1/public/platform/social-links` | none |
| 5 | GET | `/api/v1/public/platform/app-links` | none |
| 6 | GET | `/api/v1/public/platform/faqs` | none |
| 7 | GET | `/api/v1/admin/platform/about` | access |
| 8 | PATCH | `/api/v1/admin/platform/about` | access |
| 9 | GET | `/api/v1/admin/platform/contact-information` | access |
| 10 | PUT | `/api/v1/admin/platform/contact-information` | access |
| 11 | GET | `/api/v1/admin/platform/social-links` | access |
| 12 | PUT | `/api/v1/admin/platform/social-links/{social_link}` | access |
| 13 | GET | `/api/v1/admin/platform/app-links` | access |
| 14 | PUT | `/api/v1/admin/platform/app-links/{app_link}` | access |
| 15 | GET | `/api/v1/admin/platform/faqs` | access |
| 16 | POST | `/api/v1/admin/platform/faqs` | access |
| 17 | GET | `/api/v1/admin/platform/faqs/{faq}` | access |
| 18 | PUT/PATCH | `/api/v1/admin/platform/faqs/{faq}` | access |
| 19 | DELETE | `/api/v1/admin/platform/faqs/{faq}` | access |
| 20 | GET | `/api/v1/admin/dashboard/statistics` | access |
| 21 | GET | `/api/v1/admin/governorates` | access |
| 22 | GET | `/api/v1/admin/trashed-counts` | access |
| 23 | GET | `/api/v1/admin/validation-limits` | access |

> الـ Hero في [06-hero.md](06-hero.md).
> الـ public endpoints (1–6) بتتحسب من رصيد الـ public API: 120 طلب/دقيقة لكل IP ([08](08-errors-and-shared-rules.md#rate_limits)). اعمل cache للمحتوى الثابت (contact / social / app links).
> كل الـ endpoints دي **مش paginated** — `data` object أو array مباشرة، **مفيش `meta`/`links`**.

---

## About

### 1) GET `/api/v1/public/platform/about`

**200**
```json
{
  "success": true,
  "message": "تم جلب البيانات بنجاح.",
  "data": { "name": "م. أشرف", "bio": "نبذة عن المنصة", "image": "http://localhost:8000/storage/about/hWh9….jpg", "years_of_experience": 16 }
}
```
قبل ما الأدمن يملاها: كل القيم `null` (بما فيها `years_of_experience`) — **مش 404**.

### 7) GET `/api/v1/admin/platform/about`

**200** `message: "تم جلب بيانات حول المنصة بنجاح."`
```json
{ "name": null, "bio": null, "image": null, "experience_start_year": null }
```
⚠️ الأدمن بيشوف `experience_start_year` (سنة) والـ public بيشوف `years_of_experience` (محسوب).

### 8) PATCH `/api/v1/admin/platform/about`

**B.** JSON، أو `POST` + `_method=PATCH` multipart لو فيه صورة.

| Field | Rules |
|---|---|
| `name` | nullable, string, max 255 |
| `bio` | nullable, string, **max 5000** (جديد؛ `validation-limits` ⇒ `about.bio_max_length`). نبذة قديمة أطول بتعدّي لو اتبعتت زي ما هي بالظبط |
| `image` | **required لو مفيش صورة محفوظة** (يعني أول مرة)، بعد كده اختياري. ≤ 2048KB |
| `experience_start_year` | nullable, integer, 1900 .. السنة الحالية |

- الحقول اللي مش مبعوتة متتغيرش؛ `null` صريح بيمسح القيمة (name/bio/year).

**D. 200** `message: "تم تحديث البيانات بنجاح."` + `{name, bio, image, experience_start_year}`.

**E.**
- 422 `errors.image: ["حقل الصورة مطلوب."]` (أول مرة من غير صورة).
- 422 `errors.experience_start_year: ["يجب أن يكون سنة بدء الخبرة على الأقل 1900."]`.

---

## Contact information

### 2) GET `/api/v1/public/platform/contact-information` / 9) GET admin

**200** `message: "تم جلب معلومات الاتصال بنجاح."` — نفس الشكل للاتنين:
```json
{ "id": 1, "phone": "01000000000", "whatsapp": "01000000000", "email": "info@example.com", "location": "مصر، دمياط، السنانية" }
```
قبل الإعداد: `{ "id": 1, "phone": null, "whatsapp": null, "email": null, "location": null }`.

- `location` = **نص واحد حر** (max 500). مفيش `country`/`city`/`place` منفصلين.

### 10) PUT `/api/v1/admin/platform/contact-information`

JSON:
| Field | Rules |
|---|---|
| `phone` | nullable، أرقام إنجليزية `0-9` بس مع `+` اختيارية في الأول، **max 20 حرف والـ `+` بتتحسب** (`PHONE_MAX_LENGTH`). `null` / `""` ⇒ يتمسح. رقم قديم متخزن بشكل مختلف لو اتبعت زي ما هو بيعدّي |
| `whatsapp` | نفس قاعدة `phone` |
| `email` | nullable, email, max 255 |
| `location` | nullable, string, max 500 |

- ⚠️ رغم إنه PUT، **الحقول اللي مش مبعوتة متتغيرش**؛ `null` صريح بيمسحها. ابعت الفورم كله عشان تبقى في الأمان.

**200** `تم تحديث معلومات الاتصال بنجاح.`

**422**
```json
{ "errors": { "email": ["يجب أن يكون البريد الإلكتروني عنوان بريد إلكتروني صحيح."], "location": ["يجب ألا يكون طول الموقع أكبر من 500 حرفًا."] } }
```

---

## Social links (Facebook / X / Instagram — ثابتين)

### 4) GET `/api/v1/public/platform/social-links`

**200** `تم جلب روابط التواصل الاجتماعي بنجاح.`
```json
[ { "platform": "facebook", "url": "https://facebook.com/mrashraf" }, { "platform": "instagram", "url": null } ]
```
- المخفي (`is_visible=false`) **مش بيرجع**.
- ⚠️ الظاهر اللي `url: null` **بيرجع** — الفرونت لازم يخفي الأيقونة لو `url` null.
- قيم `platform`: `facebook`, `x`, `instagram`.

### 11) GET `/api/v1/admin/platform/social-links`

**200** — كل التلاتة:
```json
[ { "id": 1, "platform": "facebook", "url": null, "is_visible": true }, { "id": 2, "platform": "x", "url": null, "is_visible": true }, { "id": 3, "platform": "instagram", "url": null, "is_visible": true } ]
```

### 12) PUT `/api/v1/admin/platform/social-links/{social_link}`

`{social_link}` = الـ `id` من القايمة.

| Field | Rules |
|---|---|
| `url` | nullable, url صحيح, max 255 |
| `is_visible` | **required**, boolean |

```json
{ "url": "https://facebook.com/mrashraf", "is_visible": true }
```
**200** `تم تحديث رابط التواصل الاجتماعي بنجاح.` + `{id, platform, url, is_visible}`.
**422** `errors.url: ["يجب أن يكون الرابط رابطًا صحيحًا."]`، `errors.is_visible: ["حقل حالة الظهور مطلوب."]`. **404** id غلط.
مفيش إضافة/حذف/ترتيب.

---

## App links (android / ios — ثابتين)

### 5) GET public — **200** `تم جلب روابط التطبيق بنجاح.`
```json
[ { "platform": "android", "url": "https://play.google.com/store/apps/details?id=com.example" }, { "platform": "ios", "url": null } ]
```
نفس قواعد social links (المخفي مش بيرجع؛ `url: null` ممكن).

### 13) GET admin — `[{ "id", "platform", "url", "is_visible" }]`.

### 14) PUT `/api/v1/admin/platform/app-links/{app_link}`

نفس body الـ social (`url` nullable url max 255، `is_visible` required boolean). **200** `تم تحديث رابط التطبيق بنجاح.`.

---

## FAQs

### 6) GET `/api/v1/public/platform/faqs`

**200** `تم جلب الأسئلة الشائعة بنجاح.` — الظاهر بس، من غير `is_visible`:
```json
[ { "id": 1, "question": "هل يوجد توصيل؟", "answer": "نعم، لكل المحافظات." } ]
```
فاضي ⇒ `"data": []`. مفيش pagination ولا ترتيب مخصص (مفيش sort_order).

### 15) GET `/api/v1/admin/platform/faqs` — كلهم + `is_visible`.

### 16) POST `/api/v1/admin/platform/faqs`

| Field | Rules |
|---|---|
| `question` | required, string, max 255 |
| `answer` | required, string, **max 2000** (جديد؛ `validation-limits` ⇒ `faq.answer_max_length`) |
| `is_visible` | boolean (default ظاهر) |

**201** `تم إنشاء السؤال الشائع بنجاح.` + `{id, question, answer, is_visible}`.
**422** `{ "question": ["حقل السؤال مطلوب."], "answer": ["حقل الإجابة مطلوب."] }`.

### 17) GET `/api/v1/admin/platform/faqs/{faq}` — **200** `تم جلب السؤال الشائع بنجاح.`؛ 404 `غير موجود.`.

### 18) PATCH `/api/v1/admin/platform/faqs/{faq}` — نفس الحقول بـ `sometimes` (ابعت اللي اتغير بس)، ونفس الحدود (`answer` max 2000؛ إجابة قديمة أطول بتعدّي لو اتبعتت زي ما هي بالظبط، وأي تعديل لازم يلتزم بالحد ⇒ 422 على `answer`). **200** `تم تحديث السؤال الشائع بنجاح.`.

### 19) DELETE `/api/v1/admin/platform/faqs/{faq}` — حذف **نهائي** (مفيش سلة، مفيش `confirm`). **200** `{ "success": true, "message": "تم حذف السؤال الشائع بنجاح.", "data": {} }`.

---

## Statistics

### 3) GET `/api/v1/public/platform/statistics`

**200** `تم جلب الإحصائيات بنجاح.`
```json
{ "years_of_experience": 0, "products_count": 0, "categories_count": 0, "suppliers_count": 0 }
```
- ⚠️ `years_of_experience` هنا **`0`** لو سنة البداية مش متسجلة، بينما في `about` بيرجع **`null`**.
- الأرقام = اللي **الزائر يقدر يشوفه فعلاً** (نفس قواعد الإتاحة بتاعة الـ public listings):

  | Field | بيعد | مش بيعد |
  |---|---|---|
  | `products_count` | المنتجات المؤهلة للعرض العام (نفس `GET /public/products`): المنتج ظاهر + مورده ظاهر + تصنيفه ظاهر + الأب ظاهر لو التصنيف فرعي، والكل غير محذوف | المخفي، المحذوف، أو اللي مورده/تصنيفه/أبوه مخفي أو محذوف |
  | `categories_count` | التصنيفات الظاهرة **اللي فيها منتجات**: الرئيسية **و** الفرعية (نفس `meta.total_count` بتاع `GET /public/categories`). الفرعي لازم أبوه يكون ظاهر وغير محذوف؛ الرئيسي بيتعد لو فيه منتج عليه أو على أي ابن | المخفي، المحذوف، الفاضي، والفرعي اللي أبوه مخفي/محذوف |
  | `suppliers_count` | **كل** الموردين الظاهرين (نفس `GET /public/suppliers`) — **حتى اللي مالوش منتجات**. التوثيق (`is_verified`) مش شرط | المخفي والمحذوف |

  يعني الأرقام دي بتساوي `meta.total_count` بتاع `GET /public/products|categories|suppliers?paginate=0` من غير فلاتر.
- `years_of_experience` = السنة الحالية − `experience_start_year`.

### 20) GET `/api/v1/admin/dashboard/statistics`

**200** `تم جلب إحصائيات لوحة التحكم بنجاح.`
```json
{
  "total_products": 4,
  "featured_products": 1,
  "new_products": 4,
  "total_suppliers": 2,
  "verified_suppliers": 1,
  "total_categories": 3,
  "total_parent_categories": 2,
  "total_child_categories": 1,
  "top_growing_categories": { "id": 1, "name": "غرف نوم", "effective_products_count": 4 }
}
```
- ⚠️ `top_growing_categories` رغم إن اسمه جمع، هو **object واحد أو `null`** (مش array).

---

## 21) GET `/api/v1/admin/governorates`

**200** `تم جلب المحافظات بنجاح.`
```json
[ { "id": 1, "name": "القاهرة" }, { "id": 2, "name": "الجيزة" } ]
```
القايمة كاملة (مش paginated). استخدم الـ ids في `delivery_areas[]` بتاع المنتجات. **Admin بس** — الـ public بيشوف المحافظات جوه `delivery.areas` بتاع المنتج.

## 22) GET `/api/v1/admin/trashed-counts`

**200** `تم جلب إحصائيات المحذوفات بنجاح.`
```json
{ "products": 0, "suppliers": 0, "categories": 0 }
```
للـ badges على تابات سلة المحذوفات.

## 23) GET `/api/v1/admin/validation-limits`

**200** `تم جلب حدود الإدخال بنجاح.` — نفس الحدود اللي الـ backend بيتحقق بيها (من الـ config، مش أرقام ثابتة). استخدمها للـ `maxlength` وعدّاد الحروف في الفورمز بدل ما تكتب الأرقام في الفرونت.
```json
{
  "product":  { "name_max_length": 50,
                "description_max_length": 180,
                "specification_value_max_length": 40,
                "specification_fields": ["base_material", "color", "size", "style_pattern", "pieces_count", "manufacturing_origin_country"],
                "images_max_count": 7, "images_min_count": 1,
                "price_min": 0, "price_max": 99999999.99 },
  "category": { "name_max_length": 20 },
  "supplier": { "name_max_length": 50, "description_max_length": 180, "manager_max_length": 255, "catalog_cover_required": false },
  "hero":     { "title_max_length": 30, "description_max_length": 70 },
  "faq":      { "question_max_length": 255, "answer_max_length": 2000 },
  "about":    { "name_max_length": 255, "bio_max_length": 5000,
                "experience_start_year_min": 1900, "experience_start_year_max": 2026 },
  "contact":  { "email_max_length": 255, "location_max_length": 500 },
  "links":    { "url_max_length": 255 },
  "auth":     { "password_min_length": 8, "otp_length": 6 },
  "collections": { "limit": { "min": 1, "default": 4, "max": 16 },
                   "preview_limit": { "min": 1, "default": 4, "max": 16,
                     "parameters": { "supplier": ["categories_limit", "products_limit"],
                                     "category": ["children_limit", "products_limit"] } },
                   "search_max_length": 100,
                   "filter_array_max_items": 50,
                   "filter_arrays": { "product": ["supplier_ids", "category_ids", "price_ranges"],
                                      "supplier": ["category_ids"] },
                   "price_range_min": 0 },
  "phone":    { "max_length": 20, "max_length_includes_plus": true,
                "allowed": "ascii_digits_optional_leading_plus", "pattern": "^\\+?[0-9]+$" },
  "images":   { "max_size_kb": 2048, "mimes": ["jpeg", "jpg", "png", "gif", "webp"],
                "max_width": 6000, "max_height": 6000, "max_pixels": 16000000, "max_megapixels": 16,
                "color": { "supported": ["rgb", "grayscale", "transparency"], "rejected": ["cmyk"], "icc_profile_max_kb": 128 },
                "recommendations": { "enforced": false, "max_side": 2560,
                  "by_type": { "product_image":          { "min_width": 812,  "min_height": 920 },
                               "supplier_logo":          { "min_width": 240,  "min_height": 240 },
                               "supplier_catalog_cover": { "min_width": 1588, "min_height": 2246 },
                               "category_image":         { "min_width": 1588, "min_height": 2246 } } } }
}
```
- الحدود بتتعد بـ **Unicode code points** (زي `max:` في Laravel، اللي بيستخدم `mb_strlen`)، مش bytes ومش الحروف اللي بتظهر على الشاشة. يعني:
  - الحرف العربي من غير تشكيل = 1، بس كل علامة تشكيل بتتعد لوحدها: `مُحَمَّد` = **8** مش 4.
  - `لا` = 2 (لام + ألف).
  - emoji كتير بتتعد أكتر من 1: `👍🏽` = 2، `🇪🇬` = 2، `👨‍👩‍👧` = 5.
- **العدّ في الفرونت عشان يطابق الـ backend:** `[...value].length` (أو `Array.from(value).length`) بيعدّ code points. اتجرب على كل الأمثلة اللي فوق وطلع نفس أرقام الـ backend.
  - ⚠️ متستخدمش `value.length` لوحده: بيعدّ UTF-16 units، فالـ emoji بيتحسب أكتر من الـ backend (`👍🏽`.length = 4).
  - ⚠️ و `maxlength` في HTML بيعدّ UTF-16 units برضه، فهيمنع قيم الـ backend بيقبلها. استخدم عدّاد بـ `[...value].length` بدله أو جنبه.
  - ⚠️ `Intl.Segmenter` (الحروف الظاهرة) **مش** نفس عدّ الـ backend.
  - ابعت النص زي ما المستخدم كتبه، من غير `normalize()`. الـ NFC والـ NFD بيغيّروا عدد الـ code points (`é` ممكن تبقى 1 أو 2).
- `specification_value_max_length` على **قيمة** كل مواصفة من الست، و `category.name_max_length` على اسم الـ Parent والـ Child، و `product.name_max_length` / `product.description_max_length` / `supplier.name_max_length` على اسم المنتج ووصفه واسم المورد.
- `phone` = قاعدة واحدة لتليفون الأدمن، وتليفون وواتساب المورد، وتليفون وواتساب المنصة. `max_length` **عدد حروف** (الـ `+` منهم)، و `pattern` قاعدة الشكل لوحدها (أرقام ASCII بس، و `+` واحدة في الأول اختيارية، ومفيش حد أدنى). الأرقام العربي (`٠١٢`) والمسافات والشرط مرفوضة — الفرونت ممكن يمنعها في الفورم، والـ backend مش بيحوّل حاجة.
- **الداشبورد:** فورمات المنتج والمورد لازم تقرا الحدود دي من الـ endpoint (مش أرقام ثابتة زي 255 القديمة)؛ الحقول الجديدة إضافة بس، وكل الحقول القديمة زي ما هي.
- **مفاتيح جديدة (إضافة بس):** `product.images_min_count` / `price_min` / `price_max` (السعر: رقم من 0 لـ 99,999,999.99)، `supplier.manager_max_length`، `faq` (السؤال 255، **الإجابة 2000 — حد جديد**)، `about` (الاسم 255، **النبذة 5000 — حد جديد**، سنة بداية الخبرة من 1900 للسنة الحالية)، `contact` (الإيميل 255، المكان 500)، `links.url_max_length` (روابط السوشيال والتطبيقات)، `auth.password_min_length` (8 لتغيير/استعادة كلمة السر؛ الـ login بيقبل 6 عشان كلمات السر القديمة) و `auth.otp_length` (6 أرقام).
- `about.experience_start_year_max` = السنة الحالية (بتتغير كل سنة)، فاقراها من الـ endpoint.
- **`collections` (جديد، إضافة بس):** حدود الـ query params بتاعة كل الـ collections (الأدمن والعام والـ nested؛ `App\Support\LimitPolicy`):
  - `limit`: `limit` بين `min` و`max`. من غير `limit` بيرجع `default` عنصر. ونفس الحد بيتطبق على `paginate=0`.
  - `preview_limit`: حدود `<relation>_limit` للـ previews اللي جوه `includes[]`، وأسماء الـ params لكل كيان في `parameters`.
  - `search_max_length`: أقصى طول لـ `search` بعدّ code points.
  - `filter_array_max_items`: أقصى عدد عناصر لكل array في `filter_arrays`. مثلاً `category_ids[]` في المنتجات والموردين.
  - `price_range_min`: أقل قيمة لـ `price_ranges[n][min]` و`[max]`، ولازم `max` ≥ `min`.
  - أي قيمة برّه الحدود ⇒ **422** على اسم الـ param.
- **`images` (جديد، إضافة بس):** `max_width` / `max_height` / `max_pixels` (و`max_megapixels`) و`color` **حدود متطبقة** على كل رفع (422 لو اتعدّت) — التفاصيل في [08 §7](08-errors-and-shared-rules.md). `recommendations` **معلومة بس** (`enforced: false`): `max_side` مقاس مقترح تصغّر عليه قبل الرفع، و`by_type` أقل مقاس الكتالوج بيستخدمه من غير تكبير (محسوب من مقاسات صفحات الكتالوج الفعلية)؛ صورة أصغر بتترفع عادي بس ممكن تبان أقل حدة في الكتالوج. صور الموقع اللي مالهاش مكان في الكتالوج (غلاف المورد، الـ Hero، عن المنصة) مالهاش مقاس مقترح.
- قيم قديمة أطول من الحد ممكن تكون موجودة: في التعديل لو اتبعتت زي ما هي بالظبط بتعدّي، وأي قيمة جديدة أو متعدلة لازم تلتزم بالحد (422 بالعربي على الحقل). متقصّش القيم القديمة في الفرونت.
- 401 من غير token، 403 لو الـ token مش `access`.
