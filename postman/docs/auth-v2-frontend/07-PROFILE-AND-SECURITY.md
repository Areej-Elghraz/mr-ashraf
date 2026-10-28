# Profile و Security changes — إيه يتغيّر وإمتى نطلب login؟

كل المساراتديوراء auth:sanctum +AdminAccess. يعني fullSPA من exactOrigin مع cookie/CSRF للـ write،أو Flutteraccess_token. refresh/remember_token مشبديل. Pendinglogin مش authenticated. مشمطلوبتنفيذ negativePostmansteps عشان user يعملتغييرحقيقي.

## GET /auth/me

200:data.user{id,name,email,phone,created_at}من AdminResource. لا password،لا token،لا sessionmetadata ولا csrf_token فيالردده. React يخلي profile في memory؛ Flutter يقدر cachesanitizeddisplaydata بسياسة privacy لكنمايفتحش protectedfeatures اعتمادًاعليهابدل credentialvalidity. في SPA استخدم GETauth/session للـ passiverestore،مش pollme عشانتمد idle بلا activity.

## Change password

```json
{"current_password":"<redacted>","password":"<redacted>","password_confirmation":"<redacted>"}
```

POST auth/change-password؛ current_passwordrequiredstring،newpassword اسمه password (مش new_password)،min8confirmed. current password غلط 422errors.current_password ومحاولاتغلطتدخل accountcurrent-passwordbudget؛ malformedvalidation422 مش passwordguessattempt. 429LOGIN_LOCKED يوقف المحاولة وما يلغيش auth بحدذاته.

نجاح 200data{}يلغيكل tokens/sessions حتىلو Postman بيحفظنفس password. React يمسح user ويطلب login جديد؛ Flutter يمسح pair ويطلب password+OTPlogin. مفيش OTP خاصبـ changepassword ومفيش session/confirmprerequisite إضافي؛ frontend مايفرضش backendrule مشفيالكود. لا automaticrefresh بعد النجاحلأن refreshtoken ملغي.

## Change email — مرحلتين

1. POST auth/change-email bodycurrent_password +new_email +new_email_confirmation. emailrequiredvaliduniqueignoreselfconfirmed،وكمان controller يرفض samecurrentemail422. مفيش maxemail صريحفي FormRequest؛ ما توثقش max255 كأنه قاعدة موجودة هنا.
2. 200:data.verification_required=true،expires_in،otp_expires_in_seconds،resend_after_seconds. **profileemail لسهقديم**. OTP يتبعثللـ NEWmailbox. خزّن target مؤقتواعرض verificationUI؛ ما تستبدلش profileemail لحد verify.
3. POST auth/change-email/verify body`{otp}`،string طول 6. currentfullauthcredential لازمتكونصالحةبرضه. Invalid/missing/expiredpending400 بـ errors{}؛ malformed422؛ uniquenesstrace بعد verification ممكن 422. Codebound للـ target الليصدرله،عشان resend/targetchange مايطبّقشعنوانغلط.
4. 200:data.reauthentication_required=true. هنا email اتغيّر،وكل sessions/tokens اتلغت. امسح localauth واعمل login جديدبالـ identifier الفعلي: email الجديدأو phone الحاليالمطابق. `admin_identifier`Postmanvariable مابتتحدّثشسحريًافي frontend؛ userprofile/server هيالحقيقة.

ماتحاولشتحفظ email الجديدبعد initiation وتخبيه على إنه الحالي. لو المستخدم فقد الوصول للبريد القديم،الدليلمشبيخترع bypass للـ mailsecurity؛ دي operationalaccountrecovery محتاجة صلاحيات ومراجعة مستقلة.

## Change phone — البريد الحالي هو القناة

1. POST auth/change-phone bodycurrent_password +new_phone +new_phone_confirmation.
2. الرقم string،pattern`/^\+?[0-9]+$/D`،0–9ASCII بس،علامة+واحدة اختيارية في الأول،بلامسافات/فواصل/أرقامعربي،defaultmax20characters والـ+محسوبة. leadingzeros تفضل؛ لا automaticconversion/truncation. new_phone لازميختلفعنالحالي،uniqueignoreself،confirmed. دي formatvalidation مش إثبات إن الرقم شغال.
3. 200initiation نفس verificationpayload بتاع email،لكنالكوديتبعتلـ**CURRENTaccountemail**،مش SMS ولا phone الجديد. لا phoneupdate قبل verify.
4. POST auth/change-phone/verify body`{otp}`؛200reauthentication_required=true يلغيكل sessions/tokens. Login باستخدام email الحاليأو phone الجديد exact.

Postman07.11–07.22 بتغيّر email وتعيدهوبتعمل relogin بعدكلتغيير؛07.23–07.32 نفس الغرضللـ phone. الـ REVERTsteps جزءاختبارات lab،مش flow المستخدمفي production. الـ app مايبعتش revert تلقائي عشان يعيد بيانات user القديمة.

## State handling table

| نتيجة الطلب | local auth | profile pending | navigation |
| --- | --- | --- | --- |
| initiation200 | احتفظبالجلسة/pair | احفظ target/timers مؤقتًا | OTP screen |
| initiation422/429 | احتفظ بالـ auth المعروفة | صحّح form أواعرض countdown | نفس screen |
| verify400/422 | مشدليل logout | codeerror؛ reissue فقط باختيار المستخدم | verification/pendingreview |
| verifiedchange200 | clearalllocalauth | امسح pending/code | login جديد |
| changepassword200 | clearalllocalauth | امسح passwords | login جديد |
| protected401 | credentialrejected | pending غيرموثوقةلإكمال protectedverify | SPAguest/nativeoneeligibleGETrefresh ثم reauth |
| timeout/5xx | outcome غيرمؤكد،ماتختلقش revocation | ماتعيدش mutation تلقائي | اعرض reconcile/retry باختيارالمستخدم |

Networkfailure بعد successfulverify قد تكون التغييرات اتطبقت والتوكنات اتلغت. ماتكررش verification أوتبدأ emailchange منجديدبلا statecheck؛ user-drivenlogin بالـ identifier المتوقّعوقراءة me وسيلة reconcile،مش fabricatedsuccessflag.

## React pattern للـ security form

```js
async function changePassword(api, clearAuthUi, form) {
  const result = await api.request('/auth/change-password', {
    method: 'POST',
    body: {
      current_password: form.current,
      password: form.next,
      password_confirmation: form.confirm,
    },
  });
  // Only reached on success. Password reset responses use data:{}, not a fake token.
  api.forgetMemory();
  clearAuthUi(); // guest + navigate login; erase form secrets in finally.
  return result;
}

async function verifyEmailChange(api, clearAuthUi, otp) {
  const result = await api.request('/auth/change-email/verify', { method: 'POST', body: { otp } });
  if (result.data.reauthentication_required === true) {
    api.forgetMemory(); clearAuthUi();
  }
}
```

Fluttersample`protectedPost`بيمسح securepair بعد changepassword200 أو reauthentication_required=true. catch422/429 مايمسحش pair. أي reauth دي password+EmailOTP جديد،مش refresh قديمملغي. مفيش directprofile-nameupdateendpoint في AuthV2collection؛ ما تضيفش واحد افتراضيًا.
