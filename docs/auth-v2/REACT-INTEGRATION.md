# Authentication V2 — دليل ربط React Admin

> العقد الكامل: [API-CONTRACT.md](API-CONTRACT.md). ده الدليل العملي للفرونت.
> **لسه ما اتطبقش على React** — مستني موافقة. (تحديث 2026-10-27: التحقق بخطوتين بقى Email OTP؛ شاشات التفعيل/QR/recovery اتشالت.)

## 1. اللي بيتشال من الكود الحالي

- تخزين `access_token` / `remember_token` في أي مكان (localStorage / sessionStorage / الذاكرة).
- الـ `Authorization: Bearer` header.
- منطق الـ refresh والـ single-flight بتاعه.
- استدعاء `POST /auth/login` و `/auth/refresh` و `/auth/logout` (Bearer) — من الداشبورد بقوا بيرجعوا `403 BEARER_NOT_ALLOWED`.

## 2. إعداد الـ HTTP client

```ts
// api.ts
import axios from 'axios';

export const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL,          // https://api.mrashraf.net/api/v1
  withCredentials: true,                          // يبعت الـ session cookie
  headers: { Accept: 'application/json' },
});

let csrfToken: string | null = null;              // في الذاكرة بس
export const setCsrf = (t?: string | null) => { if (t) csrfToken = t; };

export async function fetchCsrf() {
  const { data } = await api.get('/auth/csrf');
  setCsrf(data.data.csrf_token);
}

api.interceptors.request.use((config) => {
  const method = (config.method ?? 'get').toLowerCase();
  if (!['get', 'head', 'options'].includes(method) && csrfToken) {
    config.headers['X-CSRF-TOKEN'] = csrfToken;
  }
  return config;
});

api.interceptors.response.use(
  (res) => { setCsrf(res.data?.data?.csrf_token); return res; },
  async (error) => {
    const res = error.response;
    const original = error.config;
    // 419: هات CSRF جديد مرة واحدة وأعد الطلب مرة واحدة (من غير loop)
    if (res?.status === 419 && !original._csrfRetried) {
      original._csrfRetried = true;
      await fetchCsrf();
      return api(original);
    }
    if (res?.status === 401) authEvents.emit('unauthenticated', res.data?.errors?.code);
    if (res?.status === 403 && res.data?.errors?.code === 'RECENT_AUTH_REQUIRED') {
      authEvents.emit('recent-auth-required', original);
    }
    return Promise.reject(error);
  },
);
```

> `fetch` بدل axios: `credentials: 'include'` في كل request، ونفس منطق الـ header والـ 419.

## 3. فتح التطبيق (Bootstrap)

```ts
async function bootstrapAuth() {
  await fetchCsrf();
  try {
    const { data } = await api.get('/auth/session');    // سلبي، ما بيمدّش الجلسة
    return { state: 'authenticated', user: data.data.user, session: data.data.session };
  } catch (e: any) {
    const err = e.response?.data?.errors;
    // مستني الرمز (reload وسط الدخول): كمّل شاشة الرمز بنفس العدّادات
    if (err?.code === 'OTP_REQUIRED') {
      return {
        state: 'otp',
        maskedEmail: err.masked_email,
        otpExpiresIn: err.otp_expires_in,
        resendAfter: err.resend_after_seconds,
        pendingExpiresIn: err.pending_expires_in,
      };
    }
    return { state: 'guest', reason: err?.code };         // SESSION_EXPIRED / SESSION_REVOKED / UNAUTHENTICATED
  }
}
```

## 4. شاشات الدخول (state machine)

```
guest ──login(identifier, password, remember)──► otp ──verify(code)──► authenticated
   ▲                                              │  ├─ resend (بعد cooldown 120 ث) ─► otp
   └──────(401 LOGIN_CHALLENGE_INVALID / OTP_RESEND_LIMIT)──┘
```

مفيش QR ولا تفعيل ولا recovery codes ولا تطبيق authenticator: الأدمن بياخد الرمز من **إيميل الحساب**.

