# الإشعارات و FCM: التوثيق التقني الكامل

> **المرجع للفرونت و Flutter:** [`docs/frontend-api/12-notifications.md`](../frontend-api/12-notifications.md) و[`14-flutter-handoff.md`](../frontend-api/14-flutter-handoff.md). **التشغيل:** [`deployment.md`](../deployment.md#push-notifications-firebase-cloud-messaging) والـ [runbook](../deployment/hostinger-production-runbook.md) الخطوة 21.
>
> **Commits:** `a41eae9` (الـ feed)، `b332cb7` (FCM)، `445821f` (الصور)، `1337141` (MariaDB)، `97c4163` (المفاتيح).

**المهم:** فيه حاجتين منفصلتين:
- **الـ feed** في الداتابيز والـ API: شغال من غير Firebase.
- **الـ push** عن طريق FCM: **مقفول** (`FCM_ENABLED=false`)، ومحتاج إعداد Firebase + cron.

## 1. الداتابيز
| الجدول أو العمود | الغرض |
|---|---|
| `platform_notifications` | صف ثابت لكل activation: `type` (`product_featured` / `supplier_verified`)، و`activation`، و`product_id` **أو** `supplier_id` (FK بـ `nullOnDelete`)، و`title`، و`body`، و`published_seq` و`published_at` (null لحد ما يتنشر)، وحالة الـ push (`push_state`، `push_attempts`، `push_next_attempt_at`، `push_last_attempted_at`، `push_last_error`، `pushed_at`) |
| `platform_notification_locks` | صف واحد بـ `last_published_seq`، بيتعمله lock وقت تخصيص رقم النشر (ترتيب عام متسق) |
| `products.featured_activation_seq`، `suppliers.verification_seq` | رقم كل تفعيل (تمييز / توثيق)، عشان الإشعار القديم ما يرجعش "حالي" |

**القيود:**
- CHECK على `type` بس، لأن MariaDB بيرفض CHECK على عمود FK فيه `ON DELETE` (error 1901).
- `PlatformNotification` (saving guard) بيمنع تغيير `type` أو `product_id` أو `supplier_id` بعد الإنشاء، وبيفرض الـ subject المناسب للنوع.

## 2. الإنشاء والنشر
- **الكاتب الوحيد:** `App\Services\NotificationService`.
  - **التمييز** (`ProductService`) والتوثيق (`SupplierService`) بيسجلوا الإشعار **جوه نفس transaction** الكتابة.
  - العنوان ثابت، و`body` = اسم المنتج أو المورد (أقصاه 255).
- **النشر** (`published_seq`): بيحصل لما الـ subject يبقى **ظاهر للعامة** والـ activation لسه هو الحالي.
- **`notifications:sync`** (الـ scheduler، كل دقيقة، `withoutOverlapping(5)`):
  - بينشر schedules التمييز اللي **بتبدأ في المستقبل**، والـ subjects اللي اتخفت وبعدين ظهرت.
  - **من غير الـ scheduler** الحالتين دول **ما بيتنشروش**، والكتابة الفورية بس هي اللي بتتنشر.
- **مفيش إشعار بأثر رجعي** للتمييزات أو التوثيقات القديمة.
- **مفيش endpoints للأدمن:** الأدمن ما بيكتبش ولا يمسح إشعارات بإيده.
- **Force delete:** الـ FK بيبقى null، والصف بيفضل كتاريخ بس، ومش بيظهر في الـ feed ولا في الـ count.

## 3. الـ API العام (`public-api` limiter: 120 في الدقيقة لكل IP)
| Endpoint | الوصف |
|---|---|
| `GET /api/v1/public/notifications` | cursor collection، الأحدث نشراً الأول (`published_seq` DESC). `limit` من 1 لـ 16. `meta.latest_id` في أول صفحة بس. كل عنصر: `id`، `type`، `title`، `body`، `subject: {type, id}`، `image_url` (صورة المنتج الأساسية أو لوجو المورد، eager-loaded)، `published_at` |
| `GET /api/v1/public/notifications/new-count?after_id=N` | `{new_count, latest_id}`. من غير `after_id`: `new_count = 0` |

- **المقروء وغير المقروء:** **مفيش على السيرفر**، لأن مفيش حسابات للمستخدمين. العميل بيخزّن `latest_id` ويقارن بيه. الخطوات في `12-notifications.md`.
- **الأداء:** الـ query بيستخدم `published_seq` (مترتب)، والصور eager-loaded.
  - ما اتعملش benchmark خاص للإشعارات. في benchmark الـ 10k ما كانش فيه صفوف إشعارات.
  - النمو: صف واحد لكل تفعيل، فالحجم صغير في V1.

## 4. FCM Push (اللي متنفذ فعلاً)
- **الطريقة:** HTTP v1 على `https://fcm.googleapis.com/v1/projects/{FCM_PROJECT_ID}/messages:send`.
- **الـ OAuth2:** من service account عن طريق `google/auth` (`ServiceAccountCredentials`، scope `https://www.googleapis.com/auth/firebase.messaging`).
- **الإرسال لـ topic واحد:**
  - production: `mr_ashraf_production`، وأي بيئة تانية: `mr_ashraf_testing`.
  - الأسماء ثابتة في `config/mr_ashraf.php`، وأي topic مش مطابق للبيئة **بيوقف الإرسال** قبل أي حاجة.
  - **مفيش device tokens على السيرفر.**
- **التشغيل:** `notifications:push` من الـ scheduler كل دقيقة (`withoutOverlapping(10)`). **مش جوه أي web request.**
- **المحتوى:**
  - `notification.title/body`؛
  - صورة (`notification.image` و`apns.fcm_options.image` مع `mutable-content`) **لو الـ URL HTTPS بس**، ولازم `APP_URL` يبقى `https://`؛
  - `data` (النوع، والـ subject، و`image_url`).
- **ملف البيانات (`FCM_CREDENTIALS_PATH`):**
  - لازم يبقى **برّه المشروع وبرّه الـ public**، والكود بيرفضه غير كده (`credentials_inside_project`، `credentials_unreadable`).
  - المحتوى والتوكن وجسم الردود **ما بيتسجلوش في الـ logs** أبداً.
  - `.gitignore` بيتجاهل `*firebase-adminsdk*.json` و`*service-account*.json`.
- **الأعطال وإعادة المحاولة:**

  | البند | القيمة |
  |---|---|
  | أقصى عدد لكل run | 20 |
  | إيقاف الـ run | بعد 3 أعطال متتالية |
  | أقصى محاولات للإشعار | 5 |
  | التأخير بين المحاولات | 1 ثم 2 ثم 5 ثم 10 دقايق |
  | صلاحية الإرسال | خلال **60 دقيقة** من النشر بس |
  | الـ timeouts | اتصال 3 ثواني، وطلب 10، وحد الـ run كله 45 ثانية |

  - **إعادة المحاولة بس لما يكون مؤكد إن FCM ما استلمش:** اتصال ما اتعملش، أو 429، أو 503، أو 401 بعد ما التوكن يتجدد، أو 403/404 إعدادات.
  - timeout بعد الاتصال، أو 500 / 502 / 504 ⇒ `unknown` نهائي. **at-most-once**: ممكن إشعار يضيع، بس عمره ما يتبعت مرتين.
  - **حالات الـ push:** `pending` / `sending` / `sent` / `failed` / `unknown` / `expired`.
- **وهو مقفول:** `notifications:push` ما بيعملش أي حاجة (`NotificationPushTest::test_disabled_by_default…`)، والـ feed شغال عادي.

## 5. حالة التحقق
| البند | الحالة |
|---|---|
| الـ feed والنشر وأرقام الـ activation والـ force delete | IMPLEMENTED AND VERIFIED (`PlatformNotificationTest`، SQLite + MariaDB 11.8.9) |
| FCM: بناء الطلب والـ auth والـ retries والـ topic guard والـ dry-run | IMPLEMENTED BUT NOT FULLY VERIFIED: **تستات بـ mocks بس** (`NotificationPushTest`، `FcmTransportTest`) |
| إرسال حقيقي لـ Firebase | **NOT VERIFIED**. ما اتعملش أي طلب حقيقي. محتاج تجربة متحكم فيها بعد النشر |

## 6. الإعداد والتفعيل (مختصر، والتفاصيل في الـ runbook الخطوة 21)
1. **Firebase console:** الـ Project ID، وبعدين Service accounts ← Generate new private key.
2. ارفع الـ JSON لـ `<HOME>/private/` بصلاحية `chmod 600` (**مش** جوه المشروع).
3. اكتب في `.env`: `FCM_PROJECT_ID`، و`FCM_TOPIC=mr_ashraf_production`، و`FCM_CREDENTIALS_PATH`. واختياري: `FCM_ANDROID_CHANNEL_ID` و`FCM_IOS_SOUND`، و`FCM_CONNECT_TIMEOUT` و`FCM_TIMEOUT`، و`PUSH_*`.
4. `php artisan config:cache`، وبعدين `php artisan notifications:push --dry-run` (من غير token ولا إرسال ولا كتابة).
5. جرّب الأول على `mr_ashraf_testing` في بيئة مش production، وبعدين `FCM_ENABLED=true` في الإنتاج **بموافقة**، لأن الإرسال بيوصل لكل المشتركين.
6. **محتاج:** `schedule:run` كل دقيقة، و`CACHE_STORE=database`، واتصال خارج على 443 لـ `oauth2.googleapis.com` و`fcm.googleapis.com`، وساعة السيرفر مظبوطة.

## 7. Flutter و React
- **Flutter:**
  - اشترك في topic **واحد** حسب الـ flavor.
  - ما تبعتش device token للباك إند (مفيش endpoint).
  - عند الضغط على الإشعار: افتح `subject` واعمل fetch من جديد، لأن العنصر ممكن يكون اتخفى.
  - iOS محتاج Notification Service Extension عشان الصورة.
- **React (الموقع):** الـ feed و`new-count` بس. ما تعملش polling أسرع من مرة كل دقيقة تقريباً (حد 120 في الدقيقة لكل IP).
