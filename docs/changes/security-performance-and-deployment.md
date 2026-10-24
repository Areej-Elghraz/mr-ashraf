# الأمان والأداء والكاش والنشر

> **التشغيل خطوة بخطوة:** [runbook Hostinger](../deployment/hostinger-production-runbook.md). **المرجع الهندسي:** [`deployment.md`](../deployment.md).

## 1. الأمان

| المجال | اللي متنفذ (من الكود) | Commit |
|---|---|---|
| الحسابات | أدمن واحد (`User`). Sanctum Bearer: **access** ساعتين (ability `access`)، و**refresh** 14 يوم (ability `refresh`)، بـ `expires_at` على التوكن نفسه. الـ login بيلغي التوكنات اللي قبله (session واحدة). `sanctum:prune-expired --hours=24` في الـ scheduler | موجود قبل كده + `087da80` |
| الـ OTP | 6 أرقام، صلاحيته 5 دقايق، وcooldown دقيقتين، وأقصى 5 محاولات غلط، والـ grant 10 دقايق. **محفوظ كـ HMAC-SHA256 بمفتاح `APP_KEY`** ومقارن بـ `hash_equals`. Forgot-password بيبعت **بعد** الـ response، من غير ما يكشف إذا الحساب موجود ولا لا | موجود + `96e8f9b` (الطول) |
| Rate limits | `public-api` 120 في الدقيقة لكل IP على 20 route عام. `auth-login` 5 و`auth-forgot-password` 3 و`auth-verify-otp` 5 و`auth-reset-password` 5 في الدقيقة، **كل واحد بعداد مستقل**. الكتالوج: حدين لكل route. الأدمن: مفيش throttle | `52552fd`، `d024096`، `63ce994` |
| Validation | Form Requests لكل endpoint، وحدود بحث وفلاتر ([هنا](validation-and-limits.md)) | `52552fd`، `96e8f9b` |
| رفع الملفات | MIME حقيقي، و2MB، و**من غير SVG**، و`CatalogSafeImage` (أبعاد وCMYK وICC)، والملف بيتخزن من غير تعديل، والقديم بيتمسح **بعد** الـ commit | `9045e2d`، `96e8f9b` |
| CORS | `config/cors.php`: origins من `CORS_ALLOWED_ORIGINS` بالظبط، و`supports_credentials=false`، ومفيش `*` | `a6e5fac` |
| الأخطاء | كل `api/*` بيرجع envelope عربي. الـ 500 دايماً رسالة عامة **حتى لو `APP_DEBUG=true`** (`ProductionHttpPolicyTest`) | موجود + تست في `a6e5fac` |
| التخزين | الصور على `public` (`storage/app/public`). الـ PDFs والـ quarantine وكاش الكتالوج **خاصين** (`storage/app/private`، من غير URL) | `4ed476d`، `0d4df15` |
| الأسرار | `.env` والـ logs و`storage/*` متجاهلين. ملف FCM **برّه المشروع إجباري** + `.gitignore`. توكن Cloudflare في `.env` بس، وعمره ما بيتسجل. **اتعمل فحص لكل الـ diff من `bb40c28`: مفيش أسرار** (القسم 6) | `b332cb7`، `8dd1dca` |
| ملفات خطيرة | اتشال 12 سكريبت debug و`fix_*` كانوا في جذر المشروع | `8dd1dca` |
| الداتابيز | Transactions في كتابات الـ domain، وتخزين UTC بـ `DATETIME`، و40 migration (32 + 8 جديدة، ومفيش تعديل على القديمة) | `82a77aa` |

**HTTPS والـ proxy:**
- روابط الصور بتتبني بـ `url()` / `asset()` من **scheme وhost الطلب نفسه** (اتأكد بتست).
- مفيش `trustProxies`، ومفيش `URL::forceScheme`، ومفيش Trusted Hosts، ومفيش signed URLs.
- لو فيه CDN أو proxy قدام PHP، **لازم يتأكد** (الـ runbook الخطوة 20) قبل أي تعديل.

## 2. CORS لكل بيئة (القرار والدليل)
**الدليل على Vercel:** الـ bundle المنشور على `https://mr-ashraf.vercel.app` (اتنزل يوم 2026-10-24) فيه `axios.create({ baseURL: "https://api.mrashraf.net/api/v1" })`.
- يعني بيكلم **الـ API الحقيقي في الإنتاج**، ومفيش backend منفصل.
- ده build **للموقع العام**: كل الـ calls `GET public/*`، ومفيش `admin` ولا `auth`، و`withCredentials` مش متحدد.

