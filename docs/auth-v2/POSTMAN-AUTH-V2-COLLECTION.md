# Authentication V2 — Postman Collection المخصوصة (Email OTP)

> Collection لـ Authentication V2 بس، منفصلة عن الـ collection الرئيسية، وبتتولّد من **نفس**
> تعريفات الـ requests (مفيش نسخة تانية تتفرّق مع الوقت). التحقق بخطوتين = **رمز على إيميل
> الحساب** (مفيش TOTP ولا QR ولا recovery codes).

| الملف | الاستخدام |
|---|---|
| `postman/mr-ashraf-auth-v2.postman_collection.json` | الـ collection (v2.1) — 160 request، الـ 23 route بتوع `auth/*` |
| `postman/environments/auth-v2-local.postman_environment.json` | environment محلي (template، من غير أي secrets) |
| `postman/generator/build_auth_v2.php` | بيبني الملفين دول |
| `postman/generator/auth_v2_collection.php` | ترتيب الـ folders 00–09 من الـ requests الموجودة + طلبين جداد بس |
| `postman/tools/read-lab-otp.sh` | **lab فقط**: بيطبع آخر رمز اتبعت (من `storage/logs`) عشان تلزقه في `login_otp` |
| `php postman/generator/verify.php --target=auth-v2 --rebuild-check` | الفحص الثابت للـ collection دي |

الـ collection الرئيسية (`mr-ashraf-api.postman_collection.json`) والـ generator بتاعها بيتولّدوا من نفس الـ folders.

## 1. مصدر واحد للتعريفات

`build_auth_v2.php` بينادي **نفس** دوال الـ folders اللي بتبني الـ collection الرئيسية وبيعيد
ترتيب الـ requests بتاعتهم في الـ folders 00–09. الطلبات الجديدة الوحيدة: **00.01** فحص الصحة
والإعداد، و**05.34 / 05.35** Bearer login تاني بعد فحوص الـ rotation. **الـ build بيفشل** لو أي
request تحت `auth/*` ملهوش مكان (`AuthV2Source::assertComplete`).

## 2. الـ Import والإعداد (Postman Desktop)

1. **Import** ⇒ الملفين: الـ collection والـ `auth-v2-local` environment.
2. **اختار الـ environment** (فوق على اليمين): **MR Ashraf Auth V2 — local lab**. من غيره كل request
   بيروح لـ host `.invalid` ويطلع error واضح.
3. في الـ environment املا الـ **Current value** (مش الـ Initial):
   - `admin_identifier`، `admin_password` — حساب الأدمن **على سيرفر الـ lab**؛ `admin_email`، `admin_phone` (للـ folder 08)؛
   - `base_url` — مثلاً `http://127.0.0.1:8010/api/v1` (لازم local)؛
   - `spa_origin` — واحد من `ADMIN_SPA_ORIGINS` على السيرفر (default `http://localhost:5173`)، من غير `/`.
4. **مصدر الرمز (Email OTP):** السيرفر بيبعت الرمز على إيميل الحساب. في الـ lab (`MAIL_MAILER=log`) الإيميل بيتكتب في
   `storage/logs/laravel.log`. بعد أي خطوة بتبعت رمز (خطوة الباسورد) شغّل:
   ```bash
   bash postman/tools/read-lab-otp.sh      # بيطبع 6 أرقام بس، وبيرفض يشتغل خارج الـ lab
   ```
   والزقها في **`login_otp`** (Current value) قبل خطوة «email OTP code»، أو في **`step_up_otp`** قبل خطوة الـ step-up.
   الـ script بيستخدمها مرة واحدة ويمسحها. من غير رمز ⇒ الخطوة **بتتوقّف مؤقتاً** (`[PAUSED]`، مش بتتبعت بتخمين، والـ chain **ما بتتكسرش**) وتكمّل بعد ما تلزق الرمز وتبعتها تاني (§5.1). مفيش endpoint بيرجّع الرمز.
5. ابعت **00.01**: كل الـ checks لازم تنجح. الفاشل بيقولك تصلّح إيه بالظبط.

