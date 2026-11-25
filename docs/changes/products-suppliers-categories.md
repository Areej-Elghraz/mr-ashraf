# المنتجات والموردين والأقسام والتواريخ

> المرجع للفرونت: `docs/frontend-api/02-categories.md` و`03-products.md` و`04-suppliers.md`. هنا الملخص اللي اتأكد من الكود، ومعاه الـ commits.

## 1. المنتجات
- **`delivery.all_governorates`** (`01daa32`): IMPLEMENTED AND VERIFIED (`ProductAllGovernoratesTest`).
  - بيتحسب في SQL (`Product::ALL_GOVERNORATES_SQL`): `true` لو فيه محافظات في الجدول **و**المنتج مربوط بكل واحدة فيهم.
  - موجود في **كل** responses المنتج (index، show، nested، includes، الأدمن، والـ cursor pages) من غير N+1.
- **حقول التوصيل:**
  - `delivery_available`، و`delivery_from_days` / `delivery_to_days` (اختياريين: الاتنين أو ولا واحد، و`to` ≥ `from`؛ من غيرهم المدة "غير محدد" وبترجع `0..0`)، و`delivery_areas[]`.
  - الـ response: `delivery: {available, areas, all_governorates, period}`.
- **السعر الاختياري** (`feature/optional-product-price`): IMPLEMENTED AND VERIFIED (`ProductOptionalPriceTest`، `CatalogOptionalPriceTest`).
  - `products.price` بقى `DECIMAL(10,2) NULL` (migration `2026_11_24_000000`؛ تعديل الـ nullability بس، ومفيش قيمة بتتغير). الإنشاء من غير سعر أو بـ `null` / فاضي ⇒ `NULL`. في الـ PATCH: مش مبعوت ⇒ زي ما هو، `null` / فاضي ⇒ يتمسح. الـ validation زي ما هي (`0` لسه مقبول).
  - **`NULL` و `0` الاتنين = "مفيش سعر معلن"** (`App\Support\ProductPrice`): المفتاح `price` بيختفي من responses المنتج **العامة (Public)**، أما responses الأدمن (`/admin/*`: القوايم والـ trash والـ show وردود الكتابة والـ includes) فبترجّع القيمة المتخزنة **دايماً** (`null` أو `0` أو السعر) عشان فورم الداشبورد (مش `null` ولا `0`)، وسطر السعر بيختفي من الكتالوج للمنتج ده بس. الـ `0` المتخزن عمره ما بيتحول `NULL`.
  - `price_ranges` عمره ما بيرجّع منتج مالوش سعر معلن (`Product::scopeWithAnnouncedPrice`، `price > 0`).
  - كل قوايم المنتجات (Public index و nested و similar و supplier-other، Admin index و trashed) بقى فيها **`meta.filterable_count`** جنب `total_count` (اللي ما اتغيرش): عدد اللي ليهم سعر معلن من نفس المجموعة المفلترة، قبل الـ pagination، بـ aggregate query واحدة إضافية (`Product::filterableCount`).
- **Featured** (`445821f`): IMPLEMENTED AND VERIFIED.
  - `featured_from` / `featured_until` لازم يبقوا ISO 8601 **بـ `Z` أو offset**، وبيتخزنوا UTC.
  - المقارنة UTC (`Product::scopeFeatured`). الحالة = الـ schedule فيه الوقت المرجعي **و**مش ملغي (`featured_cancelled_at`).
  - **مش بيأثر على الترتيب** ([الترتيب](search-ordering-and-pagination.md)).
- **"جديد":** 72 ساعة من `new_started_at` (`PRODUCT_NEW_DURATION_HOURS`).

