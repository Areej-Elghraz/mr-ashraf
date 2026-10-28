# OTP و Password reset — ترتيب التنفيذ والحدود

## أربع عائلات، مش code واحدة لكل حاجة

| purpose | طلب الإرسال | recipient | verify field | binding / نتيجة النجاح |
| --- | --- | --- | --- | --- |
| SPA login | session/login أو session/otp/resend | بريدالحساب الحالي | code | pending session؛ full session بعد النجاح |
| Bearer login | login أو login/resend | بريدالحساب الحالي | code مع otp_token | challenge token؛ access+remember pair |
| SPA step-up | session/confirm/otp | بريدالحساب الحالي | code مع password | sid لنفس full session؛ recent confirmation |
| password reset | forgot-password | بريدالحسابلو identifier exact موجود | otp مع identifier | purpose/account؛ single-use reset grant |
| email change | change-email | **البريدالجديد** | otp | purpose/account + target مربوطبالكود |
| phone change | change-phone | **البريدالحالي**، مش SMS | otp | purpose/account + target مربوطبالكود |

OTP ما بيرجعشفي response. لا TOTP ولا QR ولا recovery-codeflow في AuthV2 الحالي. source:[LoginOtpService](../../../app/Services/LoginOtpService.php)،[OtpService](../../../app/Services/OtpService.php)،[OtpMail](../../../app/Mail/OtpMail.php). Resend يبطلالكودالقديم؛ verify الناجح single-use. ماتشاركش code بين purpose أو device أو challenge،وما تحطّهاشفي querystring.

## Password reset flow، public من غير login

### 1 — Request code

```http
POST /api/v1/auth/forgot-password
Content-Type: application/json
Accept: application/json

{"identifier":"admin@example.invalid"}
```

identifierrequiredstringmax255؛ email أو phoneexact. من browserAdmin Origin لازم CSRF/cookiepipeline حتىلو endpointpublic؛ native/publicclient من غير Admin Origin مشبيحتاج Bearer أو CSRF. 200 عامبنفس message/data لحسابموجودأومجهول:

```json
{"success":true,"message":"إذا كان حسابك موجودًا، فقد تم إرسال رمز التحقق.","data":{"expires_in":300,"resend_after_seconds":120}}
```

200 مشبرهانإن mail اتسلم. التنفيذبيسجّل deliveryjob للـ terminatingphase بعد response؛ lookup ومحاولة الإرسال بيحصلوا بعدها. Unknownidentifier لا OTP ولاميل،لكننفس الردوالـ identifiercooldown. Caller ماينفعشيعمل enumerationUI منالنتيجة. لو delivery فشلبعد response مشهيتغير 200 الليوصل؛ serverlogs خاصةبالـ ops مشمصدر OTP للـ productionfrontend.

Postman06.06unknown،06.07repeatcooldown،06.08realaccount؛ duplicate-lookingrequests ليهاسببفي privacy/throttling،مشثلاث steps ضروريةللمستخدم. الـ app يبعت request واحدة بس حسب نية المستخدم.

### 2 — Verify reset OTP

```http
POST /api/v1/auth/verify-otp
Content-Type: application/json

{"identifier":"admin@example.invalid","otp":"<redacted>"}
```

otprequiredstring بالطول 6 في legacyFormRequest؛ UI يستخدم ASCII6digits ويحافظعلى zeros. 200:

```json
{"success":true,"message":"تم التحقق من الرمز بنجاح.","data":{"token":"<redacted>","reset_grant_expires_in_seconds":600}}
```

token هنا reset grant بس. احفظهفي memory مع identifier و deadline،ومتبعتهوش Authorization. Wrong/unknown/expired/exhaustedOTP كلهم 400 بـ errors{}ونفس الرسالة عشان ما يكشفوش الحساب؛ validationmalformed422. Fivefailedattemptsdefault تبطل issuedcode؛ response مايقولش remainingattempts. مفيش blindloop لتخمينالأكواد.

Postman06.09wrongcode،06.10manualcorrectcode. الـ user مشلازمينفذ wrongcode عشانيسجّلدخول؛ ده negative test فقط.