> **Postman Web:** الطلبات بتبعت `Cookie` و `Origin` بإيدها والـ Browser Agent **مش بيسمح** بيهم ⇒ استخدم الـ Desktop app.

## 3. المتغيرات

| المتغير | النوع | ملاحظات |
|---|---|---|
| `base_url`، `spa_origin` | default | local بس |
| `admin_identifier`، `admin_password`، `admin_email`، `admin_phone` | **secret** | current value بس |
| `login_otp` | **secret** | رمز الدخول (SPA وBearer) — مرة واحدة ويتمسح |
| `step_up_otp` | **secret** | رمز تأكيد الهوية (04.15) |
| `otp` | **secret** | رموز reset الباسورد / تغيير الإيميل / التليفون (06 و07، زي ما كانت) |
| `access_token`، `refresh_token` | **secret** | **Bearer** بس — بيتملوا من 05.02 |
| `new_email`، `new_phone`، `expiry_wait_seconds`، `allow_*` | default | زي ما كانت |

اتشالت: `mfa_code`، `mfa_totp_secret`، `email_otp`، `recovery_code`، `allow_mfa_enrollment`، `allow_recovery_code_use`.
الـ SPA بتستخدم collection variables لكل «جهاز»: `spa_cookie_<d>`، `spa_csrf_<d>`، `spa_csrf_prev_<d>`؛ الـ Bearer بيستخدم
`access_token` / `refresh_token` و `otp_token` (collection، challenge الـ Bearer).

## 4. الأمان والـ flags

| Flag | Default | بيفتح |
|---|---|---|
| — | — | `[SAFE]`، `[SPA]`، `[SETUP]` والـ GETs |
| `allow_spa_login` | **true** | `[SPA-LOGIN]`: دخول SPA على أجهزة e و a و b (**بيبعت إيميل رمز لكل دخول**) وخروج جهاز |
| `allow_session_rotation` | false | 04.12–04.18 (step-up، **Logout All**)، و05.20–05.33 (rotation) |
| `allow_otp_flows` | false | 06.06–06.16 و07.11–07.32: إيميلات OTP حقيقية، reset، تغيير إيميل/تليفون |
| `allow_identifier_checks` | false | 08.20–08.23 |
| `allow_slow_expiry_tests`، `allow_unsafe_config_check`، `allow_rate_limit_tests`، `allow_lockout_tests` | false | 09 (يدوي، سيرفر lab مخصوص) |

- الـ guard بيصنّف كل request بهويته؛ أي request متعدّل أو متعمل بإيد (غير GET) بيترفض (fail closed).
- **التتابع (pacing):** حدود الـ IP: `auth-login` 5، `auth-otp` 5، `auth-otp-resend` 3، `auth-session-login` 5، `auth-session-confirm` 5، `auth-spa` 60، `forgot-password` 3 …/دقيقة؛ الـ guard بيستنى لحد ما الطلب يدخل (`[PACING] … waits N s`).
- **حد الإرسال:** 6 رموز في الساعة للحساب كله (login + step-up). كل دخول SPA/Bearer = رمز؛ لو عملت أكتر من 6 دخول في ساعة هتاخد `429 OTP_SEND_LIMIT` — ده سلوك مقصود.
- الـ cooldown بين رمزين لنفس الـ challenge 120 ث؛ عمر الرمز 300 ث؛ 5 محاولات غلط للرمز.

## 5. Postman Desktop — الخطوات بالظبط (الـ lab)

> السيرفر: `cd /e/labs/mr-ashraf-auth-v2-lab && /c/php85/php artisan serve --host=127.0.0.1 --port=8010` (`MAIL_MAILER=log`).
> **ما تشغلش Runner على الـ folders اليدوية**؛ ابعت كل request بإيدك بالترتيب.

