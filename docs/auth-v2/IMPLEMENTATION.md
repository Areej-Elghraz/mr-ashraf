# Authentication V2 — التنفيذ (Email OTP، جوه الـ lab بس)

> **تحديث 2026-10-27:** التحقق بخطوتين اتغيّر من TOTP (تطبيق authenticator) إلى **رمز على إيميل
> الحساب** بقرار المشروع: الأدمن مش مطلوب منه يركّب أي تطبيق. باقي معمارية الجلسات (cookie
> HttpOnly، CSRF، Origin، epoch، Remember Me، multi-device) زي ما هي. عقد الـ API:
> [API-CONTRACT.md](API-CONTRACT.md). الوثائق التاريخية (`PLAN.md`، `G25-*.md`) بتوصف النسخة
> التي كانت TOTP وعليها banner.

## 1. الـ Architecture

```
React Admin (https://manage8.mrashraf.net)
   │  credentials: include + X-CSRF-TOKEN, Origin بالظبط
   ▼
api.mrashraf.net
   HandleCors (credentials للـ admin origin بس)
   └─ EnsureAdminSpaRequestsAreStateful (Origin بالظبط ⇒ cookies + AdminStartSession + ValidateAdminCsrfToken)
       └─ auth:sanctum ─ admin.access ─┬─ PersonalAccessToken ⇒ لازم ability `access`
                                       └─ TransientToken (session) ⇒ stateful + origin + جلسة كاملة بعد الرمز
                                          + epoch + idle + absolute ⇒ touch بعد النجاح غير السلبي
   SecurityHeaders (على كل الـ API)

login:  password ──► LoginOtpService::issue ──► mail (إيميل الحساب) ──► pending (مش authenticated)
verify: code ──► LoginOtpService::verify (AccountLock) ──► AdminSession::complete (session id + CSRF جديدين)
```

- **جلسة الـ SPA:** Sanctum stateful (`web` session guard، `database` driver، payload مشفّر). كل جهاز ليه صف.
- **Email OTP إجباري:** مفيش أي تسجيل دخول (session أو token) قبل رمز صحيح، وكل دخول جديد محتاجه.
- **Bearer:** موجود مؤقتاً، بنفس الرمز (`otp_token`)، ومقفول تماماً على الـ SPA.
- **`users.auth_epoch`:** كل جلسة وكل challenge متربطين بيه. زيادته = إلغاء كل حاجة فوراً.

## 2. تصميم الرمز (`App\Services\LoginOtpService`)

| الخاصية | التنفيذ |
|---|---|
| التوليد | `random_int(0, 999999)` مصفّر لـ 6 خانات (CSPRNG) |
| التخزين | جدول `admin_login_challenges`: **`code_hash` = HMAC-SHA256** (مفتاح `APP_KEY`) على `purpose|user|binding|code` — عمره ما بيتخزّن plaintext ولا بيظهر في الـ DB أو الـ cache أو الـ session |
| الربط | `binding_hash` = sha256 لـ: `pending_id` (SPA login)، أو `otp_token` عشوائي 64 حرف (Bearer)، أو `sid` عشوائي للجلسة الكاملة (step-up). كود بتاع challenge تاني مش بيتقبل |
| العمر | 300 ث (`AuthPolicy::otpLifetimeSeconds`) |
| الاستخدام | مرة واحدة: `consumed_at` بيتكتب تحت `AccountLock` (lock على صف `users`) |
| إعادة الإرسال | بعد 120 ث؛ بتبدّل الـ hash (القديم بيبطل) وبتصفّر المحاولات وبتجدد العمر؛ أقصى 5 لكل challenge |
| سقف الإرسال | 6 رموز / ساعة / حساب (`RateLimiter`) — حماية من إغراق الإيميل |
| المحاولات | 5 غلط لكل رمز (الـ challenge بيتحذف)، و10 غلط في 15 د على الحساب كله ⇒ `OTP_LOCKED` |
| التوازي | verify / resend / issue كلهم تحت `AccountLock`؛ النتائج بترجع (مش بتترمي) من الـ unit عشان العدّادات تتثبّت. الإيميل بيتبعت **بره** الـ lock |
| فشل الإيميل | الكود بتاع الطلب ده بيتبطل، الـ cooldown بيتفك، `503 OTP_DELIVERY_FAILED` عام (مفيش رسالة SMTP) واللوج فيه class الـ exception ورقم الـ challenge بس |
| الإنتاج | `MAIL_MAILER=log|array` ⇒ مفيش إرسال (`503`) ومفيش bypass؛ `auth:check-session-config` بيفشل |

