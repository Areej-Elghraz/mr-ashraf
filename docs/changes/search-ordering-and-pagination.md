# الترتيب والبحث والـ Pagination

> كل اللي هنا مأخوذ من الكود الحالي (`applyIndexSort` في `Product` و`Supplier` و`Category`، و`App\Support\SearchRelevance`، و`App\Traits\PaginatesCollections`). الـ contract الكامل للفرونت في `docs/frontend-api/02`–`04` و`08`.
>
> **Commits:** `c50b8b9` (الترتيب العام، الـ relevance، الـ cursor guard)، `3b8b419` (ترتيب الأدمن وبحثه)، `759a331` (ترتيب الموردين العام + `verified`)، `450babf` (`new=1`)، `b5f0326` / `a768a3c` (الأقسام الفاضية)، `eb781a9` (أداء الأقسام).

## 1. ترتيب كل collection (الأعمدة والاتجاه بالظبط)

| Collection | من غير `search` | مع `search` |
|---|---|---|
| **منتجات عامة**: `public/products` بكل الفلاتر، و`public/suppliers/{id}/products`، و`similar-products`، و`supplier-other-products`، و`products` preview جوه المورد والقسم | `created_at` DESC ثم `id` DESC | `search_relevance` DESC، ثم `created_at` DESC، ثم `id` DESC |
| **منتجات الأدمن**: `admin/products`، و`new=1`، والـ previews | `created_at` DESC ثم `id` DESC | relevance، ثم نفس الترتيب |
| **سلة المنتجات** (`admin/products/trashed`) | `deleted_at` DESC ثم `id` DESC | relevance، ثم نفس الترتيب |
| **موردين عامة** (`public/suppliers`) | `products_count` DESC (المنتجات **المؤهلة للعامة**)، ثم `created_at` DESC، ثم `id` DESC | relevance، ثم نفس الترتيب |
| **موردين الأدمن** / السلة | `created_at` DESC / `deleted_at` DESC، ثم `id` DESC | relevance، ثم نفس الترتيب |
| **أقسام عامة**: `public/categories`، و`/{id}/children`، و`public/suppliers/{id}/categories` | `effective_products_count` DESC (منتجات القسم + منتجات فروعه المؤهلة)، ثم `id` DESC | relevance، ثم نفس الترتيب |
| **أقسام الأدمن**: index، و`/children`، و`children` include / السلة | `created_at` DESC / `deleted_at` DESC، ثم `id` DESC | relevance، ثم نفس الترتيب |
| **الإشعارات** (`public/notifications`) | `published_seq` DESC (الأحدث نشراً) | — |
| **FAQ** | الأدمن: `created_at` DESC ثم `id` DESC. **العام: `id` ASC** | — |
| روابط السوشيال، وروابط التطبيق، والمحافظات | `id` ASC | — |
| **الكتالوج PDF** | ترتيبه الخاص (`CatalogSnapshotLoader`)، ومش متأثر باللي فوق | — |

- **المنتجات المميزة:**
  - **ما بقتش أول القايمة** في أي collection، لا عامة ولا أدمن. (قبل الـ commits دي، الكود على `bb40c28` كان `orderByDesc('current_featured_sort')` الأول.)
  - `featured=1` بيفلتر المميز بس، و`is_featured` بيرجع زي ما هو، و`featured_reference_time` لسه بيثبّت تعريف "مميز" على مدار الصفحات.
- **التعادل والـ determinism:**
  - كل ترتيب آخره **`id` DESC**، والـ `id` فريد، فالترتيب **deterministic** دايماً، حتى لو الـ relevance والعدد والتاريخ متساويين.
  - الأعمدة المحسوبة (`search_relevance`، و`products_count`، و`effective_products_count`) بتتحسب جوه subquery (`fromSub`)، فالـ cursor بيستخدم أعمدة حقيقية.
- **قبل وبعد** (من `git show bb40c28`):
  - **الموردين العام:** كان `is_verified` DESC الأول. دلوقتي التوثيق **مش جزء من الترتيب**.
  - **أقسام الأدمن:** كانت `id` ASC. دلوقتي الأحدث الأول.

## 2. البحث وترتيب "الأقرب"

