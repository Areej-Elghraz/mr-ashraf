# Authentication V2 — عقد الـ API (Email OTP)

> Base URL: `https://api.mrashraf.net/api/v1` (الـ lab: `http://127.0.0.1:8010/api/v1`).
> كل الردود بنفس الـ envelope: `{ success, message, data }` أو `{ success: false, message, errors }`.
> أخطاء الـ auth فيها **`errors.code`** (جدول الأكواد في الآخر).
> **التحقق بخطوتين دلوقتي = رمز على إيميل الحساب.** مفيش تطبيق authenticator ولا QR ولا recovery codes (اتشالوا).

## 0. الفكرة في سطرين

كل دخول جديد = **إيميل/تليفون + باسورد + رمز من 6 أرقام بيوصل على إيميل الحساب المسجّل**. الباسورد الصح بس هو اللي بيبعت الرمز (مفيش كشف لوجود حساب). الرمز: عشوائي مشفّر، بيتخزّن **hash بس** (HMAC بـ `APP_KEY`) في جدول `admin_login_challenges`، صالح **5 دقايق**، **مرة واحدة**، مربوط بالـ pending login ده بالذات، وإعادة الإرسال بعد **دقيقتين** (والرمز القديم بيبطل). مفيش session ولا token قبل الرمز الصح.

| القيمة | الرقم | مصدرها |
|---|---|---|
| عمر الرمز | 300 ث (5 د) | `PASSWORD_RESET_OTP_EXPIRATION` |
| cooldown إعادة الإرسال | 120 ث (2 د) | `PASSWORD_RESET_OTP_COOLDOWN` |
| محاولات غلط لكل رمز | 5 (بعدها الـ pending login بيتلغي) | `OTP_MAX_FAILED_ATTEMPTS` |
| عمر الـ pending login | 300 ث (بيتجدد مع كل إعادة إرسال) | `ADMIN_SESSION_PENDING_MINUTES` |
| أقصى إعادة إرسال لكل challenge | 5 | `LOGIN_OTP_MAX_RESENDS` |
| أقصى رموز بتتبعت للحساب في الساعة | 6 | `LOGIN_OTP_SENDS_PER_HOUR` |
| قفل الحساب بعد رموز غلط (كل الـ challenges) | 10 في 15 د | `LOGIN_OTP_LOCKOUT_FAILURES` / `_MINUTES` |
| تأكيد حديث (step-up) | 600 ث (10 د) | `ADMIN_SESSION_RECENT_AUTH_MINUTES` |

## 1. القواعد العامة للـ SPA (React Admin)

| القاعدة | التفاصيل |
|---|---|
| Origin | لازم يطابق `ADMIN_SPA_ORIGINS` **بالظبط** (scheme + host + port). أي origin تاني ⇒ `403 ORIGIN_NOT_ALLOWED` ومفيش session. |
| Cookies | كل request بـ `credentials: 'include'` (fetch) أو `withCredentials: true` (axios). الـ cookie اسمه `__Host-mra_admin` في الإنتاج: `HttpOnly; Secure; SameSite=Strict; Path=/`، من غير Domain. الـ JS **مش شايفه**. |
| CSRF | كل `POST` / `PATCH` / `PUT` / `DELETE` لازم فيه header `X-CSRF-TOKEN: <csrf_token>`. التوكن بييجي من `GET /auth/csrf` ومن رد login / otp/verify / logout. |
| Authorization header | **ما تبعتهوش** من الـ SPA. |
| Passive requests | أي request خلفي (polling / auto-refresh) يبعت `X-Passive-Request: 1` عشان ما يمدّش الـ idle timeout. |
| حد الطلبات | كل `auth/csrf` و `auth/session/*`: ‏60 في الدقيقة لكل IP (`auth-spa`)، فوقه ⇒ `429 { errors: { retry_after_seconds } }`. |
| إعدادات الإنتاج | لو إعدادات الـ session في الإنتاج مش آمنة ⇒ كل endpoints الـ SPA ⇒ `503 SESSION_CONFIG_UNSAFE` ومفيش session (fail closed). لو الـ mailer `log`/`array` في الإنتاج ⇒ مفيش رمز بيتبعت (`503 OTP_DELIVERY_FAILED`) — **مفيش bypass**. |
| Guest sessions | بس `GET /auth/csrf` و `logout` و `logout-all` بيحفظوا session ضيف جديدة. أي request تاني من غير cookie ما بيعملش session. |

## 2. Endpoints الـ SPA session

### `GET /auth/csrf`
```json
200 { "success": true, "message": "تم إنشاء رمز الحماية.", "data": { "csrf_token": "…40 حرف…" } }
```