**أ. تحضير (مرة واحدة):** Import ⇒ اختار الـ environment ⇒ املا `base_url=http://127.0.0.1:8010/api/v1` و`admin_identifier`/`admin_password` (و`admin_email`/`admin_phone`) ⇒ ابعت **00.01** (لازم كل checks تنجح) ثم **00.02**، **00.03**.

**ب. دخول SPA بالرمز (folder 02، جهاز e) — `allow_spa_login=true` (الافتراضي):**
1. **02.01** CSRF ⇒ 200.
2. **02.02** password step ⇒ 200 `otp_required: true` و`masked_email` (الإيميل اتبعت في الـ log).
3. **02.03** `GET auth/session` ⇒ 401 `OTP_REQUIRED` (+ العدّادات). **02.04 / 02.05** ⇒ 401 (مش authenticated).
4. **02.06** رمز من 5 أرقام ⇒ 422. **02.07** رمز غلط ⇒ 422 `OTP_INVALID`.
5. **02.08** إعادة إرسال فورية ⇒ **429 `OTP_RESEND_COOLDOWN`** (استنى 120 ث لو عايز تجرب إعادة إرسال ناجحة بإيدك: أرسل نفس الطلب بعد دقيقتين ⇒ 200 والرمز القديم يبطل).
6. في terminal: `bash postman/tools/read-lab-otp.sh` ⇒ ألصق الـ 6 أرقام في **`login_otp`** (Current value).
7. **02.09** verify ⇒ **200** جلسة كاملة (cookie HttpOnly، session id وCSRF جداد). **02.10** `GET auth/session` ⇒ 200. **02.11** `GET admin/products` ⇒ 200.

**ج. جهازين (folders 01 و 03):** **01.01–01.03** (جهاز a: CSRF، password step، pending مش authenticated) ⇒ `bash postman/tools/read-lab-otp.sh` ⇒ الرمز في `login_otp` ⇒ **03.01** (رمز غلط ⇒ 422 `OTP_INVALID`؛ بيشوف `login_otp` بس **ما بيمسحوش**) ⇒ **03.02** (الرمز الصح ⇒ 200، بيمسح `login_otp`). بعدها **03.03** (CSRF جهاز b) ⇒ **03.04** (password step، Remember Me ON) ⇒ رمز جديد في `login_otp` ⇒ **03.05** ⇒ 200 ⇒ **03.06** جهاز a لسه داخل.

**د. إدارة الجلسة (folder 04):** **04.01–04.11** (status، admin، me، passive، CSRF سلبي، logout الجهاز ده فقط). مع `allow_session_rotation=true`: **04.12** step-up بباسورد غلط ⇒ 422 ⇒ **04.13** `confirm/otp` ⇒ 200 ⇒ `read-lab-otp.sh` ⇒ **`step_up_otp`** ⇒ **04.14** رمز غلط ⇒ 422 `OTP_INVALID` (ما بيمسحش `step_up_otp`) ⇒ **04.15** باسورد + الرمز الصح ⇒ 200 `confirmed_for_seconds: 600` ⇒ **04.16 Logout All** (⚠ بيلغي كل الجلسات والـ tokens ويزوّد `auth_epoch` للأدمن: ما تشغلوش إلا لو ده مقبول) ⇒ **04.17 / 04.18** ⇒ 401.

**هـ. Bearer (folder 05):** **05.01** password ⇒ 200 `otp_token` ⇒ `read-lab-otp.sh` ⇒ `login_otp` ⇒ **05.02** ⇒ 200 tokens (بيتحفظوا في `access_token`/`refresh_token`) ⇒ باقي 05.

**و. سلبي (folder 08):** بدون أي رمز: Origin، cookie مزوّرة، CSRF، 422 العام، guards، Bearer من أصل الـ SPA ⇒ 403 `BEARER_NOT_ALLOWED`.

كل request في الـ description بتاعه: **Prerequisites** و **Expected** و **Variables**.

## 5.1 الرموز اليدوية والـ chains (build `email-otp-2`)

**الـ chain** = مجموعة خطوات متتابعة (مثلاً `otp_pending` = 02.01–02.11). حالتها متخزّنة في collection variable `chain_<اسم>`:

