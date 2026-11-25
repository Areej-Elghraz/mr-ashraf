# حدود الإدخال والـ Validation والصور

> **المصدر:** `config/mr_ashraf.php` (`content_limits`، `validation`، `index_filters`، `collection_limit`، `relationship_preview_limit`، `images`)، والـ Form Requests، و`App\Rules\*`، و`App\Support\ImagePolicy`، و`App\Support\LimitPolicy`. التفاصيل للفرونت في `docs/frontend-api/08-errors-and-shared-rules.md`.
>
> **Commits:** `89e10f2`، `2d7bb27`، `b4257fd`، `71effb6`، `445821f`، `9045e2d`، `52552fd`، `96e8f9b`.

## 1. القواعد العامة
- **الطول بيتعد code points** (`mb_strlen`): `مُحَمَّد` = 8، و`👍🏽` = 2. في الفرونت استخدم `[...value].length`، مش `value.length` ولا `maxlength`.
- **ما فيش truncate أبداً.** أي قيمة أطول من الحد بترجع **422**.
- **القيم القديمة** (`MaxLengthUnlessUnchanged`): في الـ Update، القيمة المتخزنة اللي **ما اتغيرتش** بتعدي حتى لو أطول من الحد، عشان تعديل حقل تاني ما يفشلش. أي قيمة جديدة أو متغيرة لازم تلتزم بالحد. مستخدمة في:
  - المواصفات، واسم القسم، واسم المنتج ووصفه، واسم المورد ووصفه؛
  - إجابة الـ FAQ، و`bio` في About.
  - **مش مستخدمة في الـ Hero.**
- **شكل الخطأ:**
  ```json
  { "success": false, "message": "البيانات المدخلة غير صحيحة.", "errors": { "name": ["…"] } }
  ```
- **حدود الـ env:** بتتحسب بـ `max(1, min(سعة العمود, القيمة))`. لو القيمة غلط أو فاضية، الحد بيبقى 1.

## 2. جدول الحقول والحدود