## 3. الملفات

**جديد**
| الملف | الدور |
|---|---|
| `app/Services/LoginOtpService.php` | الكاتب الوحيد لـ `admin_login_challenges`: issue / verify / discard / timers / prune |
| `app/Models/AdminLoginChallenge.php` | الموديل |
| `database/migrations/2026_10_27_000000_create_admin_login_challenges_table.php` | الجدول |
| `database/migrations/2026_10_27_000001_drop_two_factor_columns_from_users.php` | forward migration: بتشيل أعمدة `two_factor_*` (مفيش بيانات أدمن بتتلمس) |
| `app/Http/Requests/Auth/{OtpCode,BearerOtpVerify,BearerOtpResend}Request.php` | validation (6 أرقام) |
| `app/Console/Commands/RevokeAdminAccess.php` | `auth:revoke-all-access` (بديل `auth:mfa-reset`، من السيرفر بس) — [LOST-MAILBOX-RUNBOOK.md](LOST-MAILBOX-RUNBOOK.md) |
| `tests/Concerns/InteractsWithAdminOtp.php`، `tests/Feature/BearerOtpTest.php` | helpers + تستات |
| `postman/tools/read-lab-otp.sh` | قراءة آخر رمز من لوج الـ lab (للـ lab فقط) |

**متعدّل**
`SessionAuthController` (login / otp/verify / otp/resend / confirm/otp / confirm)، `AdminSession` (stage واحد، `sid`)، `AuthService` (Bearer `login` → `otp_token`، `completeBearerOtp`، `resendBearerOtp`)، `AuthController` (`login/verify`، `login/resend`)، `AuthPolicy` + `config('mr_ashraf.login_otp')`، `AuthFlowException`، `OtpMail` (غرضين جداد `login` و `step_up`)، `AdminSessionConfig::mailProblem`، `CheckSessionConfig`، `PruneAdminSessions` (بيمسح challenges منتهية)، `AppServiceProvider` (limiters `auth-otp` 5/د و `auth-otp-resend` 3/د)، `routes/api.php`، `User` (من غير TOTP).

**اتشال**
`Support/Mfa/Totp`، `MfaService`، `MfaEnabledMail` + view، `ResetAdminMfa`، `Requests/Auth/{BearerMfa,MfaCodeRules,MfaConfirm,MfaSetup,MfaVerify}`، endpoints `session/mfa/*` و `auth/login/mfa`، recovery codes، `postman/generator/totp.js`.

## 4. أعمار وسياسات (اتحفظت زي ما كانت)

| الإعداد | القيمة | |
|---|---|---|
| Access token | 120 دقيقة | بدون تغيير |
| Refresh token | 14 يوم | بدون تغيير |
| Session بدون Remember Me | idle 30 د / absolute 12 س (43200 ث) | بدون تغيير |
| Session مع Remember Me | idle 7 أيام (604800 ث) / absolute 30 يوم (2592000 ث) | بدون تغيير |
| Pending login | 300 ث | بدون تغيير (بيتجدد مع إعادة الإرسال) |
| تأكيد حديث (step-up) | 600 ث | بدون تغيير |
| عمر OTP / cooldown / محاولات | 300 ث / 120 ث / 5 | بدون تغيير (نفس إعدادات `OtpService`) |

## 5. ثغرات ومشاكل اتلقت واتقفلت (النسخة الأصلية، لسه سارية)