### `POST /auth/session/login` — خطوة الباسورد (+ إرسال الرمز)
**مش بيعمل تسجيل دخول**: بيعمل session «معلّقة» (5 دقايق) وبيبعت الرمز على إيميل الحساب. بيغيّر الـ session id والـ CSRF token.

```json
{ "identifier": "admin@example.com", "password": "…", "remember": true }
```
- `identifier`: الإيميل أو التليفون، **مطابقة حرفية بالظبط** (بعد شيل المسافات من الأول والآخر بس).
- `remember`: اختياري (`false`). بيتحفظ في الـ pending login ويتطبّق بعد الرمز.

| الحالة | الرد |
|---|---|
| باسورد صح | `200 { data: { otp_required: true, masked_email: "a***@example.com", otp_expires_in: 300, resend_after_seconds: 120, pending_expires_in: 300, csrf_token } }` |
| بيانات غلط / حساب مش موجود | `422` على `identifier` (`بيانات الدخول غير صحيحة.`) — **نفس الرد بالظبط، ومفيش إيميل اتبعت** |
| محاولات كتير لنفس الحساب | `429 { errors: { code: "LOGIN_LOCKED", retry_after_seconds } }` |
| 6 رموز اتبعتت للحساب في الساعة | `429 OTP_SEND_LIMIT` (+ `retry_after_seconds`) |
| فشل إرسال الإيميل (SMTP) | `503 OTP_DELIVERY_FAILED` — الـ pending login فاضل، **هات `GET /auth/csrf` وجرّب `otp/resend`** (من غير انتظار cooldown). مفيش session |
| أكتر من 5 في الدقيقة من نفس الـ IP | `429 { errors: { retry_after_seconds } }` |
| من غير CSRF | `419 { errors: { code: "CSRF_TOKEN_MISMATCH" } }` |

`masked_email` = أول حرف + `***` + الدومين (يعرّف الأدمن أنهي صندوق يفتح). الرمز نفسه **عمره ما بيرجع في أي رد**.

### `POST /auth/session/otp/verify` — الرمز → تسجيل دخول كامل
بيعمل الدخول الكامل، وبيغيّر الـ session id والـ CSRF token تاني.

```json
{ "code": "123456" }
```
`code`: 6 أرقام بالظبط (غير كده `422` على `code`).

| الحالة | الرد |
|---|---|
| صح | `200` نفس شكل **Session response** (تحت) |
| رمز غلط / منتهي / مستخدم قبل كده / مش بتاع الـ pending ده | `422 { errors: { code: "OTP_INVALID" } }` — الحالات دي **مش بتتفرّق** عن بعض. بعد 5 غلط الـ pending login بيتلغي |
| مفيش pending login / انتهى / اتلغى / الحساب اتلغت جلساته / الـ challenge خلص | `401 { errors: { code: "LOGIN_CHALLENGE_INVALID" } }` ⇒ ارجع لخطوة الباسورد |
| قفل مؤقت (10 رموز غلط في 15 د على الحساب) | `429 { errors: { code: "OTP_LOCKED", retry_after_seconds } }` |
| أكتر من 5 في الدقيقة من نفس الـ IP | `429` (`auth-otp`) |

الرمز بيتستخدم **مرة واحدة**، والإكمال مرة واحدة حتى لو طلبين اتبعتوا في نفس اللحظة.

### `POST /auth/session/otp/resend` — رمز جديد
بيستبدل الرمز (القديم بيبطل)، وبيبدأ عمر الرمز (5 د) وعدّاد المحاولات من جديد، وبيجدد عمر الـ pending login (5 د).

```json
200 { "data": { "otp_expires_in": 300, "resend_after_seconds": 120, "pending_expires_in": 300 } }
```
| الحالة | الرد |
|---|---|
| قبل ما يعدّي دقيقتين | `429 { errors: { code: "OTP_RESEND_COOLDOWN", retry_after_seconds } }` (ومفيش حاجة اتغيرت) |
| 5 إعادة إرسال اتعملت لنفس الـ challenge | `429 OTP_RESEND_LIMIT` ⇒ ارجع لخطوة الباسورد |
| 6 رموز في الساعة | `429 OTP_SEND_LIMIT` |
| مفيش pending login | `401 LOGIN_CHALLENGE_INVALID` |
| فشل الإرسال | `503 OTP_DELIVERY_FAILED` (ومفيش cooldown على المحاولة الجاية) |
| أكتر من 3 في الدقيقة من نفس الـ IP | `429` (`auth-otp-resend`) |