| الحالة | معناها | اللي بيحصل |
|---|---|---|
| `ok` | كل الخطوات اللي فاتت نجحت | الخطوة اللي بعدها بتشتغل |
| `paused` | خطوة **يدوية** مستنية رمز (أو رمز اتقبل غلط) | الخطوات التانية بتتخطّى بدون ما تتحسب فاشلة؛ الخطوة اليدوية نفسها بس هي اللي ممكن تتبعت |
| `broken` | خطوة فشلت/اتخطّت لسبب تاني، أو الـ challenge خلص (401/429/…) | كل الخطوات اللي بعدها بتتخطّى لحد ما تبدأ الـ chain من أول request فيها |

**الإجراء الآمن لكل خطوة يدوية** (كل خطوة اسمها «email OTP code» / `MANUAL` / step-up):
1. شغّل الخطوات اللي قبلها (خطوة الباسورد بتبعت الرمز، وبتمسح أي رمز قديم لسه مكتوب في المتغير).
2. `bash postman/tools/read-lab-otp.sh` ⇒ **آخر** رمز فقط. الزقه **مرة واحدة** في المتغير اللي الـ description بتاع الخطوة بيسمّيه (`login_otp` / `step_up_otp` / `otp`) — Current value.
3. ابعت الخطوة. الرمز بيتنقل لمتغير مؤقت **ويتمسح من الـ environment فوراً** (ما بيتبعتش مرتين).
   - **200** ⇒ الـ chain `ok` وتكمّل عادي.
   - **422/400** (رمز مرفوض، الـ challenge لسه عايش — بيتحسب من الـ 5 محاولات) ⇒ الـ chain `paused`: الزق رمز **صح** وابعت **نفس الخطوة** تاني.
   - أي حاجة تانية (**401** `LOGIN_CHALLENGE_INVALID` منتهي/مجهول، **429**، 5xx) ⇒ `broken` (ومتغير `otp_token` بيتمسح).
4. من غير رمز ⇒ الخطوة `[PAUSED]` والـ chain `paused` (مش `broken`): الزق الرمز وابعتها. الـ Runner مش بيقدر يستنى، فالخطوات اللي بعدها بتتخطّى برسالة واضحة، وكمّل بإيدك أو شغّل الـ Runner تاني على الباقي.

**إعادة تشغيل flow (reset):** (أ) ابعت **أول request في الـ chain** — بيرجّعها `ok` ويبدأ challenge جديد (والرمز القديم في المتغير بيتمسح لما خطوة الباسورد تنجح). (ب) أو **00.01** — بيمسح كل حالة الـ collection (chains، tokens، `otp_token`، cookies الأجهزة) لكن **مش** بيمسح عدّادات الـ pacing ولا المتغيرات اللي أنت كاتبها في الـ environment. (ج) لو الحساب وصل `OTP_SEND_LIMIT` استنى لحد ما الساعة تخلص (أو اطلب من صاحب الـ lab يرفع `LOGIN_OTP_SENDS_PER_HOUR` على السيرفر المعزول — قرار ليه، مش من الـ collection). الرمز اللي اتستخدم أو اتبدّل بـ resend **ما ينفعش** تستخدمه تاني (single-use + بيتربط بـ challenge واحد)، والـ collection ما بتعيد استخدامه.

**ربط الرمز بالـ challenge:** كل خطوة باسورد (SPA: `…/session/login`، Bearer: `auth/login`، step-up: `confirm/otp`، تغيير إيميل/تليفون) بتمسح الرمز المكتوب قبلها **لما تنجح** (لأن رمز جديد اتبعت واللي قبله بطل). `otp_token` (Bearer) و`reset_token` بيتمسحوا لما الـ challenge يموت أو الـ grant يتستهلك.

**متطلبات بين الـ chains:** 03.06 و04.08 (جهاز a) و04.10 و04.11 (جهاز b) بتتخطّى بسبب واضح لو الـ chain بتاعة تسجيل الدخول للجهاز ده مش `ok` (بدل ما تفشل بـ 401 مضلّل).

