> ⚠️ **Authentication V2 (lab):** React Admin بقى Sanctum session + رمز تحقق إجباري على إيميل الحساب (Email OTP، من غير أي تطبيق authenticator). العقد الجديد في [`docs/auth-v2/API-CONTRACT.md`](../auth-v2/API-CONTRACT.md) ودليل الربط في [`docs/auth-v2/REACT-INTEGRATION.md`](../auth-v2/REACT-INTEGRATION.md). اللي تحت ده عقد الـ Bearer القديم (توافق مؤقت؛ `auth/login` بقى بيبعت الرمز على الإيميل وبيرجّع `otp_token` بدل الـ tokens؛ الـ tokens بتيجي من `POST /auth/login/verify` `{ otp_token, code }`، ورمز جديد من `POST /auth/login/resend` `{ otp_token }`).

# 01 — Authentication & Account Security (12 endpoint)

كل الـ endpoints هنا تحت `/api/v1/auth`. التوكنات Sanctum Bearer.

| # | Method | Path | Auth | Throttle |
|---|---|---|---|---|
| 1 | POST | `/api/v1/auth/login` | none | 5 / دقيقة |
| 2 | POST | `/api/v1/auth/refresh` | **refresh token** | — |
| 3 | GET | `/api/v1/auth/me` | access | — |
| 4 | POST | `/api/v1/auth/logout` | access | — |
| 5 | POST | `/api/v1/auth/forgot-password` | none | 3 / دقيقة |
| 6 | POST | `/api/v1/auth/verify-otp` | none | 5 / دقيقة |
| 7 | POST | `/api/v1/auth/reset-password` | none | 5 / دقيقة |
| 8 | POST | `/api/v1/auth/change-password` | access | — |
| 9 | POST | `/api/v1/auth/change-email` | access | cooldown OTP |
| 10 | POST | `/api/v1/auth/change-email/verify` | access | — |
| 11 | POST | `/api/v1/auth/change-phone` | access | cooldown OTP |
| 12 | POST | `/api/v1/auth/change-phone/verify` | access | — |

الـ throttles لكل IP، و**كل endpoint ليه عدّاد مستقل** (login الفاشل مبيأثرش على forgot-password / verify-otp / reset-password).

## قواعد عامة للـ auth

- **Access token**: ability `access`، عمره **ساعتين**.
- **Refresh token** (اسمه في الـ response `remember_token`): ability `refresh`، عمره **14 يوم**.
- **جلسة واحدة**: login ناجح ⇒ كل الـ tokens القديمة بتتلغي.
- Refresh ⇒ بيلغي الـ pair القديم كله (access + refresh) ويرجع pair جديد. **الـ refresh token يستخدم مرة واحدة بس**.
- تغيير الباسورد / الإيميل / الموبايل / reset password ⇒ كل الـ tokens بتتلغي ⇒ لازم login تاني.
- Logout ⇒ بيلغي كل الـ tokens (الـ refresh كمان).

### OTP — الأرقام الفعلية (من `config/mr_ashraf.php` defaults)

| القيمة | الافتراضي |
|---|---|
| عمر الـ OTP | 300 ثانية (5 دقايق) |
| Cooldown قبل طلب OTP جديد | 120 ثانية |
| أقصى محاولات غلط للـ OTP | 5 (بعدها الـ OTP بيتلغي ولازم تطلب واحد جديد) |
| عمر الـ reset grant (بعد verify-otp) | 600 ثانية (10 دقايق) |
| طول الـ OTP | 6 أرقام، **ابعته كـ string** (`"012345"`) |

> القيم دي configurable على السيرفر — **اعتمد دايماً على الأرقام اللي راجعة في الـ response** مش على الـ constants.

### ⚠️ حقول التايمر مختلفة بين الـ flows (متوحّدهاش)

| Flow | الحقول في `data` |
|---|---|
| Forgot Password | `{ "expires_in", "resend_after_seconds" }` |
| Change Email / Change Phone | `{ "verification_required", "expires_in", "otp_expires_in_seconds", "resend_after_seconds" }` |

