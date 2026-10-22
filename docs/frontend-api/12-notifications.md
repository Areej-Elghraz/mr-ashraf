# 12 — الإشعارات (Notifications) (2 endpoint)

Feed إشعارات **عام ومشترك** (مفيش حسابات للمستخدمين، فمفيش "مقروء/غير مقروء" على السيرفر). الأدمن مش بيكتب إشعارات بإيده. الإشعار بيتعمل لوحده في حالتين:

| `type` | امتى بيتعمل | `subject.type` |
|---|---|---|
| `product_featured` | منتج **بدأ** تمييزه (فترة شغالة دلوقتي، أو فترة مستقبلية بدأت) | `product` |
| `supplier_verified` | مورد **اتوثّق** (من غير موثّق ⇐ موثّق) | `supplier` |

| # | Method | Path | Auth |
|---|---|---|---|
| 1 | GET | `/api/v1/public/notifications` | none |
| 2 | GET | `/api/v1/public/notifications/new-count` | none |

## NotificationResource

```json
{
  "id": 12,
  "type": "product_featured",
  "title": "منتج مميز جديد",
  "body": "كنبة مودرن",
  "subject": { "type": "product", "id": 42 },
  "image_url": "https://<host>/storage/product_images/x.jpg",
  "published_at": "2026-11-01T10:00:00.000000Z"
}
```
- `subject` كفاية تفتح بيه صفحة المنتج (`/public/products/{id}`) أو المورد (`/public/suppliers/{id}`).
- `title`/`body` نص ثابت اتاخد وقت الحدث (لو اسم المنتج اتغير بعد كده، الإشعار مش بيتغير).
- `image_url`: الصورة **الحالية** (مش نسخة وقت الحدث): الصورة الرئيسية للمنتج في `product_featured`، ولوجو المورد في `supplier_verified`. `null` لو مفيش صورة. URL كامل زي باقي صور الـ API.
- `published_at` = وقت **نشر** الإشعار (UTC)، مش وقت بداية التمييز. تمييز بيبدأ في المستقبل بيتنشر خلال حوالي دقيقة من بدايته الفعلية بتوقيت UTC — **بشرط** إن الـ scheduler بتاع السيرفر (cron كل دقيقة) يكون شغال. طول ما هو مش شغال، الإشعارات دي **مش مضمون تتنشر** (شوف [إمتى الإشعار يظهر](#إمتى-الإشعار-يظهر)).
- `id` هوية الإشعار بس. **مش** هو الـ marker بتاع العدّ (شوف `latest_id` تحت). متقارنش `id` بـ `latest_id`.

## إمتى الإشعار يظهر

الإشعار يظهر في الـ feed وفي العدّ **بس** طول ما:
- المنتج/المورد ظاهر للعامة (نفس قواعد ظهوره في الـ API العامة: مش مخفي ومش محذوف، والمنتج مورده وتصنيفه ظاهرين)، و
- الحدث نفسه لسه "ساري": المنتج **لسه مميز** في نفس فترة التمييز اللي عملت الإشعار، أو المورد **لسه موثّق** من نفس التوثيق.

يعني:
- فترة التمييز خلصت، أو اتلغت، أو المورد اتلغى توثيقه ⇐ الإشعار يختفي ومش بيرجع تاني. لو اتميّز أو اتوثّق تاني بعد كده ⇐ ده إشعار **جديد**.
- المنتج اتخفى ورجع ظهر (والتمييز لسه نفسه) ⇐ نفس الإشعار القديم بيرجع في مكانه، **من غير** ما يتحسب جديد في `new_count`.
- منتج أو مورد كان مخفي وقت الحدث ⇐ مفيش إشعار لحد ما يظهر. لما يظهر (والحدث لسه ساري) ⇐ بيظهر كإشعار **جديد** وقتها. ممكن ده ياخد لحد دقيقة.
- المنتج/المورد اتحذف نهائياً ⇐ الإشعار مش بيرجع أبداً.

**اعتماد على الـ scheduler:** إشعار بيتنشر **وقت الحفظ** (منتج ظاهر تمييزه بدأ فعلاً، أو مورد ظاهر اتوثّق) مش محتاج حاجة. أما (1) التمييز اللي بيبدأ في المستقبل، و(2) المنتج/المورد اللي كان مخفي وقت الحدث واتظهر بعدين، فبيتنشروا من الـ scheduler بتاع السيرفر (كل دقيقة). طول ما الـ cron بتاع السيرفر مقفول، الحالتين دول **مش مضمون يتنشروا**؛ التمييز نفسه (`is_featured`، فلتر `featured`) شغال عادي.

> فترة تمييز مستقبلية بتعمل الإشعار لما تبدأ (لحد دقيقة بعد البداية)، مش وقت ما الأدمن يحفظها.

---

## 1) GET `/api/v1/public/notifications`

**A.** الإشعارات الظاهرة، الأحدث نشراً الأول. نفس شكل الـ collection بتاع باقي الـ API (`data` array، و`meta`/`links` برا).

**B. Query**

| Param | Rules |
|---|---|
| `limit` | 1..16، الافتراضي 4 |
| `paginate` | boolean، الافتراضي `true` (cursor). `0` = صفحة واحدة بالـ `limit` من غير cursor |
| `cursor` | من `links.next` / `meta.next_cursor` |

**D. 200 — أول صفحة**
```json
{
  "success": true,
  "message": "تم جلب الإشعارات بنجاح.",
  "data": [ { "id": 12, "type": "product_featured", "title": "منتج مميز جديد", "body": "كنبة مودرن", "subject": { "type": "product", "id": 42 }, "published_at": "2026-11-01T10:00:00.000000Z" } ],
  "meta": { "path": "…", "per_page": 4, "next_cursor": null, "prev_cursor": null, "total_count": 1, "latest_id": 7, "count": 1 },
  "links": { "first": null, "last": null, "prev": null, "next": null }
}
```
- `meta.latest_id` بييجي في **أول صفحة بس** (ومع `paginate=0`). الصفحات اللي بعدها (`cursor`) مفيهاش `latest_id`.
- "Load more" ثابت: إشعار جديد اتنشر بين صفحتين مش بيزحزح الصفحات. اللي يجيب الجديد هو traversal جديد من غير `cursor`.
- لا يوجد إشعارات ⇐ `data: []` و`meta.latest_id` ممكن يكون `0`.
- أخطاء: 422 لـ `limit`/`paginate` غلط أو `INVALID_CURSOR` ([08](08-errors-and-shared-rules.md#invalid_cursor))، و429 من رصيد الـ public API ([08](08-errors-and-shared-rules.md#rate_limits)).

---

## 2) GET `/api/v1/public/notifications/new-count`

**A.** عدد الإشعارات الجديدة من آخر مرة المستخدم فتح شاشة الإشعارات (badge).

**B. Query**

| Param | Rules |
|---|---|
| `after_id` | اختياري، integer ≥ 0. القيمة اللي التطبيق خزّنها من آخر `latest_id` |

**D. 200**
```json
{ "success": true, "message": "تم جلب عدد الإشعارات الجديدة بنجاح.", "data": { "new_count": 2, "latest_id": 9 } }
```
- `latest_id` = رقم آخر **نشر** على السيرفر كله (marker عام، مش `id` إشعار، ومش بيقل لو آخر إشعار اختفى).
- `new_count` = الإشعارات **الظاهرة دلوقتي** اللي اتنشرت بعد `after_id` ولحد `latest_id`.
- من غير `after_id` ⇐ `new_count = 0` (أول تشغيل للتطبيق، خزّن `latest_id` كبداية).
- `after_id` ≥ `latest_id` ⇐ `new_count = 0`.

**E. 422** لو `after_id` مش integer ≥ 0. **429** لو الـ IP عدّى رصيد الـ public API (120 طلب/دقيقة مشترك مع باقي الـ public routes) ⇐ استنى `errors.retry_after_seconds` ([08](08-errors-and-shared-rules.md#rate_limits)). عشان كده متعملش polling لـ `new-count` أسرع من مرة كل دقيقة تقريباً.

**F. الـ flow في التطبيق**
1. أول تشغيل: نادِ `new-count` من غير `after_id` ⇐ خزّن `latest_id`.
2. كل شوية (أو لما التطبيق يفتح): `new-count?after_id=<المخزّن>` ⇐ اعرض `new_count` على الـ badge. **متغيّرش** القيمة المخزّنة هنا.
3. لما المستخدم يفتح شاشة الإشعارات: اعرض أول صفحة من الـ feed، وخزّن `meta.latest_id` بتاعها ⇐ العدّ يرجع `0`.

---

## Push notifications (FCM) — Flutter

السيرفر بيبعت كل إشعار **اتنشر وظاهر** مرة واحدة لـ **FCM topic**. مفيش device tokens بتتبعت للباك إند ولا endpoint للتسجيل: التطبيق بيشترك في الـ topic بس.

> **متطلبات الـ push الحقيقي:** الإرسال مقفول افتراضياً، وبيحتاج إعداد Firebase على السيرفر (`FCM_ENABLED=true` و `FCM_PROJECT_ID` و `FCM_CREDENTIALS_PATH` و `FCM_TOPIC` المطابق للـ environment) **و** الـ scheduler شغال (`schedule:run` كل دقيقة ⇒ `notifications:push`). طول ما ده مش متفعّل، الـ feed شغال عادي لكن مفيش push. خطوات التجربة المتحكم فيها مع Flutter: [14 §5.4](14-flutter-handoff.md#54-متطلبات-السيرفر--تجربة-push-واحدة-متحكم-فيها-لاحقاً).

### الـ Topic
| Build | Topic |
|---|---|
| Production (المتجر) | `mr_ashraf_production` |
| Debug / Test / Staging | `mr_ashraf_testing` |

- اشترك في topic **واحد بس** حسب الـ flavor (`FirebaseMessaging.instance.subscribeToTopic(...)`)، ولو الـ flavor اتغير اعمل `unsubscribeFromTopic` للتاني.
- **مينفعش** build تجريبي يشترك في `mr_ashraf_production`.

### الإعداد
- package `firebase_messaging` (+ `flutter_local_notifications` لعرض الإشعار والتطبيق مفتوح).
- ملفات Firebase بتاعة التطبيق (`google-services.json` / `GoogleService-Info.plist`) جوه التطبيق — دي **مش** الـ service account بتاع السيرفر، ومتحطش أي ملف سيرفر في التطبيق.
- iOS: مفتاح APNs (`.p8`) متضاف في Firebase، و Push Notifications + Background Modes (Remote notifications) في Xcode.
- اطلب إذن الإشعارات: iOS، و Android 13+ (`POST_NOTIFICATIONS`).
- Android: اعمل notification channel بالـ id **`mr_ashraf_notifications`** (الإشعار بيوصل عليه). الصوت في iOS `default`.

### الصورة في الـ Push
- لو صورة المنتج أو لوجو المورد ليها URL بـ **HTTPS**، السيرفر بيبعتها في `notification.image`، وفي `apns.fcm_options.image` مع `mutable-content: 1` لـ iOS، وفي `data.image_url`. لو مفيش صورة أو الـ URL مش HTTPS (زي `http://localhost` وقت التطوير) الـ push بيتبعت من غير صورة و`data.image_url` = `""`.
- **Android:** بيعرض الصورة لوحده (big picture) في الخلفية. أقصى حجم للصورة **1 MB**؛ صورنا ممكن توصل 2 MB ومش بنضغطها، فالصورة الكبيرة ممكن متظهرش (الإشعار نفسه بيوصل). JPEG/PNG مدعومين بالكامل؛ WebP/GIF الدعم بيختلف.
- **iOS:** لازم **Notification Service Extension** في التطبيق (`FirebaseMessaging` / `FIRMessagingExtensionHelper`)، وإلا الإشعار بيوصل من غير صورة.
- **التطبيق مفتوح (foreground):** اعرض الصورة في الـ local notification من `data.image_url` (`BigPictureStyleInformation` في `flutter_local_notifications`).
- الصورة اللي في الـ push هي الصورة وقت الإرسال؛ الـ feed بيرجّع الصورة الحالية دايماً.

### شكل الرسالة
```json
{
  "notification": { "title": "منتج مميز جديد", "body": "كنبة مودرن" },
  "data": {
    "notification_id": "12",
    "type": "product_featured",
    "subject_type": "product",
    "subject_id": "42",
    "published_seq": "7",
    "image_url": "https://<host>/storage/product_images/x.jpg"
  }
}
```
- كل قيم `data` **strings** (حوّل `subject_id` لـ int بنفسك).
- `title`/`body` = نفس اللي في الـ feed.
- `type`: `product_featured` أو `supplier_verified`. أي نوع تاني تجاهله.

### التعامل
| الحالة | اعمل إيه |
|---|---|
| التطبيق مفتوح (`onMessage`) | الإشعار **مش** بيظهر لوحده: اعرضه بـ local notification، وحدّث الـ badge بنداء `new-count` |
| الضغط على الإشعار (`onMessageOpenedApp` / `getInitialMessage`) | افتح `/api/v1/public/products/{subject_id}` أو `/api/v1/public/suppliers/{subject_id}` حسب `subject_type`. لو رجع **404** ⇐ اعرض "العنصر غير متاح حالياً" |
| الـ badge والقايمة | **الـ API هي المرجع** (`new-count` و الـ feed)، مش عدد الـ pushes |

### حدود لازم التطبيق يستحملها
- **مفيش ضمان توصيل:** الـ push ممكن **يضيع أحياناً** (السيرفر بيبعت مرة واحدة بالكتير ومش بيعيد لو النتيجة مش أكيدة، و FCM نفسه best-effort، والجهاز ممكن يكون مقفول أو الإشعارات مقفولة). عشان كده الـ badge والـ feed لازم يتحدّثوا من الـ API.
- **التأخير:** لحد حوالي دقيقة بعد النشر، والإشعار بيتبعت بس خلال **60 دقيقة** من نشره (بعدها مش بيتبعت، بس بيفضل في الـ feed).
- الإشعار اللي اتبعت بيوصل مرة واحدة: إخفاء المنتج/المورد وإظهاره تاني **مش** بيبعت push تاني.
- ممكن push يوصل لعنصر اتخفى أو اتحذف بعدها بثواني ⇐ الـ 404 اللي فوق.

### الاختبار
- استخدم build تجريبي مشترك في `mr_ashraf_testing` بس، مع سيرفر غير الـ production (`FCM_TOPIC=mr_ashraf_testing`). السيرفر بيرفض يبعت لـ `mr_ashraf_production` من أي بيئة غير الـ production.