### Authorization المتوارث (`05.11`، `07.01`، `08.14` وكل request بلا auth خاص)
الـ request الـ inherited بيبعت `Bearer {{access_token}}` من الـ collection. Postman Desktop بيعرضه في الـ UI «Bearer Token — Inherited» وفي الـ sandbox ممكن يرجّعه كـ Bearer فعلي، فكان الـ guard بيقارنه بـ `inherit` وبيرفضه (`differs from the generated request in: auth (generated inherit)`). **الإصلاح:** الـ guard بيقبل Bearer واحد بس مكان `inherit` — اسم الـ request متولّد كـ inherit **و** الـ token هو بالظبط `{{access_token}}` (أو قيمته الحالية). أي token/متغير تاني (`{{refresh_token}}`…)، أو request مغيّر اسمه، أو request له auth خاص، بيفضل مرفوض (fail closed). الـ Console بتطبع `inherited auth reported as the collection Bearer (…)` أو (لو اترفض) نوع الـ token المُبلَّغ بدون قيمته.

### الأمثلة المحفوظة (Saved responses)
الـ generator بيكتب الـ requests بلا responses، فكان أي مثال محفوظ بيضيع في أول rebuild. دلوقتي الأمثلة بتتخزّن **منظّفة** في `postman/examples/auth-v2.saved-examples.json` (مفتاح = اسم الـ request من غير رقم الخطوة) و`build_auth_v2.php` بيلزقها تاني في كل build:
```bash
php postman/generator/import_examples.php --from="<export جديد من Postman>.postman_collection.json"   # تنظيف + دمج (الـ export ما بيتعدّلش)
php postman/generator/build_auth_v2.php                                                              # بيرفق المخزن
php postman/generator/verify.php --target=auth-v2 --rebuild-check
```
التنظيف بيستبدل cookies وCSRF وtokens والرموز وإيميل/تليفون/اسم الأدمن بـ `<redacted…>`، والـ build/verify بيرفضوا مخزن فيه أي حاجة شبهها. مثال حالته ≠ حالة الاسم بيتعلّم «RECAPTURE NEEDED» وبيفضل بحالته الحقيقية (ما بيتحوّلش لـ 401؛ مثلاً 09.04: اتحفظ 200 لأن السيرفر ما كانش بـ `ADMIN_SESSION_IDLE_MINUTES=1`). أمثلة اتلقطت من stack الـ Laravel (مش من Postman) اسمها بيوضّح ده: `php postman/generator/import_captured.php --from=<capture.json>`.

## 6. ترتيب التشغيل (Runner / Postman CLI)

**حد الرموز: 6 / ساعة للحساب.** مرور كامل بيبعت 14 رمز، فقسّمه (≤ 6 لكل مجموعة، وبين المجموعات ساعة أو ارفع الحد في الـ lab):

| المجموعة | الـ flags | الرموز |
|---|---|---|
| 1 (افتراضي) | `allow_spa_login` فقط: 00 → 01 → 02 → 03 (+04.01–04.11) → 05.01–05.23 → 08 | 01.02, 02.02, 03.04, 05.01 = **4** |
| 2 | + `allow_session_rotation`: 04.12–04.18 (⚠ Logout All)، 05.20–05.35 | 04.13, 05.26, 05.28, 05.34 = **4** |
| 3 | + `allow_otp_flows`: 06، 07.11–07.32 | 06.15, 07.17, 07.21, 07.27, 07.31 = **5** |
| 4 (اختياري) | 09 اليدوي بـ flags مخصوصة | حسب الـ flag |

الخطوات بالترتيب جوه كل مجموعة (الـ chains بتفرضه)؛ كل خطوة يدوية حسب §5.1.