### Session response (login كامل / `GET /auth/session`)
```json
{ "success": true, "message": "…", "data": {
  "user": { "id": 1, "name": "…", "email": "…", "phone": "…", "created_at": "…" },
  "session": {
    "remember": false,
    "idle_timeout_seconds": 1800,
    "idle_expires_at": "2026-10-26T12:30:00Z",
    "absolute_expires_at": "2026-10-27T00:00:00Z"
  },
  "csrf_token": "…" } }
```

### `GET /auth/session`
فحص الحالة (سلبي — **ما بيمدّش** الـ idle). استخدمه عند فتح التطبيق.

| الحالة | الرد |
|---|---|
| جلسة كاملة صالحة | `200` Session response |
| مفيش جلسة | `401 UNAUTHENTICATED` |
| مستني الرمز | `401 { errors: { code: "OTP_REQUIRED", masked_email, pending_expires_in, otp_expires_in, resend_after_seconds } }` — كفاية عشان الفرونت يكمّل شاشة الرمز بعد reload |
| انتهت (idle / absolute) | `401 SESSION_EXPIRED` |
| اتلغت (logout all / تغيير باسورد…) | `401 SESSION_REVOKED` |

### Step-up: `POST /auth/session/confirm/otp` ثم `POST /auth/session/confirm`
تأكيد هوية حديث (باسورد + **رمز إيميل جديد**)، صالح 10 دقايق. **الدخول نفسه بيحسب تأكيد حديث** (أول 10 دقايق من أي login مش محتاجة step-up). بعدها Logout All محتاج step-up.

1. `POST /auth/session/confirm/otp` (جلسة كاملة، من غير body): بيبعت رمز على إيميل الحساب مربوط **بالجلسة دي بس**. نفس الـ cooldown (دقيقتين) والـ limits.
   `200 { data: { masked_email, otp_expires_in: 300, resend_after_seconds: 120 } }`
2. `POST /auth/session/confirm`:
   ```json
   { "password": "…", "code": "123456" }
   ```
   `200 { data: { confirmed_for_seconds: 600 } }`. الباسورد بيتشيك **الأول** (باسورد غلط ⇒ `422` على `password`، ومفيش محاولة اتحسبت على الرمز). رمز غلط/منتهي/مستخدم/مش بتاع الجلسة دي ⇒ `422 OTP_INVALID`. قفل ⇒ `429 OTP_LOCKED`.

### `POST /auth/session/logout`
يقفل **الجلسة دي بس**. الأجهزة التانية شغالة. Idempotent. `200 { data: { csrf_token } }`.

### `POST /auth/session/logout-all`
يقفل **كل** جلسات الأدمن وكل الـ Bearer tokens (وأي challenge معلّق)، **والجلسة الحالية معاهم**. لازم تأكيد حديث (دخول أو step-up خلال آخر 10 دقايق) وإلا `403 RECENT_AUTH_REQUIRED`.

## 3. Endpoints مشتركة (Session أو Bearer)

| Endpoint | ملاحظات |
|---|---|
| `GET /auth/me` | زي ما هو. |
| `POST /auth/change-password` | نجاحه بيلغي **كل** الجلسات والـ tokens (والحالية). |
| `POST /auth/change-email`، `/change-phone` | زي ما هو (إيميل جديد ⇒ الرمز على الإيميل **الجديد**؛ تليفون ⇒ الرمز على الإيميل الحالي). 10 باسورد غلط لكل حساب ⇒ `429 LOGIN_LOCKED`. |
| `POST /auth/change-email/verify`، `/change-phone/verify` | نجاحه بيلغي كل الجلسات والـ tokens. `reauthentication_required: true`. |
| `POST /auth/forgot-password` → `verify-otp` → `reset-password` | زي ما هو. الـ reset **عمره ما بيسجّل دخول**: الدخول بعده محتاج رمز إيميل برضه. |
| كل `/admin/*` | Session كاملة (Origin صح + CSRF على الكتابة) **أو** Bearer access token. |

## 4. Bearer (توافق مؤقت — مش للـ SPA)

- **مرفوض من أي Admin SPA origin أو session:** `403 BEARER_NOT_ALLOWED` (كل الـ routes دي).
- **مفيش tokens من الباسورد لوحده:**

`POST /auth/login` `{ identifier, password }` ⇒
```json
200 { "data": { "otp_required": true, "otp_token": "…64…", "otp_token_expires_in": 300,
                "otp_expires_in": 300, "resend_after_seconds": 120, "masked_email": "a***@example.com" } }
```
(الرمز بيتبعت على إيميل الحساب. أخطاء الباسورد والـ 503 زي الـ SPA.)

