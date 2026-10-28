# React Admin SPA — flow كامل وكود عملي

## العميل المرفق وإعداد المشروع

استخدم [spa-client.mjs](samples/spa-client.mjs) مع [AuthProvider.jsx](samples/AuthProvider.jsx). دول documentation samples، مش تعديل على frontend/backend الموجودين. الـ repo مفيهوش React dependency، فـ JSX build والـ router integration لازم يحصلوا في مشروعك. مفيش Axios dependency مطلوبة، ولا access token في browser storage. اعمل instance واحدة لكل browser app/tab، مش singleton مشتركة بين SSR requests لمستخدمين مختلفين.

```jsx
import { createRoot } from 'react-dom/client';
import { createSpaClient } from './spa-client.mjs';
import { AuthProvider, ProtectedContent, LogoutButton } from './AuthProvider.jsx';

// Inject the authorized deployment API base; example.invalid is intentionally not routable.
const api = createSpaClient('https://api.example.invalid/api/v1');
createRoot(document.getElementById('root')).render(
  <AuthProvider api={api}>
    <ProtectedContent><Dashboard /><LogoutButton /></ProtectedContent>
  </AuthProvider>
);
```

في browser ماتبعتش Origin أو Cookie بنفسك، وماتضفش Authorization للـ SPA. transport المرفق بيستخدم `credentials:'include'`، `mode:'cors'`، `Accept:application/json` و JSON Content-Type عندوجود body. CSRF في memory و header `X-CSRF-TOKEN` للـ writes. المعالجة الأوتوماتيكية الوحيدة للـ write هي retry واحدة بعد 419 CSRF_TOKEN_MISMATCH، لأن الرفض حصل قبل controller. لا auto-retry بعد timeout/429/503.

## 1 — أول فتح أو page reload

1. الحالة في UI تبدأ`checking`، ماتعرضش dashboard اعتمادًا على cached user.
2. `GET /api/v1/auth/csrf` مع credentials. ده بيسترجع CSRF الحالي، ومابيحذفش pending/full session الموجودة.
3. `GET /api/v1/auth/session` بنفس cookie:
   - 200: خزّن user و session metadata في memory، واعرض protected UI.
   - 401 +`OTP_REQUIRED`: password step حصل قبل reload؛ افتح OTP screen من غير إرسال password أو OTP جديد. masked_email/timers هنا داخل`errors`، مش`data`.
   - 401 generic/UNAUTHENTICATED/SESSION_EXPIRED/SESSION_REVOKED: guest/login. ماتطلبش Bearer refresh.
   - network/CORS/5xx: الحالة unknown/offline؛ اعرض retry ولا تختلق guest أو authenticated جديدة.
4. restore/read requests ممكن يحصلها dedup. المرفق بيشارك restoreFlight/CSRF flight أثناءالطلب، وبيعمل cleanup للـ React effect. **إرسال OTP لازم يبقى event handler، مش effect**؛ React StrictMode ممكن يعيد effects أثناء development.

Postman references:00.01،00.02،02.03،02.10،04.01،04.11 و 09.04. `auth/session` هو status passive ومابيمدش idle؛ ماتستخدمش`me` polling كبديل لأنهقديحسب successful activity.

## 2 — Password step → OTP screen

```http
POST /api/v1/auth/session/login
Accept: application/json
Content-Type: application/json
X-CSRF-TOKEN: <redacted>

{"identifier":"admin@example.invalid","password":"<redacted>","remember":false}
```

Browser هيضيف Origin/Cookie. identifier هو email أو phone exact بعد global trim؛ ماتعملش lowercase أوتحويل أرقامعربي لإنجليزي قبل الإرسال لو هيدّعيإنه نفس identifier. login password min6/max255؛ change/reset min8. `remember` optional boolean؛ defaultfalse.