### 3 — Consume grant وتغيير password

```http
POST /api/v1/auth/reset-password
Content-Type: application/json

{"identifier":"admin@example.invalid","token":"<redacted>","password":"<redacted>","password_confirmation":"<redacted>"}
```

identifier/tokenrequiredstring، passwordrequiredstringmin8confirmed؛ مفيش max صريحفي ResetPasswordRequest. 200 يرجع success/message/data{}،grant يتستهلكوكل sessions/tokens تتلغي. بعدهامسح grant و local auth واطلب login بالـ password الجديدةثم OTPlogin جديد. **reset مش login تلقائي**.

422confirmation/length مايستهلكش grant لأن FormRequest قبلاستهلاكها؛ خلي resetform مفتوحةوصحّح input من غير OTP إضافي. 400invalid/expired/usedgrant: امسح grant وطلب resetstart جديدبقرارالمستخدم. Lost200response ممكنمعناها password اتغيرتوالـ grant اتستهلكت؛ ماتعملش automaticPOSTretry وتدّعيإن 400 بعدها معناها إن التغيير الأول فشل. اعرض احتمال النجاح واطلب login بالـ password الجديدةأو reset جديدلو المستخدممحتاجه.

Postman06.11confirmationfailure بـ grant نفسها،06.12reset لنفس password عمدًا،06.13single-usegrantfailure،06.14oldtokenrevoked،06.15–06.16newlogin. Tests بتثبت revocation،single-use،actualgrantlifetime،و enumerationresistance؛ تفاصيلالمراجعفي[11](11-VERIFICATION-MATRIX.md)،من غيرتشغيل DB هنا.

## Cooldown classification الصحيح

مثال legacycooldown المحفوظ:

```json
{"success":false,"message":"يرجى الانتظار قبل طلب رمز تحقق جديد.","errors":{"retry_after_seconds":25}}
```

ده 429 ومن غير errors.code. typedlogin/step-upcooldown يرجع errors.code=OTP_RESEND_COOLDOWN ومعه seconds و Retry-Afterheader. Route429 ممكنبرضهيرجع seconds لكن messagegeneric. الـ frontend يقدر يعرض مدة انتظار معلنة لأي rate limit،بسمايسمّيشكل 429OTPcooldown ومايعملش resend تلقائي. `OTP_SEND_LIMIT`و`OTP_RESEND_LIMIT`معناهم limits أقوى،مشزرهيصدر OTP تلقائيعندالصفر.

في Postmanfixedengine،الـ pauseexception مقصودةفقطللـ issuance routes مع metadata مطابقة؛ دهمش backend state. Failed429test تفضل failed؛retry يدويفسنفس request،بعدين expected200 و assertions لازم ينجحوا عشان chain ترجع ok. Client مايعملش chain_*ولا PAUSEDstate خاصةبـ Postman؛ يعمل pending/countdown/errorstate حسب العقدالحقيقي.

## Expiry،resend وفقدانالـ page

اعتمدعلى timers الفعلية،ومشعلىعنوان request اللي بيقول 120s. pendingSPA تقدرترجعمن GETauth/session401OTP_REQUIRED بعد reload؛ CSRF من GETcsrf. Bearerotp_token مشله recoveryendpoint بـ identifier؛ فقدانهبيحتاج passwordlogin جديدبفعل المستخدم. reset grant ضاعت؟ ما تخترعش token من capture؛ restartreset مع respectlimits.

Expiredcode مشدايمًا challengeinvalid؛ SPApendingexpiry يرجع 401،لكن codeexpiry و pending لسهصالحةممكن 422. Bearerexpiredcode422 فيالكودوالـ tests؛ مفيش hardexpiry مستقللـ otp_token عن code TTL. الكودبعد verification ماينفعشيتعادحتىلو timeleft. UI ماتعتبرش seconds السيرفر موافقة مسبقة على OTPrequest مستقبلية؛ concurrentrequests أو lockout ممكنيغيّرواالقرار.