- **المطابقة:** `LIKE '%term%'` مع escape للحروف `%` و`_` و`!` (`LikeSearch`، بـ `ESCAPE '!'`)، وبتعتمد على collation العمود (`utf8mb4_unicode_ci` على MariaDB). مفيش tokenization ولا full-text.
- **الترتيب:** الـ relevance بيرتب **الصفوف اللي طابقت بس** (مش بيضيف ولا يشيل نتايج). `SearchRelevance::expression` بيبني `CASE WHEN … THEN n … ELSE 1 END`:

  | الكيان | أعلى ⇐ أقل |
  |---|---|
  | منتج | اسم مطابق تماماً (7) > الاسم بيبدأ بالكلمة (6) > الاسم فيه الكلمة (5) > اسم القسم المرتبط (4) > اسم القسم الرئيسي (3) > اسم المورد (2) > اسم مسؤول المورد (1) |
  | مورد | اسم مطابق (5) > بيبدأ بالكلمة (4) > فيه الكلمة (3) > المسؤول (2) > باقي المطابقات عن طريق أقسام منتجاته (1) |
  | قسم | اسم مطابق (4) > بيبدأ بالكلمة (3) > فيه الكلمة (2) > باقي المطابقات (1) |

- **حقول البحث:**
  - **المنتج:** الاسم، واسم المورد، والمسؤول، واسم القسم، والقسم الرئيسي. **مش في الوصف.**
  - **المورد:** الاسم، والمسؤول، وأسماء أقسام منتجاته.
  - **القسم:** اسمه، واسم الأب أو الفرع.
- **"Did you mean?":** **NOT IMPLEMENTED** ومش مخطط له (البحث الحالي اتعتمد زي ما هو يوم 2026-10-24). مفيش أي اقتراحات ولا levenshtein ولا soundex في `app/` (اتأكدت بالـ grep).
- **مثال:** بحث `سرير`:
  - منتج اسمه `سرير` (7) بيطلع قبل `سرير كابيتونيه` (6)، وده قبل `طقم سرير` (5)، وده قبل منتج اسمه `تسريحة` بس قسمه `سراير` (4)؛
  - ولو اتنين بنفس الدرجة: الأحدث `created_at`، وبعدين الأكبر `id`.
- **مثال موردين من غير بحث:** مورد عنده 12 منتج ظاهر بيطلع قبل مورد عنده 3، حتى لو التاني موثّق أو أحدث. والمنتجات المخفية أو المحذوفة أو اللي قسمها مخفي **ما بتتحسبش**.

### 2.1 الـ endpoints الصح للبحث (بدل `/public/search`)
**`GET /api/v1/public/search` مش موجود** في الـ API، وهيرجع **404** (`غير موجود.`). القرار: **ما فيش endpoint جديد.** البحث هو param اسمه `search` على collections الموجودة. صفحة "نتايج البحث" الموحدة بتنادي الـ 3 دول **مع بعض** (بالتوازي) بنفس الكلمة:

| الغرض | الطلب | الـ params المدعومة مع `search` | الـ `message` |
|---|---|---|---|
| المنتجات | `GET /api/v1/public/products?search=…` | `limit`، `paginate`، `cursor` + `featured_reference_time`، `includes[]` (`supplier`، `category`، `images`، `mainImage`، `galleryImages`، `deliveryAreas`)، `category_ids[]`، `supplier_ids[]`، `price_ranges[n][min/max]`، `featured`، `new` | `تم جلب المنتجات بنجاح.` |
| الموردين | `GET /api/v1/public/suppliers?search=…` | `limit`، `paginate`، `cursor`، `includes[]` (`categories`، `products`) + `categories_limit` / `products_limit`، `category_ids[]`، `verified` | `تم جلب الموردين بنجاح.` |
| الأقسام | `GET /api/v1/public/categories?search=…` | `limit`، `paginate`، `cursor`، `includes[]` (`children`، `parent`، `products`) + `children_limit` / `products_limit`، `parent_only`، `parent_id` | `تم جلب التصنيفات بنجاح.` |
| منتجات مورد معين | `GET /api/v1/public/suppliers/{id}/products?search=…` | نفس params المنتجات (المورد بيتحدد من الـ URL) | `تم جلب المنتجات بنجاح.` |