200 يرجع otp_required و masked_email و OTP/pending/resend timers و CSRF جديد. **ده مش login كامل**: الـ server عمل pending session، والـ protected APIs تفضل 401. استبدل CSRF في memory وافتح OTP screen؛ امسح password من form state بعد الإرسال، وما تخزنهاش عشان automatic restart. `LoginScreen` المرفقة بتعمل submit بإرادةالمستخدم وتعرض errors.identifier لو credentials غلط.

في 422 اعرض validation/credentials errors من غير redirect loop. في 429 حط countdown لما seconds موجودة، ومن غير resend. في 503 OTP_DELIVERY_FAILED ممكن pending تكوناتعملت بالفعل و CSRF اتبدّل رغم failure؛ اعمل read-only restore/GET csrf، وبعدين user يختار resend لو OTP_REQUIRED، أو login جديد لو guest. ماتكررش POSTpassword تلقائي.

Postman references:01.02،02.02،03.04؛ فيه flows متكررة لأجهزة a/b/e لا تنسخ device variables للـ app.

## 3 — OTP verification و resend

```http
POST /api/v1/auth/session/otp/verify
Content-Type: application/json
X-CSRF-TOKEN: <redacted>

{"code":"<redacted>"}
```

الـ input الحقيقي string من 6 digits؛ متبعتوش number عشان leading zero. الـ placeholder فيالدليل مشقيمةصالحةتتبعت. الـ server يربطالكودبالـ pending session، مشبـ email من body. 200 يرجع user/session/CSRF ويعمل session-id rotation؛ حدّث CSRF وافتح dashboard. مفيش OTPsecret في response ومفيش TOTP/QR/recovery codes.

422 OTP_INVALID: امسح typed code واعرضالخطأ. مشكل 422 معناهاالـ challenge صالح؛ خامس wrong code ممكنيبطل pending، والطلبالتالي 401 LOGIN_CHALLENGE_INVALID. في 401 اخرجمن pending واطلب login جديد **بفعل المستخدم**. 429 OTP_LOCKED يوقف محاولات الكود لحد انتهاء الانتظار، مش resend تلقائي.

Resend: `POST /auth/session/otp/resend` مع cookie و CSRF ومن غير body، فقطعندضغطالزر بعد resend_after_seconds. 200 يجدّد OTP/pending timers ويبطل code القديم. OTP_RESEND_LIMIT/OTP_SEND_LIMIT مش cooldown بسيط؛ اعرض السبب وامنع التكرار. الـ UI يحسب deadline بـ Date.now()+seconds*1000 عشان background tabs ماتبوّظش countdown؛ backend لسهالحكم.

Postman references:02.06–02.11،03.01–03.05. لا تنفّذ wrong-code tests من production UI.

## 4 — Protected requests و route guarding

```js
const profile = await api.request('/auth/me');
const products = await api.request('/admin/products?limit=1');
```

`ProtectedContent` في sample بيعرض checking/pending/login/dashboard حسب state. لو بتستخدم router، اعملنفس الـ gate قبل render protectedroute؛ route guard UI مش authorization، السيرفر بيفحصكل request. Admin reads/writes تقبل cookiefull فقطفي الـ SPA، و successful genuine activity هيالليتمد idle. backgroundpolling الليمايمثلش activity يستخدم`X-Passive-Request` عندالحاجة؛ presence هوالفحصفي middleware.

طبقة query/data بتاعتك لازم تعالج 401 من protected requests وتحدّث AuthProvider، مشتفضلتعرض cached authenticated user:

```js
import { sessionErrorAction } from './spa-client.mjs';
try {
  const result = await api.request('/auth/me');
  renderProfile(result.data.user);
} catch (error) {
  const action = sessionErrorAction(error);
  if (action === 'clear-user-and-login') {
    api.forgetMemory();
    // Set your auth store to guest and navigate to /login; don't call /auth/refresh.
  } else {
    // Keep known state on 422/429/network failure; display a recoverable error.
  }
}
```