في change email/phone:
- `expires_in` = **عمر الـ OTP المضبوط** على السيرفر (مثلاً 300).
- `otp_expires_in_seconds` = **الوقت الباقي فعلاً** للكود ده، بيتحسب بعد ما الإيميل يتبعت — فممكن يكون **أقل شوية** من `expires_in` (مثلاً 299)، وعمره ما بيزيد عنه.
- للعداد اللي بتعرضه للمستخدم استخدم `otp_expires_in_seconds`.

---

## 1) POST `/api/v1/auth/login`

**A. الغرض:** دخول الأدمن بالإيميل **أو** رقم الموبايل + الباسورد.

**B. Request** — JSON، بدون auth.

| Field | Type | Rules |
|---|---|---|
| `identifier` | string | required, max 255 — إيميل أو رقم موبايل |
| `password` | string | required, min 6, max 255 |

**C. مثال**
```json
{ "identifier": "admin@example.com", "password": "••••••••" }
```
```json
{ "identifier": "01000000000", "password": "••••••••" }
```

**D. 200**
```json
{
  "success": true,
  "message": "تم تسجيل الدخول بنجاح.",
  "data": {
    "access_token": "3|go1aYVH5…",
    "remember_token": "4|WKLyQTZc…",
    "user": {
      "id": 1,
      "name": "Admin",
      "email": "admin@example.com",
      "phone": "01000000000",
      "created_at": "2026-10-08T20:10:32.000000Z"
    }
  }
}
```

**E. Errors**
| Status | متى | Body |
|---|---|---|
| 422 | حقول ناقصة | `errors.identifier: ["حقل بيانات الدخول مطلوب."]`, `errors.password: ["حقل كلمة المرور مطلوب."]` |
| 422 | بيانات غلط (إيميل/موبايل مش موجود أو باسورد غلط) | `errors.identifier: ["بيانات الدخول غير صحيحة."]` |
| 429 | أكتر من 5 محاولات في الدقيقة | `message: "تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا."`, `errors.retry_after_seconds: 60` |

**F. الفرونت**
- خزّن الـ `access_token` و `remember_token` في مكان آمن.
- اعرض `errors.identifier[0]` تحت الحقل.
- في 429: اقفل زرار الدخول واعمل عداد بـ `errors.retry_after_seconds`.

**G. Edge cases**
- رسالة الخطأ واحدة سواء الحساب مش موجود أو الباسورد غلط (مقصود).
- الـ login بيلغي أي session تانية.

---

## 2) POST `/api/v1/auth/refresh`

**A.** تجديد الـ tokens.

**B.** بدون body. `Authorization: Bearer <remember_token>` (**مش** الـ access).

**D. 200**
```json
{
  "success": true,
  "message": "تم تجديد الرمز بنجاح.",
  "data": {
    "access_token": "5|fOrEDCSb…",
    "remember_token": "6|YhwpHeC0…",
    "user": { "id": 1, "name": "Admin", "email": "admin@example.com", "phone": "01000000000", "created_at": "…" }
  }
}
```

**E. Errors**
| Status | متى | message |
|---|---|---|
| 401 | refresh token مستخدم قبل كده / منتهي / ملغي (logout) | `يجب تسجيل الدخول أولاً.` |
| 403 | بعت الـ access token بدل الـ refresh | `ليس لديك صلاحية لتنفيذ هذا الإجراء.` |

**F.** استبدل **الاتنين** بالجداد فوراً. لو 401 ⇒ امسح الـ tokens ووديه صفحة الدخول.

**G.** بعد الـ refresh، الـ access token القديم بيبطل فوراً (401). لو عندك requests متوازية، اعمل refresh مرة واحدة واستنّاها (single-flight) — refresh مرتين بنفس الـ refresh token = التانية 401.

---

## 3) GET `/api/v1/auth/me`

**B.** `Authorization: Bearer <access_token>`.

**D. 200**
```json
{
  "success": true,
  "message": "تم جلب البيانات بنجاح.",
  "data": {
    "user": { "id": 1, "name": "Admin", "email": "admin@example.com", "phone": "01000000000", "created_at": "2026-10-08T20:10:32.000000Z" }
  }
}
```
لاحظ: `data.user` (مش `data` مباشرة).