| البيئة | `.env` الباك إند | ملاحظة |
|---|---|---|
| **Hostinger (production)** | `CORS_ALLOWED_ORIGINS=https://mrashraf.net,https://manage8.mrashraf.net,https://mr-ashraf.vercel.app` | Vercel متضاف **صراحة** لأنه بيكلم الـ API الحقيقي. **من غير localhost ومن غير `*`.** لو بطّل يستخدم الـ API الحقيقي، شيله |
| Production من غير المتغير | `https://mrashraf.net` و`https://manage8.mrashraf.net` بس | الافتراضي في `config/cors.php` |
| **محلي** | `CORS_ALLOWED_ORIGINS=http://localhost:5173,http://localhost:5174` | في `.env` المحلي بتاعك (موجود في `.env.example`) |

- **`www`:** مش مطلوب، لأن `https://www.mrashraf.net` بيتحول 301 قبل ما الصفحة تفتح.
- **الـ preflight:**
  - كل الـ methods (`allowed_methods: *`) وكل الـ headers (`Authorization`، `Content-Type`).
  - الرد 204، وفيه `Access-Control-Allow-Origin: <origin بالظبط>`، **ومن غير `Allow-Credentials`**.
  - متغطي في `ProductionHttpPolicyTest`: 8 تستات، منهم الـ list الإنتاجي مع Vercel.
  - **مرفوض:** `https://evil.vercel.app`، و`https://mr-ashraf-git-x.vercel.app`، و`http://…`، و`localhost`.
- **أمان السماح لـ Vercel:**
  - الـ origin ده بيقدر **يقرا responses الـ API من المتصفح**. الـ public endpoints أصلاً متاحة لأي حد بـ curl.
  - **CORS مش authentication.** أي طلب أدمن لسه محتاج Bearer token بـ ability `access`، والـ validation والـ rate limits شغالين زي ما هم.
  - **المخاطرة:** لو اتنشر على `mr-ashraf.vercel.app` كود فيه admin login، الأدمن هيبقى بيكتب باسوورده الحقيقي على دومين اختبار، والتوكن هيتخزن في `localStorage` بتاعه. **الحل:** ما تستعملش اللوحة الحقيقية من Vercel.
  - **ما تحطش أبداً `*.vercel.app`** (أي حد يقدر ينشر عليه).
