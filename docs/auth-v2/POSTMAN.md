# Authentication V2 — دليل Postman (Email OTP)

> الـ collection الرئيسية (generator-based) متحدّثة، ومعاها collection مخصوصة لـ Auth V2:
> - `postman/mr-ashraf-api.postman_collection.json` (v2.1، 699 request، 107 route) + `postman/environments/*.json`
> - `postman/mr-ashraf-auth-v2.postman_collection.json` (160 request، 23 route بتوع `auth/*`) + `auth-v2-local` environment
> بتتولّد بـ `php postman/generator/build.php` و `build_auth_v2.php` وبتتفحص بـ `verify.php [--target=auth-v2] --rebuild-check`.
> الخطوات التفصيلية لـ Postman Desktop، الـ flags، وجدول التغطية: [POSTMAN-AUTH-V2-COLLECTION.md](POSTMAN-AUTH-V2-COLLECTION.md).
> قواعد الأمان العامة (الـ guard، الـ tags، الـ flags): [`postman/README.md`](../../postman/README.md).

## 1. الجديد في النسخة دي

| الحاجة | إزاي |
|---|---|
| Cookie session + CSRF | كل request للـ SPA معاه «جهاز» (`a`، `b`، `e`، …): الـ cookie والـ CSRF في collection variables (`spa_cookie_<d>`، `spa_csrf_<d>`)، وcookie jar بتاع Postman **مقفول** للـ request ده |
| Origin | header ثابت `Origin: {{spa_origin}}` (أو origin غريب / من غير Origin في الحالات السلبية) |
| **Email OTP** | السيرفر بيبعت الرمز على إيميل الحساب. الـ collection **ما بتقدرش** تقراه (مفيش endpoint بيرجّعه عن قصد)؛ فبيتكتب بإيدك في `login_otp` / `step_up_otp` (lab: `bash postman/tools/read-lab-otp.sh`)، والخطوة بتستخدمه مرة وتمسحه، ومن غيره **بتتخطّى** |
| Bearer بخطوتين | `auth/login` ⇒ رمز على الإيميل + `otp_token` ⇒ `auth/login/verify` ⇒ tokens (و`auth/login/resend`). استُخدم في folder 00 و20 و91 |
| اتشالت | TOTP (`totp.js`)، `mfa_code`، `mfa_totp_secret`، `email_otp`، `recovery_code`، `allow_mfa_enrollment`، `allow_recovery_code_use`، والـ routes `session/mfa/*` و`auth/login/mfa` |

## 2. المتغيرات (environment)

| المتغير | النوع | الاستخدام |
|---|---|---|
| `spa_origin` | default | لازم يكون واحد من `ADMIN_SPA_ORIGINS` على السيرفر (local: `http://localhost:5173`) |
| `login_otp` | **secret** | رمز الدخول (6 أرقام) قبل أي خطوة «email OTP code» أو Bearer verify |
| `step_up_otp` | **secret** | رمز تأكيد الهوية قبل خطوة الـ step-up في folder 93 |
| `otp` | **secret** | رموز reset الباسورد / تغيير الإيميل / التليفون (زي ما كانت) |
| `allow_spa_login`، `allow_identifier_checks`، `allow_lockout_tests`، `allow_slow_expiry_tests`، `allow_unsafe_config_check` | default | opt-in |

متغيرات runtime (collection، فاضية في الملف): `spa_cookie_<d>`، `spa_csrf_<d>`، `spa_csrf_prev_<d>`، `spa_cookie_name`، `otp_token`.

## 3. الـ folders (الـ main collection)