| Endpoint | الحقل | القاعدة | مصدر الحد (env) |
|---|---|---|---|
| Admin Product Store/Update | `name` | إجباري في الإنشاء، أقصاه **50** | `PRODUCT_NAME_MAX_LENGTH` |
| | `description` | اختياري، أقصاه **180** + حد بايتات TEXT، و`null` بيمسحه | `PRODUCT_DESCRIPTION_MAX_LENGTH` |
| | `price` | **اختياري** (nullable)، من 0 لـ **99,999,999.99**. `NULL` أو `0` = مفيش سعر معلن (المفتاح بيختفي من الـ response العام؛ الأدمن بيرجّع `null` / `0` / السعر) | ثابت (`validation.price_max`، DECIMAL(10,2) NULL) |
| | المواصفات الـ 6 (`base_material`، `color`، `size`، `style_pattern`، `pieces_count`، `manufacturing_origin_country`) | كل واحدة أقصاها **40**. `color` نص حر | `PRODUCT_SPECIFICATION_VALUE_MAX_LENGTH` |
| | `images[]` | من **1** لـ **7**، وكل واحدة `{file, is_primary}`، وصورة primary واحدة بالظبط | `PRODUCT_MAX_IMAGES` |
| | `featured_from` / `featured_until` | **ISO 8601 بـ `Z` أو offset** (مثلاً `2026-10-16T07:00:00Z` أو `+03:00`). التاريخ من غير توقيت أو التاريخ بس ⇒ 422. الاتنين مع بعض، و`until` ≥ `from` | `TimezoneAwareDateTime` |
| | `delivery_available`، `delivery_from_days` / `to_days` | boolean، وأعداد ≥ 0 اختيارية (الاتنين أو ولا واحد، و`to` ≥ `from`؛ غير محدد ⇒ `0..0` في الـ response) | — |
| | `delivery_areas[]` | IDs محافظات موجودة | — |
| Admin Supplier Store/Update | `name` | أقصاه **50** | `SUPPLIER_NAME_MAX_LENGTH` |
| | `description` | **إجباري ومش فاضي**، أقصاه **180** | `SUPPLIER_DESCRIPTION_MAX_LENGTH` |
| | `manager` | أقصاه 255 | ثابت |
| | `phone`، `whatsapp` | إجباريين في الإنشاء، و`PhoneNumber`: أرقام ASCII و`+` في الأول اختياري، أقصاه **20** شامل الـ `+`. من غير مسافات ولا شرطات ولا أرقام عربي | `PHONE_MAX_LENGTH` |
| | `logo`، `cover` | إجباريين في الإنشاء (صورة) | — |
| | `catalog_cover` | **اختياري** (صورة). `remove_catalog_cover=1` بيرجّع الغلاف الافتراضي (ومينفعش مع ملف جديد في نفس الطلب ⇒ 422) | — |
| Admin Category Store/Update | `name` | أقصاه **20** للرئيسي والفرعي | `CATEGORY_NAME_MAX_LENGTH` |
| | `image` | **إجباري للرئيسي**، واختياري للفرعي | — |
| | `parent_id` | قسم رئيسي موجود ومش محذوف (مستويين بس) | — |
| Hero (PATCH) | `title` / `description` / `image` | 30 / 70. **أول مرة الـ 3 إجباريين**، وبعد كده أي مجموعة منهم | `HERO_TITLE_MAX_LENGTH` / `HERO_DESCRIPTION_MAX_LENGTH` |
| FAQ | `question` / `answer` | 255 / 2000 | ثابت |
| About | `name` / `bio` / `experience_start_year` | 255 / 5000 / من 1900 للسنة الحالية | ثابت |
| Contact | `phone`، `whatsapp` / `email` / `location` | `PhoneNumber` (اختياري) / 255 / 500 | ثابت + `PHONE_MAX_LENGTH` |
| Social / App links | `url` | 255 | ثابت |
| Auth | `password` الجديد (تغيير أو reset) | أقله **8**. الـ login بيقبل 6 للباسوردات القديمة | ثابت |
| | `otp` | **6** أرقام بالظبط (`OtpService::OTP_LENGTH`) | ثابت |
| | `identifier` (login / forgot / verify / reset) | أقصاه 255، **من غير فحص صيغة**، مطابقة تامة مع الإيميل أو التليفون | — |
| | `new_phone` | `PhoneNumber` | `PHONE_MAX_LENGTH` |
| **كل الـ index** (عام وأدمن ونested) | `search` | أقصاه **100** | ثابت (`index_filters.search_max_length`) |
| | `supplier_ids[]`، `category_ids[]`، `price_ranges[]` | أقصاها **50** عنصر | ثابت (`index_filters.array_max_items`) |
| | `limit` | من 1 لـ **16** (الافتراضي 4) | `COLLECTION_LIMIT_DEFAULT` / `_MAX` |
| | `includes[]` | من قايمة ثابتة لكل كيان، وغيرها ⇒ 422 | — |
| | `verified` | العام: 0 أو 1، والأدمن: 0 أو 1 بمعنى مختلف ([التفاصيل](search-ordering-and-pagination.md#3-الأقسام-الفاضية-والفلاتر)) | — |
| `public/notifications/new-count` | `after_id` | integer ≥ 0 | — |

**الأدمن مقابل العام:** نفس الحدود بالظبط، لأن الـ index requests مشتركة. الفرق في حقل `verified` بس، وفي إن الأدمن مالوش rate limit.

## 3. الصور (كل حقول الصور، `ImagePolicy::rule()`)

| القاعدة | القيمة | ملاحظة |
|---|---|---|
| الحجم | ≤ **2048 KB** | `IMAGE_MAX_SIZE_KB` |
| الصيغ | jpeg، jpg، png، gif، webp (فحص MIME حقيقي) | **SVG مرفوض** (`9045e2d`) حتى لو الامتداد غلط |
| الأبعاد | عرض ≤ 6000، وارتفاع ≤ 6000، وعرض × ارتفاع ≤ **16,000,000** | `CatalogSafeImage` (`96e8f9b`)، من الـ metadata بس (من غير decode) |
| الألوان | مفيش CMYK JPEG، وأي ICC profile أقصاه **128 KB** | RGB وgrayscale والشفافية مقبولين |
| حد أدنى للأبعاد / resize | **مفيش.** الملف بيتخزن زي ما هو | `recommended_max_side` = 2560 ومقاسات الكتالوج **للمعلومية بس** |

- **ليه أشد من حدود الكتالوج** (8000 / 16MP): عشان أي صورة اتقبلت تنفع في الكتالوج.
- **الأثر:** صورة مقبولة قبل `96e8f9b` وأكبر من الحدود دي بترجع 422 لو اترفعت تاني. الصور المتخزنة **ما بتتلمسش**.

## 4. `GET /api/v1/admin/validation-limits` (Admin `access` token)
- **بيرجع:**
  - `product`، `category`، `supplier`، `hero`، `faq`، `about`، `contact`، `links`، `auth` (`password_min_length`، `otp_length`)، `phone`؛ (`product.price_required: false` اتضاف مع السعر الاختياري)
  - `images` (`max_size_kb`، `mimes`، `max_width/height/pixels/megapixels`، `color.rejected`، `icc_profile_max_kb`، والتوصيات لكل نوع).
  - **`collections`** (اتضاف بعد الـ audit بموافقتك): حدود الـ query params اللي كانت ناقصة، كلها من نفس المصدر اللي الـ Form Requests بتستخدمه (`LimitPolicy` والـ config):

    | المفتاح | القيمة الافتراضية | المصدر |
    |---|---|---|
    | `limit.min` / `default` / `max` | 1 / 4 / 16 | `collection_limit` (`COLLECTION_LIMIT_DEFAULT` / `_MAX`) |
    | `preview_limit.min` / `default` / `max` | 1 / 4 / 16 | `relationship_preview_limit` |
    | `preview_limit.parameters` | `supplier`: `categories_limit`، `products_limit`. `category`: `children_limit`، `products_limit` | `SupplierIndexRequest` / `GetRequest`، `CategoryIndexRequest` / `GetRequest` |
    | `search_max_length` | 100 | `index_filters.search_max_length` |
    | `filter_array_max_items` | 50 | `index_filters.array_max_items` |
    | `filter_arrays` | `product`: `supplier_ids`، `category_ids`، `price_ranges`. `supplier`: `category_ids` | `ProductIndexRequest`، `SupplierIndexRequest` |
    | `price_range_min` | 0 | `price_ranges.*.min` / `max` (`min:0`، `max` ≥ `min`) |

  - المفاتيح **بتتضاف بس** (مفيش مفتاح اتشال ولا اتغير اسمه).
  - `ValidationLimitsEndpointTest` بيتأكد من القيم دي، وبيتأكد كمان إنها **مطابقة للي الـ endpoints بتفرضه فعلاً**: الحد نفسه بيعدي، والحد + 1 ⇒ 422 على نفس الـ param.
- **مش موجود في الـ endpoint (عمداً):**
  - حدود الـ login (`identifier` 255، والباسورد من 6 لـ 255)، لأن الـ endpoint محتاج access token، فصفحة الـ login ما تقدرش تقراه.
  - `delivery_*_days` (0 لـ 2147483647): ده حد عمود INT، مش حد بيزنس.
  - قوايم `includes[]` المسموحة: دي قيم مسموحة مش حدود، وموثقة في 02 و03 و04.
  - **ملاحظة:** `App\Http\Requests\StoreSupplierContactRequest` (`max:20`) **مش مستخدم في أي مكان** (dead code من `c80c151`). ما اتعدلش.
- **`php artisan content:audit-limits`:** تقرير قراءة بس، بيعرض القيم المتخزنة اللي أطول من الحدود أو أرقام تليفون مخالفة.

## 5. أثرها على الفرونت و Flutter
- اعرض رسالة السيرفر من `errors.<field>`، واستخدم `validation-limits` للـ `maxlength` المرئي (بعدّ code points).
- التليفون: ما تشيلش ولا تضيف حاجة في الرقم، ابعته زي ما المستخدم كتبه (السيرفر بيرفض المسافات والشرطات).
- التواريخ: ابعت دايماً بـ `Z` أو offset.
- تمنع رفع SVG في الـ file picker.