الـ Runner والـ CLI مش بيقدروا يستنوا حد يلصق الرمز؛ فـ:
- **ينفع آلياً (من غير رمز):** 00.01–00.03، 01.01 (والباقي بيتخطّى لو مفيش رمز)، 05 (الـ safe checks)، 08 (كل الـ SPA safe + `identifier` بـ flag)، 09 بـ flags مخصوصة.
- **محتاج رمز بإيدك:** كل خطوة بتتسمّى «email OTP code» / «MANUAL» / step-up (وكل Bearer login).

```bash
postman collection run postman/mr-ashraf-auth-v2.postman_collection.json \
  -e postman/environments/auth-v2-local.postman_environment.json \
  --env-var base_url=http://127.0.0.1:8010/api/v1 \
  --env-var admin_identifier="$ADMIN_EMAIL" --env-var admin_password="$ADMIN_PASSWORD" \
  -i "00 – Setup & Health Checks" -i "08 – Security & Negative Tests" \
  --no-report-events
```

`--no-report-events`: ما يبعتش نتايج لـ Postman cloud. مش محتاج `postman login`.

## 7. تشخيص «Send مش بيرجّع response»

1. **مفيش environment مختار ⇒ كل الطلبات بتتخطّى** (الـ guard بينادي `pm.execution.skipRequest()`؛ السبب في الـ Console).
2. **أي request محتاج flag أو متغير ناقص بيتخطّى بنفس الطريقة** (`[SKIPPED] … missing runtime variable(s)`). خطوة مستنية رمز بتظهر `[PAUSED] … waiting for the e-mailed code` والـ chain `paused` (§5.1)؛ والخطوات اللي بعدها: «chain … is paused: type the e-mail code and send …».
3. **الـ Bearer login محتاج رمز:** من غير `login_otp` الـ SETUP login في 00/05 ما بيكمّلش ⇒ مفيش `access_token` ⇒ كل الـ admin requests بتتخطّى.
4. **Postman Web + Browser Agent:** ما بيسمحش بـ `Cookie`/`Origin`. استخدم الـ Desktop.
5. **`429`:** حدود الـ IP أو `OTP_SEND_LIMIT` (6 رموز / ساعة) أو `OTP_RESEND_COOLDOWN`؛ الـ pacing بيستنى للحدود الأولى بس.
6. `503 OTP_DELIVERY_FAILED`: الـ mailer مش شغال؛ في الـ lab اتأكد إن `MAIL_MAILER=log` وإن `storage/logs` قابل للكتابة.

## 8. نتايج التحقق

**الفحص الثابت (2026-10-27، build `email-otp-2`):** `verify.php --target=auth-v2 --rebuild-check` ⇒ **16/16** (JSON، v2.1، **23/23** auth routes، المتغيرات، مفيش أسرار، 322 script من غير أخطاء، الـ registry، تطابق التوقيع JS/PHP 160/160 **+ 30 سياق inherited-Bearer بحالات رفض**، الـ folders 00–09 والترقيم والتوثيق، الـ chains، **sandbox مُحاكى** (§8.1)، **الأمثلة المحفوظة** 127 على 124 request، rebuild byte-identical). الـ main: `verify.php --rebuild-check` ⇒ **16/16** (**107/107** routes، 699 request، 1392 script).

### 8.1 الـ sandbox المُحاكى (`postman/generator/sandbox_sim.cjs`)
بيشغّل **نفس** scripts الـ guard والـ requests المتولّدة (مش نسخة) على `pm` مُحاكى بدون شبكة ولا Postman: (أ) سيناريوهات الـ chain للرموز اليدوية (pause، رمز مرفوض ⇒ pause، نجاح ⇒ resume، challenge منتهي ⇒ broken، البداية من جديد)، (ب) هوية الـ inherited Bearer لـ 05.11/07.01/08.14 وحالات الرفض، (ج) متطلب 03.06، (د) كل الـ 160 (و699 في الـ main) test script ضد 4 أشكال response (500 HTML، 502 فاضي، envelope غلط الحالة، الحالة المتوقعة) **من غير أي خطأ JS**. محاكاة للـ sandbox مش Postman نفسه، والـ `pm.expect` فيها دايماً ينجح (بيثبت التحكم وعدم الانهيار، مش محتوى الـ response). على الـ export القديم (scripts الـ build السابق) نفس الـ harness بيفشل (179 فشل: الـ chain `broken` بعد أول رمز ناقص).