**E.** 401 (مفيش token / منتهي) — 403 (بعت refresh token).

---

## 4) POST `/api/v1/auth/logout`

**B.** access token، بدون body.

**D. 200**
```json
{ "success": true, "message": "تم تسجيل الخروج بنجاح.", "data": {} }
```

**E.** 401 / 403 زي `me`.

**F.** امسح الـ tokens محلياً حتى لو الـ request فشل. بعد logout الـ refresh token كمان بيرجع 401.

---

## 5) POST `/api/v1/auth/forgot-password`

**A.** يبعت OTP (6 أرقام) على **إيميل** الأدمن.

**B.** JSON بدون auth.

| Field | Type | Rules |
|---|---|---|
| `identifier` | string | required, max 255 — إيميل أو موبايل |

**D. 200** — نفس الرد بالظبط سواء الحساب موجود أو لا (حماية من account enumeration):
```json
{
  "success": true,
  "message": "إذا كان حسابك موجودًا، فقد تم إرسال رمز التحقق.",
  "data": { "expires_in": 300, "resend_after_seconds": 120 }
}
```
- الإيميل بيتبعت **بعد** ما الـ response يرجع (مش محتاج queue worker)، فممكن يتأخر ثواني.

**E. Errors**
| Status | متى | Body |
|---|---|---|
| 422 | `identifier` ناقص | `errors.identifier: ["حقل بيانات الدخول مطلوب."]` |
| 429 | طلب OTP جديد قبل انتهاء الـ cooldown | `message: "يرجى الانتظار قبل طلب رمز تحقق جديد."`, `errors.retry_after_seconds: 75` (الباقي فعلياً) |
| 429 | أكتر من 3 requests في الدقيقة (throttle) | `message: "تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا."`, `errors.retry_after_seconds` |

**F.**
- بعد النجاح روح لشاشة إدخال الـ OTP، واعرض عداد "إعادة الإرسال" بـ `resend_after_seconds` وعداد صلاحية بـ `expires_in`.
- زرار "إعادة الإرسال" = نفس الـ endpoint تاني.
- خلي الـ `identifier` محفوظ في الـ state — هتحتاجه في verify و reset.

**G.** طلب OTP جديد بيلغي القديم.

---

## 6) POST `/api/v1/auth/verify-otp`

**A.** التحقق من OTP استعادة الباسورد ⇒ يرجع **reset grant token**.

**B.** JSON بدون auth.

| Field | Type | Rules |
|---|---|---|
| `identifier` | string | required, max 255 — **نفس** اللي اتبعت في forgot |
| `otp` | string | required, **string** طوله 6 بالظبط |

**C.**
```json
{ "identifier": "admin@example.com", "otp": "482913" }
```

**D. 200**
```json
{
  "success": true,
  "message": "تم التحقق من الرمز بنجاح.",
  "data": { "token": "3kpActaBWk9z…", "reset_grant_expires_in_seconds": 600 }
}
```

**E. Errors**
| Status | متى | Body |
|---|---|---|
| 422 | otp مبعوت number أو طوله غلط | `errors.otp: ["يجب أن يكون رمز التحقق نصًا.", "يجب أن يكون طول رمز التحقق 6 حرفًا."]` |
| 400 | OTP غلط / منتهي / اتستخدم / حساب مش موجود / تخطى 5 محاولات | `message: "رمز التحقق غير صحيح أو منتهي الصلاحية."`, `errors: {}` |
| 429 | أكتر من 5 requests في الدقيقة | رسالة الـ throttle + `retry_after_seconds` |

**F.** ابعت الـ OTP كـ **string** (عشان الأصفار اللي على الشمال). خزّن `data.token` وروح لشاشة الباسورد الجديد قبل ما الـ 10 دقايق يخلصوا.

**G.** الـ OTP بيستخدم مرة واحدة. بعد 5 محاولات غلط لازم طلب OTP جديد من forgot-password.

---

## 7) POST `/api/v1/auth/reset-password`

**B.** JSON بدون auth.