```ts
// 1) الباسورد → الرمز بيتبعت على الإيميل
const r = await api.post('/auth/session/login', { identifier, password, remember });
const { masked_email, otp_expires_in, resend_after_seconds } = r.data.data;
goTo('otp', { maskedEmail: masked_email });              // «تم إرسال رمز إلى a***@example.com»
startExpiryCountdown(otp_expires_in);                    // 300 ث
startResendCountdown(resend_after_seconds);              // زرار «إعادة الإرسال» معطّل 120 ث

// 2) الرمز → جلسة كاملة (6 أرقام، type="text" inputMode="numeric" autoComplete="one-time-code")
await api.post('/auth/session/otp/verify', { code });

// 3) إعادة الإرسال
await api.post('/auth/session/otp/resend');              // { otp_expires_in, resend_after_seconds, pending_expires_in }
```

معالجة الأخطاء:

| الرد | الشاشة |
|---|---|
| `422 OTP_INVALID` | «الرمز غير صحيح أو منتهي» + يحاول تاني (5 محاولات للرمز) |
| `401 LOGIN_CHALLENGE_INVALID` | ارجع لشاشة الباسورد برسالة «انتهت الخطوة» |
| `429 OTP_RESEND_COOLDOWN` | زرار الإرسال معطّل لـ `errors.retry_after_seconds` |
| `429 OTP_LOCKED` / `OTP_SEND_LIMIT` / `LOGIN_LOCKED` | عدّاد تنازلي من `errors.retry_after_seconds` |
| `429 OTP_RESEND_LIMIT` | ارجع لشاشة الباسورد |
| `503 OTP_DELIVERY_FAILED` | «تعذر إرسال الرمز، حاول بعد قليل». لو جه من `login`: خلّي الشاشة على الرمز (الـ pending فاضل)، `GET /auth/csrf`، وزرار «إعادة الإرسال» يشتغل **فورًا** (من غير cooldown) |

قواعد مهمة:
- الـ checkbox «تذكرني» ⇒ `remember: true` في خطوة الباسورد بس.
- الـ identifier بيتبعت **زي ما المستخدم كتبه** (مطابقة حرفية بالظبط). ما تحوّلش في الفرونت.
- **الرمز عمره ما بيرجع من الـ API.** ما تحاولش تعرضه أو تخزنه؛ ولا تخزّن `code` في localStorage.
- `503 SESSION_CONFIG_UNSAFE` ⇒ «الدخول غير متاح حالياً» (مشكلة سيرفر، مفيش retry تلقائي).
- استخدم `errors.retry_after_seconds` دايمًا في الـ 429 (الـ header `Retry-After` بيجي مع ردود أكواد `OTP_*` و `LOGIN_LOCKED` فقط، مش مع حد الـ IP العام).

## 5. 401 أثناء الاستخدام

أي `401` من أي endpoint ⇒ امسح الـ state المحلي وروح لصفحة الدخول. الرسالة حسب الكود:

| Code | الرسالة المقترحة |
|---|---|
| `SESSION_EXPIRED` | «انتهت الجلسة بسبب عدم النشاط. سجّل الدخول مرة أخرى.» |
| `SESSION_REVOKED` | «تم تسجيل الخروج من هذا الجهاز. سجّل الدخول مرة أخرى.» |
| غيره | صفحة الدخول من غير رسالة |

**مفيش refresh** — الجلسة بتتمد لوحدها مع النشاط الحقيقي.

## 6. النشاط والـ idle timeout

- أي request عادي ناجح (فتح صفحة، حفظ…) بيمد الـ idle (30 دقيقة / 7 أيام).
- **أي polling أو auto-refresh في الخلفية لازم يبعت `X-Passive-Request: 1`**، وإلا التاب المفتوح هيفضل مادد الجلسة لحد الحد المطلق (12 ساعة / 30 يوم).
- `session.idle_expires_at` / `absolute_expires_at` ممكن تتعرض كتحذير («الجلسة هتنتهي خلال دقيقتين»). الحكم الحقيقي للسيرفر.

```ts
api.get('/admin/trashed-counts', { headers: { 'X-Passive-Request': '1' } });
```

## 7. Logout و Logout All