**Runtime رسمي: Postman CLI 1.74.0** على سيرفر الـ lab (`php artisan serve`، `lab.sqlite`، `MAIL_MAILER=log`)، `--no-report-events`، الـ flags الافتراضية:

| Run | الـ Collection / الـ folders | Requests | Assertions | فشل |
|---|---|---|---|---|
| 1 | auth-v2: 00 + 08 | 20 | 186 | 1 (اتصلّح: توقّع `errors.code` غلط على `confirm/otp` لضيف — الـ route وراها `auth:sanctum` فبترجع 401 العام) |
| 2 | auth-v2: 00 + 05 + 06 + 07 + 08 (بعد الإصلاح) | 39 | 349 | **0** |
| 3 | main: `01 Auth — safe checks` + `05 Auth V2 — SPA session (safe checks)` | 37 | 325 | **0** |

اللي **ما اتنفّذش** في الـ CLI: أي خطوة محتاجة رمز الإيميل (verify في 02/03/05/07، الـ step-up، Bearer verify)، لأن الـ Runner ما يقدرش يستنى حد يلصق الرمز — بتتخطّى بأمان (`no code: type the 6-digit e-mail code …`). **الـ flow الكامل بالرمز اتجرّب بـ `docs/auth-v2/smoke.sh` على HTTP حقيقي (52 check، كلها نجحت، يشمل الـ step-up والجهازين وBearer)** مش من Postman.

**ما اتجرّبش في Postman Desktop (GUI):** أنا شغّلت الـ CLI فقط. الخطوات اليدوية بالـ Desktop (§5) **ما اتنفّذتش بواسطتي** وتنفيذها عليك.


## 9. مصفوفة التغطية (مولّدة من الـ collection المبنية)