| Field | Type | Rules |
|---|---|---|
| `identifier` | string | required — نفس الـ identifier |
| `token` | string | required — `data.token` من verify-otp |
| `password` | string | required, min 8, confirmed |
| `password_confirmation` | string | لازم يطابق |

**D. 200**
```json
{ "success": true, "message": "تمت استعادة كلمة المرور بنجاح.", "data": {} }
```

**E. Errors**
| Status | متى | Body |
|---|---|---|
| 422 | باسورد قصير / مش متطابق | `errors.password: ["يجب أن يكون طول كلمة المرور على الأقل 8 حرفًا.", "تأكيد كلمة المرور غير متطابق."]` |
| 400 | token غلط / منتهي / اتستخدم | `message: "رمز استعادة كلمة المرور غير صحيح أو منتهي الصلاحية."` |
| 429 | أكتر من 5 requests في الدقيقة (لكل IP) | رسالة الـ throttle + `retry_after_seconds` (مفيش header `Retry-After`) |

**F.** بعد النجاح ⇒ صفحة الدخول. كل الـ sessions القديمة اتلغت.

**G.** الـ grant يستخدم مرة واحدة. لو 400 ⇒ ارجع لأول الـ flow (forgot-password).

---

## 8) POST `/api/v1/auth/change-password`

**B.** access token، JSON.

| Field | Type | Rules |
|---|---|---|
| `current_password` | string | required |
| `password` | string | required, min 8, confirmed |
| `password_confirmation` | string | لازم يطابق |

**D. 200**
```json
{ "success": true, "message": "تم تغيير كلمة المرور بنجاح.", "data": {} }
```

**E.**
| Status | Body |
|---|---|
| 422 | `errors.current_password: ["كلمة المرور الحالية غير صحيحة."]` |
| 422 | `errors.password: ["يجب أن يكون طول كلمة المرور على الأقل 8 حرفًا.", "تأكيد كلمة المرور غير متطابق."]` |
| 401/403 | token |

**F.** ⚠️ النجاح بيلغي **كل** الـ tokens (بما فيها الحالي) ⇒ أي request بعد كده 401. امسح الـ tokens ووديه صفحة الدخول برسالة نجاح.

---

## 9) POST `/api/v1/auth/change-email`

**A.** بداية تغيير الإيميل — OTP بيتبعت على **الإيميل الجديد**.

**B.** access token، JSON.

| Field | Type | Rules |
|---|---|---|
| `current_password` | string | required |
| `new_email` | string | required, email صحيح, unique, لازم يختلف عن الحالي, confirmed |
| `new_email_confirmation` | string | لازم يطابق |

**D. 200**
```json
{
  "success": true,
  "message": "تم إرسال رمز التحقق.",
  "data": {
    "verification_required": true,
    "expires_in": 300,
    "otp_expires_in_seconds": 300,
    "resend_after_seconds": 120
  }
}
```

**E.**
| Status | Body |
|---|---|
| 422 | `errors.new_email: ["يجب أن يكون البريد الإلكتروني الجديد عنوان بريد إلكتروني صحيح.", "تأكيد البريد الإلكتروني الجديد غير متطابق."]` |
| 422 | `errors.new_email: ["يجب أن يكون البريد الإلكتروني الجديد مختلفًا عن البريد الحالي."]` |
| 422 | إيميل مستخدم في حساب تاني: `errors.new_email: ["قيمة البريد الإلكتروني الجديد مستخدمة من قبل."]` |
| 422 | `errors.current_password: ["كلمة المرور الحالية غير صحيحة."]` |
| 429 | `message: "يرجى الانتظار قبل طلب رمز تحقق جديد."`, `errors.retry_after_seconds: 90` |

**F.** شاشة OTP + عداد `resend_after_seconds`. "إعادة الإرسال" = نفس الـ endpoint بنفس البيانات (محتاج الباسورد تاني).

---

## 10) POST `/api/v1/auth/change-email/verify`

**B.** access token، JSON: `{ "otp": "123456" }` (string, size 6).

**D. 200**
```json
{ "success": true, "message": "تم تحديث البيانات بنجاح.", "data": { "reauthentication_required": true } }
```

