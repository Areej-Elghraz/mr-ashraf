# Authentication V2 — دليل الاختبار (Email OTP)

> Integration release: run from the integration checkout, not the historical lab path below. Prefer `node tests/Fixtures/run-auth-v2-regression.cjs --preflight`, followed by that same launcher with explicit test paths. It verifies SQLite `:memory:`, isolated storage, fake mail and blocked external services before PHPUnit. Never run database-refresh tests against the existing local or production database. Historical lab commands and timings below are retained as context, not a production procedure.

كل الأوامر من جوه الـ lab بس: `cd /e/labs/mr-ashraf-auth-v2-lab`. مفيش حاجة هنا بتكلم الإنتاج.

## 1. التستات الأوتوماتيك (PHPUnit)

```bash
/c/php85/php artisan test --compact                                   # الـ suite كلها (≈ 4.5 دقيقة)
/c/php85/php artisan test --compact tests/Feature/SessionAuthLoginTest.php \
  tests/Feature/SessionAuthLifecycleTest.php tests/Feature/SessionAuthSecurityTest.php \
  tests/Feature/SessionAuthRemediationTest.php tests/Feature/BearerOtpTest.php \
  tests/Feature/ExactIdentifierTest.php                                # V2 بس
```

> **ما تشغلش suite كاملة مرتين في نفس الوقت:** بيتشاركوا `storage/framework/testing/disks`، وتستات الملفات (الـ orphan cleaner والـ catalog) بتفشل بدون سبب حقيقي.

- SQLite `:memory:` (`phpunit.xml`) — مش بيلمس `database/lab.sqlite`. `MAIL_MAILER=array` في التستات (مفيش لوج إيميل)، والتستات بتعمل `Mail::fake()` وتقرا الرمز من `OtpMail` اللي «اتبعت» (`tests/Concerns/InteractsWithAdminOtp.php`).
- إعدادات V2 متثبتة في `phpunit.xml` مهما كان الـ `.env`. الـ CSRF **متفعّل في التستات** (`ValidateAdminCsrfToken`)، والـ helper `InteractsWithAdminSpa` بيمثّل متصفح حقيقي (cookie jar لكل «جهاز»، Origin، CSRF).
- من غير `actingAs()` في تستات V2: كل جلسة بتعدّي على login + رمز إيميل حقيقي.
- حد الإرسال (6 رموز/ساعة/حساب) بيتخفّف بـ `relaxOtpSendCap()` في التستات اللي بتسجّل دخول كتير، ومتغطّي بتست مخصوص.

### مصفوفة التغطية

| الملف | بيغطي |
|---|---|
| `SessionAuthLoginTest` | Origin بالظبط، الـ feature switch، CSRF على الـ login، بيانات غلط/حساب مجهول (نفس الرد، **مفيش إيميل**)، الرمز بيتبعت لإيميل الحساب بس (و`masked_email`) ومش بيرجع في الرد/الـ headers، **الرمز متخزّن hash (HMAC) مربوط بالـ pending login**، تغيير الـ session id والـ CSRF مرتين، الـ pending مش authenticated في أي مكان (`OTP_REQUIRED`)، 5 غلط ⇒ الـ pending بيموت، انتهاء الـ pending (300 ث)، الرمز المنتهي = غلط، **الرمز مرة واحدة ومربوط بالـ challenge بتاعه** (رمز pending تاني/مستخدم ⇒ مرفوض)، 6 أرقام بالظبط، **resend**: cooldown 120 ث، الرمز القديم بيبطل، سقف 5 إعادات، سقف 6 رموز/ساعة، قفل الحساب عبر الـ challenges، إلغاء الحساب بيقتل الـ pending، **فشل الإرسال** (503 عام، من غير تسريب، الرمز بيتبطل، لوج فيه id + class بس)، **مفيش bypass لو الـ mailer مش بيسلّم في الإنتاج**، cookie attributes، SameSite |
| `SessionAuthLifecycleTest` | idle 30 د / absolute 12 س / idle 7 أيام / absolute 30 يوم، الطلبات السلبية ما بتمدّش، 3 أجهزة + logout لواحد، Logout All محتاج تأكيد حديث + **step-up بالرمز** (باسورد أولاً، رمز مربوط بالجلسة، مرة واحدة، cooldown)، تأكيد حديث من الدخول، Logout All بيلغي كله، صف session اتكتب تاني ⇒ `SESSION_REVOKED`، تغيير الباسورد/reset/الإيميل/التليفون ⇒ الكل برا، الـ reset ما بيدخّلش حد (والدخول بعده برمز)، قفل الـ identifier عبر IPs، أمر الـ prune (sessions + challenges)، `auth:revoke-all-access` |
| `SessionAuthSecurityTest` | الجلسة ما تقدرش تستخدم/تطلّع Bearer، web-guard خارج الـ pipeline مرفوض، cookie مسروق من origin تاني، CSRF على كل كتابة، Bearer routes (`login`, `login/verify`, `login/resend`, `refresh`, `logout`) كلها `auth.bearer-only`، فحص جدول الـ routes |
| `SessionAuthRemediationTest` | F-2 (guest sessions)، F-3 (قفل الحساب مشترك)، F-5/F-10 (الحد والإكمال مرة واحدة مع طلبات متسابقة)، F-4 (الرمز مش في الـ session)، F-7 (الإنتاج بيرفض session غير آمنة **و mailer غير مُسلِّم** + `auth:check-session-config`) |
| `BearerOtpTest` | الباسورد لوحده ما بيطلّعش tokens، الرمز مش في الرد، الكود بيكمّل بنفس رد الـ login القديم، challenge مرة واحدة ومربوط بالـ token، 5 غلط، انتهاء/إلغاء مع الحساب، تحقق الشكل، resend، فشل الإرسال، migration إلغاء الـ tokens القديمة، الـ refresh شغال |
| `ExactIdentifierTest` | المطابقة بالبايت (login SPA/Bearer، forgot/verify/reset، `auth:revoke-all-access`) |
| `AuthTest`، `AuthHardeningTest`، `AuthRateLimitTest`، `AdminSeedCredentialsTest`، `PhoneNumberValidationTest` | Bearer بخطوتين، OTP الـ reset/تغيير الإيميل/التليفون (نفس `OtpService`)، الحدود، الأدمن الأول |

