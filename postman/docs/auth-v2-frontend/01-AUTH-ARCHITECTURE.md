# Architecture — مين يستخدم Cookie ومين يستخدم Bearer؟

## الفصل بين المسارين

| العميل | المسار | credential بعد OTP | storage | اللي مينفعش يعمله |
| --- | --- | --- | --- | --- |
| React Admin SPA | `/auth/csrf` و`/auth/session/*` | HttpOnly session cookie | المتصفح يدير cookie؛ CSRF/user/session metadata في memory | لا access/remember tokens ولا browser localStorage للـ secrets |
| Flutter native/mobile | `/auth/login` → `/auth/login/verify` | access_token + remember_token | encrypted atomic pair في OS secure storage | لا تقليد Admin SPA Origin ولا CSRF/cookie flow |
| Flutter Web من Admin Origin | SPA contract | browser cookie | نفس قيود React | native Bearer example مش صالح لتجاوز BEARER_NOT_ALLOWED |
| Password reset public | `/auth/forgot-password` → verify → reset | reset grant مؤقت | memory فقط | grant مش access token ومش sign-in |

الـ common `/auth/me` و change-* و`/admin/*` يقبلوا **full SPA session** أو **Bearer access ability**. الـ pending OTP session مش authenticated. `auth/refresh` يقبل remember_token بصلاحية refresh فقط، و`auth/logout` يقبل access فقط. Middleware `BearerOnly` يمنع الحصول على Bearer أو refresh/logout من Admin SPA Origin أو session؛ مفيش حاجة اسمها إضافة Bearer للـ React عشان تعالج مشكلة cookie.

المصادر: [routes](../../../routes/api.php)، [AdminAccess](../../../app/Http/Middleware/AdminAccess.php)، [BearerOnly](../../../app/Http/Middleware/BearerOnly.php)، [SessionAuthController](../../../app/Http/Controllers/SessionAuthController.php).

## Origin، CORS و Cookie فعليًا

`EnsureAdminSpaRequestsAreStateful::fromFrontend()` بيحتاج **Origin مطابق بالضبط** لواحد من ADMIN_SPA_ORIGINS (scheme+host+port)، و`AdminSpa` بيعيد فحصه. Referer لوحده مش بديل. CORS كمان لازم يسمح بنفس Origin؛ `HandleCors` بيدّي credentials=true فقط للـ Admin origins اللي موجودة في CORS allowlist. تعليق config/cors القديم عن Bearer-only مش هو التنفيذ الحالي؛ middleware هو المرجع.

Browser fetch يستخدم `credentials:'include'` ويسيّب Origin و Cookie للمتصفح. ماتحاولش تضيف forbidden Origin/Cookie headers من JavaScript. كل stateful write يحتاج `X-CSRF-TOKEN` المأخوذ من JSON `/auth/csrf` أو آخر auth response. **مفيش XSRF-TOKEN cookie** تتقري، وماتستبدلش API ده بوصفة `/sanctum/csrf-cookie` العامة. حتى public reset POST من Admin Origin بيعدّي stateful CSRF middleware.

الـ deployment المصمم له SPA/API على hosts مختلفة **same-site** (نفس scheme والـ registrable site)، لأن cookie SameSite بيكون Strict أو Lax، مش None. `credentials:include` مايكسرش SameSite ولا browser privacy rules. وجود SPA على localhost و API على 127.0.0.1 ممكن يشتغل في Postman ويفشل في browser؛ خلي local hosts متسقة ومصرح بيها في config، من غير تعطيل CSRF أو أمن cookie. Same-origin GET ممكن browser مايبعتش Origin؛ ماتعتبرش أي topology بديل مدعوم من غير browser validation، لأن backend الحالي بيطلب Origin/stateful gate صراحةً.

Production fail-closed يحتاج database sessions، `__Host-` cookie، Secure، HttpOnly، Path=/، no Domain، session encryption، HTTPS Admin origins، و real mailer. خطأ config ينتج 503 SESSION_CONFIG_UNSAFE أو OTP_DELIVERY_FAILED، مش سبب لتخفيف الأمان منالعميل. راجع [AdminSessionConfig](../../../app/Support/Auth/AdminSessionConfig.php) و[AdminStartSession](../../../app/Session/AdminStartSession.php).