**E.**
| Status | message |
|---|---|
| 422 | `errors.otp: ["يجب أن يكون طول رمز التحقق 6 حرفًا."]` |
| 400 | `رمز التحقق غير صحيح أو منتهي الصلاحية.` |
| 400 | مفيش طلب تغيير معلّق/انتهى: `لم يتم العثور على طلب تغيير البريد الإلكتروني أو أنه قد انتهت صلاحيته.` |

**F.** ⚠️ `reauthentication_required: true` ⇒ كل الـ tokens اتلغت. امسحها ووديه صفحة الدخول (هيدخل بالإيميل الجديد).

---

## 11) POST `/api/v1/auth/change-phone`

**A.** بداية تغيير رقم الموبايل — OTP بيتبعت على **الإيميل الحالي** (مفيش SMS).

| Field | Type | Rules |
|---|---|---|
| `current_password` | string | required |
| `new_phone` | string | required، أرقام إنجليزية `0-9` بس مع `+` اختيارية في الأول، **max 20 حرف والـ `+` بتتحسب** (`PHONE_MAX_LENGTH`)، unique، لازم يختلف عن الحالي، confirmed. مسافات / شرط / أقواس / حروف / أرقام عربي ⇒ 422 `يجب أن يتكون رقم الهاتف الجديد من أرقام إنجليزية (0-9) فقط، مع علامة + اختيارية في البداية، بدون مسافات أو رموز.` |
| `new_phone_confirmation` | string | لازم يطابق |

**D. 200** — نفس شكل change-email:
```json
{
  "success": true,
  "message": "تم إرسال رمز التحقق.",
  "data": { "verification_required": true, "expires_in": 300, "otp_expires_in_seconds": 300, "resend_after_seconds": 120 }
}
```

**E.** 422 `errors.new_phone: ["يجب أن يكون رقم الهاتف الجديد مختلفًا عن الرقم الحالي."]`، أو `["قيمة رقم الهاتف الجديد مستخدمة من قبل."]`، أو confirmed، `current_password`، 429 cooldown.

**F.** قول للمستخدم إن الكود اتبعت على **إيميله** مش على الموبايل.

---

## 12) POST `/api/v1/auth/change-phone/verify`

**B.** `{ "otp": "123456" }`.

**D. 200** `{ "success": true, "message": "تم تحديث البيانات بنجاح.", "data": { "reauthentication_required": true } }`

**E.** 400 `رمز التحقق غير صحيح أو منتهي الصلاحية.` — 400 `لم يتم العثور على طلب تغيير رقم الهاتف أو أنه قد انتهت صلاحيته.` — 422 otp.

**F.** نفس change-email: logout محلي ⇒ صفحة الدخول.

---

## ملخص: إمتى الـ tokens بتتلغي؟

| الحدث | access القديم | refresh القديم |
|---|---|---|
| Login جديد | ❌ | ❌ |
| Refresh | ❌ | ❌ (يستخدم مرة) |
| Logout | ❌ | ❌ |
| Change password | ❌ | ❌ |
| Change email/phone verify | ❌ | ❌ |
| Reset password | ❌ | ❌ |

---

<a id="frontend_integration"></a>
## دليل الربط للفرونت (React / Flutter): Login، Remember Me، Refresh، CSRF

> كل اللي تحت متطابق مع الكود الحالي (`AuthController`، `AuthService::issueTokenPair`، `routes/api.php`، `bootstrap/app.php`). ده وصف **للإعداد الحالي** بس، مش لكل إعدادات Sanctum الممكنة.

### 1. Login