## 2. التواريخ والـ timezone (`82a77aa`): IMPLEMENTED AND VERIFIED
- **التحويل:** كل أعمدة التاريخ على MySQL/MariaDB بقت `DATETIME` (50 عمود في 20 جدول)، فالقيمة بتتخزن زي ما اتكتبت بتوقيت UTC، ومفيش حد 2038.
- **التطبيق:** `config/app.php` بـ timezone `UTC`، والـ API بيرجع ISO 8601 UTC (`…Z`).
- **`DB_TIMEZONE=+00:00`:** **بعد** الـ migrate بس. التفاصيل في [`deployment.md`](../deployment.md#dates-datetime-columns-and-a-utc-database-session).
- **`DateTimeStorageTest`** بيفشل لو حد ضاف عمود `TIMESTAMP` تاني.
- **الأثر على الفرونت:** حوّل للتوقيت المحلي عند العرض بس.

## 3. الموردين
- **`description` إجباري ومش فاضي** (`2dbd5e5`)، وأقصاه 180.
  - الـ migration بترفض (ومش بتغير حاجة) لو فيه مورد وصفه فاضي.
- **الصور:**
  - `logo` و`cover` **إجباريين** في الإنشاء.
  - `catalog_cover` **اختياري** (`3b0a359`). لو مش موجود، الكتالوج بيستخدم `catalog-templates/assets/images/default-supplier-cover.webp`، والملف ده **مش بيتعرض في أي endpoint**.
  - `remove_catalog_cover=1` بيرجّع الغلاف الافتراضي. الملف القديم بيتمسح **بعد** الـ commit.
  - `catalog_cover` بيرجع في responses **الأدمن والسلة بس** (URL أو `null` = الغلاف الافتراضي).
- **التليفون والواتساب:** قاعدة `PhoneNumber` (`71effb6`). في الـ Update، الرقم القديم اللي ما اتغيرش بيعدي.
- **`verified`:** فلتر (عام وأدمن) + ترتيب العام بالعدد: [هنا](search-ordering-and-pagination.md).
- **SUPERSEDED:** `a7990c1` كان مخلّي catalog cover **إجباري** للمورد والقسم الرئيسي، وده اتلغى في `3b0a359`.

## 4. الأقسام
- **صورة القسم الرئيسي إجبارية،** وصورة الفرعي اختيارية (`null` من غير placeholder).
- **مفيش catalog cover للقسم** (`3b0a359`): صورة القسم الرئيسي هي **صورة الفهرس** و**غلاف القسم** في الكتالوج.
  - **اتشالوا:** العمود `categories.catalog_cover`، وحقل الطلب، و`catalog_cover_url`.
  - أي `catalog_cover` بيتبعت لـ endpoints القسم **بيتجاهل**.
  - الـ migration `2026_10_24_000000` بتشيل العمود من الداتابيز القديمة، وعلى الداتابيز الفاضية مش بتعمل حاجة. اتجربت على MariaDB 11.8.9 في الاتجاهين.
- **`delete-impact`** (`bca9e1f`): IMPLEMENTED AND VERIFIED.
  - `categories_count` = **الأقسام الفرعية بس** (شاملة المحذوف)، **من غير القسم نفسه**.
  - `products_count` = منتجات القسم + منتجات فروعه (شاملة المحذوف).
- **الحذف والاسترجاع:** (موجودين قبل الـ commits دي، ومش جزء من النطاق ده)
  - `LifecycleService` بـ provenance (`visibility_blocks` / `deletion_blocks`).
  - استرجاع قسم فرعي وأبوه لسه محذوف ⇒ **409**.
  - استرجاع الأب بيشيل سبب الأب بس.
  - التفاصيل في `CLAUDE.md` §10 و`docs/frontend-api/02`.
- **الأقسام الفاضية:** [هنا](search-ordering-and-pagination.md#3-الأقسام-الفاضية-والفلاتر).

## 5. توافق الإصدارات القديمة (React / Flutter)

| التغيير | Breaking؟ | المطلوب |
|---|---|---|
| `delivery.all_governorates` | لا (حقل جديد) | اعرضه لو حابب |
| التاريخ من غير timezone ⇒ 422 | **أيوه** للفورم بتاع المميز | ابعت `Z` أو offset |
| `catalog_cover_url` بتاع القسم اتشال | **أيوه** لو كان مستخدم | استخدم `image_url` |
| `catalog_cover` المورد اختياري + `remove_catalog_cover` | لا | زرار "رجّع الافتراضي" |
| وصف المورد إجباري | **أيوه** للفورم | الحقل يبقى required |
| قاعدة التليفون | **أيوه** لو بيتبعت بمسافات | ما تعدّلش الرقم وابعته زي ما هو |
| SVG مرفوض | **أيوه** | امنعه في الـ picker |
| `delete-impact.categories_count` | القيمة بقت أصغر بواحد | اعرضها "أقسام فرعية" |