## State machines

```mermaid
stateDiagram-v2
    [*] --> guest
    guest --> pending: password accepted + OTP mailed
    pending --> full: correct single-use Email OTP
    pending --> guest: pending expires / challenge invalid
    full --> guest: expiry / revocation / logout
    full --> full: recent password + session-bound step-up OTP
```

الـ SPA مش بتحصل على user قبل اكتمال OTP. كل transition مهم بيبدّل session id و CSRF. full login بيسجل confirmed_at كمان؛ ده معناه إن logout-all ممكن ينجح من غير step-up جديد لو login لسه حديثة. 403 RECENT_AUTH_REQUIRED هو الحكم اللي يبدأ step-up عند الحاجة.

Bearer password step يطلع `otp_token`، verification فقط تطلع pair. كل Bearer login ناجح أو refresh يمسح pair القديمة: **single active Bearer session للحساب**. في المقابل SPA تدعم أجهزة متعددة؛ logout جهاز واحد مايلغيش التاني. Bearer login مش logout للـ SPA. Account-wide revoke (password reset/change، verified email/phone change، SPA logout-all) يلغي الاثنين ويرفع auth_epoch، فيبطل pending logins السابقة كمان.

## Timers / budgets — defaults من AuthPolicy، مش environment مقروءة هنا

| سياسة | default | الاستخدام |
| --- | --- | --- |
| OTP lifetime / pending SPA | 300s / 300s | pending expiry مستقلة عن عمر code |
| resend cooldown | 120s | يدوي بعد countdown؛ لكل purpose/binding حسب الخدمة |
| wrong attempts/code | 5 | آخر wrong attempt ممكن 422 ثم challenge يختفي |
| wrong login/step-up OTPs/account | 10 في 15min | lockout15min عبر challenges |
| max resends/challenge | 5 | OTP_RESEND_LIMIT؛ restart user-driven وبعد respect send cap |
| login/step-up sends/account/hour | 6 | OTP_SEND_LIMIT؛ restart مايتجاوزش budget |
| bad password/account | 10 في 15min | login/current-password budgets منفصلة |
| reset grant | 600s | single-use؛ مش login |
| access / remember token | 120min /14days | قيم server config، مش timestamps في response |
| session idle / absolute — rememberOFF | 30min /12h | browser-session cookie |
| session idle / absolute — rememberON | 7days /30days | cookie expires at earlieridle/absolute |
| recent confirmation | 600s | logout-all gate |

`GET auth/session` passive لا يمد idle. `AdminAccess` بيمد idle بعد successful protected request، إلا لو `X-Passive-Request` موجود (مجردوجوده هوالفحص، مش قيمته). Error responses ماتمدهاش. لا تعالج expiry ب polling يحاوليفضل user logged in للأبد.

`otp_token_expires_in` في Bearer response مأخوذ من code lifetime وقت issuance؛ **مفيش independent hard token-expiry field في model**. Expired code بيرجع 422 OTP_INVALID (وده موثق في BearerOtpTest)، والـ existing unconsumed binding قد يقبل resend بعد cooldown و limits مازالوا valid. ماتفرضش إنك هتاخد 401 لمجردإن 300s عدّوا. UX يقدر يطلب restart consciously؛ tightening للـ backend policy دي محتاجقرار منفصل، ولم يُعملهنا.

Per-IP/minute: login5، forgot3، verify-otp5، reset-password5، SPA login5، shared SPA/Bearer OTP verify5، shared login-resend/session-resend/step-up issuance3، session confirm5، all session routes60. Logout-all كمان 10/min/account. Route throttle و legacy cooldown ممكنيرجعوا retry_after_seconds من غير errors.code ومن غير Retry-After header؛ typed AuthFlowException بيحتفظبالكودوالـ header. المتصفح CORS exposed_headers=[]، فاعتمدعلى body timers بدلإجبار قراءة header.

## response-templates