| Route | عدد | الخطوات (والـ tag) |
|---|---|---|
| `GET auth/csrf` | 10 | 00.01، 01.01، 02.01، 03.03، 08.01، 08.02، 08.03، 09.01[MANUAL-EXPIRY]، 09.05[MANUAL-CONFIG]، 09.11[RATE-LIMIT] |
| `GET auth/me` | 13 | 00.03، 02.05، 04.03، 04.18، 05.03، 05.09، 05.10، 05.21، 05.23، 05.25، 05.30، 05.32، 06.14 |
| `GET auth/session` | 6 | 00.02، 02.03، 02.10، 04.01، 04.11، 08.04 |
| `POST auth/change-email` | 7 | 07.04[SAFE]، 07.05[SAFE]، 07.06[SAFE]، 07.12[OTP]، 07.13[OTP]، 07.14[OTP]، 07.19[OTP] |
| `POST auth/change-email/verify` | 5 | 07.07[SAFE]، 07.11[OTP]، 07.15[OTP]، 07.16[OTP]، 07.20[OTP] |
| `POST auth/change-password` | 4 | 05.24[SESSION]، 07.01[SAFE]، 07.02[SAFE]، 07.03[SAFE] |
| `POST auth/change-phone` | 5 | 07.08[SAFE]، 07.09[SAFE]، 07.24[OTP]، 07.25[OTP]، 07.29[OTP] |
| `POST auth/change-phone/verify` | 4 | 07.10[SAFE]، 07.23[OTP]، 07.26[OTP]، 07.30[OTP] |
| `POST auth/forgot-password` | 5 | 06.01[SAFE]، 06.06[OTP]، 06.07[OTP]، 06.08[OTP]، 09.08[RATE-LIMIT] |
| `POST auth/login` | 18 | 05.01[SETUP]، 05.04[SAFE]، 05.05[SAFE]، 05.26[SESSION]، 05.28[SESSION]، 05.34[SETUP]، 06.15[OTP]، 07.17[OTP]، 07.21[OTP]، 07.27[OTP]، 07.31[OTP]، 08.15[SPA]، 08.20[IDENTIFIER]، 08.21[IDENTIFIER]، 08.22[IDENTIFIER]، 08.23[IDENTIFIER]، 09.06[LOCKOUT]، 09.07[RATE-LIMIT] |
| `POST auth/login/resend` | 3 | 05.08[SAFE]، 08.17[SPA]، 09.13[RATE-LIMIT] |
| `POST auth/login/verify` | 13 | 05.02[SETUP]، 05.06[SAFE]، 05.07[SAFE]، 05.27[SESSION]، 05.29[SESSION]، 05.35[SETUP]، 06.16[OTP]، 07.18[OTP]، 07.22[OTP]، 07.28[OTP]، 07.32[OTP]، 08.16[SPA]، 09.12[RATE-LIMIT] |
| `POST auth/logout` | 3 | 05.13[SAFE]، 05.14[SAFE]، 05.31[SESSION] |
| `POST auth/refresh` | 6 | 05.11[SAFE]، 05.12[SAFE]، 05.20[SESSION]، 05.22[SESSION]، 05.33[SESSION]، 08.18[SPA] |
| `POST auth/reset-password` | 6 | 06.04[SAFE]، 06.05[SAFE]، 06.11[OTP]، 06.12[OTP]، 06.13[OTP]، 09.10[RATE-LIMIT] |
| `POST auth/session/confirm` | 5 | 04.12[SPA-SESSION]، 04.14[SPA-SESSION]، 04.15[SPA-SESSION]، 08.11[SPA]، 08.14[SPA] |
| `POST auth/session/confirm/otp` | 2 | 04.13[SPA-SESSION]، 08.10[SPA] |
| `POST auth/session/login` | 7 | 01.02[SPA-LOGIN]، 02.02[SPA-LOGIN]، 03.04[SPA-LOGIN]، 08.05[SPA]، 08.06[SPA]، 08.07[SPA]، 09.02[MANUAL-EXPIRY] |
| `POST auth/session/logout` | 2 | 04.08[SPA-LOGIN]، 08.19[SPA] |
| `POST auth/session/logout-all` | 2 | 04.16[SPA-SESSION]، 08.12[SPA] |
| `POST auth/session/otp/resend` | 2 | 02.08[SPA-LOGIN]، 08.09[SPA] |
| `POST auth/session/otp/verify` | 8 | 02.06[SPA-LOGIN]، 02.07[SPA-LOGIN]، 02.09[SPA-LOGIN]، 03.01[SPA-LOGIN]، 03.02[SPA-LOGIN]، 03.05[SPA-LOGIN]، 08.08[SPA]، 09.03[MANUAL-EXPIRY] |
| `POST auth/verify-otp` | 5 | 06.02[SAFE]، 06.03[SAFE]، 06.09[OTP]، 06.10[OTP]، 09.09[RATE-LIMIT] |

Probes على admin routes: `GET admin/products`، `POST admin/categories` (422/419 من غير ما يتعمل حاجة)، `DELETE admin/products/{id}/force` (من غير token ⇒ 401).

## 10. حدود

- Postman مش متصفح: SameSite، `__Host-`، CORS enforcement، وقفل المتصفح ما اتختبروش هنا (اتختبروا بـ Playwright للنسخة TOTP في G2.5 — **محتاج إعادة تشغيل للنسخة الجديدة قبل أي deploy**).
- السباقات (concurrency) على MariaDB (C1–C10) اتجرّبت للنسخة TOTP؛ للنسخة الجديدة اتغطّت بـ PHPUnit على SQLite (تحت `AccountLock`) **ومش على MariaDB**.
- قفل الحساب (10 رموز غلط)، `RECENT_AUTH_REQUIRED`، حد 6 رموز/ساعة، الحدود المطلقة (12 ساعة / 30 يوم): PHPUnit.
- الـ Runner ما يقدرش يستنى الرمز ⇒ خطوات الدخول الكاملة (02.09، 03.02، 03.05، 04.15، 05.02…) يدوية.