```ts
await api.post('/auth/session/logout');                  // الجهاز ده بس
goTo('login');

async function logoutAll() {
  try {
    await api.post('/auth/session/logout-all');
  } catch (e: any) {
    if (e.response?.data?.errors?.code !== 'RECENT_AUTH_REQUIRED') throw e;
    // step-up: رمز جديد على إيميل الحساب + الباسورد (أول 10 دقايق بعد الدخول مش محتاجة)
    await api.post('/auth/session/confirm/otp');         // { masked_email, otp_expires_in, resend_after_seconds }
    const { password, code } = await askIdentity();       // نافذة: باسورد + الرمز المرسل
    await api.post('/auth/session/confirm', { password, code }); // 422 على password أو OTP_INVALID
    await api.post('/auth/session/logout-all');
  }
  goTo('login');
}
```

الرمز مربوط بالجلسة دي بس، مرة واحدة، 5 دقايق، وإعادة الطلب بعد دقيقتين (`429 OTP_RESEND_COOLDOWN`).
## 8. تغيير الباسورد / الإيميل / التليفون

الـ endpoints زي ما هي. **بعد النجاح كل الجلسات بتقفل (والحالية)** ⇒ روح لصفحة الدخول برسالة نجاح. (`change-*` initiate مش بيقفل حاجة؛ الـ verify هو اللي بيقفل.)

## 9. تابات كتير

- الـ cookie مشترك بين التابات، فمفيش مشكلة refresh مزدوج.
- logout من تاب ⇒ التابات التانية هتاخد `401` في أول request. اختياري: `BroadcastChannel('auth')` يبلّغهم فوراً.
- الـ CSRF token واحد للجلسة؛ بعد login/logout بيتغير ⇒ تاب قديم هياخد `419` ويسترجع لوحده (interceptor).

## 10. الأمان في الفرونت (إلزامي)

- **CSP** على استضافة الداشبورد (مثال):
  ```
  Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline';
    img-src 'self' https://api.mrashraf.net data: blob:; connect-src 'self' https://api.mrashraf.net;
    frame-ancestors 'none'; base-uri 'none'; form-action 'self'; object-src 'none'
  ```
- من غير `dangerouslySetInnerHTML` لمحتوى مش موثوق، ومن غير scripts خارجية مش ضرورية.
- مفيش أي secret أو token في `localStorage`.
- `VITE_API_URL` لازم يكون `https://api.mrashraf.net/api/v1` بالظبط (same-site مع `manage8`).

## 11. التطوير المحلي

- الـ API: `ADMIN_SPA_ORIGINS=http://localhost:5173,http://localhost:5174`، و`SESSION_COOKIE` من غير `__Host-`، و`SESSION_SECURE_COOKIE=false`.
- Vite على `http://localhost:5173` والـ API على `http://localhost:8000` (أو 8010 للـ lab) — نفس الـ site (localhost) فالـ cookie شغال.
- **ما تستخدمش** `127.0.0.1` في واحد و`localhost` في التاني — دول sites مختلفين.

## 12. قائمة قبول للفرونت

- [ ] دخول بالإيميل وبالتليفون، مع وبدون «تذكرني» (الرمز بيوصل في الحالتين).
- [ ] شاشة الرمز: إخفاء الإيميل (`masked_email`)، عدّاد صلاحية 5 دقايق، زرار إعادة الإرسال معطّل دقيقتين.
- [ ] رمز غلط (5 محاولات) / رمز منتهي / قفل مؤقت / انتهاء الخطوة (ارجوع للباسورد).
- [ ] فشل الإرسال (`OTP_DELIVERY_FAILED`): رسالة عامة + إعادة إرسال فورية.
- [ ] Reload وسط الدخول ⇒ نفس شاشة الرمز بالعدّادات (`OTP_REQUIRED`).
- [ ] Reload وهو داخل ⇒ لسه داخل. قفل المتصفح وفتحه: من غير «تذكرني» ⇒ خرج؛ مع «تذكرني» ⇒ لسه داخل.
- [ ] 30 دقيقة من غير نشاط (في staging بقيم مختصرة) ⇒ رسالة انتهاء.
- [ ] جهازين: logout من واحد ⇒ التاني شغال. Logout All (مع step-up بعد 10 دقايق) ⇒ الاتنين برا.
- [ ] تغيير الباسورد ⇒ كل الأجهزة برا.
- [ ] 419 بيتسترجع لوحده.
- [ ] الـ polling بيبعت `X-Passive-Request`.
- [ ] مفيش أي أثر لتفعيل MFA / QR / recovery codes في الـ UI أو الـ routes.