- الـ body: **`identifier` و `password` بس** (شوف [1) login](#1-post-apiv1authlogin)). مفيش parameter اسمه `remember_me` في الباك إند — لو اتبعت بيتجاهل.
- كل login ناجح بيرجّع **الاتنين دايماً**:
  - `access_token` — ability `access`، عمره **120 دقيقة**.
  - `remember_token` — ده هو **الـ refresh token** (ability `refresh`)، عمره **14 يوم**.
- الأعمار قيم افتراضية من الـ config (`ACCESS_TOKEN_EXPIRATION_MINUTES` و `REFRESH_TOKEN_EXPIRATION_DAYS`)، والـ response **مبيرجّعش** وقت الانتهاء — متبنيش منطق على رقم ثابت؛ اعتمد على الـ 401.
- الـ login بيلغي **كل** الـ tokens اللي اتعملت قبل كده للأدمن ده (جلسة واحدة).

### 2. Remember Me = اختيار في الفرونت، مش mode في الباك إند

الباك إند بيدّي نفس الـ pair في الحالتين. الفرق كله في **الفرونت بيحتفظ بالـ tokens إزاي وقد إيه**:

| | Remember Me شغال | Remember Me مقفول |
|---|---|---|
| الهدف | الجلسة تكمل بعد قفل التطبيق/المتصفح وفتحه (لحد ما الـ refresh token ينتهي أو يتلغي) | الجلسة تخلص مع نهاية جلسة الاستخدام المقصودة |
| الـ refresh token | يتخزن بشكل دائم وآمن (تحت) | ميتخزنش بشكل دائم |
| الـ access token | في الذاكرة بس — بعد فتح التطبيق اعمل refresh تجيب واحد جديد | في الذاكرة بس |

- **متخزنش الـ access token بشكل دائم** في أي حالة؛ عمره قصير والـ refresh بيجيب واحد جديد.
- حتى مع Remember Me الجلسة ممكن تخلص بدري: login من جهاز تاني، تغيير باسورد/إيميل/موبايل، reset، logout، أو انتهاء الـ 14 يوم.

**React (المتصفح):**
- مع Bearer tokens مفيش تخزين في المتصفح يحمي الـ token من **XSS**: أي script بيشتغل في الصفحة يقدر يقرا `localStorage` و `sessionStorage` و IndexedDB والذاكرة كمان طول ما الصفحة مفتوحة. التخزين الدائم (`localStorage`) **مش** بديل آمن زي الذاكرة: بيوسّع المدة اللي الـ token ممكن يتسرق فيها لحد 14 يوم.
- الأكتر أماناً مع الـ API الحالي: الـ access token في الذاكرة بس (state / module variable)، والـ refresh token:
  - Remember Me مقفول ⇒ في الذاكرة بس (reload الصفحة = login تاني)، أو `sessionStorage` لو لازم يعدّي الـ reload — مع العلم إن `sessionStorage` خاص بالتاب، ومش مضمون يتمسح بمجرد قفل الشباك (المتصفح ممكن يرجّعه مع "استعادة الجلسة"/restore tabs).
  - Remember Me شغال ⇒ تخزين دائم (`localStorage`) هو الخيار الوحيد المتاح من غير cookies، وده قرار مخاطرة مقبولة محتاج: Content-Security-Policy صارمة، من غير scripts خارجية مش ضرورية في الداشبورد، ومن غير `dangerouslySetInnerHTML` لمحتوى مش موثوق، ومسح فوري عند logout / أي 401 من الـ refresh.
- حماية الـ refresh token بـ HttpOnly cookie محتاجة تصميم باك إند مختلف (cookies + CSRF) — **مش موجود حالياً** ومش جزء من العقد ده.

**Flutter (موبايل):**
- خزّن الـ refresh token (لو Remember Me شغال) في تخزين آمن تابع للـ OS: `flutter_secure_storage` (Keychain على iOS، Keystore على Android). **مش** `shared_preferences`.
- الـ access token في الذاكرة بس. Remember Me مقفول ⇒ متكتبش حاجة على التخزين، وامسح الـ state لما المستخدم يخرج أو التطبيق يتقفل حسب منطق التطبيق.

### 3. الـ requests المحمية

```
Authorization: Bearer <access_token>
Accept: application/json
```

| الـ token | الـ ability | بيتبعت على |
|---|---|---|
| `access_token` | `access` | كل `/api/v1/admin/*` و `auth/me`, `auth/logout`, `auth/change-password`, `auth/change-email*`, `auth/change-phone*` |
| `remember_token` | `refresh` | `POST /api/v1/auth/refresh` **بس** |

token بالـ ability الغلط ⇒ **403** (`ليس لديك صلاحية لتنفيذ هذا الإجراء.`) — ده bug في الفرونت، مش انتهاء جلسة؛ متعملش refresh عليه.

### 4. الـ Refresh

- `POST /api/v1/auth/refresh` — **من غير body**، و `Authorization: Bearer <remember_token>`.
- 200 ⇒ نفس شكل الـ login: `data.access_token` و `data.remember_token` و `data.user` (شوف [2) refresh](#2-post-apiv1authrefresh)). **استبدل الاتنين فوراً.**
- الـ refresh token **بيستخدم مرة واحدة**: الـ refresh الناجح بيلغي الـ pair القديم كله ويرجّع pair جديد. نفس الـ refresh token مرة تانية ⇒ 401.
- refresh token منتهي / ملغي / مستخدم ⇒ **401** ⇒ امسح كل الـ auth state ووديه صفحة الدخول.

**قواعد الـ client:**
1. **Single-flight:** لو كذا request رجعوا 401 في نفس الوقت، اعمل refresh **واحد** وكل الـ requests تستناه (زي الـ interceptor في [07](07-complete-frontend-flows.md#1-login--refresh-admin)). اتنين refresh بنفس الـ token = التاني 401 والجلسة تضيع.
2. بعد refresh ناجح: أعد الـ request الأصلي **مرة واحدة بس** بالـ access token الجديد.
3. لو الـ request المعاد رجع 401 تاني، أو الـ refresh نفسه رجع 401 ⇒ logout محلي — **من غير** محاولات تانية (مفيش loop).
4. متعملش refresh على 401 بتاع `auth/refresh` نفسه، ولا على 403.
5. request كان طالع بالـ access token القديم ورجع 401 بعد ما refresh تاني خلص ⇒ أعد الـ request بالـ token الحالي بدل ما تعمل refresh جديد.

### 5. جلسة واحدة (Single session)

- login من جهاز/متصفح تاني بيمسح **كل** الـ tokens القديمة فوراً — الـ access token القديم بيرجّع **401 من أول request بعدها**، مش بس عند الـ refresh الجاي.
- الفرونت يتعامل مع أي 401 بنفس الطريقة: refresh واحد (هيرجع 401 لأن الـ refresh token اتلغى برضه) ⇒ صفحة الدخول برسالة زي "تم تسجيل الدخول من جهاز آخر أو انتهت الجلسة".
- نفس الكلام بعد تغيير الباسورد/الإيميل/الموبايل، reset password، أو logout (شوف [الملخص](#ملخص-إمتى-الـ-tokens-بتتلغي)).
- token منتهي (بعد الساعتين / الـ 14 يوم) ⇒ 401 برضه.

### 6. CSRF و cookies

الإعداد الحالي:
- الـ API شغال بـ **Sanctum Bearer tokens** بس. routes `/api/v1` مش متسجلة بـ stateful SPA middleware، ومفيش session ولا CSRF middleware عليها.
- **مفيش CSRF initialization**: متناديش `/sanctum/csrf-cookie` للـ API ده (الـ route موجود من Sanctum بس مش مستخدم).
- **متبعتش `withCredentials: true`** (axios) ولا `credentials: 'include'` (fetch) — مفيش cookies للـ auth، والـ CORS `supports_credentials: false` ([08](08-errors-and-shared-rules.md#cors-الإعداد-الحالي)).
- Flutter **مش محتاج cookie jar** للـ auth.
- لو الباك إند اتغير في يوم لـ SPA cookie auth، العقد ده هيتغير ومحتاج مراجعة أمنية منفصلة — متفترضش ده.

### 7. ملاحظات أمان

- متطبعش الـ tokens في الـ logs ولا الـ console ولا أدوات تتبع الأخطاء (Sentry وغيره) — امسح الـ `Authorization` header من أي تقرير.
- متحطش أي token في الـ URL (query string) — الـ header بس.
- امسح الـ tokens محلياً عند logout، وعند أي 401 نهائي من الـ refresh.
- استخدم **HTTPS** في أي بيئة منشورة.
- عامل الـ refresh token كـ credential حساس (عمره 14 يوم).
- متكتبش tokens في الكود أو في ملفات بتتعمل لها commit (حتى في ملفات environment أو Postman).
