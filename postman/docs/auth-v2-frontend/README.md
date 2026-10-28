# Auth V2 — دليل React و Flutter من التنفيذ الفعلي

> **Current integration release:** the frontend-safe collection now contains **703 requests and 703 sanitized HTTP examples**, covering **23 Auth + 60 Admin + 24 Public = 107 routes**. Start with [React Admin session regression](13-REACT-ADMIN-REGRESSION.md) and [real HTTP execution](14-REAL-HTTP-EXECUTION.md); the [consolidated summary](HTTP-EXECUTION-SUMMARY.json) distinguishes final scenario results from intermediate failures/skips. These are recorded localhost results, not production verification.
>
> **Clients:** React Dashboard uses Admin session cookies and Email OTP. Website and the current Flutter app use public APIs without login. Bearer examples remain optional backend compatibility coverage. The 160-request/164-response counts, enumerated request/response documents, and manifests below describe the earlier lab snapshot; they are historical and do not enumerate the expanded collection. The latest collection is the importable source for current requests and examples. No runtime credentials, cookies, OTPs or private execution directories belong in Git.

المرجع ده معمول من Laravel implementation في الـ isolated lab، والـ export اللي المستخدم اختبره يدويًا: build `2026.10.27-email-otp-cooldown+4281cd02`. العدد الفعلي **160 request، 10 folders، 164 saved response على 160 request**. الأربع captures الجديدة مقارنة بالـ merged السابقة هي 07.29–07.32. المصدر الأصلي الخاص ما اتغيّرش.

نسخة المشاركة: [mr-ashraf-auth-v2-frontend-safe.postman_collection.json](../../mr-ashraf-auth-v2-frontend-safe.postman_collection.json). شارك الملف ده ومجلد الدليل ده فقط؛ ماتشاركش الـ raw exports أو Environment بتاعة حد أو runtime tokens أو logs. كل token/cookie/password/OTP في examples معمول له redaction، وبيانات user الشخصية اتشالت. user id0 و created_at بتاريخ 2000 قيم synthetic للخصوصية، مش تغيير للـ API الحقيقي.

## اقرأ بالترتيب

1. [01 — Architecture و response templates](01-AUTH-ARCHITECTURE.md): Cookie SPA مقابل native Bearer، trust boundaries، timers.
2. [04 — React SPA implementation](04-REACT-SPA-GUIDE.md): bootstrap، restore، login/OTP، protected UI، CSRF، logout.
3. [05 — Flutter native Bearer implementation](05-FLUTTER-BEARER-GUIDE.md): token roles، secure storage، rotation/concurrency.
4. [06 — OTP و password reset](06-OTP-AND-PASSWORD-RESET.md): chronology والفرق بين code و grant و challenge.
5. [07 — Profile/security changes](07-PROFILE-AND-SECURITY.md): password/email/phone و revocation.
6. [08 — Error decision table](08-ERROR-HANDLING.md): status + optional code + endpoint، من غير افتراض errors.code دائمًا.
7. [02 — كل الـ 160 request واحدة واحدة](02-ALL-REQUESTS.md): لكل request عشرين بند بالاسم والرقم والغرض والـ inputs والـ constraints والـ state effects والمراجع.
8. [03 — كل الـ 164 captures كاملة](03-ALL-RESPONSES.md): status/headers/cookies/body/originalRequest ومعنى كل response field.
9. [09 — Postman usage و broken-chain investigation](09-POSTMAN-USAGE.md): إيه خاص بـ Postman فقط وإزاي تتفادى خلطه بالـ frontend.
10. [10 — End-to-end checklist](10-END-TO-END-CHECKLIST.md): شغل React و Flutter واختبارات التكامل المستقبلية.
11. [11 — Verification matrix](11-VERIFICATION-MATRIX.md): source/controller/FormRequest/test evidence لكل request.
12. [12 — Offline audit/report](12-OFFLINE-REPORT.md): hashes، counts، sanitization، validation commands والحدود.

## إيه اللي متحقق وإيه اللي لسه محتاج integration run؟

- **Source inspected:** routes/controllers/middleware/FormRequests/services/test declarations في الـ repo الحالي. Laravel13.32.0 و Sanctum4.3.3 حسب installed packages؛ مش افتراض من Laravel default docs.
- **Captured:** responses محفوظة من المستخدم أو الـ provenance القديم. capture200 مش دليل إن كل Postman assertions عدّت، والـ 09.04 القديمة لسه 200 رغم expected401.
- **Offline tested:** counts، associations، secret scans، script fingerprints، guard simulations، deterministic rebuild، وأمثلة fetch ب mock transport.
- **Client design:** أمثلة React/Dart توضيح تنفيذ آمن مبني على العقد، مش frontend app deployed. React/Flutter مش dependencies مثبتة في الـ lab؛ JSX/Dart لسه محتاجين compile/integration في مشروع teammate.
- **Not performed:** لا real HTTP، لا OTP، لا database writes، لا migrations، لا backend PHPUnit run، ولا تعديل لسلوك backend أو Postman request scripts.

كل الـ defaults قابلة للتغيير حسب config و AuthPolicy bounds. اعتمد على timers في الرد الفعلي لما تكون موجودة؛ ماتحوّلش أرقام captures لثوابت بتتحكم في الـ server. الـ base path هو `/api/v1`؛ عناوين `example.invalid` في الدليل أمثلة غير قابلة للإرسال، والـ teammate لازم يختار lab API المصرح له بنفسه.