## 2. Smoke test حقيقي على HTTP (curl) — Email OTP end-to-end

```bash
/c/php85/php artisan serve --host=127.0.0.1 --port=8010      # terminal تاني (MAIL_MAILER=log)
SMOKE_WAIT_RESEND=1 bash docs/auth-v2/smoke.sh               # ≈ 4.5 دقيقة (فيه انتظار 125 ث + 62 ث)
```

بيعمل: csrf ⇒ login من غير CSRF (419) ⇒ باسورد غلط/حساب مجهول (422) ⇒ الباسورد الصح (الرمز بيتبعت، `OTP_REQUIRED` في pending) ⇒ رمز غلط/مشوّه ⇒ resend فوري (429) ⇒ [اختياري: resend بعد 125 ث والرمز القديم بيبطل] ⇒ الرمز الصح ⇒ admin ⇒ cookie من origin تاني (401) ⇒ كتابة من غير/مع CSRF ⇒ endpoints الـ Bearer من الـ SPA (403) ⇒ step-up كامل ⇒ جهاز تاني بـ Remember Me ⇒ logout لجهاز واحد ⇒ Bearer: password ⇒ رمز ⇒ tokens ⇒ challenge مرة واحدة ⇒ logout.
الرمز بيتقرا من `storage/logs/laravel.log` عن طريق `postman/tools/read-lab-otp.sh` (lab فقط) ومش بيتطبع. **مش بيعمل Logout All** (عشان ما يلمسش `auth_epoch` ولا جلسات الأدمن) — ده متغطّي بـ PHPUnit. مش بيطبع أي باسورد أو token. بيرفض يشتغل على غير `localhost`/`127.0.0.1`.

## 3. Postman

الخطوات بالتفصيل: [POSTMAN-AUTH-V2-COLLECTION.md §5](POSTMAN-AUTH-V2-COLLECTION.md). مختصر: السيرفر شغال، `bash postman/tools/read-lab-otp.sh` بعد كل خطوة بتبعت رمز، والصق الـ 6 أرقام في `login_otp` (أو `step_up_otp`).

## 4. اللي ما اتنفذش في النسخة الجديدة (لازم قبل أي deploy)

- **MariaDB (C1–C10)** — سباقات verify/resend/consume على `mr_ashraf_authv2_scratch` (كانت للنسخة TOTP).
- **متصفح حقيقي (Playwright)** على HTTPS — cookie `__Host-`، SameSite، CORS.
- **SMTP حقيقي** وفحص SPF/DKIM/DMARC وفشل التسليم الحقيقي.
- **React/Flutter**: مفيش تطبيق اتعدّل؛ العقد جاهز ([REACT-INTEGRATION.md](REACT-INTEGRATION.md)).
