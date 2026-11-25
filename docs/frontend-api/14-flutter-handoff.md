# 14 — دليل تسليم Flutter (التطبيق العام + الإشعارات + FCM)

Flutter مسؤول عن **تطبيق الموبايل العام بس**: التصفح، والـ **feed بتاع الإشعارات**، و**FCM push**. الدليل ده خريطة للنطاق — **العقود التفصيلية** في الملفات المربوطة، و[12-notifications.md](12-notifications.md) هو المرجع للإشعارات.

**خارج نطاق Flutter (متبنيهوش):**
- أي endpoint تحت `/api/v1/admin/*` وكل `/api/v1/auth/*` (login الأدمن، الـ tokens، OTP).
- روابط التطبيق `public/platform/app-links`.
- حسابات عملاء، أو إشعارات لكل مستخدم، أو تسجيل جهاز (device token) — **مش موجودين في الباك إند**، والـ push بيتبعت لـ topic عام.
- "مقروء/غير مقروء" على السيرفر — مش موجود؛ بيتعمل محلياً (§4).

مصفوفة الـ routes لكل عميل: [00 — مين بيستخدم إيه](00-overview.md#consumers).

---

## 1. الأساسيات

- `{BASE_URL}/api/v1/public/...` — **من غير أي token** ومن غير cookies (مفيش cookie jar ولا CSRF).
- دايماً `Accept: application/json`. الـ envelope: `success` / `message` / `data` / `errors` (`errors` دايماً object) — [08](08-errors-and-shared-rules.md#2-response-envelope).
- التواريخ ISO-8601 UTC ⇒ `DateTime.parse(v).toLocal()` للعرض ([08](08-errors-and-shared-rules.md#8-data-types)).
- الصور URLs كاملة؛ `null` ⇒ placeholder. أسماء الحقول بتختلف حسب المورد (`image_url`، `logo`/`cover`، `url`، `image`) — [08](08-errors-and-shared-rules.md#أسماء-حقول-الصور).

## 2. التصفح

| الشاشة | الـ endpoints | المرجع |
|---|---|---|
| التصنيفات (منيو/شجرة) | `public/categories?parent_only=1&includes[]=children&paginate=0&limit=16`، `/{category}`، `/{category}/children` | [02](02-categories.md) |
| قايمة المنتجات + البحث والفلاتر | `public/products` (`search`، `category_ids[]`، `supplier_ids[]`، `price_ranges[]`، `new`، `featured`) | [03](03-products.md)، [07 §9](07-complete-frontend-flows.md#9-public-browsing--search--filter--pagination) |
| صفحة المنتج + المشابه + منتجات أخرى للمورد | `public/products/{product}`، `/similar-products`، `/supplier-other-products` | [03](03-products.md) |

> ⚠️ **السعر اختياري (2026-11):** المفتاح `price` ممكن **يختفي** من أي منتج (مفيش سعر معلن). في الـ model خليه `double? price` واقراه بـ `(json['price'] as num?)?.toDouble()`؛ ممنوع cast إجباري (`json['price'] as num`) لأنه هيعمل crash. لو `null` اخفي سطر "السعر يبدأ من". قوايم المنتجات فيها `meta.filterable_count` جديد (إضافة بس) — [03 G](03-products.md).
| الموردين وصفحة المورد | `public/suppliers`، `/{supplier}`، `/{supplier}/products`، `/{supplier}/categories` | [04](04-suppliers.md) |
| محتوى المنصة (حسب تصميم التطبيق) | `public/platform/about`، `contact-information`، `statistics`، `social-links`، `faqs`، `hero` | [05](05-platform-content.md)، [06](06-hero.md) |

- **Infinite scroll بالـ cursor:** اطلب `links.next` زي ما هو لحد ما يبقى `null`؛ في المنتجات بيحمل `featured_reference_time` معاه ([03](03-products.md)).
- **422 `INVALID_CURSOR`:** ابدأ القايمة من الأول مرة واحدة بنفس الفلاتر ([08](08-errors-and-shared-rules.md#invalid_cursor)). أي بحث/فلتر جديد = طلب من غير `cursor`.
- **حدود:** `search` ≤ 100 code point (`value.runes.length` في Dart)، كل array ≤ 50، `limit` ≤ 16 ([08](08-errors-and-shared-rules.md#filter_limits)).
- **404:** `غير موجود.` أو `القسم غير متاح.` / `المورد غير متاح.` ⇒ شاشة "غير متاح" (العنصر اتمسح أو اتخفى).

## 3. كتالوج المورد PDF (اختياري، حسب الـ UI)

العقد كامل في [catalog-api.md](../catalog-api.md): `GET …/catalog/eligibility` عند فتح صفحة المورد (`eligible: false` ⇒ اخفي الزرار)، `POST …/catalog` عند الضغط بس، Smart Polling على `GET …/catalog` حسب `action` و `poll_after_seconds`، و `GET …/catalog/download` لما `state = ready`.
- الموبايل (من غير CORS) يقدر يقرا `Content-Disposition`؛ احفظ الملف بنفسك (مثلاً في مجلد التطبيق ثم افتحه/شاركه). الـ download ممكن يرجع 202 أو 409 JSON بدل الـ PDF — اتشيّك على `Content-Type`.
- الكتالوج ليه حدوده الخاصة وبيبعت `Retry-After` كمان.

## 4. الإشعارات (الـ feed)

المرجع: [12-notifications.md](12-notifications.md).
- `GET public/notifications` — الأحدث نشراً أولاً، cursor عادي؛ `meta.latest_id` في **أول صفحة بس**.
- `GET public/notifications/new-count?after_id=<marker>` ⇒ `{ new_count, latest_id }`.
- **"آخر مرة شاف" محلي** (مفيش read/unread على السيرفر):
  1. أول تشغيل: `new-count` من غير `after_id` ⇒ خزّن `latest_id` كـ marker.
  2. الـ badge: `new-count?after_id=<marker>` (متغيّرش الـ marker هنا). متعملش polling أسرع من مرة في الدقيقة تقريباً (رصيد الـ public API).
  3. فتح شاشة الإشعارات: أول صفحة من الـ feed ⇒ خزّن `meta.latest_id` بتاعها ⇒ الـ badge يرجع 0.
- متقارنش `id` الإشعار بـ `latest_id` — الـ marker رقم نشر مش `id`.
- الإشعار بيختفي من الـ feed لو المنتج/المورد اتخفى أو اتحذف أو التمييز/التوثيق انتهى؛ متعرضش notification اتشالت من cache قديم كأنها لسه صالحة.

## 5. FCM push

> **حالة التحقق:** كود الإرسال في الباك إند موجود ومقبول للربط، لكن **ولا push حقيقي اتبعت لسه**. الـ push الحقيقي هيتجرّب مع فريق Flutter بعد إعداد Firebase والـ scheduler بإذن (§5.4).

### 5.1 اللي التطبيق لازم يعمله
- `firebase_messaging` (+ `flutter_local_notifications` للـ foreground) وملفات Firebase بتاعة التطبيق (`google-services.json` / `GoogleService-Info.plist`) — **مش** الـ service account بتاع السيرفر.
- اشترك في **topic واحد** حسب الـ flavor: `mr_ashraf_testing` للـ debug/test/staging، و `mr_ashraf_updates` لبناء المتجر بس. غيّرت الـ flavor ⇒ `unsubscribeFromTopic` للتاني. مفيش أي endpoint تبعت له token.
- Android: notification channel بالـ id **`mr_ashraf_notifications`** (القيمة الافتراضية لـ `FCM_ANDROID_CHANNEL_ID`)، وإذن `POST_NOTIFICATIONS` على Android 13+.
- iOS: مفتاح APNs (`.p8`) في Firebase، Push Notifications + Background Modes (Remote notifications)، و **Notification Service Extension** عشان الصورة. الصوت `default` (`FCM_IOS_SOUND`).

### 5.2 الـ payload (من `NotificationPushService::message`)
- `notification`: `title`، `body`، و `image` (بس لو URL الصورة **HTTPS**).
- `data` (كلها strings): `notification_id`، `type` (`product_featured` | `supplier_verified`)، `subject_type` (`product` | `supplier`)، `subject_id`، `published_seq`، `image_url` (`""` لو مفيش صورة HTTPS). أي `type` تاني ⇒ تجاهله.
- Android priority `high`؛ الـ TTL = 60 دقيقة (نفس حد العمر بتاع الإرسال).

### 5.3 التعامل حسب حالة التطبيق
| الحالة | المسؤولية |
|---|---|
| Foreground (`onMessage`) | الإشعار **مش** بيظهر لوحده ⇒ اعرضه بـ local notification (الصورة من `data.image_url`)، وحدّث الـ badge بـ `new-count` |
| Background / Terminated | الـ OS بيعرض الـ `notification` (Android لوحده؛ iOS بالصورة بس مع الـ Service Extension) |
| الضغط (`onMessageOpenedApp` / `getInitialMessage`) | `subject_type` + `subject_id` (حوّله int) ⇒ `GET public/products/{id}` أو `GET public/suppliers/{id}`. **404 ⇒ "العنصر غير متاح حالياً"** (ممكن يكون اتخفى/اتحذف بعد الإرسال) |

- **مفيش ضمان توصيل:** السيرفر بيبعت كل إشعار مرة واحدة بالكتير، وبس خلال 60 دقيقة من نشره؛ إخفاء/إظهار العنصر مبيعيدش الإرسال. الـ badge والقايمة من الـ API دايماً، مش من عدد الـ pushes.
- مينفعش build تجريبي يشترك في `mr_ashraf_updates`.

### 5.4 متطلبات السيرفر + تجربة push واحدة متحكم فيها (لاحقاً)
الـ push مقفول افتراضياً. عشان يشتغل في بيئة منشورة لازم كله ده (مش متفعّل دلوقتي — محتاج إذن):
1. `FCM_ENABLED=true`، `FCM_PROJECT_ID`، `FCM_CREDENTIALS_PATH` (ملف الـ service account برا الـ web root)، و `FCM_TOPIC`.
2. **حارس الـ topic:** لو `APP_ENV=production` لازم `FCM_TOPIC=mr_ashraf_updates`، وفي أي environment تاني لازم `mr_ashraf_testing`؛ والـ production topic مرفوض برا الـ production. أي حاجة تانية ⇒ الإرسال بيتوقف قبل أي request. **اتأكدوا من `APP_ENV` بتاع البيئة قبل التجربة** عشان تعرفوا الـ build التجريبي هيشترك في أنهي topic.
3. **الـ scheduler:** cron واحد `schedule:run` كل دقيقة بيشغّل `notifications:push` (الإرسال) و `notifications:sync` (نشر التمييز المستقبلي والعناصر اللي ظهرت بعدين) — [deployment.md](../deployment.md#cron-and-scheduler). **الـ cron مقفول حالياً.**

تجربة واحدة متحكم فيها (بعد الإذن بالإعداد):
1. build تجريبي مشترك في الـ topic المطابق لـ `APP_ENV` (عادةً `mr_ashraf_testing`).
2. الباك إند يتأكد من غير إرسال: `php artisan notifications:push --dry-run` (من غير token ولا HTTP ولا كتابة).
3. الأدمن يعمل حدث واحد على عنصر **اختبار** ظاهر: تمييز منتج بفترة بدأت دلوقتي، أو توثيق مورد.
4. ⇐ الإشعار يظهر في الـ feed فوراً، والـ push يوصل خلال حوالي دقيقة (أول تشغيل للـ scheduler).
5. فريق Flutter يتحقق من: foreground / background / terminated، الصورة (HTTPS بس)، والضغط والـ 404.
6. يلغوا التمييز/التوثيق بعدها؛ الإشعار يختفي من الـ feed (الـ push اللي اتبعت مبيرجعش).

## 6. الشبكة والأخطاء

- **429:** الـ 20 route العامة (ومنها الإشعارات) بتتشارك **120 طلب/دقيقة لكل IP**. موبايلات كتير ورا نفس الـ IP (شبكات الموبايل) بتتشارك الرصيد ده. استنى `errors.retry_after_seconds` ومتعيدش أوتوماتيك قبله ([08](08-errors-and-shared-rules.md#rate_limits)).
- اعمل retry محدود بـ backoff للـ timeouts/الشبكة بس — مش للـ 4xx.
- `422` = bug في الـ params عندك (اعرض رسالة عامة)، ما عدا `INVALID_CURSOR` (أعد من أول صفحة).
- `500` ⇒ رسالة عامة + إمكانية إعادة.
- خزّن (cache) المحتوى الثابت (contact / social / FAQ / about) مدة معقولة بدل ما تطلبه كل شاشة.

## 7. Postman

- Import: `postman/mr-ashraf-api.postman_collection.json` + `postman/environments/local.postman_environment.json`، واختار الـ environment ([`postman/README.md`](../../postman/README.md)).
- الفولدر المفيد لـ Flutter: **02 Public — read-only** (التصنيفات، المنتجات، الموردين، المنصة، **Notifications**)، و **03 Catalog read-only** — من غير login ومن غير أي كتابة.
- ⚠️ الـ collection بيبدأ بـ **Admin login** في **00 Setup** (لقراءة حدود الإدخال وغيرها)، وده **بيلغي أي جلسة تانية للأدمن**. لو مش عايز login، شغّل فولدر **02** لوحده — الـ requests اللي محتاجة ids بيكتشفها فولدر 00 (منتج/تصنيف/مورد عام) هتتعمل skip، والباقي (القوايم، الحدود، الـ cursors، الإشعارات) بيشتغل.
- سيناريوهات الإشعارات اللي بتغيّر بيانات (تمييز/توثيق ⇒ ظهور واختفاء في الـ feed) في فولدر **13** ومقفولة بـ flags (`allow_fixture_writes` + `allow_notification_events`) وعلى قاعدة اختبار معزولة بس.
- الحالة: الـ static verification عدّت، والـ 611 request اتنفذوا runtime على قاعدة بيانات اختبار معزولة وعدّوا ([`postman/README.md`](../../postman/README.md#runtime-verification-2026-10-22)). **Postman مبيقدرش يثبت توصيل FCM** ولا العرض على الجهاز.