ماتمسحش user لمجرد 422validation أو 429، وماتحوّلش 403wrong ability/Origin لـ infinite login loop. ابعت requests مستقلة بالتوازي بسلو مفيش CSRF/auth transition بينهم؛ login/verify/logout/profile-security mutations تتسلسل وماتشتغلش double submit.

## 5 — Step-up و logout-all

`POST /auth/session/logout-all` يحتاج full session و recent confirmation. full login نفسهبيكون recent، فمشلازم تبعت OTP زيادةمن غيرسبب. لوطلع 403 RECENT_AUTH_REQUIRED:

1. المستخدم يوافق على العملية؛ `POST /auth/session/confirm/otp` (no body) يبعت code لبريدالحساب الحالي، مربوطبالجلسةدي.
2. اطلب current password و code؛ `POST /auth/session/confirm` body`{password,code}`.
3. 200 يرجع confirmed_for_seconds. لو password غلط 422errors.password، الـ code attempts ماتتستهلكش؛ password بيتراجعالأول.
4. بعد confirm ناجح، ابعت logout-all المقصود. 200 يرجع CSRF جديد؛ امسح user/pending/confirmation ووجّه login. كل الأجهزةو Bearer tokens اتلغت.

```js
// Call each function from an explicit button/form handler; never send the OTP in an effect.
async function requestConfirmationCode() {
  return api.stepUpOtp();
}
async function confirmThenLogoutAll(password, code) {
  await api.confirm(password, code);
  await api.logout(true);
  // Set auth UI to guest immediately; clear password/code form state in finally.
}
```

لا تكرر logout-all تلقائيبعد timeout، وماتطلبش code من device تاني؛sid-bound. نفس الكود ما يتستخدمش مرتين. Postman04.12–04.18 بيثبت wrong password/code،confirm،logout-all و revocation؛ كلواحدلهغرضمختلف.

## 6 — Logout الحالي، expiry و security changes

`POST /auth/session/logout` idempotent حتى guest لو Origin/CSRF صالحين؛ يرجع guest CSRF، ويلغيالجهازدهبس. غلق browser مع rememberOFF يعني browser-session cookie؛ browser session restore قديرجّع session cookies حسب المتصفح، فـ idle/absolute server limits هيالضمان، مشافتراض delete عندكلغلق.

بعد change-password أو verified email/phone change: clearlocal auth وافتح login جديد؛ ماتعملش refresh. Email initiation وحدها 200 مايلغيش auth؛ verification الناجحة هي اللي تلغيها. Reset-password الناجحيلغي auth كمانلو المستخدمكان signed in. في networkerror ما تدّعيشإنالتغييرأو logout تم؛ اعرض unknown outcome وماتكررش mutation تلقائي.

في 419 مؤكد CSRF_TOKEN_MISMATCH، sampleclient بيعمل GETcsrf ثم retry واحدةلأن CSRF رفضقبل controller. لوتكرر 419، قفوافحص cookie/Origin/SameSite/config؛ مفيش disableCSRF أو infinite retries. في 403ORIGIN_NOT_ALLOWED لازم config/deploymentreview، مش clienttoken. في CORSfailure المتصفحغالبًامشهيتيح responseJSON؛ ماتصنفهاش 401 وتعمل logout وهمي.

## حدود sample محتاجة frontend work

الـ sample بيغطي client و forms و state-gate الأساسية؛ زوّد router navigation،central query-error integration،localization/accessibility المناسبة،cancel/discard للـ stale requests،و single-flight لكل auth mutation. Browser tabs بتشارك cookie لكن memoryCSRF مختلفة؛419 recovery مرةيساعد، و logout/epoch من server لازم ينعكسوا في التبويبات عند أول status/APIcheck. لا broadcasttokens بين tabs. BrowserE2E/CORS/cookie tests لسهلازم تتعملبإذنمستقلعلى lab؛ Postman الناجح لوحده مش بيختبر browserSameSite/CORS.