| Folder | Tag / flag | بيعمل إيه |
|---|---|---|
| 00 Setup | `[SETUP]` | Bearer login بخطوتين (محتاج `login_otp`) |
| 01 Auth — safe | `[SAFE]` | + challenge Bearer مجهول (401 `LOGIN_CHALLENGE_INVALID`)، رمز مش 6 أرقام (422)، resend لـ challenge مجهول (401) |
| 05 SPA — safe | `[SPA]` (دايماً، local) | جهاز `x` ضيف: CSRF، Origin، 419، guards (otp/verify، otp/resend، confirm/otp، confirm، logout-all)، Bearer مقابل session (login/verify و login/resend من أصل الـ SPA ⇒ 403) |
| 06 MANUAL — Email OTP challenge | `allow_spa_login` | pending login: رمز بيتبعت (من غير ما يرجع)، `OTP_REQUIRED`، رمز غلط، resend فوري 429، ثم الرمز المكتوب ⇒ جلسة كاملة |
| 07 SPA login & devices | `allow_spa_login` | جهازين، Remember Me OFF/ON، CSRF سلبي، logout للجهاز الحالي |
| 08 Exact identifier | `allow_identifier_checks` | أشكال تانية للـ identifier الحقيقي ⇒ 422 (ومفيش إيميل بيتبعت) |
| 20 MANUAL — OTP | `allow_otp_flows` | reset / تغيير إيميل / تليفون (الـ re-login بخطوتين) |
| 91 Session rotation | `allow_session_rotation` | rotation، replay، logout (الـ login بخطوتين) |
| 92 MANUAL — Rate limits | `allow_rate_limit_tests` (+ `allow_lockout_tests`) | + `auth-spa`، `auth-otp` (login/verify)، `auth-otp-resend` (login/resend)، lockout يدوي |
| 93 Step-up & Logout All | `allow_spa_login` + `allow_session_rotation` | `confirm/otp` ثم `confirm` بباسورد + رمز، Logout All |
| 94 MANUAL — expiry & config | `allow_slow_expiry_tests` / `allow_unsafe_config_check` | انتهاء الجلسة (سيرفر بـ idle قصير)، 503 (سيرفر lab متظبط غلط عن قصد) |

> كل دخول SPA/Bearer بيبعت رمز؛ سقف **6 رموز / ساعة / حساب**. كتر الـ runs بتاعة folders الدخول ممكن توصّلك لـ `429 OTP_SEND_LIMIT` (ده المفروض).

## 4. الخطوات اليدوية

| الخطوة | فين | تعمل إيه |
|---|---|---|
| رمز الدخول | 00، 02، 03، 05، 06، 07، 91، 94 | `bash postman/tools/read-lab-otp.sh` ⇒ `login_otp` قبل الخطوة |
| رمز الـ step-up | 04.13–04.15 (auth-v2) / 93 (main) | `step_up_otp` |
| رموز reset / تغيير إيميل-تليفون | 20 / 06–07 (auth-v2) | `otp` (من الـ log) + **استنى 120 ث** بين رمزين لنفس الغرض |
| Lockout | 92 `[LOCKOUT]` | 10 مرات على أكتر من دقيقتين؛ **بيقفل الحساب 15 دقيقة** |
| انتهاء الجلسة | 94 | سيرفر الـ lab بـ `ADMIN_SESSION_IDLE_MINUTES=1` |
| 503 | 94 | سيرفر lab بـ `APP_ENV=production` وإعداد session غير آمن — **أبداً** على إنتاج حقيقي |

## 5. Postman مش بيختبرها (حدود)

- **سلوك المتصفح:** SameSite، `__Host-`، قفل المتصفح، CORS enforcement.
- **السباقات (التزامن):** PHPUnit على SQLite (تحت `AccountLock`). MariaDB: **ما اتعملتش للنسخة الجديدة**.
- **قفل الحساب (10 رموز غلط)**، `OTP_SEND_LIMIT`، `OTP_RESEND_LIMIT`، `RECENT_AUTH_REQUIRED` (بعد 10 دقايق)، والحد المطلق: PHPUnit (`SessionAuthLoginTest`، `SessionAuthLifecycleTest`).
- **cookie jar:** طلبات الـ SPA بتتعامل مع الـ cookie يدوياً؛ نسخ request SPA يدوياً من غير scripts الـ collection مش هيبعت الـ cookie.

## 6. التحقق اللي اتعمل

الأرقام الفعلية لآخر build موثّقة في [POSTMAN-AUTH-V2-COLLECTION.md §8](POSTMAN-AUTH-V2-COLLECTION.md).
