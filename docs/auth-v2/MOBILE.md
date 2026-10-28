# Authentication V2 — تأثيرها على Mobile / Flutter

> **مفيش افتراض إن فيه تطبيق Flutter للأدمن.** الملف ده بيوثّق التأثير لو اتعمل واحد.

## الوضع الحالي بعد V2

- الـ SPA session (cookies + CSRF) مخصوصة لـ React Admin على `ADMIN_SPA_ORIGINS` بس. تطبيق موبايل **مش هيستخدمها**.
- الـ Bearer tokens لسه موجودة **مؤقتاً**، وبقت محتاجة رمز على إيميل الحساب (Email OTP، من غير أي تطبيق authenticator):
  1. `POST /auth/login` ⇒ الرمز بيتبعت على الإيميل + `otp_token` (+ `masked_email`، `otp_expires_in: 300`، `resend_after_seconds: 120`).
  2. `POST /auth/login/verify` `{ otp_token, code }` ⇒ `access_token` + `remember_token` (refresh). (`POST /auth/login/resend` `{ otp_token }` لرمز جديد بعد دقيقتين.)
  3. `POST /auth/refresh` زي ما هو (rotation، استخدام مرة واحدة).
- مفيش تفعيل MFA ولا QR ولا recovery codes. الأعمار زي ما هي: access 120 دقيقة، refresh 14 يوم.
- الـ identifier بيتطابق **بالظبط** (حالة الحروف والأرقام العربية / full-width والمسافات مهمة) — ما يتعملش أي توحيد في التطبيق ولا السيرفر.
- قفل محاولات الدخول الغلط بقى لكل **حساب** (الإيميل والتليفون بالظبط بيعدّوا على نفس الحساب) — أي عميل Bearer بيتأثر بنفس القفل.
- Bearer login بيلغي tokens الأدمن التانية (جلسة Bearer واحدة) — ده سلوك قديم ومش بيأثر على جلسات الداشبورد.
- Logout All / تغيير الباسورد / reset / تغيير الإيميل أو التليفون ⇒ بيلغوا الـ tokens كمان.
- تطبيقات الموبايل العامة (لو موجودة) بتستخدم الـ public endpoints من غير auth — **مش متأثرة**.

## لو اتقرر عمل تطبيق أدمن موبايل

قرارات محتاجة موافقة قبلها:
1. **جلسات Bearer لكل جهاز:** دلوقتي Bearer login بيلغي التانيين. موبايل + أي عميل Bearer تاني مش هيعيشوا مع بعض ⇒ محتاج «token family» لكل جهاز (عمود في `personal_access_tokens`) زي ما الـ sessions متعددة.
2. **الأعمار:** access 2 ساعة / refresh 14 يوم (زي ما هم)، ولا يتطبق عليهم نفس idle / absolute بتوع الـ session؟
3. **التخزين:** `flutter_secure_storage` (Keychain / Keystore) للـ refresh token. مش `shared_preferences`.
4. **منع الـ bypass:** نفس قواعد V2 — مفيش token من غير رمز الإيميل، والـ tokens بتتلغي مع كل تغيير credentials.
5. **إيقاف Bearer للأدمن (G6):** لو مفيش موبايل أدمن، الأنسب قفل `auth/login` و `auth/login/verify` و `auth/login/resend` و `auth/refresh` للأدمن بعد انتقال React.