**مثال:**
```http
GET /api/v1/public/products?search=سرير&limit=8&includes[]=mainImage
GET /api/v1/public/suppliers?search=سرير&limit=4
GET /api/v1/public/categories?search=سرير&limit=4
```
```json
{ "success": true, "message": "تم جلب المنتجات بنجاح.",
  "data": [ { "id": 12, "name": "سرير كابيتونيه", "…": "…" } ],
  "meta": { "per_page": 8, "next_cursor": "eyJ…", "prev_cursor": null,
            "featured_reference_time": 1792802913, "total_count": 37, "count": 8 },
  "links": { "next": "…/public/products?search=…&limit=8&…&cursor=eyJ…" } }
```
- **الترتيب:** بالأقرب ([الجدول اللي فوق](#2-البحث-وترتيب-الأقرب)) وبعدين ترتيب الـ collection العادي. `search_relevance` **مش بيرجع** في الـ response.
- **الصفحة الجاية:** `links.next` زي ما هو. لو غيّرت الكلمة، ابدأ traversal جديد من غير `cursor`. لو شغّلت البحث أو شيلته على نفس الـ cursor ⇒ `INVALID_CURSOR`.
- **الحدود:**
  - `search` أقصاه **100** code point، وأكتر ⇒ 422 على `search`.
  - الكلمة الفاضية (`search=`) = من غير بحث.
  - مفيش حد أدنى للطول.
  - الحدود دي بترجع في `GET admin/validation-limits` ⇒ `collections` ([validation-and-limits](validation-and-limits.md#4-get-apiv1adminvalidation-limits-admin-access-token)).
- **حد الطلبات:** الـ 3 طلبات بيتحسبوا من نفس رصيد `public-api` (120 في الدقيقة لكل IP). يُستحسن debounce (مثلاً 300–500ms) في البحث وانت بتكتب.
- **الأدمن:** نفس الـ param على `admin/products`، و`admin/suppliers`، و`admin/categories` (والسلة)، وبنفس درجات الأقرب.

## 3. الأقسام الفاضية والفلاتر

- **الأقسام الفاضية:** IMPLEMENTED AND VERIFIED (`Category::scopeWithPublicProducts`، `PublicEmptyCategoryTest`).
  - القسم الفرعي العام بيظهر لو فيه منتج مؤهل واحد على الأقل مربوط بيه مباشرة.
  - القسم الرئيسي بيظهر لو فيه منتج مؤهل عليه أو على فرع مباشر.
  - ده بيتطبق على القوائم والـ children والـ include والبحث والإحصائيات.
  - **عرض قسم فاضي ⇒ 404** (`القسم غير متاح.`).
  - **مش بيتطبق على:** الأدمن، والسلة، والقسم المرتبط بالمنتج.
- **فلتر `verified` للموردين:** IMPLEMENTED AND VERIFIED.
  - **العام** (`PublicSupplierIndexRequest`): `1` موثّق بس، و`0` أو مش موجود = من غير فلتر. **مفيش "غير موثّق بس" للعامة.**
  - **الأدمن** (`AdminSupplierIndexRequest`، على `admin/suppliers` و`/trashed`): `1` موثّق، و`0` **غير موثّق**، ومش موجود = الكل.
  - أي قيمة تانية ⇒ 422. الفلتر بيتطبق قبل `total_count` والـ pagination.
- **الـ dashboard newest-first:** IMPLEMENTED AND VERIFIED (`AdminOrderingAndSearchTest`، `AdminCategoryOrderingTest`).

## 4. الـ Pagination

### الشكل الحالي
- **الـ trait:** كل الـ collections بتستخدم `PaginatesCollections::scopePaginateOrLimit` (Public و Admin):
  - `paginate` (الافتراضي true): `cursorPaginate($limit)->appends(query)`.
  - `paginate=0`: `limit($limit)->get()`، مرة واحدة من غير cursor. **مش "كل الداتا"**، أقصاه `limit`.
- **`limit`:** الافتراضي **4**، والأقصى **16** (`COLLECTION_LIMIT_DEFAULT` / `COLLECTION_LIMIT_MAX`). والـ previews جوه الـ resources: 4 / 16.
- **الـ cursor:**
  - ده `Illuminate\Pagination\Cursor`: base64 لـ JSON فيه أعمدة الـ ORDER BY وقيمها. مثال: `{"created_at":"2026-10-20 09:15:00","id":4,"_pointsToNextItems":true}`.
  - **مالوش مدة انتهاء**، ومش محفوظ في الكاش.
  - **مش snapshot**: الصفحة الجاية بتتحسب على الداتا الحالية.
- **الـ cursor guard** (`c50b8b9`): cursor بيتفك بس أعمدته مش هي أعمدة الترتيب الحالي بالظبط ⇒ **422** و`errors.code = "INVALID_CURSOR"`، والعميل يبدأ من الأول. أمثلة:
  - cursor من الترتيب القديم (المميز الأول)؛
  - بحث اتشغل أو اتشال بين الصفحات؛
  - مفاتيح ناقصة أو زيادة أو قيم مش scalar.
  
  والـ cursor اللي مش بيتفك أصلاً ⇒ الصفحة الأولى (200).

### شكل الـ response (cursor)
```json
{
  "success": true, "message": "…", "data": [ … ],
  "meta": { "path": "…", "per_page": 4, "next_cursor": "eyJ…", "prev_cursor": null,
            "featured_reference_time": 1791490507, "total_count": 120, "count": 4 },
  "links": { "first": null, "last": null, "prev": null, "next": "…?limit=4&featured_reference_time=…&cursor=eyJ…" }
}
```
- `featured_reference_time` في collections المنتجات بس (وبيتشال مع `paginate=0`).
- `paginate=0` ⇒ `"meta": {"total_count": N, "count": n}` بس.
- `data` **array دايماً**.

### إزاي العميل يطلب الصفحة الجاية
استخدم `links.next` **زي ما هو**، لأن فيه `cursor` و`featured_reference_time` وكل الفلاتر والـ `includes[]` و`limit`. ولو بنيت الـ URL بنفسك: نفس الـ params + `cursor` + نفس `featured_reference_time`. ولو رجع `INVALID_CURSOR`: ابدأ من الأول من غير `cursor` ومن غير `featured_reference_time`.

### لما الداتا تتغير بين صفحة والتانية (اتجرب بـ probe على SQLite في الـ audit)

| الحالة | المنتجات والأدمن (ترتيب بـ تاريخ + `id`) | الموردين والأقسام العامة (ترتيب بالعدد) |
|---|---|---|
| عنصر جديد اتضاف | ما بيظهرش في الصفحات الجاية (أحدث من الـ cursor). مفيش تكرار ولا حاجة بتتنط | ممكن يظهر في أي مكان حسب عدده |
| عنصر من الصفحات اللي فاتت اتمسح | مفيش تأثير | مفيش تأثير |
| عنصر في الصفحات الجاية اتمسح أو اتخفى | بيختفي بس، والباقي سليم | بيختفي بس |
| **قيمة الترتيب نفسها اتغيرت** (عدد منتجات مورد أو قسم) | — (التاريخ ما بيتغيرش) | **ممكن يتكرر أو يتنط** (اتأثبت: مورد عدده زاد اتنط، ومورد عدده قل اتكرر) |
| `total_count` | بيتحسب من جديد كل صفحة | نفس الحاجة |

- **اللي اتحل:** الترتيب ثابت ومفيش تعادل، وأي cursor مش متوافق بيترفض، والمميز ما بقاش بيحرك الترتيب.
- **قيد مقبول لـ V1** (`CLAUDE.md` §4 و§7): مفيش snapshot. و`CLAUDE.md` بيمنع "custom cursor encoding or snapshots".
- **الفرونت و Flutter:**
  - مش محتاجين تغيير غير التعامل مع `INVALID_CURSOR`.
  - **ويُستحسن** يعملوا dedupe بالـ `id` في "حمّل المزيد" للموردين والأقسام العامة.

## 5. الأداء (مقاس على MariaDB 11.8.9، داتا 10,000 منتج)
- **المنتجات:** أول صفحة / الصفحة 60 / بحث: حوالي 64–100ms، والـ cursor ما بيبطأش في الصفحات العميقة.
- **الموردين العام:** 87–207ms (مع 10,000 مورد). سببه إن الترتيب بالعدد لازم يعد منتجات كل الموردين.
- **الأقسام العام:** كانت 391ms وبقت **111ms** بعد `eb781a9`.
- التفاصيل في [security-performance-and-deployment.md](security-performance-and-deployment.md#performance).