| # | المشكلة | الحل |
|---|---|---|
| 1 | `TransientToken::can()` بيرجّع true لأي ability | `admin.access` + `auth.bearer-only` + تست بيفحص جدول الـ routes |
| 2 | تستات `actingAs($admin)` بتعدّي `abilities:access` | `Sanctum::actingAs` بالـ ability |
| 3 | Sanctum stateful بيقبل Referer/أي scheme | `EnsureAdminSpaRequestsAreStateful` (Origin بالظبط) |
| 4 | Sanctum بيفرض `SameSite=lax` | `AdminStartSession` |
| 5 | Laravel بيقفل CSRF في التستات | `ValidateAdminCsrfToken` |
| 6 | `SESSION_LIFETIME` قصير بيمسح جلسات «تذكرني» | الـ lifetime بيترفع لأطول idle |
| 7 | guest session بعد logout كانت بتتختم بـ `user_id` الأدمن | `forgetUser` في `AdminSession::end` |
| 8 | Bearer بالباسورد لوحده = bypass | Bearer بخطوتين (رمز إيميل) + migration بتلغي القديم |
| 9 | Timing identifier مش موجود | dummy bcrypt |
| 10 | تخمين الباسورد بـ session/token مسروق | `checkCurrentPassword`: 10 غلط / 15 د لكل حساب |
| 11 | تخمين موزّع على IPs | قفل لكل حساب |
| F-2 | guest sessions غير محدودة | `auth-spa` 60/د + `persistGuest` |
| F-3 | قفل الدخول بمفتاح النص | قفل بمفتاح الحساب |
| F-5/F-10 | عدّاد المحاولات والإكمال مرة واحدة تحت التوازي | بقى على صف الـ challenge تحت `AccountLock` |
| R9 | collation بتاع MariaDB بيطابق أشكال تانية | `ExactIdentifier` |
| F-6/F-7 | إعدادات session غير آمنة في الإنتاج | `AdminSessionConfig` fail closed |

> اتلغت: F-1 (رمز إيميل قبل التفعيل) و F-4 (secret التفعيل في الـ session) — مفيش تفعيل ولا secret دلوقتي.

## 6. متطلبات الإنتاج

```dotenv
AUTH_SESSION_ENABLED=true
ADMIN_SPA_ORIGINS=https://manage8.mrashraf.net
SESSION_DRIVER=database
SESSION_LIFETIME=10080
SESSION_ENCRYPT=true
SESSION_COOKIE=__Host-mra_admin
SESSION_SECURE_COOKIE=true
SESSION_DOMAIN=null
CORS_ALLOWED_ORIGINS=https://mrashraf.net,https://manage8.mrashraf.net,https://mr-ashraf.vercel.app

# Email OTP: SMTP / transactional حقيقي (مش log ولا array)
MAIL_MAILER=smtp
MAIL_HOST=<مزود الإرسال>
MAIL_PORT=587
MAIL_USERNAME=<…>
MAIL_PASSWORD=<…>            # سر: من خارج git
MAIL_FROM_ADDRESS=no-reply@mrashraf.net
MAIL_FROM_NAME="MR Ashraf"
```

- بعد الـ deploy: `php artisan auth:check-session-config` لازم يرجع نجاح (بيفحص إعدادات الـ session **والـ mailer**).
- **إعداد الإيميل:** دومين الإرسال لازم عليه SPF + DKIM + DMARC (من المزود) عشان الرمز ما يروحش spam؛ `MAIL_FROM_ADDRESS` من نفس الدومين؛ فعّل 2-step verification على صندوق الأدمن (الصندوق هو العامل التاني دلوقتي — اختراقه = اختراق الدخول وreset الباسورد).
- **فشل التسليم:** `503 OTP_DELIVERY_FAILED` (عام). اللوج بيسجل `auth.otp_delivery_failed` بالـ challenge id و class الـ exception بس. الأدمن يستنى ثواني ويدوس «إعادة الإرسال» (مفيش cooldown بعد فشل). لو المزود واقع كل الدخول واقف (fail closed، مفيش bypass) — راقب الـ log وحالة المزود؛ مفيش طريق بديل غير تعافي الإرسال.
- **Timeouts:** حط timeout قصير لـ SMTP (`MAIL_TIMEOUT`، الافتراضي 10 ث في `config/mail.php`) عشان طلب الدخول ما يتعلقش. الإرسال متزامن (مفيش queue worker).
- **اللوج:** `MAIL_MAILER=log` ممنوع في الإنتاج (الرمز كان هيتكتب في ملف). حافظ على `LOG_LEVEL` مش `debug` في الإنتاج.
- HTTPS على `api` و `manage8`، وقرار TrustProxies.
- `php artisan migrate --force` (migrations: 2 قديمة + 2 جداد؛ بتمسح `two_factor_*` لو كانت موجودة وبتنشئ `admin_login_challenges`).
- `APP_KEY` **ما يتغيرش**: hash الرمز مربوط بيه (لو اتغير الرموز المعلّقة بتبطل بس؛ مفيش بيانات دائمة متأثرة).
- الـ cron بيشغّل `auth:prune-sessions` (وبيمسح challenges القديمة).
- React V2 لازم يتنشر في نفس الوقت.