- **⚠️ ملاحظة للفرونت (bug عندهم):** الـ bundle بيطلب **`/public/search`**، وده endpoint **مش موجود** في الـ API (`routes/api.php`)، فهيرجع 404. البحث بيتعمل بـ `search=` على `public/products`، و`public/suppliers`، و`public/categories`. **ما فيش endpoint جديد** (قرار). التفاصيل والأمثلة في [search-ordering-and-pagination.md §2.1](search-ordering-and-pagination.md#21-الـ-endpoints-الصح-للبحث-بدل-publicsearch).

## 3. الكاش
- **Redis: مش مستخدم ولا مطلوب.** الكاش والـ sessions والـ queue كلهم `database`.
  - **الكاش:** جداول `cache` و`cache_locks`.
  - **`maintenance:prune-cache`** (03:15 UTC) بيمسح المنتهي بس. **ممنوع `cache:clear`.**
- **المفاتيح الموجودة فعلاً:**

  | المفتاح | المدة |
  |---|---|
  | OTP، والـ grants، والـ cooldowns | 5 دقايق / 10 دقايق / دقيقتين |
  | `pending_email_{id}` و`pending_phone_{id}` | 10 دقايق |
  | عدادات الـ rate limiter | دقيقة |
  | `catalog-request:{supplier}` (lock) | — |
  | `catalog-pdf-worker` (lock) | 900 ثانية |
  | `catalog:renderer:next_request_at` / `paused_until` / `rate_limit_strikes` | — |
  | fingerprint أصول الكتالوج | `rememberForever`، بيتغير لما الملفات تتغير |
  | mutexes الـ scheduler (`withoutOverlapping`) | — |

- **مفيش كاش لـ responses القراءة:** المنتجات والموردين والأقسام بيتحسبوا من الداتابيز كل طلب، ومفيش `ETag` ولا `max-age`. الكتالوج `no-store`.
- **الـ cookies والـ sessions:** الـ API stateless (Bearer). `SESSION_DRIVER=database` بيتستخدم في route الويب `/` بس.
- **توصيات للفرونت** (نظرية، مش متقاسة):
  - **ينفع يتكاش في الذاكرة:** المحتوى الثابت (Hero، About، FAQ، الروابط، والتواصل)، والمحافظات، و`validation-limits`.
  - **لازم يفضل fresh:** القوائم، والمنتج، والإشعارات، وحالة الكتالوج.
  - **الصور:** الـ URLs ثابتة (اسم الملف بيتغير لما الصورة تتغير)، فكاش المتصفح العادي كفاية.

<a id="performance"></a>
## 4. الأداء (قياسات حقيقية، MariaDB 11.8.9 معزول، 2026-10-24)

**الداتا:**

| الداتا | المنتجات | الموردين | الأقسام |
|---|---|---|---|
| D2k | 2,000 | 200 | 120 |
| D10k | 10,000 | 2,000 | 360 |
| S10k | 10,000 | 10,000 | 360 |

**القياس:** طلبات HTTP جوه Laravel، و7 مرات لكل endpoint، والرقم هو الـ median.

| Endpoint (D10k) | قبل | بعد `eb781a9` |
|---|---|---|
| أقسام عامة: أول صفحة / الصفحة التانية / بحث | 391 / 334 / 516ms | **111 / 107 / 142ms** |
| `parent_only` + children / أقسام المورد / الإحصائيات العامة | 263 / 195 / 136ms | **89 / 61 / 52ms** |
| إحصائيات لوحة التحكم | 203ms | **30ms** |
| منتجات عامة: أول صفحة / الصفحة 60 / بحث شائع | 72 / 68 / 91ms | ما اتغيرتش |
| منتجات الأدمن / موردين الأدمن / أقسام الأدمن | 29 / 19 / 10ms | ما اتغيرتش |
| موردين عامة (S10k: 10,000 مورد) | — | 146–207ms (و318ms مع `includes`) |

- **الإثبات:** 2,926 response كاملين **متطابقين byte-by-byte** بين الكود القديم والجديد، وكمان على داتا متغيرة (مسح وإخفاء).
- **الـ indexes الموجودة:**
  - `products`: `category_id`، `supplier_id`، `deleted_at`، `featured_from`، `featured_until`، `new_started_at`؛
  - `suppliers` و`categories`: `deleted_at`، و`categories.parent_id`؛
  - الـ blocks: `blockable` و`source` و unique؛
  - `product_images.product_id` و`is_primary`.
- **ما اتضافش:** index `products(created_at, id)`. القياس في الداتابيز المؤقتة بس: من 71 لـ 42ms عام، ومن 30 لـ 20ms أدمن، والبحث ما اتغيرش. ده **تحسين اختياري** لو الداتا عدّت 50 ألف.
- **قيد معروف:** الموردين العام (O(موردين)) لأن الترتيب بالعدد. الحل الوحيد عمود counter، وده تغيير معماري.

## 5. النشر والـ MariaDB

### التحقق على MariaDB 11.8.9 (معزول، 2026-10-24)
| البند | النتيجة |
|---|---|
| `migrate` على داتابيز فاضية | **40 Ran**، وصف `heroes` اتعمل |
| الترتيب | migrate ثم `DB_TIMEZONE=+00:00` (الـ session = `+00:00`) ثم `db:seed` (أدمن واحد و27 محافظة، وإعادته من غير تكرار) ثم `config:cache` و`route:cache` و`view:cache` (exit 0) |
| `schedule:list` | 5 مهام بالظبط |
| migration `2026_10_24` على schema قديمة | up ثم down مرتين ثم up مرتين: صح (العمود بعد `image`، والصفوف والصور محفوظة) |
| كل التستات على MariaDB (من غير 7 classes و2 methods DDL الموثقين) | **1116 تست: 1088 نجح، 0 فشل، 0 error، 28 skipped** |
| `CatalogGenerationMariaDbTest` (بالـ gate) | **10/10** |

<a id="mariadb-test-portability"></a>
### الـ 6 مشاكل اللي اتصلحت في تستات MariaDB (تستات بس، والكود ما اتغيرش)
| التست | السبب المثبت | التصليح |
|---|---|---|
| `AdminCategoryOrderingTest::test_admin_index_query_has_an_explicit_newest_first_order` | بيدور على `"categories"` (علامات SQLite)، وMariaDB بيكتبها `` `categories` ``. الـ ORDER BY نفسه صح | توحيد العلامات قبل المقارنة |
| `GovernorateEndpointTest::test_lists_governorates_for_the_admin_as_id_and_name_only` | IDs ثابتة (1، 2). MariaDB ما بيرجّعش AUTO_INCREMENT بعد rollback | ياخد الـ ids من الصفوف اللي اتعملت |
| `ProductForceDeleteTest::test_force_delete_cleans_overlapping_provenance_…_same_id` | كان مفترض إن id القسم = id المنتج بالصدفة (الاتنين 1 على SQLite) | يدوّر على القسم بنفس الـ id أو يعمله بـ id صريح |
| `ProductForceDeleteTest::test_failed_force_delete_rolls_back_and_keeps_files` | `DROP TABLE`، وده DDL بيعمل commit لـ transaction التست على MariaDB | partial mock لـ `LifecycleService::cleanProvenanceForForceDeletedRecords` بيرمي exception، نفس الخطوة بالظبط ومن غير DDL |
| `PhoneNumberValidationTest::test_audit_command_fails_clearly_when_the_database_is_unavailable` | بيرجّع `database.default` لـ `'sqlite'` ثابت بدل الاتصال الأصلي | بيحفظ الـ default الأصلي ويرجّعه |
| `DropLegacyCategoryCatalogCoverMigrationTest` (up/down) | DDL مقصود (اختبار migration)، + bug قديم (`whereKey` كان بيعدّل 0 صف، واتصلح في `8011cce`) | skip على MariaDB زي ما `PlatformNotificationTest` بيعمل. المسار ده اتأكد على MariaDB بسكريبت منفصل |

**النتيجة:** SQLite 34/34. MariaDB 32 نجحوا + 2 skipped (الـ DDL) + 0 فشل. **مفيش bug في الكود.**

### متطلبات Hostinger اللي لسه ما اتأكدتش
- PHP 8.4.1+ للويب والـ CLI بنفس الإصدار، والـ 17 extension.
- جذر الموقع = `public/`، و`symlink`، و`link`.
- cron كل دقيقة، و`litespeed_finish_request`.
- حد الـ body 20MB.
- SMTP (`MAIL_SCHEME`).
- curl CA، والاتصال الخارج لـ Cloudflare وGoogle.
- الـ proxy أو CDN، وإصدار MariaDB.

الخطوات كلها في الـ [runbook](../deployment/hostinger-production-runbook.md).

## 6. فحص الـ commits قبل الـ push
- **مفيش أسرار** في `git diff bb40c28 HEAD`:
  - `.env.example` فيه placeholder بس (`your_api_token`)؛
  - في تست، مفتاح وهمي (`-----BEGIN PRIVATE KEY-----x`)؛
  - متغيرات Postman السرية فاضية؛
  - الإيميلات `example.*` أو `.invalid` أو أصحاب مكتبات في `composer.lock`؛
  - مفيش `.env` ولا `.sql` ولا مفاتيح متسجلة.
- **الملفات اللي برّه git ومش هتترفع:** صور `catalog-templates/assets/images/*.jpg|svg` بتوعك، و`docs/frontend-api*.zip|rar`، والملف اللي اسمه `how --format= --name-only b332cb7`.

## 7. خطة الـ backup والـ push (**ما اتنفذتش**، مستنية موافقتك)
- **مش موجود حالياً:** الـ branch `backup/pre-production-2026-10-24`، لا محلي ولا على GitHub.
- **ليه آمن:** `origin/main` = `bb40c28`، والـ local قدامه 52 commit (53 بالـ audit) ومش وراه بحاجة، يعني **fast-forward** من غير merge ولا force.

```bash
# 1) اتأكد إن GitHub ما اتغيرش (قراءة بس)
git ls-remote origin refs/heads/main                  # المتوقع: bb40c28386eca6036ea086926c4d170305cf7d15
# 2) backup لـ main الحالي على GitHub (بيضيف branch بس)
git push origin bb40c28386eca6036ea086926c4d170305cf7d15:refs/heads/backup/pre-production-2026-10-24
git ls-remote origin refs/heads/backup/pre-production-2026-10-24   # نفس الـ hash
# 3) تحديث main بـ fast-forward بس (بيرفض لو مش fast-forward)
git push origin main
git ls-remote origin refs/heads/main                  # = git rev-parse HEAD
```

- **ممنوع:** `--force`، ونفّذ الخطوة 3 بس بعد ما الخطوة 2 تتأكد.
- **الـ worktree:** `feature/fcm-push` (`../mr-ashraf-fcm`) محلي وموجود كله في `main`. مالوش علاقة بالـ push، وحذفه قرارك.
