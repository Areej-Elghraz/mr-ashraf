# Flutter native — Bearer Email OTP و token rotation

الدليل ده للـ native/mobile client، مش Flutter Web من Admin Origin. التنفيذ الحالي بيسمّي Bearer flow مؤقت/legacy compatibility، لكنه لسه موجود ومحمي بـ OTP. ماتستخدمش session cookies كبديل native، ولا تبعت Admin SPA Origin. كل requests على HTTPS خارج lab؛ عناوين example.invalid مششغالة.

الـ sample [bearer_client.dart](samples/bearer_client.dart) بيستخدم dart:io HttpClient، من غير Dio/packages افترضنا API بتاعتها. الـ repo مفيهوش Flutter/Dart SDK محدد؛ لازم compile/analyze واختبارات في المشروع الفعلي. `SecureTokenStore` contract مقصود؛ implement one encrypted pair value باستخدام platform Keychain/Keystore-backed secure storage. مفيش implementation غير آمن fallback في SharedPreferences أو plain file.

## كل token له دور واحد

| field | المصدر | المكان اللي يتبعت فيه | ما يتخلطش مع |
| --- | --- | --- | --- |
| otp_token | password login 200 | body في login/verify و login/resend | access،refresh،reset grant |
| code | email delivery | body code في login/verify | legacy otp field أو CSRF |
| access_token | verified login/refresh200 | Authorization:Bearer للـ me/admin/change-*/logout | remember_token |
| remember_token | verified login/refresh200 | Authorization:Bearer لـ POST auth/refresh فقط | SPA remember boolean أو users.remember_token |
| token | password-resetverify200 | bodytoken في reset-password فقط | OTP challenge/Bearer |

الـ tokens opaque Sanctum، مش JWT؛ ماتحاولش decode claims أواستخراج expiry من string. response pair مفيهوش expires_at؛ defaults: access 120 min / refresh 14 days من AuthPolicy ممكن تتغير. أي timer محلي hint فقط؛401 هو إشارة رفض credential من server، ومش كل 401 سبب refresh.

## Chronology

1. أولفتح: اقرأ pair من secure store. لو مفيش →loginform. لوفيه →protectedGET`auth/me`؛ 200 يرجع user الحالي. ماتعرضش storeduser كأنه verified من غير serverread.
2. `POST /auth/login` من غير Authorization، body`{identifier,password}`؛ identifierexact، passwordmin6/max255. 422credentialsgeneric ما يقولش الحساب موجود ولا لأ.
3. 200 يرجع otp_required=true و otp_token و masked_email و timers؛ خزّن challenge بـ memory، امسح password، افتح OTP screen. لسه مفيش pair.
4. `POST /auth/login/verify` من غير Authorization، body`{otp_token,code}`؛ code6digitsstring. 200 فقط يطلع access_token و remember_token و user. خزّن pairatomically قبل protected API، ثم امسح challenge/code. storage failure بعد consumption مش سببإعادة verify؛ user-driven reauthentication.
5. Protected requests: Authorization:`Bearer access_token`، Accept JSON، JSON Content-Type عندوجود body؛ مفيش Origin/Cookie/CSRF للـ native.
6. Resend: POSTlogin/resend بنفس otp_token وبفعل المستخدم بعد countdown؛ 200 يبدّل code ويبطلقديمه، ومابيرجعش otp_token جديد. Expiredcode422 مش بالضرورة unknown binding 401؛ المصدرمشبيفرض hardexpiry مستقلعلى challenge-token غير code TTL. استعملالـ response والـ limits،وشوف[Architecture](01-AUTH-ARCHITECTURE.md).

```dart
final api = BearerClient(
  Uri.parse('https://api.example.invalid/api/v1/'),
  platformSecureTokenStore, // Your platform adapter; not an in-memory/plaintext production store.
);

final pending = await api.passwordLogin(identifierInput, passwordInput);
final otpToken = pending['data']['otp_token'] as String; // Pending UI memory only.
// After the user types the email code:
final login = await api.completeLogin(otpToken, codeInput);
final profile = await api.protectedGet('auth/me');
```

Postman05.01–05.03 و 05.26–05.35 و 06.15–06.16 و 07.17–07.18 كلها reloginvariants لنفس البروتوكول؛ نفس ال endpoint مشمعناهإنكترفععدد OTPrequests في الـ app. لو app اتقفلتوفقدت otp_token قبل verification، مفيش serverendpoint يسترجعه من identifier؛ login جديدبفعل المستخدممع respectsendlimits.

