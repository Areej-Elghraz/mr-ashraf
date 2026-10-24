# توثيق التغييرات قبل الإنتاج (MR Ashraf API)

اتكتب يوم 2026-10-24 من **الكود الفعلي والـ commits** (`bb40c28..HEAD` على `main`)، مش من أوصاف المهام القديمة. كل ادعاء هنا ليه دليل: ملف، أو commit، أو تست، أو قياس. ولو حاجة ما اتأكدتش، مكتوب عليها **NOT VERIFIED**.

**مين يقرا إيه:**
- **باك إند ومين هيصون الكود بعد كده:** كله.
- **React:** الملف 2، و3، و4، وقسم CORS في 7، والجدول تحت.
- **Flutter:** الملف 5، و6، والجدول تحت.

| # | الملف | المحتوى |
|---|---|---|
| 1 | [pre-production-change-log.md](pre-production-change-log.md) | جرد الـ 52 commit: النوع والأثر والتستات والأمان للنشر |
| 2 | [search-ordering-and-pagination.md](search-ordering-and-pagination.md) | ترتيب كل collection، والبحث والـ relevance، والأقسام الفاضية، و`verified`، والـ cursor واللي بيحصل لما الداتا تتغير |
| 3 | [validation-and-limits.md](validation-and-limits.md) | جدول كل الحقول والحدود، والصور، و`validation-limits` (والفجوة اللي فيه) |
| 4 | [products-suppliers-categories.md](products-suppliers-categories.md) | التوصيل، والمميز والتواريخ، والأغلفة، وdelete-impact، والتوافق مع الإصدارات القديمة |
| 5 | [notifications-and-fcm.md](notifications-and-fcm.md) | الـ feed وFCM من الأول للآخر، والمتجرب بـ mocks مقابل الحقيقي |
| 6 | [catalogs-and-cloudflare.md](catalogs-and-cloudflare.md) | الكتالوج كله، ومقارنة طلبات التصميم بالكود، وCloudflare والميزانية |
| 7 | [security-performance-and-deployment.md](security-performance-and-deployment.md) | الأمان، وCORS لكل بيئة، والكاش، والأداء المقاس، وMariaDB، وخطة الـ backup والـ push |

**مراجع موجودة قبل كده (ما اتنسختش هنا):**
- `docs/frontend-api/00`–`14`: الـ contract الكامل.
- [`docs/catalog-api.md`](../catalog-api.md).
- [`docs/deployment.md`](../deployment.md).
- [الـ runbook](../deployment/hostinger-production-runbook.md).
- [`postman/README.md`](../../postman/README.md).

<a id="api-contract-changes-affecting-react--flutter"></a>
## تغييرات الـ API contract اللي بتأثر على React و Flutter

| التغيير | Commit | الأثر | المطلوب من العميل |
|---|---|---|---|
| ترتيب المنتجات العام = الأحدث، والمميز **ما بقاش الأول** | `c50b8b9` | ترتيب | اعتمد على `is_featured` للـ badge بس. ولو عايز قسم "مميز"، استخدم `featured=1` |
| الأدمن: الأحدث الأول في كل الـ collections، والسلة بـ `deleted_at` | `3b8b419` | ترتيب | — |
| الموردين العام بيترتبوا بعدد المنتجات (التوثيق مش جزء من الترتيب) + `verified=1` | `759a331` | ترتيب، و param جديد | فلتر "موثّق" اختياري |
| `verified` للأدمن: 1 / 0 | `3b8b419` | param جديد | فلتر 3 حالات في اللوحة |
| ترتيب البحث بالأقرب (`search_relevance`) | `c50b8b9`، `3b8b419` | ترتيب | — |
| **422 `INVALID_CURSOR`** | `c50b8b9` | خطأ جديد | ابدأ من الصفحة الأولى. يُستحسن dedupe بالـ `id` للموردين والأقسام |
| الأقسام العامة الفاضية مش بتظهر، وعرض قسم فاضي ⇒ 404 | `b5f0326`، `a768a3c` | نتايج أقل | اتعامل مع الـ 404 |
| `delivery.all_governorates` | `01daa32` | حقل جديد | اختياري |
| `featured_from/until` لازم بـ `Z` أو offset | `445821f` | **422** | ابعت ISO 8601 بتوقيت |
| `admin/validation-limits` ⇒ `collections` (`limit`، والـ previews، و`search`، والـ filter arrays، و`price_range_min`) | بعد الـ audit | مفاتيح جديدة (إضافة بس) | اقرا الحدود من الـ endpoint بدل الأرقام الثابتة |
| حدود الطول، والتليفون، والصور (6000px / 16MP / CMYK / ICC)، وSVG مرفوض | `89e10f2`، `2d7bb27`، `b4257fd`، `71effb6`، `96e8f9b`، `9045e2d` | **422** | اقرا `validation-limits` واعرض `errors` |
| وصف المورد إجباري | `2dbd5e5` | **422** | حقل required |
| `catalog_cover` المورد اختياري + `remove_catalog_cover`، و**`catalog_cover_url` بتاع القسم اتشال** | `3b0a359` | حقل اتشال | استخدم `image_url` للقسم |
| `delete-impact.categories_count` = الفروع بس | `bca9e1f` | قيمة | — |
| `search` أقصاه 100، والـ arrays أقصاها 50، و`public-api` 120 في الدقيقة | `52552fd` | **422 / 429** | اقرا `errors.retry_after_seconds`، وما تعملش retry سريع |
| حدود الـ auth مستقلة لكل endpoint | `d024096` | 429 | — |
| Endpoints جديدة: `public/notifications` و`/new-count`، والكتالوج (4)، و`admin/validation-limits` | `a41eae9`، `63ce994`، `2d7bb27` | جديد | — |
| **CORS:** origins محددة بالظبط | `a6e5fac` | **المتصفح بيمنع أي origin مش في القايمة** | محلياً: `CORS_ALLOWED_ORIGINS` في `.env` الباك إند |
| ⚠️ الـ build المنشور على Vercel بيطلب `/public/search` | — | **endpoint مش موجود (404)**، ومش هيتعمل | الفرونت ينادي `public/products` و`public/suppliers` و`public/categories` بـ `search=` ([2.1](search-ordering-and-pagination.md#21-الـ-endpoints-الصح-للبحث-بدل-publicsearch)) |