## 7. الرجوع (Rollback)

1. `AUTH_SESSION_ENABLED=false` ⇒ مفيش session؛ الـ Bearer (برمز إيميل) شغال.
2. رجوع كامل: `git revert` + `migrate:rollback --step=2` (بيمسح الجدول وبيرجّع أعمدة `two_factor_*` فاضية). الرجوع لـ TOTP محتاج إعادة تفعيل من الأول — النسخة القديمة اتشالت.
3. صفوف `sessions` و `admin_login_challenges` آمن تتمسح في أي وقت.

## 8. تحليل الأمان: TOTP مقابل Email OTP

| | TOTP (القديم) | Email OTP (الحالي) |
|---|---|---|
| عامل مستقل عن قناة استرجاع الباسورد | ✅ | ❌ — الصندوق هو قناة reset والرمز معاً |
| اختراق الصندوق | المهاجم لسه محتاج الـ authenticator | المهاجم يعمل reset باسورد + رمز الدخول ⇒ اختراق كامل |
| سر دائم عند السيرفر | secret مشفّر | مفيش — hash لرمز عمره 5 دقايق |
| الاعتماد على خدمة | لا (offline) | SMTP: لو واقع الدخول واقف (fail closed) |
| Phishing لحظي | معرّض | معرّض بنفس الدرجة |
| الإعداد والاسترجاع | تطبيق + QR + recovery codes | ولا حاجة؛ الاسترجاع إجراء سيرفر ([runbook](LOST-MAILBOX-RUNBOOK.md)) |

**التخفيف:** reset الباسورد عمره ما بيسجّل دخول (الدخول بعده محتاج رمز)، تغيير الإيميل بيحتاج باسورد + رمز على **الإيميل الجديد** وبيلغي كل الجلسات، سقف إرسال/إعادة إرسال/محاولات، قفل الحساب، والمطلوب تشغيلياً: **2-step verification على صندوق الأدمن**.

## 9. مخاطر متبقية

| # | الخطر | الوضع |
|---|---|---|
| R1 | اختراق صندوق الأدمن = اختراق الحساب (فقدان عامل مستقل) | trade-off معتمد في قرار المشروع؛ تخفيف تشغيلي (2SV على الصندوق) |
| R2 | الإيميل ممكن يتأخر/يروح spam | SPF/DKIM/DMARC + إعادة إرسال بعد دقيقتين |
| R3 | قفل الحساب (10 / 15 د) ممكن يُستخدم لقفل الأدمن مؤقتاً | trade-off مقصود |
| R4 | Phishing لحظي (relay) | نفس TOTP؛ لا يتحل بدون WebAuthn (خارج النطاق) |
| R5 | سباقين على نفس الـ session cookie بعد الإكمال: الطلب التاني ممكن يمسح الـ pending من نسخته | يفشل مغلق (الأدمن يدخل تاني)؛ الجلسة الكاملة ما بتتأثرش (تتغطى بتست F-10) |
| R6 | عدّاد الإرسال/القفل في الـ cache (database) | لو اتمسح بيتصفّر؛ `maintenance:prune-cache` بيمسح المنتهي بس |
| R7 | Bearer لسه موجود (جلسة Bearer واحدة) | توافق مؤقت؛ G6 يقفله للأدمن |
| R8 | MariaDB: السباقات اتجرّبت للنسخة TOTP | **محتاج إعادة تشغيل C1–C10 على Scratch MariaDB للنسخة الجديدة** قبل أي deploy (ما اتعملتش في الجلسة دي) |