## Rotation من غير token confusion أو replay

`POST /auth/refresh` body فاضي، Authorization هو remember_token، مش access. نجاحهيشيل pair كلهاويصدر pair جديدة؛ القديمينلازم يتبدلوا atomically. Replayedrefresh401، مش pair مكررة. Wrongability403،مش سبب blindretry بنفس credential.

الـ sample بيسمح automaticrefresh مرةواحدةفقطلـ protectedGET بعد 401:

- لو request اترسل access قديموفيه rotation آخرانتهى، يستخدم pair الأحدثبدل refresh جديد.
- لو rotation مطلوبة، `_refreshFlight` يجمّع concurrentreads فيعمليةواحدة.
- بعدنجاحهايرجع GET الأصليةمرةواحدة؛401 تانيةتروحللـ UI للـ reauthentication من غير recursion.
- مايحاولش refresh لـ login/OTPverify/reset grant401،ولا لـ 403/419/422/429.
- POSTs الأمنية و DELETEs مفيهاش replay تلقائي. بعد successfulreadrestore ممكن المستخدم يراجع الفعل ويعيد mutation لوهوالمقصود.

لو refreshresponse ضاعبسبب network أو 5xx،السيرفر ممكن يكون استهلك refresh وفقدت pair الجديدة. **ماتعيدش refresh نفسها تلقائيًا**؛ sample بيوقف automaticrotation بـ_rotationUncertain لحد explicitreauthentication. ماتمسحش pair بسببكل networkerror،ومدعيشإن serverrevoked هاإنت. لو refresh401 مؤكد،pair غير صالحة؛ امسحها وارجع login. مفيش idempotencykey أو refreshgracewindow فيالكودالحالي.

Logout و securitymutation لازم serialized مع login/refresh،والـ generation في sample بيمنع lateauthresults ترجع user بعد logout. زوّد coordinator في app عشان doubletap أوشاشتينمايعملوش authmutations متوازية. One pair peraccount معناهإن successfullogin منجهاز Flutter تانيأو rotation بيوقع pair الأولى؛ ده backendpolicy، مش bug في secure store.

## Logout و reauthentication

`POST /auth/logout` يحتاج access؛200 يمسح Bearerpairserver-side بس،مش SPA sessions. بعدهاامسح pair من secure store و user من UI. لو accessexpired ورجع 401،دهرفضالطلب **مش proof إن refreshtoken اتلغى**؛ local-onlylogout يمسح الأسرار من الجهاز لكنهلايدّعي serverrevocation. لو المستخدممحتاج serverlogout ومعه refresh صالح،ممكن flow صريحومؤكد يعمل rotation ثم logout،من غير automaticloop أوإخفاءفشلالشبكة.

مفيش nativeBearerlogout-allendpoint مستقل. `/auth/session/logout-all` session-only و step-up-bound؛ما تحاولش تستعمله بتوكن. Nativeglobalrevocationfeature لو المطلوبمحتاج backenddesign وموافقة،ولم تتمإضافتههنا. Existingpasswordreset/change أو verifiedemail/phonechange يلغيكل tokens/sessions كأثرأمني،مشبديل UX مصطنعلـ logout-all.

بعد change-password200 أو email/phoneverify200reauthentication_required=true، امسح pair و user وطلب login جديدبالـ identifier الفعلي. ماتحاولش refresh لأن server لغى pair بإرادةواضحة. 422 و legacycooldown429 عند initiation مابيغيّروش profile ومابيحتاجوش clearlocalauth.

## Error UI

```dart
try {
  await api.protectedGet('auth/me');
} on ApiFailure catch (error) {
  if (error.status == 401) {
    await api.clearLocalAuth();
    // Navigate to login; an internal refresh was already attempted only for eligible GET.
  } else if (error.status == 422) {
    // Display errors.<field> where it is an array; OTP_INVALID is a distinct code branch.
  } else if (error.status == 429) {
    final seconds = error.retrySeconds;
    // Show a countdown if present. No automatic login/verify/resend request at zero.
  } else {
    // Retain known local state for transient failures; show retry/outage information.
  }
}
```

في password/OTP screens اعرض errors.identifier/password/code أو OTP_INVALID حسب endpoint؛ ماتسجّلش body أو Authorization أو SecureTokenStorecontents. Crashreports/loggingmiddleware لازم redactionbeforeexport. TLSvalidation ماتتعملهاش disable في production. لاعمليات Live اتنفّذتبالـ sample هنا،والـ Dartcode لسه uncompiled لحدتوفّر SDK في project العميل.