القوالب دي **full auth JSON shapes** بأمثلةقيم sanitized، مش captures إضافية. `message` بيختلفحسب endpoint؛ النصالفعلّي لكل capture في[03](03-ALL-RESPONSES.md). حقل نجاح غايب مش معناه إنه مش optional؛ راجع controller المحدد.

### CSRF bootstrap / SPA logout / SPA logout-all

```json
{"success":true,"message":"<message from endpoint>","data":{"csrf_token":"<redacted>"}}
```

### SPA password step

```json
{"success":true,"message":"<message from endpoint>","data":{"otp_required":true,"masked_email":"x***@example.invalid","otp_expires_in":300,"resend_after_seconds":120,"pending_expires_in":300,"csrf_token":"<redacted>"}}
```

### SPA verify / full session status

```json
{"success":true,"message":"<message from endpoint>","data":{"user":{"id":0,"name":"<redacted-name>","email":"<redacted-email>","phone":"<redacted-phone>","created_at":"2000-01-01T00:00:00.000000Z"},"session":{"remember":false,"idle_timeout_seconds":1800,"idle_expires_at":"2000-01-01T00:30:00Z","absolute_expires_at":"2000-01-01T12:00:00Z"},"csrf_token":"<redacted>"}}
```

### SPA resend / step-up issuance / step-up confirmation

```json
{"success":true,"message":"<message from endpoint>","data":{"otp_expires_in":300,"resend_after_seconds":120,"pending_expires_in":300}}
```

```json
{"success":true,"message":"<message from endpoint>","data":{"masked_email":"x***@example.invalid","otp_expires_in":300,"resend_after_seconds":120}}
```

```json
{"success":true,"message":"<message from endpoint>","data":{"confirmed_for_seconds":600}}
```

### Bearer password step / verify and refresh pair

```json
{"success":true,"message":"<message from endpoint>","data":{"otp_required":true,"otp_token":"<redacted>","otp_token_expires_in":300,"otp_expires_in":300,"resend_after_seconds":120,"masked_email":"x***@example.invalid"}}
```

```json
{"success":true,"message":"<message from endpoint>","data":{"access_token":"<redacted>","remember_token":"<redacted>","user":{"id":0,"name":"<redacted-name>","email":"<redacted-email>","phone":"<redacted-phone>","created_at":"2000-01-01T00:00:00.000000Z"}}}
```

Bearer resend مفيهوش otp_token جديد:

```json
{"success":true,"message":"<message from endpoint>","data":{"otp_expires_in":300,"resend_after_seconds":120}}
```

`auth/me` مفيهوش session أو csrf_token:

```json
{"success":true,"message":"<message from endpoint>","data":{"user":{"id":0,"name":"<redacted-name>","email":"<redacted-email>","phone":"<redacted-phone>","created_at":"2000-01-01T00:00:00.000000Z"}}}
```

### Forgot / reset verify / change email or phone initiation / successful verification

```json
{"success":true,"message":"<message from endpoint>","data":{"expires_in":300,"resend_after_seconds":120}}
```

```json
{"success":true,"message":"<message from endpoint>","data":{"token":"<redacted>","reset_grant_expires_in_seconds":600}}
```

```json
{"success":true,"message":"<message from endpoint>","data":{"verification_required":true,"expires_in":300,"otp_expires_in_seconds":300,"resend_after_seconds":120}}
```

```json
{"success":true,"message":"<message from endpoint>","data":{"reauthentication_required":true}}
```

Reset-password/change-password/Bearer logout success:data`{}` مع success=true/message، مش null ومش[]:

```json
{"success":true,"message":"<message from endpoint>","data":{}}
```

عقدالـ admin probes خارج auth business: product list envelope:data array +meta+optional links؛ Category store الصحيح 201 مع CategoryResource؛ forceDelete الصحيح 200 مع data{}؛ dashboard statistics200 مع counters و top_growing_categories object أو null. مفيش creation/deletion successful capture في AuthCollection، فلا ترجع fake200/201 للـ expected-failure probes. [02](02-ALL-REQUESTS.md) بيربطهمبالـ controller والـ validation بالتفصيل.
