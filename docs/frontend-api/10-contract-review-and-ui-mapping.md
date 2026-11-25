# 10 — Contract Review & UI Mapping (Read-only review)

> 🕰️ **سجل تاريخي — 2026-10-09 (commit `ed79528`).** النتائج تحت محفوظة زي ما اتسجلت وقتها. للسلوك الحالي ارجع لـ 00–08 و12 و[catalog-api.md](../catalog-api.md). أهم اللي اتغير بعدها: الإشعارات والكتالوج اتنفذوا، والـ public API بقى ليها rate limit (120 طلب/دقيقة لكل IP) وحدود للبحث (100 حرف) والفلاتر (50 عنصر) — [08](08-errors-and-shared-rules.md#rate_limits).

> **نوع المراجعة:** قراءة فقط. مفيش أي تعديل في الكود أو التستات أو الداتابيز أو باقي ملفات الدليل.
> **الأساس:** commit `ed79528` + قراءة الكود + تجارب حقيقية على نسخة test (in-memory SQLite، ملف probe مؤقت برّه الريبو).
> **التاريخ:** 2026-10-09.
> **مفتاح التصنيف:** 🐞 Bug مؤكد · ⚠️ Inconsistency · ✅ Intentional · ❓ Business decision

---

## 0. الملخص السريع

| # | الموضوع | التصنيف | محتاج تعديل باك إند؟ | محتاج قرار قبل التنفيذ؟ |
|---|---|---|---|---|
| A | Forgot-password cooldown لـ identifier مش موجود | ✅ Intentional — **آمن** من الـ enumeration | لا | لا |
| B | Public statistics بتعد المخفي | ❓ (وغالباً 🐞 حسب §9/§10.1) | ✅ **اتصلح** بعد قرار البيزنس (2026-10-09) | اتقرر |
| C | `delivery.areas` غايب vs `[]` | ⚠️ | لا (frontend normalize) | اختياري |
| D | `specifications` `[]` vs `{}` | 🐞 (في الـ cursor lists بس) | ✅ **اتصلح** (2026-10-09) | — |
| E | حقول تايمر الـ OTP مختلفة | ✅ Intentional | لا | لا |
| F | `paginate=0` max 16 | ✅ Intentional | لا | فقط لو التصميم محتاج "كل العناصر" |
| G | Restore يرجع 200 والعنصر لسه محذوف | ✅ (defensive، **مش reachable** في الحالات العادية) | لا | لا |
| H | Admin product show بيتجاهل `mainImage`/`galleryImages` | 🐞 | ✅ **اتصلح** (2026-10-09) | — |
| I | رسائل الـ Hero "البانر الرئيسي" | ⚠️ | ✅ **اتصلح** (2026-10-09) | اتقرر |
| J | `CLAUDE.md` و country/city/place | ✅ **اتصلح بالفعل** في `CLAUDE.md` | لا | لا (تصحيح في ملف 09 بتاعنا بس) |
| K | تنسيق Phone/WhatsApp | ✅ نص حر | لا | **نعم** لو عايزين تنسيق |

---

## 1. مراجعة الـ Issues

### A. Forgot-password cooldown للـ identifier المجهول

**1. السلوك الحالي (من الكود)** — `OtpService::requestPasswordResetOtp()`:
- الـ cooldown مفتاحه **الـ identifier نفسه** (`sha256(lowercase(trim(identifier)))`) — مش الحساب.
- الـ cooldown بيتعمل claim **قبل** أي بحث عن الحساب.
- البحث عن الحساب والإرسال بيحصلوا **بعد الـ response** (`deliverAfterResponse` → `Bus::dispatchSync(SendPasswordResetOtp)`).
- الـ route throttle `3/min` مفتاحه الـ IP (مش الحساب).

**تجربة فعلية:**
| السيناريو | أول request | تاني request بعد 10 ثواني |
|---|---|---|
| حساب موجود | 200 `{expires_in:300, resend_after_seconds:120}` | 429 `retry_after_seconds: 110` |
| حساب مش موجود | 200 **نفس البايتات بالظبط** | 429 `retry_after_seconds: 110` **نفس البايتات** |
| `Someone@Example.com` ثم ` someone@example.com ` (مجهول) | 200 | 429 (نفس الـ cooldown بعد normalize) |
| نفس الحساب بالإيميل ثم بالموبايل | 200 | **200** (identifier مختلف) — الـ job بيلاقي account-level cooldown فبيسيب الـ OTP الحالي ومبيبعتش إيميل جديد |

**2. Endpoints:** `POST /api/v1/auth/forgot-password` — `data.expires_in`, `data.resend_after_seconds`, `errors.retry_after_seconds`.

**3. التصنيف:** ✅ Intentional ومُصمم صح — **مفيش account enumeration** لا في الـ status ولا الـ body ولا الـ cooldown ولا التوقيت (الشغل التقيل بعد الـ response).

**4. أثر على React:** مفيش. ملاحظة: الـ 429 **مفيهوش header `Retry-After`** (الـ handler بيبني response جديد) — اعتمد على `errors.retry_after_seconds` من الـ body بس.

**5. تصحيح:** لا يوجد. (الحالة الأخيرة — identifier تاني لنفس الحساب يرجع 200 من غير إيميل جديد — مقبولة ومقصودة، والكود متعلّق عليها.)

**6. Backward compatibility:** —

**7. Tests:** موجودة (`AuthHardeningTest` بيقارن مفاتيح الـ known/unknown، `ForgotPasswordQueueTest`). لو حبيت تقوّي: test صريح إن تاني request لـ identifier **مجهول** يرجع 429 بنفس body الـ known.

**8. قرار؟** لا. (سؤال 2 في ملف 09 اتجاوب: آمن.)

> ملاحظة جانبية (مش جزء من A، اتبلغت بس — قسم 6): `SendPasswordResetOtp` بينادي `$this->release(30)` عند فشل الإرسال، لكن مع `dispatchSync` مفيش queue job، فـ `release()` **no-op** — يعني مفيش retry فعلي؛ الفشل بيتسجل بـ `report()` والمستخدم يطلب كود جديد بعد الـ cooldown.

---

### B. Public statistics  ✅ اتقرر واتصلح (قسم 10)

**1. السلوك الحالي:** `PlatformStatistic::snapshot()`:
```php
'products_count'   => Product::count(),
'categories_count' => Category::count(),
'suppliers_count'  => Supplier::count(),
```
= كل الـ rows **غير المحذوفة (soft)، بما فيها المخفية**، وبما فيها منتجات مورد مخفي أو تصنيف مخفي، والتصنيفات الفرعية كمان.

**المقارنة مع باقي الـ public APIs:**
| API | قاعدة الإتاحة |
|---|---|
| `public/products` | `Product::publiclyEligible()` (المنتج + المورد + التصنيف + الأب: ظاهرين وغير محذوفين) |
| `public/categories` | `Category::publiclyEligible()` (ظاهر + غير محذوف + الأب ظاهر لو Child) |
| `public/suppliers` | `Supplier::public()` (ظاهر + غير محذوف) |
| **`public/platform/statistics`** | **`count()` بس — مفيش أي فلتر visibility** |

**2. Endpoint/fields:** `GET /api/v1/public/platform/statistics` — `products_count`, `categories_count`, `suppliers_count`.

**3. التصنيف:** ❓ Business decision، لكن غالباً 🐞: `CLAUDE.md` §9 بيقول `publiclyEligible()` يتستخدم لـ "Product-dependent public counts"، و§10.1 Public بيقول الـ counts تعتمد على المؤهل. §13 بيقول "actual totals … as established" — غامض. التستات الحالية (`PlatformContentTest`، `ResponseContractTest`) بتقارن بـ `Model::count()` بداتا كلها ظاهرة، فمش بتحسم الحالة دي.

**4. أثر على React:** رقم "عدد المنتجات" في الهوم/About ممكن يبقى أكبر من اللي الزائر يقدر يلاقيه؛ ومخفي/موقوف ممكن يتسرب كرقم.

**5. أصغر تصحيح آمن (لو اتقرر):** في `snapshot()` بس:
- `products_count` ⇒ `Product::publiclyEligible()->count()`
- `categories_count` ⇒ `Category::publiclyEligible()->count()` (+ قرار: Parents بس ولا الكل؟)
- `suppliers_count` ⇒ `Supplier::public()->count()`

من غير تغيير شكل الـ response.

**6. BC:** نفس المفاتيح والأنواع؛ القيم بس ممكن تقل. محدش بيعتمد على القيمة القديمة كـ contract.

**7. Tests:** منتج مخفي / منتج مورده مخفي / منتج تصنيفه أو أبوه مخفي / تصنيف مخفي / Child أبوه مخفي / مورد مخفي ⇒ كلهم مش محسوبين؛ المحذوف مش محسوب؛ تحديث `PlatformContentTest::test_public_statistics_calculates_years_of_experience_and_counts` لو اتغير التعريف.

**8. قرار؟** **نعم**: (أ) public-eligible ولا كل غير المحذوف؟ (ب) `categories_count` = كل التصنيفات ولا الرئيسية بس؟ (ج) `suppliers_count` يحتاج مورد عنده منتج مؤهل ولا لأ؟

---

### C. `delivery.areas`

**1. السلوك الحالي** (`ProductResource::toArray`):
```php
$delivery = ['available' => …, 'areas' => [], 'period' => null];
if ($this->delivery_available) {
    $delivery['areas'] = DeliveryAreaResource::collection($this->whenLoaded('deliveryAreas')); // MissingValue لو مش loaded
    $delivery['period'] = [...];
}
```
**تجربة فعلية:**
| `delivery_available` | `includes[]=deliveryAreas` | `delivery.areas` |
|---|---|---|
| false | أي حاجة | `[]` |
| true | لا | **المفتاح غايب** |
| true | نعم | `[...]` (أو `[]`) |
| Admin store/update | دايماً loaded | `[...]` |

**2. Endpoints:** كل اللي بيرجع ProductResource: public `products`, `products/{id}`, `similar-products`, `supplier-other-products`, `suppliers/{id}/products`, nested `products` في category/supplier show، وكل admin products.

**3. التصنيف:** ⚠️ Inconsistency (الـ comment في الكود بيقول "omitted when not loaded (as before)" — يعني مقصود يتحفظ).

**4. React:** `delivery.areas.map` هيضرب لو المفتاح غايب. الحل: `const areas = product.delivery.areas ?? []` واطلب `includes[]=deliveryAreas` في صفحة التفاصيل بس.

**5. التصحيح المقترح:** **لا تغيير في الباك إند الآن** (no-change decision) + frontend normalize.
لو اتقرر توحيد لاحقاً، الخيار الأقل خطورة: لما `available=false` يفضل `[]`، ولما `available=true` ومش loaded ⇒ يفضل غايب (الوضع الحالي) — يعني التوحيد الحقيقي هيبقى **كسر** في أي اتجاه:
- جعلها `[]` دايماً لما مش loaded ⇒ **بيكذب** ("مفيش مناطق" وهي موجودة).
- إخفاؤها دايماً لما مش loaded ⇒ بيشيل `areas: []` اللي clients ممكن تعتمد عليه.

**6. BC:** أي توحيد = breaking. عشان كده no-change.

**7. Tests (لو اتغير):** الأربع حالات في الجدول، public + admin، show + collection.

**8. قرار؟** اختياري (no-change مقترح).

---

### D. Public `specifications` — `[]` vs `{}`  ✅ اتصلح

**1. السلوك الحالي:** الـ Resource بيعمل `'specifications' => (object) $specifications` ⇒ المفروض `{}`.
**تجربة فعلية (منتج كل مواصفاته null):**
| Endpoint | النتيجة |
|---|---|
| `GET /public/products/{id}` | `{}` ✅ |
| `GET /public/products?paginate=0` | `{}` ✅ |
| `GET /public/categories/{id}?includes[]=products` | `{}` ✅ |
| `GET /public/suppliers/{id}?includes[]=products` | `{}` ✅ |
| **`GET /public/products` (cursor — الافتراضي)** | **`[]`** 🐞 |
| ونفس الكلام لـ `similar-products`, `supplier-other-products`, `suppliers/{id}/products` في الـ cursor mode | `[]` |

**السبب:** في مسار الـ cursor، `ProductResource::formatCollectionData()` بيعمل `$resourceCollection->response()->getData(true)` — الـ `true` بيعمل JSON decode لـ associative arrays، فالـ `stdClass` الفاضي بيتحول `[]` وبعدين بيتعمل encode كـ array.

**2. Field:** `data[].specifications` في الـ cursor product collections (public). في Admin مفيش مشكلة (الستة مفاتيح موجودين دايماً).

**3. التصنيف:** 🐞 Bug (نفس الحقل بشكلين حسب الـ pagination mode) — وتصحيح لملاحظة 3 في ملف 08/09 (كانت بتقول إنها دايماً `[]`).

**4. React:** `Object.entries([])` شغالة، لكن TypeScript type `Record<string,string>` هيتكسر، وأي `Array.isArray` check هيدي نتايج مختلفة بين صفحة المنتجات وصفحة التفاصيل.

**5. أصغر تصحيح آمن:** في `ProductResource::formatCollectionData()` (والـ `formatCollectionResponse` لو بيمر بنفس المسار) — تجنّب الـ assoc round-trip للـ paginated payload: يعني تبني `data` من `$resourceCollection->resolve()` و`meta`/`links` من الـ paginator، أو تعيد تحويل `specifications` الفاضية لـ object بعد الـ decode. التعديل في **مكان واحد مشترك** مش في كل controller.

**6. BC:** clients كانت بتشوف `[]` في القوايم هتشوف `{}` — أي client بيعمل `Object.keys`/`Object.entries` مش هيتأثر؛ اللي بيعمل `.length` هيتأثر (غالباً مفيش لسه لأن الفرونت لسه بيتربط).

**7. Tests:** منتج بدون مواصفات ظاهرة ⇒ `assertStringContainsString('"specifications":{}', $raw)` على: products cursor، paginate=0، similar، supplier-other، supplier products، category/supplier show includes. + منتج فيه مواصفات ⇒ object بمفاتيحه. + regression إن `meta`/`links` و`featured_reference_time` متغيروش.

**8. قرار؟** لا.

---

### E. حقول OTP المختلفة

**1. السلوك الحالي:**
| Flow | الكود | `data` |
|---|---|---|
| Forgot | `AuthController::forgotPassword` | `{expires_in, resend_after_seconds}` |
| Change email/phone | `verificationIssuedPayload()` | `{verification_required, expires_in, otp_expires_in_seconds, resend_after_seconds}` |

**ليه مختلفين (مقصود):**
- Forgot لازم يكون **account-independent**: الـ OTP لسه **ماتولّدش** وقت الـ response (بيتولد بعده)، وممكن ميتولدش خالص (حساب مش موجود). فمينفعش يرجّع "الوقت الباقي فعلياً للـ OTP" — `expires_in` هنا = الـ lifetime الاسمي من الـ config، و`resend_after_seconds` = cooldown الـ identifier.
- Change email/phone: المستخدم authenticated، والـ OTP اتولّد **قبل** الـ response، فـ `otp_expires_in_seconds` = الباقي فعلياً للكود المخزّن.
- التستات بتقفل المفاتيح بالظبط: `AuthHardeningTest:363` (`['expires_in','resend_after_seconds']`)، `OtpCountdownTest:210/231`، `ForgotPasswordQueueTest:54` (assertSame للـ body كله).

**2. Endpoints:** `forgot-password`, `change-email`, `change-phone`.

**3. التصنيف:** ✅ Intentional.

**4. React:** استخدم **المشترك** بين الاتنين: `expires_in` + `resend_after_seconds` — موجودين في الـ 3 flows بنفس المعنى العملي. كومبوننت OTP واحد يكفي.

**5. توحيد آمن؟** الإضافة الوحيدة الآمنة (additive) هي إضافة `otp_expires_in_seconds` لـ forgot = نفس `expires_in` — لكنها هتبقى **قيمة اسمية مش فعلية** فتضلل، وهتكسر الـ exact-key tests. **التوصية: لا تغيير** — والـ sending بعد الـ response ميتلمسش.

**6/7/8.** — لا تغيير؛ لا tests جديدة؛ لا قرار.

---

### F. `paginate=0`

**1. السلوك الحالي** (`PaginatesCollections::scopePaginateOrLimit`):
```php
$limit = LimitPolicy::collectionLimit($request);          // limit ?? config default (4)
if (paginate true) return cursorPaginate($limit);
return $query->limit($limit)->get();                       // paginate=0: نفس الحد
```
- `config/mr_ashraf.php`: `collection_limit.default = 4` (env `COLLECTION_LIMIT_DEFAULT`)، `max = 16` (env `COLLECTION_LIMIT_MAX`). أكبر من الـ max ⇒ 422 (مش clamp).
- **تجربة:** 20 منتج ⇒ `paginate=0&limit=16` ⇒ `{total_count:20, count:16}`؛ `paginate=0` من غير limit ⇒ `{total_count:20, count:4}`.
- مقصود ومتغطي: `CollectionLimitsAndPreviewsTest` ("paginate=0 follows the same limit policy, without cursor metadata").

**2. Endpoints:** كل collections الـ products/suppliers/categories (public + admin + trashed + nested).

**3. التصنيف:** ✅ Intentional.

**4. React — الاستراتيجية المقترحة:**
| الاستخدام | الطريقة |
|---|---|
| سكشن ثابت في الهوم (featured / new / suppliers / categories) | `paginate=0&limit=N` (N ≤ 16) — one-shot، مفيش `featured_reference_time` |
| صفحات القوايم (Products, Suppliers, Search, Supplier profile) | cursor (الافتراضي) + "Load more"/infinite scroll عن طريق `links.next` |
| Dropdown/filter list (تصنيفات للفلتر) | `paginate=0&limit=16` — ولو `total_count > count` استخدم cursor loop أو search |
| "عرض X نتيجة" | `meta.total_count` |

- ⚠️ **Numbered pagination (1,2,3 …) مش مدعوم** — مفيش page/offset. لو التصميم فيه أرقام صفحات: لازم "Load more" أو قرار باك إند.

**5/6/7.** لا تغيير.

**8. قرار؟** فقط لو التصميم فيه numbered pagination أو قايمة فلاتر لازم تعرض > 16 تصنيف رئيسي مرة واحدة.

---

### G. Restore 200 والعنصر لسه محذوف

**1. السلوك الحالي:**
- `LifecycleService::restore($source, $targets)` بيشيل بس الـ deletion blocks اللي **مصدرها** الـ source، وبعدين يعيد حساب الحذف.
- Guards قبلها:
  - Child category: الأب محذوف ⇒ 409 (`CategoryService::restoreCategory`).
  - Product: المورد/التصنيف/الأب محذوف ⇒ 409 (`ProductService::restoreProduct`).
  - Supplier/Parent: مالهمش مصدر حذف غير نفسهم.
- الـ controllers فيها branch دفاعي: لو لسه محذوف يرجّع الـ resource "unprepared" بـ `deleted_at`.

**تجربة السيناريوهات:**
| السيناريو | النتيجة |
|---|---|
| Child حُذف لوحده ثم الأب (Case C) ⇒ restore child | **409** `لا يمكن استعادة التصنيف الفرعي…` |
| ⇒ restore parent | 200، `data.deleted_at: null`، **الـ Child لسه محذوف** (عنده self block) + منتجه لسه محذوف |
| ⇒ restore child | 200، `deleted_at: null`، المنتج رجع |
| منتج حُذف لوحده ثم المورد ⇒ restore product | **409** `… محذوفة: المورد.` |
| ⇒ restore supplier | 200، `deleted_at: null`، **المنتج لسه محذوف** |
| ⇒ restore product | 200، `deleted_at: null` |
| منتج محذوف بسبب المورد بس ⇒ restore product | **409** |

**الخلاصة:** في كل السيناريوهات الواقعية، الـ **200 = العنصر نفسه رجع فعلاً** (`deleted_at: null`). الـ branch الدفاعي **مش reachable** إلا لو الداتا في حالة غير متسقة (provenance مكسور). اللي **فعلاً** بيحصل: restore للأب/المورد **ممكن يسيب أبناء/منتجات في السلة** (لو كان عليهم self-delete) — وده الصح حسب §10.3.

**2. Endpoints:** `POST /api/v1/admin/{categories|suppliers|products}/{id}/restore` — `data.deleted_at`.

**3. التصنيف:** ✅ Intentional. (تصحيح لملاحظة 9/11 في ملف 08/09: الحالة defensive، مش سلوك متوقع.)

**4. React:** بعد أي restore: **refetch** للـ trash list و`GET /admin/trashed-counts` (مش تشيل العنصر من الـ state بس)، لأن أبناء/منتجات ممكن يفضلوا. فحص `data.deleted_at` يفضل كحماية رخيصة.

**5/6.** لا تغيير.

**7. Tests:** موجود تغطية لـ Case C/guards. ممكن إضافة test صريح: restore supplier ⇒ product self-deleted يفضل في `products/trashed` و`trashed-counts.products` يعكس ده.

**8. قرار؟** لا.

---

### H. Admin product `includes[]=mainImage/galleryImages`  ✅ اتصلح

**1. السلوك الحالي:** `Admin\ProductController::show`:
```php
$includes = array_values(array_intersect($request->includes, ['supplier','category','images','deliveryAreas']));
```
بينما `ProductGetRequest` بيقبل `mainImage`, `galleryImages`، و`Product::resourceRelations()` بيدعمهم.
**تجربة:** `GET /admin/products/{id}?includes[]=mainImage&includes[]=galleryImages` ⇒ المفاتيح **مش موجودة**. بينما `GET /admin/products?includes[]=mainImage&includes[]=galleryImages` ⇒ **موجودين**.

**2. Endpoint:** `GET /api/v1/admin/products/{product}` — `mainImage`, `galleryImages`.

**3. التصنيف:** 🐞 Bug (validation بيقبل وبعدين بيتجاهل بصمت — ضد §12 "unsupported includes return a validation error, never silently …").

**4. React:** شاشة تعديل المنتج لو طلبت `mainImage` هتلاقيه `undefined`. Workaround: استخدم `includes[]=images` وفلتر `is_primary`.

**5. أصغر تصحيح:** شيل الـ `array_intersect` واستخدم الـ includes المتحقق منها (نفس اللي بيعمله الـ index)، أو ضيف `mainImage`,`galleryImages` للـ allow-list.

**6. BC:** additive فقط (مفاتيح بتظهر لما تتطلب). مفيش كسر.

**7. Tests:** admin show مع `mainImage` ⇒ object بـ `is_primary:true`؛ مع `galleryImages` ⇒ array من غير الرئيسية؛ من غير includes ⇒ المفاتيح غايبة؛ include غلط ⇒ 422.

**8. قرار؟** لا.

---

### I. رسائل الـ Hero  ✅ اتقرر واتصلح (قسم 10)

**1. الحالي:**
| ملف | سطر | الرسالة |
|---|---|---|
| `app/Http/Controllers/Admin/PlatformContent/HeroController.php` | 26 | `تم جلب البانر الرئيسي بنجاح.` |
| `app/Http/Controllers/Admin/PlatformContent/HeroController.php` | 54 | `تم تحديث البانر الرئيسي بنجاح.` |
| `app/Http/Controllers/Public/PlatformContent/HeroController.php` | 20 | `تم جلب البانر الرئيسي بنجاح.` |

والتستات بتقفلها: `tests/Feature/HeroTest.php:193, 202, 286`. (مراجع `hero_banners` في `HeroTest` والـ migrations **تاريخية/مقصودة** — بتختبر الـ rename migration — متتلمسش.)
رسائل الـ validation للـ Hero (`العنوان`, `الوصف`, `الصورة`) سليمة.

**2. Endpoints:** `GET public/platform/hero`, `GET/PATCH admin/platform/hero` — `message` بس.

**3. التصنيف:** ⚠️ Inconsistency في المصطلح (الكود اتسمّى Hero، الرسايل لسه "البانر").

**4. React:** ولا حاجة لو الفرونت مش بيعتمد على نص الرسالة (والمفروض ميعتمدش).

**5. التصحيح:** تغيير النصوص الـ 3 + تحديث الـ 3 assertions في `HeroTest`.

**6. BC:** `message` مش contract للـ logic؛ آمن.

**7. Tests:** تحديث الموجود بس.

**8. قرار؟** ✅ **اتقرر**: "الواجهة الرئيسية" — GET: `تم جلب بيانات الواجهة الرئيسية بنجاح.`، PATCH: `تم تحديث الواجهة الرئيسية بنجاح.` (اتنفذ — قسم 10).

---

### J. `CLAUDE.md` و country/city/place

**1. الحالي:** `CLAUDE.md` §13 (المتسجل في `HEAD` = `ed79528`) **اتحدث بالفعل**: بيعرّف `location` نص واحد nullable max 500، وبيمنع رجوع `country`/`city`/`place`. مراجع country/city/place الباقية في الريبو:
| مكان | الحالة |
|---|---|
| `CLAUDE.md` §13 | بيذكرهم كـ **"الهيكل القديم اللي اتشال"** — صح |
| `CLAUDE.md` §8 "country of origin" | ده `manufacturing_origin_country` للمنتج — مش متعلق |
| `tests/Feature/ContactLocationTest.php` | مقصود — بيتأكد إنهم اتشالوا والـ migration نقلت الداتا |
| `lang/ar/validation.php:192` `'address' => 'العنوان'` | attribute label قديم مش مستخدم — غير ضار |
| **`docs/frontend-api/09-…md`** inconsistency #14 + سؤال 7 | **قديم/غلط** — بيقول إن `CLAUDE.md` لسه بيقول country/city/place |

**3. التصنيف:** ✅ اتحل في `CLAUDE.md`. المتبقي **تصحيح توثيق** في ملف 09 بتاعنا.

**5. التصحيح:** (لما يتسمح بتعديل الدليل) شيل #14 وسؤال 7 من ملف 09. اختيارياً شيل `'address'` من `lang/ar/validation.php` (cleanup، مش مطلوب).

**8. قرار؟** لا.

---

### K. Phone / WhatsApp

**1. الحالي (validation + storage + output):**
| المكان | Validation | Storage | Output |
|---|---|---|---|
| Supplier `phone`/`whatsapp` (store) | `required|string` + `PhoneNumber` (max 20) | `supplier_contacts.value` (`string` 255) | `SupplierResource.phone/whatsapp` = القيمة زي ما هي |
| Supplier (update) | `sometimes|required|string` + `PhoneNumber` (القيمة القديمة لو متغيرتش بتعدّي) | upsert في contacts | نفسه |
| Contact info `phone`/`whatsapp` | `nullable|string` + `PhoneNumber` (القيمة القديمة لو متغيرتش بتعدّي) | `contact_information.phone/whatsapp` | زي ما هي |
| Admin `new_phone` | `required|string` + `PhoneNumber` + `unique|confirmed` | `users.phone` (unique) | `user.phone` |
| Login/forgot `identifier` | `string|max:255` | — | — |

- مفيش normalization غير الـ `TrimStrings` الافتراضي (مسافات الأطراف بس).
- `PhoneNumber`: أرقام ASCII `0-9` و `+` اختيارية في الأول، max 20 حرف (`PHONE_MAX_LENGTH`، الـ `+` بتتحسب). مفيش country code إجباري ولا حد أدنى. الـ `identifier` في الـ login والـ forgot مالوش قاعدة شكل.
- Login بالموبايل = **exact match** على `users.phone` (`0100 000 0000` ≠ `01000000000`).
- حد واحد لكل الأرقام: 20 حرف (`GET /admin/validation-limits` → `phone`).

**3. التصنيف:** ✅ Intentional (نص حر) — **مفيش متطلب تنسيق** في `CLAUDE.md`. الحدود المختلفة ⚠️ بسيطة.

**4. React:**
- اعرض القيمة زي ما هي. `tel:` link يشتغل مع أي صيغة تقريباً.
- `wa.me` محتاج رقم دولي من غير `+`/أصفار/مسافات — الفرونت يعمل **best-effort** (يشيل غير الأرقام؛ لو بيبدأ بـ `0` وطوله 11 يفترض مصر `20`) — ده **افتراض فرونت** مش contract.
- في login: نبّه المستخدم يكتب الرقم بنفس صيغة تسجيله.

**5. التصحيح:** لا تغيير (ممنوع نخترع متطلب تنسيق).

**8. قرار؟** **نعم لو** عايزين: تنسيق موحّد، أو تخزين E.164، أو validation للأرقام المصرية، أو حقل `whatsapp_url` جاهز.

---

## 2. Screen-to-API Mapping (الـ 18 public endpoint)

> مفيش وصول للـ Figma. أي حاجة معلّمة 🎨 = **تفصيلة UI محتاجة تتأكد من التصميم**.
> كل الـ requests: `Accept: application/json`، من غير token.

### 2.1 Homepage (Desktop + Mobile)

| السكشن (🎨 حسب التصميم) | Endpoint | Params | الحقول |
|---|---|---|---|
| Hero | `GET /public/platform/hero` | — | `title`, `description`, `image` |
| التصنيفات | `GET /public/categories` | `parent_only=1&paginate=0&limit=8..16` (+ `includes[]=children&children_limit=N` لو فيه submenu) | `id`, `name`, `image_url`, `products_count`, `children[]` |
| منتجات مميزة | `GET /public/products` | `featured=1&paginate=0&limit=8&includes[]=mainImage` | `id`, `name`, `price`, `is_featured`, `is_new`, `mainImage.url` |
| وصل حديثاً | `GET /public/products` | `new=1&paginate=0&limit=8&includes[]=mainImage` | نفسه |
| أحدث/كل المنتجات | `GET /public/products` | `paginate=0&limit=8&includes[]=mainImage` | نفسه |
| الموردين | `GET /public/suppliers` | `paginate=0&limit=8` (+ `includes[]=categories&categories_limit=3`) | `name`, `logo`, `cover`, `is_verified`, `membership_years`, `products_count` |
| إحصائيات | `GET /public/platform/statistics` | — | `years_of_experience`, `products_count`, `categories_count`, `suppliers_count` (المؤهل للعرض العام بس — B اتصلح) |
| روابط التطبيق | `GET /public/platform/app-links` | — | `platform`, `url` (اخفي لو `null`) |
| الفوتر | `contact-information`, `social-links` | — | راجع Contact Us |

- **Empty:** كل سكشن قايمته `[]` ⇒ اخفي السكشن. Hero كله `null` ⇒ fallback/إخفاء.
- **Loading:** skeleton لكل سكشن مستقل (الطلبات متوازية).
- **Error:** سكشن فشل ميوقعش الصفحة كلها.
- **Mobile:** نفس الـ endpoints؛ قلل `limit`.
- **مش مدعوم:** ترتيب/إخفاء السكشنز من الأدمن (مستبعد في V1 حسب `CLAUDE.md` §2)، carousel لأكتر من Hero واحد، banners إضافية، "الأكثر مبيعاً/مشاهدة" (مفيش مبيعات/views)، تقييمات.
- **Static غالباً 🎨:** عناوين السكشنز، نصوص "لماذا نحن"، أيقونات المميزات.

### 2.2 Products

| | |
|---|---|
| Endpoint | `GET /public/products` |
| Params | `limit=12..16`، `includes[]=mainImage`، فلاتر: `category_ids[]`, `supplier_ids[]`, `price_ranges[i][min/max]`, `featured=1`, `new=1`, `search` |
| Pagination | cursor: `links.next` (فيه `featured_reference_time`) |
| بيانات الفلاتر | تصنيفات: `GET /public/categories?parent_only=1&includes[]=children&children_limit=16&paginate=0&limit=16`؛ موردين: `GET /public/suppliers?limit=16` (+cursor/search) |
| Counter | `meta.total_count` |

- **Empty:** `data: []` + `total_count: 0` ⇒ "لا توجد منتجات" + زرار مسح الفلاتر.
- **Error:** 422 (مثلاً `price_ranges.0.max` أقل من min) ⇒ ده bug في الفلتر عندك؛ امنعه في الـ UI.
- **مش مدعوم:** ⚠️ **Sort selector** (السعر ↑↓، الأحدث، الاسم) — الترتيب **ثابت** (الأحدث ← id؛ مع `search`: الأقرب للبحث أولاً — [03](03-products.md#الترتيب)). ⚠️ **Numbered pagination**. Facet counts (عدد المنتجات لكل فلتر) — جزئياً: `products_count` بتاع التصنيف عام مش بيتأثر بباقي الفلاتر. فلتر محافظة/توصيل، فلتر خامة/لون (المواصفات نص حر). Min/max price slider bounds (مفيش endpoint يرجع أقل/أعلى سعر) — 🎨 لو الـ slider محتاج bounds يبقى static أو قرار.
- **Static 🎨:** شرائح الأسعار الجاهزة (مثلاً "أقل من 5000") — تتعرف في الفرونت.

### 2.3 Product Details

| | Endpoint | Params |
|---|---|---|
| المنتج | `GET /public/products/{id}` | `includes[]=supplier&includes[]=category&includes[]=mainImage&includes[]=galleryImages&includes[]=deliveryAreas` |
| منتجات مشابهة | `GET /public/products/{id}/similar-products` | `limit=8&includes[]=mainImage` (cursor أو `paginate=0`) |
| من نفس المورد | `GET /public/products/{id}/supplier-other-products` | نفسه |

- **الحقول:** `name`, `price` ("يبدأ من" 🎨؛ **اختياري: المفتاح بيختفي لو مفيش سعر معلن** ⇒ اخفي سطر السعر)، `description` (ممكن `null`), `specifications` (object بالمفاتيح الظاهرة؛ ترجم المفاتيح في الفرونت: `base_material`, `color`, `size`, `style_pattern`, `pieces_count`, `manufacturing_origin_country`), `delivery.available`, `delivery.period.from_days/to_days` (`0..0` = "غير محدد")، `delivery.areas[].name` (⚠️ C)، `is_new`, `is_featured`, `mainImage`, `galleryImages[]`، `supplier.{name, logo, phone, whatsapp, is_verified}`، `category.name` + `category.parent?.name` (breadcrumb).
- **Empty:** `galleryImages: []` ⇒ صورة واحدة؛ `specifications: {}` ⇒ اخفي جدول المواصفات؛ similar `[]` ⇒ اخفي السكشن.
- **Error:** **404** (`غير موجود.`) لو المنتج مش موجود **أو** مخفي/مورده أو تصنيفه مخفي ⇒ صفحة 404/"المنتج غير متاح".
- **مش مدعوم:** سلة/شراء/طلب، مفضلة، تقييمات/مراجعات، مشاركة بعدد مشاهدات، سعر قبل/بعد خصم، `price_to`، اختيار لون/مقاس (المواصفات نص حر للعرض بس)، ترتيب الصور (الرئيسية الأول ثم الباقي حسب الـ id)، فيديو.
- **Static 🎨:** زرار "تواصل عبر واتساب" = بيتبني من `supplier.whatsapp` في الفرونت (راجع K).

### 2.4 Search Results + No Results

| | |
|---|---|
| منتجات | `GET /public/products?search={raw}&limit=12&includes[]=mainImage` |
| موردين (لو التصميم بيعرضهم 🎨) | `GET /public/suppliers?search={raw}&limit=8` |
| تصنيفات (لو التصميم بيعرضها 🎨) | `GET /public/categories?search={raw}&paginate=0&limit=8` |

- ابعت النص **خام** (الباك إند بيعمل literal contains). Debounce.
- المنتجات بتطابق: اسم المنتج / اسم المورد / المسؤول / التصنيف / الأب — **مش الوصف**.
- **No Results:** `data: []` و `meta.total_count: 0` ⇒ شاشة No Results؛ ممكن تعرض اقتراحات من `featured=1&paginate=0&limit=8` أو التصنيفات (🎨).
- **مش مدعوم:** ⚠️ **endpoint بحث موحّد** (لازم 1–3 requests منفصلة)، autocomplete/suggestions مخصص (ممكن تقريبه بـ `paginate=0&limit=5`)، highlighting، تصحيح إملائي/fuzzy، search history، ترتيب بالـ relevance (الترتيب ثابت).

### 2.5 Suppliers Listing

| | |
|---|---|
| Endpoint | `GET /public/suppliers` |
| Params | `limit=12`, `includes[]=categories&categories_limit=3`, `search`, `category_ids[]` |
| Pagination | cursor `links.next` |
| الحقول | `name`, `manager`, `logo`, `cover`, `is_verified` (badge), `membership_years`, `products_count`, `parent_categories_count`, `categories[].name` |

- الترتيب ثابت: الموثّق ← الأحدث.
- **Empty:** `[]` ⇒ "لا يوجد موردين".
- **مش مدعوم:** فلتر بالمحافظة/الموقع (المورد مالوش عنوان)، تقييم المورد/trust score (مستبعد)، sort selector، فلتر "موثّق فقط" (مفيش param — ⚠️ لو التصميم فيه).

### 2.6 Supplier Profile

| | Endpoint | Params |
|---|---|---|
| الهيدر | `GET /public/suppliers/{id}` | (اختياري `includes[]=categories`) |
| تابات/فلتر التصنيفات | `GET /public/suppliers/{id}/categories` | `paginate=0&limit=16` |
| منتجات المورد | `GET /public/suppliers/{id}/products` | `limit=12&includes[]=mainImage` (+ `category_ids[]`, `search`, `price_ranges`, `featured`, `new`) |

- الحقول: `name`, `manager`, `description`, `logo`, `cover`, `phone`, `whatsapp`, `is_verified`, `membership_years` ("عضو منذ X سنة" 🎨)، `joined_at`.
- ⚠️ `products_count` جوه `/{id}/categories` **عام** (كل منتجات التصنيف) مش منتجات المورد — متعرضوش كـ "عدد منتجات المورد في التصنيف".
- **Error:** show ⇒ 404 `المورد غير متاح.` (مخفي) أو `غير موجود.`؛ `/products` و `/categories` ⇒ 404 `غير موجود.` في الحالتين.
- **Empty:** المورد مالوش منتجات مؤهلة ⇒ `[]` في الاتنين.
- **مش مدعوم:** عنوان/خريطة/ساعات عمل/سوشيال/إيميل للمورد (مستبعدين صراحة في §7)، تقييمات، "تابع المورد".

### 2.7 About Us

| Endpoint | الحقول |
|---|---|
| `GET /public/platform/about` | `name`, `bio`, `image`, `years_of_experience` (ممكن كلهم `null`) |
| `GET /public/platform/statistics` | الأرقام (المؤهل للعرض العام بس؛ و`years_of_experience` = `0` لو مش متسجل) |

- **Empty:** about كله `null` ⇒ اخفي/placeholder.
- **مش مدعوم:** فريق العمل، timeline، رؤية/رسالة/قيم كحقول منفصلة، صور متعددة/معرض، شركاء. ⇒ لو التصميم فيهم ⇒ **static** أو داخل `bio` كنص.
- `bio` نص عادي (مش HTML/Markdown — مفيش rich text) 🎨.

### 2.8 Contact Us

| Endpoint | الحقول |
|---|---|
| `GET /public/platform/contact-information` | `phone`, `whatsapp`, `email`, `location` (نص حر) |
| `GET /public/platform/social-links` | `platform` (`facebook`/`x`/`instagram`), `url` |

- **Empty:** أي حقل `null` ⇒ اخفي السطر؛ social `url: null` ⇒ اخفي الأيقونة.
- ⚠️ **مش مدعوم: فورم "تواصل معنا" / إرسال رسالة** — مفيش endpoint (والرسائل مستبعدة في V1). لو التصميم فيه فورم ⇒ **قرار** (mailto: / واتساب / endpoint جديد).
- ⚠️ **خريطة:** مفيش coordinates — `location` نص بس ⇒ إما embed بالـ search query للنص، أو صورة static، أو قرار.
- ساعات العمل 🎨 ⇒ static.

### 2.9 Dealing Guide (دليل التعامل)

- ⚠️ **مفيش endpoint** خاص بيه.
- الأقرب: `GET /public/platform/faqs` (`id`, `question`, `answer`؛ مفيش ترتيب مخصص ومفيش تصنيف للأسئلة).
- لو الشاشة خطوات/إرشادات ثابتة ⇒ **static content في الفرونت**.
- لو المطلوب يبقى قابل للتعديل من الأدمن ⇒ **قرار**: هل FAQs تكفي، ولا content جديد؟
- ⚠️ ملاحظة مرتبطة: `CLAUDE.md` §13 بيقول **Terms of Service مطلوبة كـ managed content** — ومفيش لها أي implementation (لا model ولا route). لو صفحة الشروط موجودة في التصميم ⇒ **static مؤقتاً + قرار**.

### 2.10 404 & General Error pages

| الحالة | المصدر | الـ UI |
|---|---|---|
| Route فرونت مش موجود | الفرونت | صفحة 404 |
| Show رجع 404 (`غير موجود.` / `القسم غير متاح.` / `المورد غير متاح.`) | API | صفحة 404 (ممكن تعرض الـ `message`) |
| 422 في public list | API | غالباً bug في الـ params — log + اعرض القايمة فاضية/رسالة عامة |
| 429 | API — **تحديث:** بقى متوقع في الـ public (رصيد 120 طلب/دقيقة لكل IP — [08](08-errors-and-shared-rules.md#rate_limits)) | رسالة + retry بعد `errors.retry_after_seconds` |
| 500 | API | صفحة خطأ عامة + "حاول تاني" |
| Network/timeout | الفرونت | صفحة خطأ عامة |

- اعتمد على **HTTP status** مش نص `message`. Body الخطأ دايماً `{success:false, message, errors:{}}`.
- Static 🎨: كل نصوص وصور صفحات الخطأ.

---

## 3. Confirmed Issues (H و D اتصلحوا — قسم 10)

| # | Issue | التصحيح المقترح | الملفات | Risk |
|---|---|---|---|---|
| H | Admin product show بيتجاهل `mainImage`/`galleryImages` | شيل `array_intersect` أو وسّع الـ allow-list | `app/Http/Controllers/Admin/ProductController.php` (show) + test | منخفض جداً (additive) |
| D | `specifications` `[]` في cursor product collections | منع assoc round-trip أو إعادة تحويل الفاضي لـ object في الـ formatter المشترك | `ProductResource::formatCollectionData` (و/أو `ApiResponseTrait::formatCollectionResponse`) + tests | منخفض |
| B | Public statistics بتعد المخفي | استخدام scopes الإتاحة في `PlatformStatistic::snapshot()` | `app/Models/PlatformStatistic.php` + tests | ✅ اتعمل |
| I | رسائل "البانر الرئيسي" | تغيير 3 رسائل + 3 assertions | 2 controllers + `HeroTest` | ✅ اتعمل |

## 4. No-change decisions

| # | القرار | السبب |
|---|---|---|
| A | لا تغيير | مقاوم للـ enumeration (اتأكدنا عملياً) |
| C | لا تغيير الآن | أي توحيد = breaking أو بيكذب؛ الفرونت يعمل `?? []` |
| E | لا تغيير | الاختلاف مقصود (forgot account-independent)؛ استخدموا المشترك |
| F | لا تغيير | مقصود ومتغطي بتستات؛ cursor للقوايم |
| G | لا تغيير | الـ 200+deleted_at defensive وغير reachable؛ الفرونت يعمل refetch |
| J | لا تغيير في `CLAUDE.md` | اتصلح بالفعل |
| K | لا تغيير | مفيش متطلب تنسيق |

## 5. تصحيحات الدليل نفسه (`docs/frontend-api/`) — ✅ اتطبقت

1. **08 §10 #2 + 09 inconsistency #3 + 03:** `specifications: []` بيحصل في **الـ cursor collections بس**؛ الـ show و`paginate=0` والـ nested بيرجعوا `{}`.
2. **09 inconsistency #14 + سؤال 7:** `CLAUDE.md` محدّث بالفعل — يتشالوا.
3. **09 سؤال 2:** اتجاوب — الـ cooldown identifier-keyed ومتطابق للمجهول (آمن).
4. **02 (Trashed ordering) + 09:** الترتيب **موثّق في الكود**: categories/suppliers trashed = `deleted_at DESC, id DESC`؛ ⚠️ **products trashed** بيستخدم ترتيب الـ index العادي (المميز ← الأحدث إنشاءً ← id) — inconsistency بسيطة تتسجل.
5. **08 §10 #9 + 09 #11 + flows:** الـ restore-200-but-deleted حالة defensive؛ الأهم إن الأبناء/المنتجات ممكن يفضلوا في السلة ⇒ refetch.
6. **08:** الـ 429 مفيهوش `Retry-After` header — الـ body بس.

## 6. Unrelated issues noticed (اتبلغت، متصلحتش)

1. `SendPasswordResetOtp::handle` بينادي `release(30)` عند فشل الإرسال، لكن مع `Bus::dispatchSync` مفيش queue job ⇒ `release()` **no-op** ⇒ مفيش retry (الفشل بيتسجل بـ `report()`). الـ comment "retry while useful" مضلل.
2. `app/Http/Requests/StoreSupplierContactRequest.php` مش مستخدم في أي مكان (dead code؛ وحدّه `max:20` مختلف عن الـ supplier `max:50`).
3. `change-email`: مقارنة "نفس الإيميل الحالي" case-sensitive (`$newEmail === $user->email`)، والـ `unique` بيتجاهل المستخدم الحالي ⇒ تغيير حالة الحروف بس (`Admin@x.com` ⇐ `admin@x.com`) بيعدّي كـ "إيميل جديد" وبيبدأ flow OTP كامل. أثر بسيط (من الكود، متجربش).
4. `PlatformStatistic` model عنده `launch_date` fillable/cast مش مستخدم في الحساب (الحساب من `About.experience_start_year`).
5. `lang/ar/validation.php` فيه attribute `address` قديم.
6. ترتيب `products/trashed` مختلف عن trash الموديولات التانية (قسم 5 #4).
7. لا يوجد Terms of Service رغم إن `CLAUDE.md` §13 بيعتبرها مطلوبة.

## 7. Open business questions

1. ~~**(B)** Public statistics~~ — **اتقرر**: منتجات مؤهلة؛ كل التصنيفات الظاهرة (رئيسية + فرعية)؛ كل الموردين الظاهرين حتى من غير منتجات.
2. ~~**(I)** صياغة رسائل الـ Hero~~ — **اتقرر**: "الواجهة الرئيسية".
3. **(K)** محتاجين تنسيق موحّد للأرقام (E.164 / مصري) أو `whatsapp` link جاهز من الباك إند؟
4. **(F)** التصميم فيه numbered pagination أو فلتر بيعرض > 16 تصنيف؟
5. **(Products)** التصميم فيه **Sort selector**؟ (مش مدعوم.)
6. **(Contact)** فيه **فورم تواصل** أو **خريطة**؟ (مش مدعومين.)
7. **(Dealing Guide / Terms)** static ولا محتوى يديره الأدمن؟ وإيه هيكل Terms of Service المطلوب؟
8. **(Suppliers)** فلتر "موثّق فقط" مطلوب؟
9. **(Search)** صفحة النتايج بتعرض موردين/تصنيفات جنب المنتجات؟ (هتبقى requests منفصلة.)

## 8. Suggested implementation order

1. ~~**Docs fixes** (قسم 5)~~ — ✅ اتعمل.
2. ~~**H**~~ — ✅ اتعمل.
3. ~~**D**~~ — ✅ اتعمل.
4. ~~**I**~~ — ✅ اتعمل.
5. **B** — بعد قرار التعريف.
6. أي features من أسئلة قسم 7 (sort / contact form / terms / guide) — **scope جديد**، محتاج approval منفصل.

## 9. Frontend integration warnings (ملخص)

1. استخدم `links.next` للـ cursor (فيه `featured_reference_time`)؛ متبنيش الـ URL بإيدك.
2. `paginate=0` = أول `limit` (≤ 16) مش "الكل" — قارن `count` بـ `total_count`.
3. `delivery.areas ?? []`؛ واطلب `deliveryAreas` في التفاصيل بس.
4. `specifications` دايماً object (`{}` لو فاضية) في كل مسارات المنتجات — D اتصلح.
5. الـ includes غير المطلوبة **غايبة** (مش `null`) — optional chaining.
6. Booleans في الـ query: `1`/`0` بس (`true`/`false` ⇒ 422).
7. 404 في الـ public show = غير موجود **أو** غير متاح — نفس صفحة 404.
8. مفيش sort، مفيش page numbers، مفيش بحث موحّد، مفيش contact form، مفيش Terms/Guide endpoints.
9. Hero/About/Contact ممكن يرجعوا كل القيم `null` (مش 404) — اعمل fallback.
10. Social/App links: اخفي اللي `url: null`.
11. الـ 429: استخدم `errors.retry_after_seconds` (مفيش `Retry-After` header).
12. أرقام الموبايل نص حر — بناء `wa.me` افتراض في الفرونت.
13. Public `statistics` بقت بتعد اللي الزائر يقدر يشوفه بس (B اتصلح).

---

## 10. Implementation status (2026-10-09)

| # | التصحيح | الملف | الـ Tests |
|---|---|---|---|
| H | `Admin\ProductController::show` — الـ allow-list بقى `supplier, category, images, mainImage, galleryImages, deliveryAreas` (نفس قيم `ProductGetRequest`). من غير includes السلوك زي ما هو. الـ public endpoints متلمستش. | `app/Http/Controllers/Admin/ProductController.php` | `tests/Feature/ProductIncludesAndSpecificationsShapeTest.php` |
| D | `ProductResource::formatCollectionData` — الـ items بقت دايماً من `resolve()`؛ من الـ JSON round trip بناخد `meta`/`links` بتاعة الـ paginator بس. `specifications` الفاضية بقت `{}` في الـ cursor lists زي باقي المسارات. القيم غير الفاضية متغيرتش. | `app/Http/Resources/ProductResource.php` | نفس الملف |
| L | `links.next` كان بيفقد `featured_reference_time` لما الـ GET يتبعت بـ `Content-Type: application/json` (⇒ 422 في الصفحة التانية). السبب: `Product::resolveFeaturedReferenceTime()` كان بيستخدم `$request->merge()` اللي بيكتب في الـ JSON bag للـ JSON requests، بينما الـ cursor links بتتبني من `$request->query()`. التصحيح: القيمة بتتحط في الـ query bag مباشرة. | `app/Models/Product.php` | `tests/Feature/CursorLinksContentTypeTest.php` (6 endpoints × الـ 2 header variants + traversal كامل) |
| B | `PlatformStatistic::snapshot()` — `products_count = Product::publiclyEligible()->count()`، `categories_count = Category::publiclyEligible()->count()` (رئيسية + فرعية، والفرعي أبوه لازم ظاهر)، `suppliers_count = Supplier::public()->count()` (حتى من غير منتجات). نفس scopes الـ public listings؛ `years_of_experience` وشكل الـ response متغيروش. | `app/Models/PlatformStatistic.php` | `tests/Feature/PublicStatisticsEligibilityTest.php` |
| I | رسائل الـ Hero: `تم جلب البانر الرئيسي بنجاح.` ⇐ `تم جلب بيانات الواجهة الرئيسية بنجاح.` (public + admin GET)، و `تم تحديث البانر الرئيسي بنجاح.` ⇐ `تم تحديث الواجهة الرئيسية بنجاح.` (admin PATCH). النصوص بس — مفيش تغيير في المنطق. | الـ 2 `HeroController` | `tests/Feature/HeroTest.php` (3 assertions) |

متغيرش (غير المذكور في الجدول): OTP، الـ auth، `delivery.areas`، حدود الـ pagination، الـ restore، validation الأرقام، الـ schema. (و fix L متغيرش ترتيب الـ Featured ولا semantics الـ `featured_reference_time` ولا `paginate=0`.)