`POST /auth/login/verify` `{ otp_token, code }` ⇒ `200 { data: { access_token, remember_token, user } }` (نفس شكل الـ login القديم؛ بيلغي الـ tokens القديمة — جلسة Bearer واحدة).
- غلط/منتهي ⇒ `422 OTP_INVALID`. `otp_token` مجهول/استُخدم/انتهى/الحساب اتلغت جلساته/خلصت المحاولات ⇒ `401 LOGIN_CHALLENGE_INVALID`. قفل ⇒ `429 OTP_LOCKED`.

`POST /auth/login/resend` `{ otp_token }` ⇒ `200 { data: { otp_expires_in, resend_after_seconds } }` (نفس cooldown/limits).

`POST /auth/refresh` و `POST /auth/logout`: زي ما هم (Bearer بس). أعمار الـ tokens زي ما هي: access **120 دقيقة**، refresh **14 يوم**.

> الـ tokens اللي اتصدرت قبل V2 بتتلغي بالـ migration `2026_10_26_000001_revoke_pre_mfa_admin_tokens`.

## 5. أكواد الأخطاء (`errors.code`)

| Code | Status | المعنى / المطلوب من الفرونت |
|---|---|---|
| `UNAUTHENTICATED` | 401 | مفيش جلسة ⇒ صفحة الدخول |
| `SESSION_EXPIRED` | 401 | انتهت (idle أو absolute) ⇒ صفحة الدخول برسالة «انتهت الجلسة» |
| `SESSION_REVOKED` | 401 | اتلغت (Logout All / تغيير باسورد / إلخ) ⇒ صفحة الدخول |
| `OTP_REQUIRED` | 401 | الجلسة مستنية الرمز ⇒ شاشة الرمز (استخدم `errors.masked_email` والعدّادات) |
| `LOGIN_CHALLENGE_INVALID` | 401 | خطوة الرمز انتهت/اتلغت ⇒ ارجع لخطوة الباسورد |
| `OTP_INVALID` | 422 | الرمز غلط/منتهي/مستخدم ⇒ يحاول تاني أو يطلب رمز جديد |
| `OTP_LOCKED` | 429 | قفل مؤقت ⇒ اعرض `retry_after_seconds` |
| `OTP_RESEND_COOLDOWN` | 429 | لسه ما عدّتش دقيقتين ⇒ زرار الإرسال معطّل لحد `retry_after_seconds` |
| `OTP_RESEND_LIMIT` | 429 | خلصت إعادة الإرسال ⇒ ارجع لخطوة الباسورد |
| `OTP_SEND_LIMIT` | 429 | رموز كتير في الساعة ⇒ اعرض `retry_after_seconds` |
| `OTP_DELIVERY_FAILED` | 503 | الإيميل ما اتبعتش ⇒ «تعذر إرسال الرمز، حاول بعد قليل» + زرار إعادة الإرسال (من غير cooldown). **مفيش bypass** |
| `RECENT_AUTH_REQUIRED` | 403 | اعرض نافذة «أكد هويتك» ⇒ `confirm/otp` ثم `confirm`، وأعد الطلب |
| `ORIGIN_NOT_ALLOWED` | 403 | إعداد غلط (origin مش مسموح) — bug إعدادات |
| `BEARER_NOT_ALLOWED` | 403 | الـ SPA نادت endpoint Bearer — bug في الفرونت |
| `LOGIN_LOCKED` | 429 | محاولات باسورد كتير ⇒ اعرض `retry_after_seconds` |
| `CSRF_TOKEN_MISMATCH` | 419 | هات `GET /auth/csrf` **مرة واحدة** وأعد الطلب **مرة واحدة** |
| `SESSION_CONFIG_UNSAFE` | 503 | إعدادات الإنتاج غلط — مشكلة سيرفر (`php artisan auth:check-session-config`) |

> اتشالت: `MFA_REQUIRED` و `MFA_ENROLLMENT_REQUIRED` و `MFA_CHALLENGE_INVALID` و `MFA_CODE_INVALID` و `MFA_LOCKED` و `MFA_ALREADY_ENABLED` و `EMAIL_OTP_INVALID`، وroutes `session/mfa/*` و `auth/login/mfa`.

> `LOGIN_LOCKED` (429) لكل **حساب**: الإيميل والتليفون **بالظبط** بيعدّوا على نفس الحساب. أي كتابة تانية مش هي الحساب (مطابقة حرفية)، فبتتعد لوحدها وعمرها ما بتقفل الحساب.
