# كل Saved Responses — captures كاملة بعد redaction

كل الـ 164 entries محفوظة، بما فيها التكرار القديم، HTTP failures، و 09.04 الملتقطة 200 رغم expected401. مفيش إعادة إرسال حصلت هنا. `<redacted>` و user id0 و created_at synthetic قيم مشاركة فقط، ماتستخدمهاش كـ credentials أو data حقيقية. كل HTTP code و status text وغير السري من headers و body محفوظ. HTTP Date مش modified-at موثوق لكل capture.

<a id="responses-00-01"></a>

## 00.01 — 00.01 GET /auth/csrf — health & configuration check (resets the runtime state) → 200

[Request reference](02-ALL-REQUESTS.md#request-00-01)

<a id="example-0001"></a>

### 00.01 / capture 1 — HTTP 200

**Postman example name:** GET /auth/csrf — health & configuration check (resets the runtime state) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 08:45:34 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "60"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "59"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/csrf?postman_step=preflight",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "csrf"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "preflight"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إنشاء رمز الحماية.",
    "data": {
        "csrf_token": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.csrf_token | string (40 in current implementation) | CSRF سر مربوط بالـ browser session الحالي. | React memory فقط؛ X-CSRF-TOKEN للـ writes؛ Flutter native مش بيستخدمه. |

<a id="responses-00-02"></a>

## 00.02 — 00.02 GET /auth/session — guest: not authenticated → 401

[Request reference](02-ALL-REQUESTS.md#request-00-02)

<a id="example-0002"></a>

### 00.02 / capture 1 — HTTP 401

**Postman example name:** GET /auth/session — guest: not authenticated → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 08:45:45 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "60"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "58"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/session",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {
        "code": "UNAUTHENTICATED"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-00-03"></a>

## 00.03 — 00.03 GET /auth/me — no token → 401

[Request reference](02-ALL-REQUESTS.md#request-00-03)

<a id="example-0003"></a>

### 00.03 / capture 1 — HTTP 401

**Postman example name:** GET /auth/me — no token → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 08:45:48 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/me",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "me"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-01-01"></a>

## 01.01 — 01.01 GET /auth/csrf — device a: CSRF bootstrap → 200

[Request reference](02-ALL-REQUESTS.md#request-01-01)

<a id="example-0004"></a>

### 01.01 / capture 1 — HTTP 200

**Postman example name:** GET /auth/csrf — device a: CSRF bootstrap → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 08:45:53 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "60"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "57"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/csrf?postman_step=device-a",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "csrf"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "device-a"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إنشاء رمز الحماية.",
    "data": {
        "csrf_token": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.csrf_token | string (40 in current implementation) | CSRF سر مربوط بالـ browser session الحالي. | React memory فقط؛ X-CSRF-TOKEN للـ writes؛ Flutter native مش بيستخدمه. |

<a id="responses-01-02"></a>

## 01.02 — [SPA-LOGIN] 01.02 POST /auth/session/login — device a: password step (Remember Me OFF) → Email OTP mailed → 200

[Request reference](02-ALL-REQUESTS.md#request-01-02)

<a id="example-0005"></a>

### 01.02 / capture 1 — HTTP 200

**Postman example name:** [SPA-LOGIN] POST /auth/session/login — device a: password step (Remember Me OFF) → Email OTP mailed → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 08:45:55 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{admin_identifier}}\",\n    \"password\": \"{{admin_password}}\",\n    \"remember\": false\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/session/login?postman_step=device-a",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "login"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "device-a"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إرسال رمز التحقق إلى بريدك الإلكتروني.",
    "data": {
        "otp_required": true,
        "masked_email": "x***@example.invalid",
        "otp_expires_in": 300,
        "resend_after_seconds": 120,
        "pending_expires_in": 300,
        "csrf_token": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.otp_required | boolean | password اتقبل؛ OTP لسه مطلوب؛ ده مش login كامل. | انتقل pending screen؛ ماتفتحش protected UI. |
| data.masked_email | string | عنوان مموّه للعرض؛ مكان الإرسال الفعلي يتحدد server-side. | UI مؤقتة؛ في النسخة المشتركة x***@example.invalid. |
| data.otp_expires_in | integer seconds | الوقت لحد انتهاء كود login/step-up (من issuance أو timers). | deadline في UI؛ 0 يعني resend/restart حسب الحالة، مش bypass. |
| data.resend_after_seconds | integer seconds | الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |
| data.pending_expires_in | integer seconds | الوقت المتبقي في pending SPA password step. | انتهاء pending يستدعي login جديد، مش refresh Bearer. |
| data.csrf_token | string (40 in current implementation) | CSRF سر مربوط بالـ browser session الحالي. | React memory فقط؛ X-CSRF-TOKEN للـ writes؛ Flutter native مش بيستخدمه. |

<a id="responses-01-03"></a>

## 01.03 — 01.03 GET /admin/products — device a: pending OTP is not authenticated → 401

[Request reference](02-ALL-REQUESTS.md#request-01-03)

<a id="example-0006"></a>

### 01.03 / capture 1 — HTTP 401

**Postman example name:** GET /admin/products — device a: pending OTP is not authenticated → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 08:45:56 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/admin/products?postman_step=pending",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "admin",
      "products"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "pending"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-02-01"></a>

## 02.01 — 02.01 GET /auth/csrf — CSRF bootstrap → 200

[Request reference](02-ALL-REQUESTS.md#request-02-01)

<a id="example-0007"></a>

### 02.01 / capture 1 — HTTP 200

**Postman example name:** GET /auth/csrf — CSRF bootstrap → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 08:46:44 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "60"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "59"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/csrf?postman_step=otp",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "csrf"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "otp"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إنشاء رمز الحماية.",
    "data": {
        "csrf_token": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.csrf_token | string (40 in current implementation) | CSRF سر مربوط بالـ browser session الحالي. | React memory فقط؛ X-CSRF-TOKEN للـ writes؛ Flutter native مش بيستخدمه. |

<a id="responses-02-02"></a>

## 02.02 — [SPA-LOGIN] 02.02 POST /auth/session/login — password step: Email OTP mailed to the account address → 200

[Request reference](02-ALL-REQUESTS.md#request-02-02)

<a id="example-0008"></a>

### 02.02 / capture 1 — HTTP 200

**Postman example name:** [SPA-LOGIN] POST /auth/session/login — password step: Email OTP mailed to the account address → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 08:46:46 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "2"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{admin_identifier}}\",\n    \"password\": \"{{admin_password}}\",\n    \"remember\": false\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/session/login",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "login"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إرسال رمز التحقق إلى بريدك الإلكتروني.",
    "data": {
        "otp_required": true,
        "masked_email": "x***@example.invalid",
        "otp_expires_in": 300,
        "resend_after_seconds": 120,
        "pending_expires_in": 300,
        "csrf_token": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.otp_required | boolean | password اتقبل؛ OTP لسه مطلوب؛ ده مش login كامل. | انتقل pending screen؛ ماتفتحش protected UI. |
| data.masked_email | string | عنوان مموّه للعرض؛ مكان الإرسال الفعلي يتحدد server-side. | UI مؤقتة؛ في النسخة المشتركة x***@example.invalid. |
| data.otp_expires_in | integer seconds | الوقت لحد انتهاء كود login/step-up (من issuance أو timers). | deadline في UI؛ 0 يعني resend/restart حسب الحالة، مش bypass. |
| data.resend_after_seconds | integer seconds | الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |
| data.pending_expires_in | integer seconds | الوقت المتبقي في pending SPA password step. | انتهاء pending يستدعي login جديد، مش refresh Bearer. |
| data.csrf_token | string (40 in current implementation) | CSRF سر مربوط بالـ browser session الحالي. | React memory فقط؛ X-CSRF-TOKEN للـ writes؛ Flutter native مش بيستخدمه. |

<a id="responses-02-03"></a>

## 02.03 — 02.03 GET /auth/session — pending login is not authenticated (OTP_REQUIRED + countdowns) → 401

[Request reference](02-ALL-REQUESTS.md#request-02-03)

<a id="example-0009"></a>

### 02.03 / capture 1 — HTTP 401

**Postman example name:** GET /auth/session — pending login is not authenticated (OTP_REQUIRED + countdowns) → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 08:46:08 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "60"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "53"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/session?postman_step=otp-pending",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "otp-pending"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يرجى إدخال رمز التحقق المرسل إلى بريدك الإلكتروني.",
    "errors": {
        "code": "OTP_REQUIRED",
        "masked_email": "x***@example.invalid",
        "pending_expires_in": 297,
        "otp_expires_in": 296,
        "resend_after_seconds": 116
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |
| errors.masked_email | string | mailbox hint للـ pending session من status401 OTP_REQUIRED. | OTP screen فقط. |
| errors.pending_expires_in | integer seconds | نفس timer لكن داخل OTP_REQUIRED error: الوقت المتبقي في pending SPA password step. | انتهاء pending يستدعي login جديد، مش refresh Bearer. |
| errors.otp_expires_in | integer seconds | نفس timer لكن داخل OTP_REQUIRED error: الوقت لحد انتهاء كود login/step-up (من issuance أو timers). | deadline في UI؛ 0 يعني resend/restart حسب الحالة، مش bypass. |
| errors.resend_after_seconds | integer seconds | نفس timer لكن داخل OTP_REQUIRED error: الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |

<a id="responses-02-04"></a>

## 02.04 — 02.04 GET /admin/products — admin route during the pending login → 401

[Request reference](02-ALL-REQUESTS.md#request-02-04)

<a id="example-0010"></a>

### 02.04 / capture 1 — HTTP 401

**Postman example name:** GET /admin/products — admin route during the pending login → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 08:46:11 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/admin/products?postman_step=otp-pending",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "admin",
      "products"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "otp-pending"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-02-05"></a>

## 02.05 — 02.05 GET /auth/me — profile during the pending login → 401

[Request reference](02-ALL-REQUESTS.md#request-02-05)

<a id="example-0011"></a>

### 02.05 / capture 1 — HTTP 401

**Postman example name:** GET /auth/me — profile during the pending login → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 08:46:13 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/me?postman_step=otp-pending",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "me"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "otp-pending"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-02-06"></a>

## 02.06 — [SPA-LOGIN] 02.06 POST /auth/session/otp/verify — code that is not 6 digits → 422

[Request reference](02-ALL-REQUESTS.md#request-02-06)

<a id="example-0012"></a>

### 02.06 / capture 1 — HTTP 422

**Postman example name:** [SPA-LOGIN] POST /auth/session/otp/verify — code that is not 6 digits → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 08:46:18 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"code\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/session/otp/verify?postman_step=bad-format",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "otp",
      "verify"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "bad-format"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "code": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="example-0013"></a>

### 02.06 / capture 2 — HTTP 422

**Postman example name:** [SPA-LOGIN] POST /auth/session/otp/verify — code that is not 6 digits → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 08:46:18 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"code\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/session/otp/verify?postman_step=bad-format",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "otp",
      "verify"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "bad-format"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "code": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-02-07"></a>

## 02.07 — [SPA-LOGIN] 02.07 POST /auth/session/otp/verify — wrong code (counts one of 5 attempts) → 422

[Request reference](02-ALL-REQUESTS.md#request-02-07)

<a id="example-0014"></a>

### 02.07 / capture 1 — HTTP 422

**Postman example name:** [SPA-LOGIN] POST /auth/session/otp/verify — wrong code (counts one of 5 attempts) → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 08:46:21 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "3"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"code\": \"{{dyn_wrong_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/session/otp/verify?postman_step=wrong-code",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "otp",
      "verify"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "wrong-code"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "رمز التحقق غير صحيح أو منتهي الصلاحية.",
    "errors": {
        "code": "OTP_INVALID"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-02-08"></a>

## 02.08 — [SPA-LOGIN] 02.08 POST /auth/session/otp/resend — immediate resend: 2-minute cooldown → 429

[Request reference](02-ALL-REQUESTS.md#request-02-08)

<a id="example-0015"></a>

### 02.08 / capture 1 — HTTP 429

**Postman example name:** [SPA-LOGIN] POST /auth/session/otp/resend — immediate resend: 2-minute cooldown → 429

**Captured status:** `429 Too Many Requests`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Retry-After",
    "value": "100"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 08:46:25 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "3"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "2"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/session/otp/resend?postman_step=cooldown",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "otp",
      "resend"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "cooldown"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يرجى الانتظار قبل طلب رمز تحقق جديد.",
    "errors": {
        "code": "OTP_RESEND_COOLDOWN",
        "retry_after_seconds": 100
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |
| errors.retry_after_seconds | integer seconds | الانتظار المتبقي المعلن، لما يكون معروف. | countdown deadline في memory؛ لا auto OTP/resend. |

<a id="responses-02-09"></a>

## 02.09 — [SPA-LOGIN] 02.09 POST /auth/session/otp/verify — MANUAL: the e-mailed code → full session (new session id + CSRF token) → 200

[Request reference](02-ALL-REQUESTS.md#request-02-09)

<a id="example-0016"></a>

### 02.09 / capture 1 — HTTP 200

**Postman example name:** [SPA-LOGIN] POST /auth/session/otp/verify — MANUAL: the e-mailed code → full session (new session id + CSRF token) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 08:47:11 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "2"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"code\": \"{{dyn_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/session/otp/verify",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "otp",
      "verify"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تسجيل الدخول بنجاح.",
    "data": {
        "user": {
            "id": 0,
            "name": "<redacted-name>",
            "email": "<redacted-email>",
            "phone": "<redacted-phone>",
            "created_at": "2000-01-01T00:00:00.000000Z"
        },
        "session": {
            "remember": false,
            "idle_timeout_seconds": 1800,
            "idle_expires_at": "2026-10-27T09:17:11Z",
            "absolute_expires_at": "2026-10-27T20:47:11Z"
        },
        "csrf_token": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.user | object | AdminResource: id,name,email,phone,created_at؛ لا password/tokens داخل user. | profile في memory/محلي آمن حسب المنصة؛ user وحده مش credential. |
| data.user.id | integer | معرّف الحساب؛ نسخة المشاركة تستخدم synthetic0 للخصوصية. | UI identity، مش permission claim. |
| data.user.name | string | اسم Admin؛ اتعمله redaction في captures المشتركة. | display only، ممنوع logs غير لازمة. |
| data.user.email | string | الـ email الفعلي في الرد الحي؛ sanitized هنا. | اعرضه؛ بعد email change/login استخدم القيمة الجديدة الصحيحة. |
| data.user.phone | string | رقم الحساب كما هو؛ users.phone غير nullable؛ احتفظ بالـ leading zeros و+. | لا normalization تلقائي أو telemetry. |
| data.user.created_at | ISO timestamp | وقت إنشاء الحساب؛ في النسخة المشتركة synthetic2000-01-01. | display فقط؛ مش session-issued-at. |
| data.session | object | public session metadata؛ مفيهوش cookie/session id. | React memory للعرض، السيرفر بيقيّم الصلاحية كل request. |
| data.session.remember | boolean | Remember Me policy للجلسة الحالية. | cookie persistence hint؛ مش refresh token. |
| data.session.idle_timeout_seconds | integer seconds | مدة inactivity المسموحة حسب remember policy. | UI hint؛ status polling لا يمدها. |
| data.session.idle_expires_at | ISO UTC timestamp | أقرب idle/absolute expiry وقت بناء الرد؛ successful activity ممكن تحدّثه. | لا تعتبره إثبات auth offline أو توقيت ثابت للأبد. |
| data.session.absolute_expires_at | ISO UTC timestamp | الحد المطلق من اكتمال login، لا يتمد بالـ activity. | UI hint؛ بعده login جديد. |
| data.csrf_token | string (40 in current implementation) | CSRF سر مربوط بالـ browser session الحالي. | React memory فقط؛ X-CSRF-TOKEN للـ writes؛ Flutter native مش بيستخدمه. |

<a id="responses-02-10"></a>

## 02.10 — 02.10 GET /auth/session — full session after the code → 200

[Request reference](02-ALL-REQUESTS.md#request-02-10)

<a id="example-0017"></a>

### 02.10 / capture 1 — HTTP 200

**Postman example name:** GET /auth/session — full session after the code → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 08:47:21 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "60"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "56"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/session?postman_step=otp-done",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "otp-done"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم جلب بيانات الجلسة بنجاح.",
    "data": {
        "user": {
            "id": 0,
            "name": "<redacted-name>",
            "email": "<redacted-email>",
            "phone": "<redacted-phone>",
            "created_at": "2000-01-01T00:00:00.000000Z"
        },
        "session": {
            "remember": false,
            "idle_timeout_seconds": 1800,
            "idle_expires_at": "2026-10-27T09:17:11Z",
            "absolute_expires_at": "2026-10-27T20:47:11Z"
        },
        "csrf_token": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.user | object | AdminResource: id,name,email,phone,created_at؛ لا password/tokens داخل user. | profile في memory/محلي آمن حسب المنصة؛ user وحده مش credential. |
| data.user.id | integer | معرّف الحساب؛ نسخة المشاركة تستخدم synthetic0 للخصوصية. | UI identity، مش permission claim. |
| data.user.name | string | اسم Admin؛ اتعمله redaction في captures المشتركة. | display only، ممنوع logs غير لازمة. |
| data.user.email | string | الـ email الفعلي في الرد الحي؛ sanitized هنا. | اعرضه؛ بعد email change/login استخدم القيمة الجديدة الصحيحة. |
| data.user.phone | string | رقم الحساب كما هو؛ users.phone غير nullable؛ احتفظ بالـ leading zeros و+. | لا normalization تلقائي أو telemetry. |
| data.user.created_at | ISO timestamp | وقت إنشاء الحساب؛ في النسخة المشتركة synthetic2000-01-01. | display فقط؛ مش session-issued-at. |
| data.session | object | public session metadata؛ مفيهوش cookie/session id. | React memory للعرض، السيرفر بيقيّم الصلاحية كل request. |
| data.session.remember | boolean | Remember Me policy للجلسة الحالية. | cookie persistence hint؛ مش refresh token. |
| data.session.idle_timeout_seconds | integer seconds | مدة inactivity المسموحة حسب remember policy. | UI hint؛ status polling لا يمدها. |
| data.session.idle_expires_at | ISO UTC timestamp | أقرب idle/absolute expiry وقت بناء الرد؛ successful activity ممكن تحدّثه. | لا تعتبره إثبات auth offline أو توقيت ثابت للأبد. |
| data.session.absolute_expires_at | ISO UTC timestamp | الحد المطلق من اكتمال login، لا يتمد بالـ activity. | UI hint؛ بعده login جديد. |
| data.csrf_token | string (40 in current implementation) | CSRF سر مربوط بالـ browser session الحالي. | React memory فقط؛ X-CSRF-TOKEN للـ writes؛ Flutter native مش بيستخدمه. |

<a id="responses-02-11"></a>

## 02.11 — 02.11 GET /admin/products — admin route with the new session → 200

[Request reference](02-ALL-REQUESTS.md#request-02-11)

<a id="example-0018"></a>

### 02.11 / capture 1 — HTTP 200

**Postman example name:** GET /admin/products — admin route with the new session → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 08:47:25 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/admin/products?postman_step=otp-done",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "admin",
      "products"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "otp-done"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم جلب المنتجات بنجاح.",
    "data": [],
    "meta": {
        "path": "http://127.0.0.1:8021/api/v1/admin/products",
        "per_page": 4,
        "next_cursor": null,
        "prev_cursor": null,
        "featured_reference_time": 1793090845,
        "total_count": 0,
        "count": 0
    },
    "links": {
        "first": null,
        "last": null,
        "prev": null,
        "next": null
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data[] | array | عناصر resource listing؛ الـ auth captures الحالية بتوثّق empty product lists. | الـ ProductResource source يعرّف item shape؛ مش user list. |
| meta | object | listing pagination/count metadata، مش session info. | listing UI فقط. |
| meta.path | string | مسار pagination الأساسي. | pagination UI، مش auth storage. |
| meta.per_page | number | حد الصفحة الفعلي. | pagination UI، مش auth storage. |
| meta.next_cursor | nullable | cursor الصفحة التالية أو null. | pagination UI، مش auth storage. |
| meta.prev_cursor | nullable | cursor السابقة أو null. | pagination UI، مش auth storage. |
| meta.featured_reference_time | number | reference timestamp لحساب Featured في نفس traversal؛ يُعاد مع cursor. | pagination UI، مش auth storage. |
| meta.total_count | number | إجمالي المطابق للفلتر وقت القراءة؛ مش auth evidence. | pagination UI، مش auth storage. |
| meta.count | number | عدد عناصر الصفحة الحالية، مش إجمالي الجدول. | pagination UI، مش auth storage. |
| links | object | pagination links (ممكن null في بعض الحالات). | تحقق من نفس API origin قبل اتباع link؛ لا تسرّب credentials. |
| links.first | nullable | رابط البداية أو null حسب pagination. | pagination UI، مش auth storage. |
| links.last | nullable | رابط النهاية أو null. | pagination UI، مش auth storage. |
| links.prev | nullable | رابط الصفحة السابقة أو null. | pagination UI، مش auth storage. |
| links.next | nullable | رابط الصفحة التالية أو null. | pagination UI، مش auth storage. |

<a id="responses-03-01"></a>

## 03.01 — [SPA-LOGIN] 03.01 POST /auth/session/otp/verify — device a: wrong code (one of 5 attempts) → 422

[Request reference](02-ALL-REQUESTS.md#request-03-01)

<a id="example-0019"></a>

### 03.01 / capture 1 — HTTP 422

**Postman example name:** [SPA-LOGIN] POST /auth/session/otp/verify — device a: wrong code (one of 5 attempts) → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 09:43:04 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "3"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"code\": \"{{dyn_wrong_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/session/otp/verify?postman_step=wrong-code",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "otp",
      "verify"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "wrong-code"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "رمز التحقق غير صحيح أو منتهي الصلاحية.",
    "errors": {
        "code": "OTP_INVALID"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-03-02"></a>

## 03.02 — [SPA-LOGIN] 03.02 POST /auth/session/otp/verify — device a: email OTP code → full session (new session id + CSRF token) → 200

[Request reference](02-ALL-REQUESTS.md#request-03-02)

<a id="example-0020"></a>

### 03.02 / capture 1 — HTTP 200

**Postman example name:** [SPA-LOGIN] POST /auth/session/otp/verify — device a: email OTP code → full session (new session id + CSRF token) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 09:43:54 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"code\": \"{{dyn_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/session/otp/verify?postman_step=device-a",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "otp",
      "verify"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "device-a"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تسجيل الدخول بنجاح.",
    "data": {
        "user": {
            "id": 0,
            "name": "<redacted-name>",
            "email": "<redacted-email>",
            "phone": "<redacted-phone>",
            "created_at": "2000-01-01T00:00:00.000000Z"
        },
        "session": {
            "remember": false,
            "idle_timeout_seconds": 1800,
            "idle_expires_at": "2026-10-27T10:13:54Z",
            "absolute_expires_at": "2026-10-27T21:43:54Z"
        },
        "csrf_token": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.user | object | AdminResource: id,name,email,phone,created_at؛ لا password/tokens داخل user. | profile في memory/محلي آمن حسب المنصة؛ user وحده مش credential. |
| data.user.id | integer | معرّف الحساب؛ نسخة المشاركة تستخدم synthetic0 للخصوصية. | UI identity، مش permission claim. |
| data.user.name | string | اسم Admin؛ اتعمله redaction في captures المشتركة. | display only، ممنوع logs غير لازمة. |
| data.user.email | string | الـ email الفعلي في الرد الحي؛ sanitized هنا. | اعرضه؛ بعد email change/login استخدم القيمة الجديدة الصحيحة. |
| data.user.phone | string | رقم الحساب كما هو؛ users.phone غير nullable؛ احتفظ بالـ leading zeros و+. | لا normalization تلقائي أو telemetry. |
| data.user.created_at | ISO timestamp | وقت إنشاء الحساب؛ في النسخة المشتركة synthetic2000-01-01. | display فقط؛ مش session-issued-at. |
| data.session | object | public session metadata؛ مفيهوش cookie/session id. | React memory للعرض، السيرفر بيقيّم الصلاحية كل request. |
| data.session.remember | boolean | Remember Me policy للجلسة الحالية. | cookie persistence hint؛ مش refresh token. |
| data.session.idle_timeout_seconds | integer seconds | مدة inactivity المسموحة حسب remember policy. | UI hint؛ status polling لا يمدها. |
| data.session.idle_expires_at | ISO UTC timestamp | أقرب idle/absolute expiry وقت بناء الرد؛ successful activity ممكن تحدّثه. | لا تعتبره إثبات auth offline أو توقيت ثابت للأبد. |
| data.session.absolute_expires_at | ISO UTC timestamp | الحد المطلق من اكتمال login، لا يتمد بالـ activity. | UI hint؛ بعده login جديد. |
| data.csrf_token | string (40 in current implementation) | CSRF سر مربوط بالـ browser session الحالي. | React memory فقط؛ X-CSRF-TOKEN للـ writes؛ Flutter native مش بيستخدمه. |

<a id="responses-03-03"></a>

## 03.03 — 03.03 GET /auth/csrf — device b: CSRF bootstrap → 200

[Request reference](02-ALL-REQUESTS.md#request-03-03)

<a id="example-0021"></a>

### 03.03 / capture 1 — HTTP 200

**Postman example name:** GET /auth/csrf — device b: CSRF bootstrap → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 09:45:23 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "60"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "59"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/csrf?postman_step=device-b",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "csrf"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "device-b"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إنشاء رمز الحماية.",
    "data": {
        "csrf_token": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.csrf_token | string (40 in current implementation) | CSRF سر مربوط بالـ browser session الحالي. | React memory فقط؛ X-CSRF-TOKEN للـ writes؛ Flutter native مش بيستخدمه. |

<a id="responses-03-04"></a>

## 03.04 — [SPA-LOGIN] 03.04 POST /auth/session/login — device b: password step (Remember Me ON) → 200

[Request reference](02-ALL-REQUESTS.md#request-03-04)

<a id="example-0022"></a>

### 03.04 / capture 1 — HTTP 200

**Postman example name:** [SPA-LOGIN] POST /auth/session/login — device b: password step (Remember Me ON) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 09:45:26 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "3"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{admin_identifier}}\",\n    \"password\": \"{{admin_password}}\",\n    \"remember\": true\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/session/login?postman_step=remember",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "login"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "remember"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إرسال رمز التحقق إلى بريدك الإلكتروني.",
    "data": {
        "otp_required": true,
        "masked_email": "x***@example.invalid",
        "otp_expires_in": 300,
        "resend_after_seconds": 120,
        "pending_expires_in": 300,
        "csrf_token": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.otp_required | boolean | password اتقبل؛ OTP لسه مطلوب؛ ده مش login كامل. | انتقل pending screen؛ ماتفتحش protected UI. |
| data.masked_email | string | عنوان مموّه للعرض؛ مكان الإرسال الفعلي يتحدد server-side. | UI مؤقتة؛ في النسخة المشتركة x***@example.invalid. |
| data.otp_expires_in | integer seconds | الوقت لحد انتهاء كود login/step-up (من issuance أو timers). | deadline في UI؛ 0 يعني resend/restart حسب الحالة، مش bypass. |
| data.resend_after_seconds | integer seconds | الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |
| data.pending_expires_in | integer seconds | الوقت المتبقي في pending SPA password step. | انتهاء pending يستدعي login جديد، مش refresh Bearer. |
| data.csrf_token | string (40 in current implementation) | CSRF سر مربوط بالـ browser session الحالي. | React memory فقط؛ X-CSRF-TOKEN للـ writes؛ Flutter native مش بيستخدمه. |

<a id="responses-03-05"></a>

## 03.05 — [SPA-LOGIN] 03.05 POST /auth/session/otp/verify — device b: email OTP code → second simultaneous session → 200

[Request reference](02-ALL-REQUESTS.md#request-03-05)

<a id="example-0023"></a>

### 03.05 / capture 1 — HTTP 200

**Postman example name:** [SPA-LOGIN] POST /auth/session/otp/verify — device b: email OTP code → second simultaneous session → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 09:45:59 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; expires=Tue, 03 Nov 2026 09:45:59 GMT; Max-Age=604800; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"code\": \"{{dyn_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/session/otp/verify?postman_step=device-b",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "otp",
      "verify"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "device-b"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تسجيل الدخول بنجاح.",
    "data": {
        "user": {
            "id": 0,
            "name": "<redacted-name>",
            "email": "<redacted-email>",
            "phone": "<redacted-phone>",
            "created_at": "2000-01-01T00:00:00.000000Z"
        },
        "session": {
            "remember": true,
            "idle_timeout_seconds": 604800,
            "idle_expires_at": "2026-11-03T09:45:59Z",
            "absolute_expires_at": "2026-11-26T09:45:59Z"
        },
        "csrf_token": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.user | object | AdminResource: id,name,email,phone,created_at؛ لا password/tokens داخل user. | profile في memory/محلي آمن حسب المنصة؛ user وحده مش credential. |
| data.user.id | integer | معرّف الحساب؛ نسخة المشاركة تستخدم synthetic0 للخصوصية. | UI identity، مش permission claim. |
| data.user.name | string | اسم Admin؛ اتعمله redaction في captures المشتركة. | display only، ممنوع logs غير لازمة. |
| data.user.email | string | الـ email الفعلي في الرد الحي؛ sanitized هنا. | اعرضه؛ بعد email change/login استخدم القيمة الجديدة الصحيحة. |
| data.user.phone | string | رقم الحساب كما هو؛ users.phone غير nullable؛ احتفظ بالـ leading zeros و+. | لا normalization تلقائي أو telemetry. |
| data.user.created_at | ISO timestamp | وقت إنشاء الحساب؛ في النسخة المشتركة synthetic2000-01-01. | display فقط؛ مش session-issued-at. |
| data.session | object | public session metadata؛ مفيهوش cookie/session id. | React memory للعرض، السيرفر بيقيّم الصلاحية كل request. |
| data.session.remember | boolean | Remember Me policy للجلسة الحالية. | cookie persistence hint؛ مش refresh token. |
| data.session.idle_timeout_seconds | integer seconds | مدة inactivity المسموحة حسب remember policy. | UI hint؛ status polling لا يمدها. |
| data.session.idle_expires_at | ISO UTC timestamp | أقرب idle/absolute expiry وقت بناء الرد؛ successful activity ممكن تحدّثه. | لا تعتبره إثبات auth offline أو توقيت ثابت للأبد. |
| data.session.absolute_expires_at | ISO UTC timestamp | الحد المطلق من اكتمال login، لا يتمد بالـ activity. | UI hint؛ بعده login جديد. |
| data.csrf_token | string (40 in current implementation) | CSRF سر مربوط بالـ browser session الحالي. | React memory فقط؛ X-CSRF-TOKEN للـ writes؛ Flutter native مش بيستخدمه. |

<a id="responses-03-06"></a>

## 03.06 — 03.06 GET /admin/products — device a still signed in (multi-device) → 200

[Request reference](02-ALL-REQUESTS.md#request-03-06)

<a id="example-0024"></a>

### 03.06 / capture 1 — HTTP 200

**Postman example name:** GET /admin/products — device a still signed in (multi-device) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 15:10:19 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/admin/products?postman_step=both-devices",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "admin",
      "products"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "both-devices"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم جلب المنتجات بنجاح.",
    "data": [],
    "meta": {
        "path": "http://127.0.0.1:8021/api/v1/admin/products",
        "per_page": 4,
        "next_cursor": null,
        "prev_cursor": null,
        "featured_reference_time": 1793113818,
        "total_count": 0,
        "count": 0
    },
    "links": {
        "first": null,
        "last": null,
        "prev": null,
        "next": null
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data[] | array | عناصر resource listing؛ الـ auth captures الحالية بتوثّق empty product lists. | الـ ProductResource source يعرّف item shape؛ مش user list. |
| meta | object | listing pagination/count metadata، مش session info. | listing UI فقط. |
| meta.path | string | مسار pagination الأساسي. | pagination UI، مش auth storage. |
| meta.per_page | number | حد الصفحة الفعلي. | pagination UI، مش auth storage. |
| meta.next_cursor | nullable | cursor الصفحة التالية أو null. | pagination UI، مش auth storage. |
| meta.prev_cursor | nullable | cursor السابقة أو null. | pagination UI، مش auth storage. |
| meta.featured_reference_time | number | reference timestamp لحساب Featured في نفس traversal؛ يُعاد مع cursor. | pagination UI، مش auth storage. |
| meta.total_count | number | إجمالي المطابق للفلتر وقت القراءة؛ مش auth evidence. | pagination UI، مش auth storage. |
| meta.count | number | عدد عناصر الصفحة الحالية، مش إجمالي الجدول. | pagination UI، مش auth storage. |
| links | object | pagination links (ممكن null في بعض الحالات). | تحقق من نفس API origin قبل اتباع link؛ لا تسرّب credentials. |
| links.first | nullable | رابط البداية أو null حسب pagination. | pagination UI، مش auth storage. |
| links.last | nullable | رابط النهاية أو null. | pagination UI، مش auth storage. |
| links.prev | nullable | رابط الصفحة السابقة أو null. | pagination UI، مش auth storage. |
| links.next | nullable | رابط الصفحة التالية أو null. | pagination UI، مش auth storage. |

<a id="responses-04-01"></a>

## 04.01 — 04.01 GET /auth/session — device a: session status (passive) → 200

[Request reference](02-ALL-REQUESTS.md#request-04-01)

<a id="example-0025"></a>

### 04.01 / capture 1 — HTTP 200

**Postman example name:** GET /auth/session — device a: session status (passive) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 09:47:06 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "60"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "59"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/session?postman_step=device-a",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "device-a"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم جلب بيانات الجلسة بنجاح.",
    "data": {
        "user": {
            "id": 0,
            "name": "<redacted-name>",
            "email": "<redacted-email>",
            "phone": "<redacted-phone>",
            "created_at": "2000-01-01T00:00:00.000000Z"
        },
        "session": {
            "remember": false,
            "idle_timeout_seconds": 1800,
            "idle_expires_at": "2026-10-27T10:16:07Z",
            "absolute_expires_at": "2026-10-27T21:43:54Z"
        },
        "csrf_token": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.user | object | AdminResource: id,name,email,phone,created_at؛ لا password/tokens داخل user. | profile في memory/محلي آمن حسب المنصة؛ user وحده مش credential. |
| data.user.id | integer | معرّف الحساب؛ نسخة المشاركة تستخدم synthetic0 للخصوصية. | UI identity، مش permission claim. |
| data.user.name | string | اسم Admin؛ اتعمله redaction في captures المشتركة. | display only، ممنوع logs غير لازمة. |
| data.user.email | string | الـ email الفعلي في الرد الحي؛ sanitized هنا. | اعرضه؛ بعد email change/login استخدم القيمة الجديدة الصحيحة. |
| data.user.phone | string | رقم الحساب كما هو؛ users.phone غير nullable؛ احتفظ بالـ leading zeros و+. | لا normalization تلقائي أو telemetry. |
| data.user.created_at | ISO timestamp | وقت إنشاء الحساب؛ في النسخة المشتركة synthetic2000-01-01. | display فقط؛ مش session-issued-at. |
| data.session | object | public session metadata؛ مفيهوش cookie/session id. | React memory للعرض، السيرفر بيقيّم الصلاحية كل request. |
| data.session.remember | boolean | Remember Me policy للجلسة الحالية. | cookie persistence hint؛ مش refresh token. |
| data.session.idle_timeout_seconds | integer seconds | مدة inactivity المسموحة حسب remember policy. | UI hint؛ status polling لا يمدها. |
| data.session.idle_expires_at | ISO UTC timestamp | أقرب idle/absolute expiry وقت بناء الرد؛ successful activity ممكن تحدّثه. | لا تعتبره إثبات auth offline أو توقيت ثابت للأبد. |
| data.session.absolute_expires_at | ISO UTC timestamp | الحد المطلق من اكتمال login، لا يتمد بالـ activity. | UI hint؛ بعده login جديد. |
| data.csrf_token | string (40 in current implementation) | CSRF سر مربوط بالـ browser session الحالي. | React memory فقط؛ X-CSRF-TOKEN للـ writes؛ Flutter native مش بيستخدمه. |

<a id="responses-04-02"></a>

## 04.02 — 04.02 GET /admin/products — device a: admin read with the session → 200

[Request reference](02-ALL-REQUESTS.md#request-04-02)

<a id="example-0026"></a>

### 04.02 / capture 1 — HTTP 200

**Postman example name:** GET /admin/products — device a: admin read with the session → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 09:47:20 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/admin/products?postman_step=device-a",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "admin",
      "products"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "device-a"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم جلب المنتجات بنجاح.",
    "data": [],
    "meta": {
        "path": "http://127.0.0.1:8021/api/v1/admin/products",
        "per_page": 4,
        "next_cursor": null,
        "prev_cursor": null,
        "featured_reference_time": 1793094440,
        "total_count": 0,
        "count": 0
    },
    "links": {
        "first": null,
        "last": null,
        "prev": null,
        "next": null
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data[] | array | عناصر resource listing؛ الـ auth captures الحالية بتوثّق empty product lists. | الـ ProductResource source يعرّف item shape؛ مش user list. |
| meta | object | listing pagination/count metadata، مش session info. | listing UI فقط. |
| meta.path | string | مسار pagination الأساسي. | pagination UI، مش auth storage. |
| meta.per_page | number | حد الصفحة الفعلي. | pagination UI، مش auth storage. |
| meta.next_cursor | nullable | cursor الصفحة التالية أو null. | pagination UI، مش auth storage. |
| meta.prev_cursor | nullable | cursor السابقة أو null. | pagination UI، مش auth storage. |
| meta.featured_reference_time | number | reference timestamp لحساب Featured في نفس traversal؛ يُعاد مع cursor. | pagination UI، مش auth storage. |
| meta.total_count | number | إجمالي المطابق للفلتر وقت القراءة؛ مش auth evidence. | pagination UI، مش auth storage. |
| meta.count | number | عدد عناصر الصفحة الحالية، مش إجمالي الجدول. | pagination UI، مش auth storage. |
| links | object | pagination links (ممكن null في بعض الحالات). | تحقق من نفس API origin قبل اتباع link؛ لا تسرّب credentials. |
| links.first | nullable | رابط البداية أو null حسب pagination. | pagination UI، مش auth storage. |
| links.last | nullable | رابط النهاية أو null. | pagination UI، مش auth storage. |
| links.prev | nullable | رابط الصفحة السابقة أو null. | pagination UI، مش auth storage. |
| links.next | nullable | رابط الصفحة التالية أو null. | pagination UI، مش auth storage. |

<a id="responses-04-03"></a>

## 04.03 — 04.03 GET /auth/me — device a: profile with the session → 200

[Request reference](02-ALL-REQUESTS.md#request-04-03)

<a id="example-0027"></a>

### 04.03 / capture 1 — HTTP 200

**Postman example name:** GET /auth/me — device a: profile with the session → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 09:47:31 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/me?postman_step=device-a",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "me"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "device-a"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم جلب البيانات بنجاح.",
    "data": {
        "user": {
            "id": 0,
            "name": "<redacted-name>",
            "email": "<redacted-email>",
            "phone": "<redacted-phone>",
            "created_at": "2000-01-01T00:00:00.000000Z"
        }
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.user | object | AdminResource: id,name,email,phone,created_at؛ لا password/tokens داخل user. | profile في memory/محلي آمن حسب المنصة؛ user وحده مش credential. |
| data.user.id | integer | معرّف الحساب؛ نسخة المشاركة تستخدم synthetic0 للخصوصية. | UI identity، مش permission claim. |
| data.user.name | string | اسم Admin؛ اتعمله redaction في captures المشتركة. | display only، ممنوع logs غير لازمة. |
| data.user.email | string | الـ email الفعلي في الرد الحي؛ sanitized هنا. | اعرضه؛ بعد email change/login استخدم القيمة الجديدة الصحيحة. |
| data.user.phone | string | رقم الحساب كما هو؛ users.phone غير nullable؛ احتفظ بالـ leading zeros و+. | لا normalization تلقائي أو telemetry. |
| data.user.created_at | ISO timestamp | وقت إنشاء الحساب؛ في النسخة المشتركة synthetic2000-01-01. | display فقط؛ مش session-issued-at. |

<a id="responses-04-04"></a>

## 04.04 — 04.04 GET /admin/products — device a: passive request (X-Passive-Request: 1, no idle extension) → 200

[Request reference](02-ALL-REQUESTS.md#request-04-04)

<a id="example-0028"></a>

### 04.04 / capture 1 — HTTP 200

**Postman example name:** GET /admin/products — device a: passive request (X-Passive-Request: 1, no idle extension) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 09:47:38 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "X-Passive-Request",
      "value": "1"
    }
  ],
  "url": {
    "raw": "{{base_url}}/admin/products?postman_step=device-a-passive",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "admin",
      "products"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "device-a-passive"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم جلب المنتجات بنجاح.",
    "data": [],
    "meta": {
        "path": "http://127.0.0.1:8021/api/v1/admin/products",
        "per_page": 4,
        "next_cursor": null,
        "prev_cursor": null,
        "featured_reference_time": 1793094458,
        "total_count": 0,
        "count": 0
    },
    "links": {
        "first": null,
        "last": null,
        "prev": null,
        "next": null
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data[] | array | عناصر resource listing؛ الـ auth captures الحالية بتوثّق empty product lists. | الـ ProductResource source يعرّف item shape؛ مش user list. |
| meta | object | listing pagination/count metadata، مش session info. | listing UI فقط. |
| meta.path | string | مسار pagination الأساسي. | pagination UI، مش auth storage. |
| meta.per_page | number | حد الصفحة الفعلي. | pagination UI، مش auth storage. |
| meta.next_cursor | nullable | cursor الصفحة التالية أو null. | pagination UI، مش auth storage. |
| meta.prev_cursor | nullable | cursor السابقة أو null. | pagination UI، مش auth storage. |
| meta.featured_reference_time | number | reference timestamp لحساب Featured في نفس traversal؛ يُعاد مع cursor. | pagination UI، مش auth storage. |
| meta.total_count | number | إجمالي المطابق للفلتر وقت القراءة؛ مش auth evidence. | pagination UI، مش auth storage. |
| meta.count | number | عدد عناصر الصفحة الحالية، مش إجمالي الجدول. | pagination UI، مش auth storage. |
| links | object | pagination links (ممكن null في بعض الحالات). | تحقق من نفس API origin قبل اتباع link؛ لا تسرّب credentials. |
| links.first | nullable | رابط البداية أو null حسب pagination. | pagination UI، مش auth storage. |
| links.last | nullable | رابط النهاية أو null. | pagination UI، مش auth storage. |
| links.prev | nullable | رابط الصفحة السابقة أو null. | pagination UI، مش auth storage. |
| links.next | nullable | رابط الصفحة التالية أو null. | pagination UI، مش auth storage. |

<a id="responses-04-05"></a>

## 04.05 — [SPA-LOGIN] 04.05 POST /admin/categories — device a: admin write without CSRF → 419

[Request reference](02-ALL-REQUESTS.md#request-04-05)

<a id="example-0029"></a>

### 04.05 / capture 1 — HTTP 419

**Postman example name:** [SPA-LOGIN] POST /admin/categories — device a: admin write without CSRF → 419

**Captured status:** `419 unknown status`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 09:47:45 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/admin/categories?postman_step=no-csrf",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "admin",
      "categories"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "no-csrf"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "انتهت صلاحية الجلسة. يرجى إعادة المحاولة.",
    "errors": {
        "code": "CSRF_TOKEN_MISMATCH"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-04-06"></a>

## 04.06 — [SPA-LOGIN] 04.06 POST /admin/categories — device a: the pre-login CSRF token is dead → 419

[Request reference](02-ALL-REQUESTS.md#request-04-06)

<a id="example-0030"></a>

### 04.06 / capture 1 — HTTP 419

**Postman example name:** [SPA-LOGIN] POST /admin/categories — device a: the pre-login CSRF token is dead → 419

**Captured status:** `419 unknown status`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 09:47:51 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/admin/categories?postman_step=stale-csrf",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "admin",
      "categories"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "stale-csrf"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "انتهت صلاحية الجلسة. يرجى إعادة المحاولة.",
    "errors": {
        "code": "CSRF_TOKEN_MISMATCH"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-04-07"></a>

## 04.07 — [SPA-LOGIN] 04.07 POST /admin/categories — device a: valid CSRF reaches validation (nothing created) → 422

[Request reference](02-ALL-REQUESTS.md#request-04-07)

<a id="example-0031"></a>

### 04.07 / capture 1 — HTTP 422

**Postman example name:** [SPA-LOGIN] POST /admin/categories — device a: valid CSRF reaches validation (nothing created) → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 09:47:59 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/admin/categories?postman_step=csrf-ok",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "admin",
      "categories"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "csrf-ok"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "name": [
            "حقل الاسم مطلوب."
        ],
        "image": [
            "حقل الصورة مطلوب."
        ]
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.name | array<string> | رسائل validation الخاصة بـ name؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |
| errors.name[] | array<string> | رسائل validation الخاصة بـ name؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |
| errors.image | array<string> | رسائل validation الخاصة بـ image؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |
| errors.image[] | array<string> | رسائل validation الخاصة بـ image؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-04-08"></a>

## 04.08 — [SPA-LOGIN] 04.08 POST /auth/session/logout — device a: logout THIS device only → 200

[Request reference](02-ALL-REQUESTS.md#request-04-08)

<a id="example-0032"></a>

### 04.08 / capture 1 — HTTP 200

**Postman example name:** [SPA-LOGIN] POST /auth/session/logout — device a: logout THIS device only → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 09:48:07 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "60"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "59"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/session/logout?postman_step=device-a",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "logout"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "device-a"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تسجيل الخروج بنجاح.",
    "data": {
        "csrf_token": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.csrf_token | string (40 in current implementation) | CSRF سر مربوط بالـ browser session الحالي. | React memory فقط؛ X-CSRF-TOKEN للـ writes؛ Flutter native مش بيستخدمه. |

<a id="responses-04-09"></a>

## 04.09 — 04.09 GET /admin/products — device a: signed out → 401

[Request reference](02-ALL-REQUESTS.md#request-04-09)

<a id="example-0033"></a>

### 04.09 / capture 1 — HTTP 401

**Postman example name:** GET /admin/products — device a: signed out → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 09:48:17 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/admin/products?postman_step=after-logout",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "admin",
      "products"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "after-logout"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-04-10"></a>

## 04.10 — 04.10 GET /admin/products — device b: unaffected by device a logout → 200

[Request reference](02-ALL-REQUESTS.md#request-04-10)

<a id="example-0034"></a>

### 04.10 / capture 1 — HTTP 200

**Postman example name:** GET /admin/products — device b: unaffected by device a logout → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 09:48:24 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; expires=Tue, 03 Nov 2026 09:48:24 GMT; Max-Age=604800; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/admin/products?postman_step=other-device",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "admin",
      "products"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "other-device"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم جلب المنتجات بنجاح.",
    "data": [],
    "meta": {
        "path": "http://127.0.0.1:8021/api/v1/admin/products",
        "per_page": 4,
        "next_cursor": null,
        "prev_cursor": null,
        "featured_reference_time": 1793094504,
        "total_count": 0,
        "count": 0
    },
    "links": {
        "first": null,
        "last": null,
        "prev": null,
        "next": null
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data[] | array | عناصر resource listing؛ الـ auth captures الحالية بتوثّق empty product lists. | الـ ProductResource source يعرّف item shape؛ مش user list. |
| meta | object | listing pagination/count metadata، مش session info. | listing UI فقط. |
| meta.path | string | مسار pagination الأساسي. | pagination UI، مش auth storage. |
| meta.per_page | number | حد الصفحة الفعلي. | pagination UI، مش auth storage. |
| meta.next_cursor | nullable | cursor الصفحة التالية أو null. | pagination UI، مش auth storage. |
| meta.prev_cursor | nullable | cursor السابقة أو null. | pagination UI، مش auth storage. |
| meta.featured_reference_time | number | reference timestamp لحساب Featured في نفس traversal؛ يُعاد مع cursor. | pagination UI، مش auth storage. |
| meta.total_count | number | إجمالي المطابق للفلتر وقت القراءة؛ مش auth evidence. | pagination UI، مش auth storage. |
| meta.count | number | عدد عناصر الصفحة الحالية، مش إجمالي الجدول. | pagination UI، مش auth storage. |
| links | object | pagination links (ممكن null في بعض الحالات). | تحقق من نفس API origin قبل اتباع link؛ لا تسرّب credentials. |
| links.first | nullable | رابط البداية أو null حسب pagination. | pagination UI، مش auth storage. |
| links.last | nullable | رابط النهاية أو null. | pagination UI، مش auth storage. |
| links.prev | nullable | رابط الصفحة السابقة أو null. | pagination UI، مش auth storage. |
| links.next | nullable | رابط الصفحة التالية أو null. | pagination UI، مش auth storage. |

<a id="responses-04-11"></a>

## 04.11 — 04.11 GET /auth/session — device b is signed in (run the device b login first) → 200

[Request reference](02-ALL-REQUESTS.md#request-04-11)

<a id="example-0035"></a>

### 04.11 / capture 1 — HTTP 200

**Postman example name:** GET /auth/session — device b is signed in (run the device b login first) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 09:48:32 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "60"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "58"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; expires=Tue, 03 Nov 2026 09:48:24 GMT; Max-Age=604792; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/session?postman_step=logout-all",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "logout-all"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم جلب بيانات الجلسة بنجاح.",
    "data": {
        "user": {
            "id": 0,
            "name": "<redacted-name>",
            "email": "<redacted-email>",
            "phone": "<redacted-phone>",
            "created_at": "2000-01-01T00:00:00.000000Z"
        },
        "session": {
            "remember": true,
            "idle_timeout_seconds": 604800,
            "idle_expires_at": "2026-11-03T09:48:24Z",
            "absolute_expires_at": "2026-11-26T09:45:59Z"
        },
        "csrf_token": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.user | object | AdminResource: id,name,email,phone,created_at؛ لا password/tokens داخل user. | profile في memory/محلي آمن حسب المنصة؛ user وحده مش credential. |
| data.user.id | integer | معرّف الحساب؛ نسخة المشاركة تستخدم synthetic0 للخصوصية. | UI identity، مش permission claim. |
| data.user.name | string | اسم Admin؛ اتعمله redaction في captures المشتركة. | display only، ممنوع logs غير لازمة. |
| data.user.email | string | الـ email الفعلي في الرد الحي؛ sanitized هنا. | اعرضه؛ بعد email change/login استخدم القيمة الجديدة الصحيحة. |
| data.user.phone | string | رقم الحساب كما هو؛ users.phone غير nullable؛ احتفظ بالـ leading zeros و+. | لا normalization تلقائي أو telemetry. |
| data.user.created_at | ISO timestamp | وقت إنشاء الحساب؛ في النسخة المشتركة synthetic2000-01-01. | display فقط؛ مش session-issued-at. |
| data.session | object | public session metadata؛ مفيهوش cookie/session id. | React memory للعرض، السيرفر بيقيّم الصلاحية كل request. |
| data.session.remember | boolean | Remember Me policy للجلسة الحالية. | cookie persistence hint؛ مش refresh token. |
| data.session.idle_timeout_seconds | integer seconds | مدة inactivity المسموحة حسب remember policy. | UI hint؛ status polling لا يمدها. |
| data.session.idle_expires_at | ISO UTC timestamp | أقرب idle/absolute expiry وقت بناء الرد؛ successful activity ممكن تحدّثه. | لا تعتبره إثبات auth offline أو توقيت ثابت للأبد. |
| data.session.absolute_expires_at | ISO UTC timestamp | الحد المطلق من اكتمال login، لا يتمد بالـ activity. | UI hint؛ بعده login جديد. |
| data.csrf_token | string (40 in current implementation) | CSRF سر مربوط بالـ browser session الحالي. | React memory فقط؛ X-CSRF-TOKEN للـ writes؛ Flutter native مش بيستخدمه. |

<a id="responses-04-12"></a>

## 04.12 — [SPA-SESSION] 04.12 POST /auth/session/confirm — step-up with a wrong password (counts toward the account lockout) → 422

[Request reference](02-ALL-REQUESTS.md#request-04-12)

<a id="example-0036"></a>

### 04.12 / capture 1 — HTTP 422

**Postman example name:** [SPA-SESSION] POST /auth/session/confirm — step-up with a wrong password (counts toward the account lockout) → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:00:51 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; expires=Tue, 03 Nov 2026 09:48:24 GMT; Max-Age=604053; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"password\": \"<redacted>\",\n    \"code\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/session/confirm?postman_step=wrong-password",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "confirm"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "wrong-password"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "password": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.password | string | رسائل validation الخاصة بـ password؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-04-13"></a>

## 04.13 — [SPA-SESSION] 04.13 POST /auth/session/confirm/otp — step-up: Email OTP mailed (type it into step_up_otp) → 200

[Request reference](02-ALL-REQUESTS.md#request-04-13)

<a id="example-0037"></a>

### 04.13 / capture 1 — HTTP 200

**Postman example name:** [SPA-SESSION] POST /auth/session/confirm/otp — step-up: Email OTP mailed (type it into step_up_otp) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:00:56 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "3"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "2"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; expires=Tue, 03 Nov 2026 10:00:56 GMT; Max-Age=604800; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/session/confirm/otp?postman_step=step-up",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "confirm",
      "otp"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "step-up"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إرسال رمز التحقق إلى بريدك الإلكتروني.",
    "data": {
        "masked_email": "x***@example.invalid",
        "otp_expires_in": 300,
        "resend_after_seconds": 120
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.masked_email | string | عنوان مموّه للعرض؛ مكان الإرسال الفعلي يتحدد server-side. | UI مؤقتة؛ في النسخة المشتركة x***@example.invalid. |
| data.otp_expires_in | integer seconds | الوقت لحد انتهاء كود login/step-up (من issuance أو timers). | deadline في UI؛ 0 يعني resend/restart حسب الحالة، مش bypass. |
| data.resend_after_seconds | integer seconds | الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |

<a id="responses-04-14"></a>

## 04.14 — [SPA-SESSION] 04.14 POST /auth/session/confirm — step-up with a wrong code (right password) → 422

[Request reference](02-ALL-REQUESTS.md#request-04-14)

<a id="example-0038"></a>

### 04.14 / capture 1 — HTTP 422

**Postman example name:** [SPA-SESSION] POST /auth/session/confirm — step-up with a wrong code (right password) → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:01:08 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "3"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; expires=Tue, 03 Nov 2026 10:00:56 GMT; Max-Age=604788; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"password\": \"{{admin_password}}\",\n    \"code\": \"{{dyn_wrong_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/session/confirm?postman_step=wrong-code",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "confirm"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "wrong-code"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "رمز التحقق غير صحيح أو منتهي الصلاحية.",
    "errors": {
        "code": "OTP_INVALID"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-04-15"></a>

## 04.15 — [SPA-SESSION] 04.15 POST /auth/session/confirm — step-up: password + email OTP → 200

[Request reference](02-ALL-REQUESTS.md#request-04-15)

<a id="example-0039"></a>

### 04.15 / capture 1 — HTTP 200

**Postman example name:** [SPA-SESSION] POST /auth/session/confirm — step-up: password + email OTP → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 15:48:21 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; expires=Tue, 03 Nov 2026 15:48:21 GMT; Max-Age=604800; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"password\": \"{{admin_password}}\",\n    \"code\": \"{{dyn_step_up_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/session/confirm",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "confirm"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تأكيد الهوية.",
    "data": {
        "confirmed_for_seconds": 600
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.confirmed_for_seconds | integer seconds | recent-auth window بعد password+step-up OTP. | UI hint للـ logout-all؛ السيرفر source of truth. |

<a id="responses-04-16"></a>

## 04.16 — [SPA-SESSION] 04.16 POST /auth/session/logout-all — Logout All (every session and token, this one included) → 200

[Request reference](02-ALL-REQUESTS.md#request-04-16)

<a id="example-0040"></a>

### 04.16 / capture 1 — HTTP 200

**Postman example name:** [SPA-SESSION] POST /auth/session/logout-all — Logout All (every session and token, this one included) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 15:48:37 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "10"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "9"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/session/logout-all?postman_step=step-up",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "logout-all"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "step-up"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تسجيل الخروج من جميع الأجهزة.",
    "data": {
        "csrf_token": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.csrf_token | string (40 in current implementation) | CSRF سر مربوط بالـ browser session الحالي. | React memory فقط؛ X-CSRF-TOKEN للـ writes؛ Flutter native مش بيستخدمه. |

<a id="responses-04-17"></a>

## 04.17 — 04.17 GET /admin/products — device b: revoked → 401

[Request reference](02-ALL-REQUESTS.md#request-04-17)

<a id="example-0041"></a>

### 04.17 / capture 1 — HTTP 401

**Postman example name:** GET /admin/products — device b: revoked → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 15:48:50 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/admin/products?postman_step=after-logout-all",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "admin",
      "products"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "after-logout-all"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-04-18"></a>

## 04.18 — 04.18 GET /auth/me — Bearer access token revoked by Logout All → 401

[Request reference](02-ALL-REQUESTS.md#request-04-18)

<a id="example-0042"></a>

### 04.18 / capture 1 — HTTP 401

**Postman example name:** GET /auth/me — Bearer access token revoked by Logout All → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 15:49:01 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/me?postman_step=after-logout-all",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "me"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "after-logout-all"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-05-01"></a>

## 05.01 — [SETUP] 05.01 POST /auth/login — admin login (email or phone from the environment) — password step (Email OTP mailed) → 200

[Request reference](02-ALL-REQUESTS.md#request-05-01)

<a id="example-0043"></a>

### 05.01 / capture 1 — HTTP 200

**Postman example name:** [SETUP] POST /auth/login — admin login (email or phone from the environment) — password step (Email OTP mailed) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:10:05 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "3"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{admin_identifier}}\",\n    \"password\": \"{{admin_password}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إرسال رمز التحقق إلى بريدك الإلكتروني.",
    "data": {
        "otp_required": true,
        "otp_token": "<redacted>",
        "otp_token_expires_in": 300,
        "otp_expires_in": 300,
        "resend_after_seconds": 120,
        "masked_email": "x***@example.invalid"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.otp_required | boolean | password اتقبل؛ OTP لسه مطلوب؛ ده مش login كامل. | انتقل pending screen؛ ماتفتحش protected UI. |
| data.otp_token | string (64 generated characters) | سر تحدّي Bearer login؛ مش access ولا reset grant. | memory pending فقط، body otp_token في verify/resend؛ never Authorization/logging. |
| data.otp_token_expires_in | integer seconds | code lifetime المعلنة للـ Bearer challenge وقت issuance؛ مفيش hard token-expiry مستقلة في model. | UI hint، مش access expiry؛ expired code قد يرجع 422 ويسمح resend حسب binding/limits؛ راجع Architecture. |
| data.otp_expires_in | integer seconds | الوقت لحد انتهاء كود login/step-up (من issuance أو timers). | deadline في UI؛ 0 يعني resend/restart حسب الحالة، مش bypass. |
| data.resend_after_seconds | integer seconds | الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |
| data.masked_email | string | عنوان مموّه للعرض؛ مكان الإرسال الفعلي يتحدد server-side. | UI مؤقتة؛ في النسخة المشتركة x***@example.invalid. |

<a id="responses-05-02"></a>

## 05.02 — [SETUP] 05.02 POST /auth/login/verify — admin login (email or phone from the environment) — email OTP step (token pair) → 200

[Request reference](02-ALL-REQUESTS.md#request-05-02)

<a id="example-0044"></a>

### 05.02 / capture 1 — HTTP 200

**Postman example name:** [SETUP] POST /auth/login/verify — admin login (email or phone from the environment) — email OTP step (token pair) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:11:11 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp_token\": \"{{otp_token}}\",\n    \"code\": \"{{dyn_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login/verify",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login",
      "verify"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تسجيل الدخول بنجاح.",
    "data": {
        "access_token": "<redacted>",
        "remember_token": "<redacted>",
        "user": {
            "id": 0,
            "name": "<redacted-name>",
            "email": "<redacted-email>",
            "phone": "<redacted-phone>",
            "created_at": "2000-01-01T00:00:00.000000Z"
        }
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.access_token | string opaque Sanctum token | credential بصلاحية access؛ مش JWT وماتتحلّلوش لتوقيت. | Flutter OS secure storage ضمن pair؛ React SPA لا يخزّنه ولا يستخدمه. |
| data.remember_token | string opaque Sanctum token | اسم الـ API للـ refresh-ability token؛ مش users.remember_token ولا SPA remember flag. | secure pair؛ Authorization للـ refresh فقط؛ replace atomically عند rotation. |
| data.user | object | AdminResource: id,name,email,phone,created_at؛ لا password/tokens داخل user. | profile في memory/محلي آمن حسب المنصة؛ user وحده مش credential. |
| data.user.id | integer | معرّف الحساب؛ نسخة المشاركة تستخدم synthetic0 للخصوصية. | UI identity، مش permission claim. |
| data.user.name | string | اسم Admin؛ اتعمله redaction في captures المشتركة. | display only، ممنوع logs غير لازمة. |
| data.user.email | string | الـ email الفعلي في الرد الحي؛ sanitized هنا. | اعرضه؛ بعد email change/login استخدم القيمة الجديدة الصحيحة. |
| data.user.phone | string | رقم الحساب كما هو؛ users.phone غير nullable؛ احتفظ بالـ leading zeros و+. | لا normalization تلقائي أو telemetry. |
| data.user.created_at | ISO timestamp | وقت إنشاء الحساب؛ في النسخة المشتركة synthetic2000-01-01. | display فقط؛ مش session-issued-at. |

<a id="responses-05-03"></a>

## 05.03 — 05.03 GET /auth/me — current Admin with the access token → 200

[Request reference](02-ALL-REQUESTS.md#request-05-03)

<a id="example-0045"></a>

### 05.03 / capture 1 — HTTP 200

**Postman example name:** GET /auth/me — current Admin with the access token → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:11:30 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/me",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "me"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم جلب البيانات بنجاح.",
    "data": {
        "user": {
            "id": 0,
            "name": "<redacted-name>",
            "email": "<redacted-email>",
            "phone": "<redacted-phone>",
            "created_at": "2000-01-01T00:00:00.000000Z"
        }
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.user | object | AdminResource: id,name,email,phone,created_at؛ لا password/tokens داخل user. | profile في memory/محلي آمن حسب المنصة؛ user وحده مش credential. |
| data.user.id | integer | معرّف الحساب؛ نسخة المشاركة تستخدم synthetic0 للخصوصية. | UI identity، مش permission claim. |
| data.user.name | string | اسم Admin؛ اتعمله redaction في captures المشتركة. | display only، ممنوع logs غير لازمة. |
| data.user.email | string | الـ email الفعلي في الرد الحي؛ sanitized هنا. | اعرضه؛ بعد email change/login استخدم القيمة الجديدة الصحيحة. |
| data.user.phone | string | رقم الحساب كما هو؛ users.phone غير nullable؛ احتفظ بالـ leading zeros و+. | لا normalization تلقائي أو telemetry. |
| data.user.created_at | ISO timestamp | وقت إنشاء الحساب؛ في النسخة المشتركة synthetic2000-01-01. | display فقط؛ مش session-issued-at. |

<a id="responses-05-04"></a>

## 05.04 — [SAFE] 05.04 POST /auth/login — missing identifier and password → 422

[Request reference](02-ALL-REQUESTS.md#request-05-04)

<a id="example-0046"></a>

### 05.04 / capture 1 — HTTP 422

**Postman example name:** [SAFE] POST /auth/login — missing identifier and password → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:11:40 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "identifier": [
            "حقل بيانات الدخول مطلوب."
        ],
        "password": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.identifier | array<string> | رسائل validation الخاصة بـ identifier؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |
| errors.identifier[] | array<string> | رسائل validation الخاصة بـ identifier؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |
| errors.password | string | رسائل validation الخاصة بـ password؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-05-05"></a>

## 05.05 — [SAFE] 05.05 POST /auth/login — unknown account / wrong password (same answer, no enumeration) → 422

[Request reference](02-ALL-REQUESTS.md#request-05-05)

<a id="example-0047"></a>

### 05.05 / capture 1 — HTTP 422

**Postman example name:** [SAFE] POST /auth/login — unknown account / wrong password (same answer, no enumeration) → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:11:50 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "3"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"postman-unknown-account@example.invalid\",\n    \"password\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "identifier": [
            "بيانات الدخول غير صحيحة."
        ]
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.identifier | array<string> | رسائل validation الخاصة بـ identifier؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |
| errors.identifier[] | array<string> | رسائل validation الخاصة بـ identifier؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-05-06"></a>

## 05.06 — [SAFE] 05.06 POST /auth/login/verify — unknown / expired OTP challenge (no token) → 401

[Request reference](02-ALL-REQUESTS.md#request-05-06)

<a id="example-0048"></a>

### 05.06 / capture 1 — HTTP 401

**Postman example name:** [SAFE] POST /auth/login/verify — unknown / expired OTP challenge (no token) → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:12:02 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "3"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp_token\": \"<redacted>\",\n    \"code\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login/verify",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login",
      "verify"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "انتهت صلاحية خطوة التحقق. يرجى تسجيل الدخول مرة أخرى.",
    "errors": {
        "code": "LOGIN_CHALLENGE_INVALID"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-05-07"></a>

## 05.07 — [SAFE] 05.07 POST /auth/login/verify — code that is not 6 digits → 422

[Request reference](02-ALL-REQUESTS.md#request-05-07)

<a id="example-0049"></a>

### 05.07 / capture 1 — HTTP 422

**Postman example name:** [SAFE] POST /auth/login/verify — code that is not 6 digits → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:12:13 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp_token\": \"<redacted>\",\n    \"code\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login/verify",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login",
      "verify"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "code": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-05-08"></a>

## 05.08 — [SAFE] 05.08 POST /auth/login/resend — resend for an unknown OTP challenge (no e-mail sent) → 401

[Request reference](02-ALL-REQUESTS.md#request-05-08)

<a id="example-0050"></a>

### 05.08 / capture 1 — HTTP 401

**Postman example name:** [SAFE] POST /auth/login/resend — resend for an unknown OTP challenge (no e-mail sent) → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:12:26 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "3"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "2"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp_token\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login/resend",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login",
      "resend"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "انتهت صلاحية خطوة التحقق. يرجى تسجيل الدخول مرة أخرى.",
    "errors": {
        "code": "LOGIN_CHALLENGE_INVALID"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-05-09"></a>

## 05.09 — 05.09 GET /auth/me — malformed / unknown token → 401

[Request reference](02-ALL-REQUESTS.md#request-05-09)

<a id="example-0051"></a>

### 05.09 / capture 1 — HTTP 401

**Postman example name:** GET /auth/me — malformed / unknown token → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:12:40 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/me",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "me"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-05-10"></a>

## 05.10 — 05.10 GET /auth/me — refresh token on an access route → 403

[Request reference](02-ALL-REQUESTS.md#request-05-10)

<a id="example-0052"></a>

### 05.10 / capture 1 — HTTP 403

**Postman example name:** GET /auth/me — refresh token on an access route → 403

**Captured status:** `403 Forbidden`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:12:52 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/me",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "me"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "ليس لديك صلاحية لتنفيذ هذا الإجراء.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-05-11"></a>

## 05.11 — [SAFE] 05.11 POST /auth/refresh — access token instead of the refresh token (rejected before rotation) → 403

[Request reference](02-ALL-REQUESTS.md#request-05-11)

<a id="example-0053"></a>

### 05.11 / capture 1 — HTTP 403

**Postman example name:** [SAFE] POST /auth/refresh — access token instead of the refresh token (rejected before rotation) → 403 · captured from the Laravel test stack (not Postman) — recapture to confirm

**Captured status:** `403 Forbidden`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/refresh",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "refresh"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "ليس لديك صلاحية لتنفيذ هذا الإجراء.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-05-12"></a>

## 05.12 — [SAFE] 05.12 POST /auth/refresh — no token → 401

[Request reference](02-ALL-REQUESTS.md#request-05-12)

<a id="example-0054"></a>

### 05.12 / capture 1 — HTTP 401

**Postman example name:** [SAFE] POST /auth/refresh — no token → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:15:05 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/refresh",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "refresh"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-05-13"></a>

## 05.13 — [SAFE] 05.13 POST /auth/logout — no token → 401

[Request reference](02-ALL-REQUESTS.md#request-05-13)

<a id="example-0055"></a>

### 05.13 / capture 1 — HTTP 401

**Postman example name:** [SAFE] POST /auth/logout — no token → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:15:15 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/logout",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "logout"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-05-14"></a>

## 05.14 — [SAFE] 05.14 POST /auth/logout — refresh token (wrong ability, nothing revoked) → 403

[Request reference](02-ALL-REQUESTS.md#request-05-14)

<a id="example-0056"></a>

### 05.14 / capture 1 — HTTP 403

**Postman example name:** [SAFE] POST /auth/logout — refresh token (wrong ability, nothing revoked) → 403

**Captured status:** `403 Forbidden`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:15:23 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/logout",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "logout"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "ليس لديك صلاحية لتنفيذ هذا الإجراء.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-05-15"></a>

## 05.15 — 05.15 GET /admin/dashboard/statistics — admin route without a token → 401

[Request reference](02-ALL-REQUESTS.md#request-05-15)

<a id="example-0057"></a>

### 05.15 / capture 1 — HTTP 401

**Postman example name:** GET /admin/dashboard/statistics — admin route without a token → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:15:32 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/admin/dashboard/statistics",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "admin",
      "dashboard",
      "statistics"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-05-16"></a>

## 05.16 — 05.16 GET /admin/dashboard/statistics — admin route with the refresh token → 403

[Request reference](02-ALL-REQUESTS.md#request-05-16)

<a id="example-0058"></a>

### 05.16 / capture 1 — HTTP 403

**Postman example name:** GET /admin/dashboard/statistics — admin route with the refresh token → 403

**Captured status:** `403 Forbidden`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:15:42 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/admin/dashboard/statistics",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "admin",
      "dashboard",
      "statistics"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "ليس لديك صلاحية لتنفيذ هذا الإجراء.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-05-17"></a>

## 05.17 — 05.17 GET /admin/products — admin route with a malformed token → 401

[Request reference](02-ALL-REQUESTS.md#request-05-17)

<a id="example-0059"></a>

### 05.17 / capture 1 — HTTP 401

**Postman example name:** GET /admin/products — admin route with a malformed token → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:15:51 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/admin/products",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "admin",
      "products"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-05-18"></a>

## 05.18 — [SAFE] 05.18 POST /admin/categories — write route without a token (rejected before validation) → 401

[Request reference](02-ALL-REQUESTS.md#request-05-18)

<a id="example-0060"></a>

### 05.18 / capture 1 — HTTP 401

**Postman example name:** [SAFE] POST /admin/categories — write route without a token (rejected before validation) → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:16:09 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/admin/categories",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "admin",
      "categories"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-05-19"></a>

## 05.19 — [SAFE] 05.19 DELETE /admin/products/{{missing_id}}/force — destructive route without a token → 401

[Request reference](02-ALL-REQUESTS.md#request-05-19)

<a id="example-0061"></a>

### 05.19 / capture 1 — HTTP 401

**Postman example name:** [SAFE] DELETE /admin/products/{{missing_id}}/force — destructive route without a token → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:16:36 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "DELETE",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"confirm\": true\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/admin/products/{{missing_id}}/force",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "admin",
      "products",
      "{{missing_id}}",
      "force"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-05-20"></a>

## 05.20 — [SESSION] 05.20 POST /auth/refresh — rotate the pair → 200

[Request reference](02-ALL-REQUESTS.md#request-05-20)

<a id="example-0062"></a>

### 05.20 / capture 1 — HTTP 200

**Postman example name:** [SESSION] POST /auth/refresh — rotate the pair → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:35:29 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/refresh",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "refresh"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تجديد الرمز بنجاح.",
    "data": {
        "access_token": "<redacted>",
        "remember_token": "<redacted>",
        "user": {
            "id": 0,
            "name": "<redacted-name>",
            "email": "<redacted-email>",
            "phone": "<redacted-phone>",
            "created_at": "2000-01-01T00:00:00.000000Z"
        }
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.access_token | string opaque Sanctum token | credential بصلاحية access؛ مش JWT وماتتحلّلوش لتوقيت. | Flutter OS secure storage ضمن pair؛ React SPA لا يخزّنه ولا يستخدمه. |
| data.remember_token | string opaque Sanctum token | اسم الـ API للـ refresh-ability token؛ مش users.remember_token ولا SPA remember flag. | secure pair؛ Authorization للـ refresh فقط؛ replace atomically عند rotation. |
| data.user | object | AdminResource: id,name,email,phone,created_at؛ لا password/tokens داخل user. | profile في memory/محلي آمن حسب المنصة؛ user وحده مش credential. |
| data.user.id | integer | معرّف الحساب؛ نسخة المشاركة تستخدم synthetic0 للخصوصية. | UI identity، مش permission claim. |
| data.user.name | string | اسم Admin؛ اتعمله redaction في captures المشتركة. | display only، ممنوع logs غير لازمة. |
| data.user.email | string | الـ email الفعلي في الرد الحي؛ sanitized هنا. | اعرضه؛ بعد email change/login استخدم القيمة الجديدة الصحيحة. |
| data.user.phone | string | رقم الحساب كما هو؛ users.phone غير nullable؛ احتفظ بالـ leading zeros و+. | لا normalization تلقائي أو telemetry. |
| data.user.created_at | ISO timestamp | وقت إنشاء الحساب؛ في النسخة المشتركة synthetic2000-01-01. | display فقط؛ مش session-issued-at. |

<a id="responses-05-21"></a>

## 05.21 — 05.21 GET /auth/me — old access token is revoked → 401

[Request reference](02-ALL-REQUESTS.md#request-05-21)

<a id="example-0063"></a>

### 05.21 / capture 1 — HTTP 401

**Postman example name:** GET /auth/me — old access token is revoked → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:35:57 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/me",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "me"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-05-22"></a>

## 05.22 — [SESSION] 05.22 POST /auth/refresh — replay of the used refresh token → 401

[Request reference](02-ALL-REQUESTS.md#request-05-22)

<a id="example-0064"></a>

### 05.22 / capture 1 — HTTP 401

**Postman example name:** [SESSION] POST /auth/refresh — replay of the used refresh token → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:36:19 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/refresh",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "refresh"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-05-23"></a>

## 05.23 — 05.23 GET /auth/me — new access token works → 200

[Request reference](02-ALL-REQUESTS.md#request-05-23)

<a id="example-0065"></a>

### 05.23 / capture 1 — HTTP 200

**Postman example name:** GET /auth/me — new access token works → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 10:36:47 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/me",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "me"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم جلب البيانات بنجاح.",
    "data": {
        "user": {
            "id": 0,
            "name": "<redacted-name>",
            "email": "<redacted-email>",
            "phone": "<redacted-phone>",
            "created_at": "2000-01-01T00:00:00.000000Z"
        }
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.user | object | AdminResource: id,name,email,phone,created_at؛ لا password/tokens داخل user. | profile في memory/محلي آمن حسب المنصة؛ user وحده مش credential. |
| data.user.id | integer | معرّف الحساب؛ نسخة المشاركة تستخدم synthetic0 للخصوصية. | UI identity، مش permission claim. |
| data.user.name | string | اسم Admin؛ اتعمله redaction في captures المشتركة. | display only، ممنوع logs غير لازمة. |
| data.user.email | string | الـ email الفعلي في الرد الحي؛ sanitized هنا. | اعرضه؛ بعد email change/login استخدم القيمة الجديدة الصحيحة. |
| data.user.phone | string | رقم الحساب كما هو؛ users.phone غير nullable؛ احتفظ بالـ leading zeros و+. | لا normalization تلقائي أو telemetry. |
| data.user.created_at | ISO timestamp | وقت إنشاء الحساب؛ في النسخة المشتركة synthetic2000-01-01. | display فقط؛ مش session-issued-at. |

<a id="responses-05-24"></a>

## 05.24 — [SESSION] 05.24 POST /auth/change-password — change to the SAME password (revokes every token) → 200

[Request reference](02-ALL-REQUESTS.md#request-05-24)

<a id="example-0066"></a>

### 05.24 / capture 1 — HTTP 200

**Postman example name:** [SESSION] POST /auth/change-password — change to the SAME password (revokes every token) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 15:54:05 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"current_password\": \"{{admin_password}}\",\n    \"password\": \"{{admin_password}}\",\n    \"password_confirmation\": \"{{admin_password}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/change-password",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-password"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تغيير كلمة المرور بنجاح.",
    "data": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |

<a id="responses-05-25"></a>

## 05.25 — 05.25 GET /auth/me — token revoked by the password change → 401

[Request reference](02-ALL-REQUESTS.md#request-05-25)

<a id="example-0067"></a>

### 05.25 / capture 1 — HTTP 401

**Postman example name:** GET /auth/me — token revoked by the password change → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 15:54:23 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/me",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "me"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-05-26"></a>

## 05.26 — [SESSION] 05.26 POST /auth/login — log in again — password step (Email OTP mailed) → 200

[Request reference](02-ALL-REQUESTS.md#request-05-26)

<a id="example-0068"></a>

### 05.26 / capture 1 — HTTP 200

**Postman example name:** [SESSION] POST /auth/login — log in again — password step (Email OTP mailed) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 15:54:39 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{admin_identifier}}\",\n    \"password\": \"{{admin_password}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login?postman_step=session-login",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "session-login"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إرسال رمز التحقق إلى بريدك الإلكتروني.",
    "data": {
        "otp_required": true,
        "otp_token": "<redacted>",
        "otp_token_expires_in": 300,
        "otp_expires_in": 300,
        "resend_after_seconds": 120,
        "masked_email": "x***@example.invalid"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.otp_required | boolean | password اتقبل؛ OTP لسه مطلوب؛ ده مش login كامل. | انتقل pending screen؛ ماتفتحش protected UI. |
| data.otp_token | string (64 generated characters) | سر تحدّي Bearer login؛ مش access ولا reset grant. | memory pending فقط، body otp_token في verify/resend؛ never Authorization/logging. |
| data.otp_token_expires_in | integer seconds | code lifetime المعلنة للـ Bearer challenge وقت issuance؛ مفيش hard token-expiry مستقلة في model. | UI hint، مش access expiry؛ expired code قد يرجع 422 ويسمح resend حسب binding/limits؛ راجع Architecture. |
| data.otp_expires_in | integer seconds | الوقت لحد انتهاء كود login/step-up (من issuance أو timers). | deadline في UI؛ 0 يعني resend/restart حسب الحالة، مش bypass. |
| data.resend_after_seconds | integer seconds | الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |
| data.masked_email | string | عنوان مموّه للعرض؛ مكان الإرسال الفعلي يتحدد server-side. | UI مؤقتة؛ في النسخة المشتركة x***@example.invalid. |

<a id="responses-05-27"></a>

## 05.27 — [SESSION] 05.27 POST /auth/login/verify — log in again — email OTP step (token pair) → 200

[Request reference](02-ALL-REQUESTS.md#request-05-27)

<a id="example-0069"></a>

### 05.27 / capture 1 — HTTP 200

**Postman example name:** [SESSION] POST /auth/login/verify — log in again — email OTP step (token pair) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 15:55:14 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp_token\": \"{{otp_token}}\",\n    \"code\": \"{{dyn_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login/verify?postman_step=session-login",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login",
      "verify"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "session-login"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تسجيل الدخول بنجاح.",
    "data": {
        "access_token": "<redacted>",
        "remember_token": "<redacted>",
        "user": {
            "id": 0,
            "name": "<redacted-name>",
            "email": "<redacted-email>",
            "phone": "<redacted-phone>",
            "created_at": "2000-01-01T00:00:00.000000Z"
        }
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.access_token | string opaque Sanctum token | credential بصلاحية access؛ مش JWT وماتتحلّلوش لتوقيت. | Flutter OS secure storage ضمن pair؛ React SPA لا يخزّنه ولا يستخدمه. |
| data.remember_token | string opaque Sanctum token | اسم الـ API للـ refresh-ability token؛ مش users.remember_token ولا SPA remember flag. | secure pair؛ Authorization للـ refresh فقط؛ replace atomically عند rotation. |
| data.user | object | AdminResource: id,name,email,phone,created_at؛ لا password/tokens داخل user. | profile في memory/محلي آمن حسب المنصة؛ user وحده مش credential. |
| data.user.id | integer | معرّف الحساب؛ نسخة المشاركة تستخدم synthetic0 للخصوصية. | UI identity، مش permission claim. |
| data.user.name | string | اسم Admin؛ اتعمله redaction في captures المشتركة. | display only، ممنوع logs غير لازمة. |
| data.user.email | string | الـ email الفعلي في الرد الحي؛ sanitized هنا. | اعرضه؛ بعد email change/login استخدم القيمة الجديدة الصحيحة. |
| data.user.phone | string | رقم الحساب كما هو؛ users.phone غير nullable؛ احتفظ بالـ leading zeros و+. | لا normalization تلقائي أو telemetry. |
| data.user.created_at | ISO timestamp | وقت إنشاء الحساب؛ في النسخة المشتركة synthetic2000-01-01. | display فقط؛ مش session-issued-at. |

<a id="responses-05-28"></a>

## 05.28 — [SESSION] 05.28 POST /auth/login — a second login revokes the first session — password step (Email OTP mailed) → 200

[Request reference](02-ALL-REQUESTS.md#request-05-28)

<a id="example-0070"></a>

### 05.28 / capture 1 — HTTP 200

**Postman example name:** [SESSION] POST /auth/login — a second login revokes the first session — password step (Email OTP mailed) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 15:55:33 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "3"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{admin_identifier}}\",\n    \"password\": \"{{admin_password}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login?postman_step=session-login",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "session-login"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إرسال رمز التحقق إلى بريدك الإلكتروني.",
    "data": {
        "otp_required": true,
        "otp_token": "<redacted>",
        "otp_token_expires_in": 300,
        "otp_expires_in": 300,
        "resend_after_seconds": 120,
        "masked_email": "x***@example.invalid"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.otp_required | boolean | password اتقبل؛ OTP لسه مطلوب؛ ده مش login كامل. | انتقل pending screen؛ ماتفتحش protected UI. |
| data.otp_token | string (64 generated characters) | سر تحدّي Bearer login؛ مش access ولا reset grant. | memory pending فقط، body otp_token في verify/resend؛ never Authorization/logging. |
| data.otp_token_expires_in | integer seconds | code lifetime المعلنة للـ Bearer challenge وقت issuance؛ مفيش hard token-expiry مستقلة في model. | UI hint، مش access expiry؛ expired code قد يرجع 422 ويسمح resend حسب binding/limits؛ راجع Architecture. |
| data.otp_expires_in | integer seconds | الوقت لحد انتهاء كود login/step-up (من issuance أو timers). | deadline في UI؛ 0 يعني resend/restart حسب الحالة، مش bypass. |
| data.resend_after_seconds | integer seconds | الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |
| data.masked_email | string | عنوان مموّه للعرض؛ مكان الإرسال الفعلي يتحدد server-side. | UI مؤقتة؛ في النسخة المشتركة x***@example.invalid. |

<a id="responses-05-29"></a>

## 05.29 — [SESSION] 05.29 POST /auth/login/verify — a second login revokes the first session — email OTP step (token pair) → 200

[Request reference](02-ALL-REQUESTS.md#request-05-29)

<a id="example-0071"></a>

### 05.29 / capture 1 — HTTP 200

**Postman example name:** [SESSION] POST /auth/login/verify — a second login revokes the first session — email OTP step (token pair) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 15:59:09 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp_token\": \"{{otp_token}}\",\n    \"code\": \"{{dyn_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login/verify?postman_step=session-login",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login",
      "verify"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "session-login"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تسجيل الدخول بنجاح.",
    "data": {
        "access_token": "<redacted>",
        "remember_token": "<redacted>",
        "user": {
            "id": 0,
            "name": "<redacted-name>",
            "email": "<redacted-email>",
            "phone": "<redacted-phone>",
            "created_at": "2000-01-01T00:00:00.000000Z"
        }
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.access_token | string opaque Sanctum token | credential بصلاحية access؛ مش JWT وماتتحلّلوش لتوقيت. | Flutter OS secure storage ضمن pair؛ React SPA لا يخزّنه ولا يستخدمه. |
| data.remember_token | string opaque Sanctum token | اسم الـ API للـ refresh-ability token؛ مش users.remember_token ولا SPA remember flag. | secure pair؛ Authorization للـ refresh فقط؛ replace atomically عند rotation. |
| data.user | object | AdminResource: id,name,email,phone,created_at؛ لا password/tokens داخل user. | profile في memory/محلي آمن حسب المنصة؛ user وحده مش credential. |
| data.user.id | integer | معرّف الحساب؛ نسخة المشاركة تستخدم synthetic0 للخصوصية. | UI identity، مش permission claim. |
| data.user.name | string | اسم Admin؛ اتعمله redaction في captures المشتركة. | display only، ممنوع logs غير لازمة. |
| data.user.email | string | الـ email الفعلي في الرد الحي؛ sanitized هنا. | اعرضه؛ بعد email change/login استخدم القيمة الجديدة الصحيحة. |
| data.user.phone | string | رقم الحساب كما هو؛ users.phone غير nullable؛ احتفظ بالـ leading zeros و+. | لا normalization تلقائي أو telemetry. |
| data.user.created_at | ISO timestamp | وقت إنشاء الحساب؛ في النسخة المشتركة synthetic2000-01-01. | display فقط؛ مش session-issued-at. |

<a id="responses-05-30"></a>

## 05.30 — 05.30 GET /auth/me — first session revoked → 401

[Request reference](02-ALL-REQUESTS.md#request-05-30)

<a id="example-0072"></a>

### 05.30 / capture 1 — HTTP 401

**Postman example name:** GET /auth/me — first session revoked → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 15:59:29 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/me",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "me"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-05-31"></a>

## 05.31 — [SESSION] 05.31 POST /auth/logout — logout → 200

[Request reference](02-ALL-REQUESTS.md#request-05-31)

<a id="example-0073"></a>

### 05.31 / capture 1 — HTTP 200

**Postman example name:** [SESSION] POST /auth/logout — logout → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 16:09:51 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/logout",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "logout"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تسجيل الخروج بنجاح.",
    "data": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |

<a id="responses-05-32"></a>

## 05.32 — 05.32 GET /auth/me — access token revoked by logout → 401

[Request reference](02-ALL-REQUESTS.md#request-05-32)

<a id="example-0074"></a>

### 05.32 / capture 1 — HTTP 401

**Postman example name:** GET /auth/me — access token revoked by logout → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 16:10:13 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/me",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "me"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-05-33"></a>

## 05.33 — [SESSION] 05.33 POST /auth/refresh — refresh token revoked by logout → 401

[Request reference](02-ALL-REQUESTS.md#request-05-33)

<a id="example-0075"></a>

### 05.33 / capture 1 — HTTP 401

**Postman example name:** [SESSION] POST /auth/refresh — refresh token revoked by logout → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 16:10:29 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/refresh",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "refresh"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-05-34"></a>

## 05.34 — [SETUP] 05.34 POST /auth/login — log in again for folders 06–08 (only after the rotation checks) — password step (Email OTP mailed) → 200

[Request reference](02-ALL-REQUESTS.md#request-05-34)

<a id="example-0076"></a>

### 05.34 / capture 1 — HTTP 200

**Postman example name:** [SETUP] POST /auth/login — log in again for folders 06–08 (only after the rotation checks) — password step (Email OTP mailed) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 16:11:24 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{admin_identifier}}\",\n    \"password\": \"{{admin_password}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login?postman_step=relogin-after-rotation",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "relogin-after-rotation"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إرسال رمز التحقق إلى بريدك الإلكتروني.",
    "data": {
        "otp_required": true,
        "otp_token": "<redacted>",
        "otp_token_expires_in": 300,
        "otp_expires_in": 300,
        "resend_after_seconds": 120,
        "masked_email": "x***@example.invalid"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.otp_required | boolean | password اتقبل؛ OTP لسه مطلوب؛ ده مش login كامل. | انتقل pending screen؛ ماتفتحش protected UI. |
| data.otp_token | string (64 generated characters) | سر تحدّي Bearer login؛ مش access ولا reset grant. | memory pending فقط، body otp_token في verify/resend؛ never Authorization/logging. |
| data.otp_token_expires_in | integer seconds | code lifetime المعلنة للـ Bearer challenge وقت issuance؛ مفيش hard token-expiry مستقلة في model. | UI hint، مش access expiry؛ expired code قد يرجع 422 ويسمح resend حسب binding/limits؛ راجع Architecture. |
| data.otp_expires_in | integer seconds | الوقت لحد انتهاء كود login/step-up (من issuance أو timers). | deadline في UI؛ 0 يعني resend/restart حسب الحالة، مش bypass. |
| data.resend_after_seconds | integer seconds | الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |
| data.masked_email | string | عنوان مموّه للعرض؛ مكان الإرسال الفعلي يتحدد server-side. | UI مؤقتة؛ في النسخة المشتركة x***@example.invalid. |

<a id="responses-05-35"></a>

## 05.35 — [SETUP] 05.35 POST /auth/login/verify — log in again for folders 06–08 (only after the rotation checks) — email OTP step (token pair) → 200

[Request reference](02-ALL-REQUESTS.md#request-05-35)

<a id="example-0077"></a>

### 05.35 / capture 1 — HTTP 200

**Postman example name:** [SETUP] POST /auth/login/verify — log in again for folders 06–08 (only after the rotation checks) — email OTP step (token pair) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 16:12:26 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp_token\": \"{{otp_token}}\",\n    \"code\": \"{{dyn_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login/verify?postman_step=relogin-after-rotation",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login",
      "verify"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "relogin-after-rotation"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تسجيل الدخول بنجاح.",
    "data": {
        "access_token": "<redacted>",
        "remember_token": "<redacted>",
        "user": {
            "id": 0,
            "name": "<redacted-name>",
            "email": "<redacted-email>",
            "phone": "<redacted-phone>",
            "created_at": "2000-01-01T00:00:00.000000Z"
        }
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.access_token | string opaque Sanctum token | credential بصلاحية access؛ مش JWT وماتتحلّلوش لتوقيت. | Flutter OS secure storage ضمن pair؛ React SPA لا يخزّنه ولا يستخدمه. |
| data.remember_token | string opaque Sanctum token | اسم الـ API للـ refresh-ability token؛ مش users.remember_token ولا SPA remember flag. | secure pair؛ Authorization للـ refresh فقط؛ replace atomically عند rotation. |
| data.user | object | AdminResource: id,name,email,phone,created_at؛ لا password/tokens داخل user. | profile في memory/محلي آمن حسب المنصة؛ user وحده مش credential. |
| data.user.id | integer | معرّف الحساب؛ نسخة المشاركة تستخدم synthetic0 للخصوصية. | UI identity، مش permission claim. |
| data.user.name | string | اسم Admin؛ اتعمله redaction في captures المشتركة. | display only، ممنوع logs غير لازمة. |
| data.user.email | string | الـ email الفعلي في الرد الحي؛ sanitized هنا. | اعرضه؛ بعد email change/login استخدم القيمة الجديدة الصحيحة. |
| data.user.phone | string | رقم الحساب كما هو؛ users.phone غير nullable؛ احتفظ بالـ leading zeros و+. | لا normalization تلقائي أو telemetry. |
| data.user.created_at | ISO timestamp | وقت إنشاء الحساب؛ في النسخة المشتركة synthetic2000-01-01. | display فقط؛ مش session-issued-at. |

<a id="responses-06-01"></a>

## 06.01 — [SAFE] 06.01 POST /auth/forgot-password — missing identifier (no OTP) → 422

[Request reference](02-ALL-REQUESTS.md#request-06-01)

<a id="example-0078"></a>

### 06.01 / capture 1 — HTTP 422

**Postman example name:** [SAFE] POST /auth/forgot-password — missing identifier (no OTP) → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 12:33:13 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "3"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "2"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/forgot-password",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "forgot-password"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "identifier": [
            "حقل بيانات الدخول مطلوب."
        ]
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.identifier | array<string> | رسائل validation الخاصة بـ identifier؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |
| errors.identifier[] | array<string> | رسائل validation الخاصة بـ identifier؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-06-02"></a>

## 06.02 — [SAFE] 06.02 POST /auth/verify-otp — otp sent as a number with the wrong length → 422

[Request reference](02-ALL-REQUESTS.md#request-06-02)

<a id="example-0079"></a>

### 06.02 / capture 1 — HTTP 422

**Postman example name:** [SAFE] POST /auth/verify-otp — otp sent as a number with the wrong length → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 12:33:23 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"postman-unknown-account@example.invalid\",\n    \"otp\": 0\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/verify-otp",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "verify-otp"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "otp": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.otp | string | رسائل validation الخاصة بـ otp؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-06-03"></a>

## 06.03 — [SAFE] 06.03 POST /auth/verify-otp — unknown account, well-formed code (same 400 as a wrong code) → 400

[Request reference](02-ALL-REQUESTS.md#request-06-03)

<a id="example-0080"></a>

### 06.03 / capture 1 — HTTP 400

**Postman example name:** [SAFE] POST /auth/verify-otp — unknown account, well-formed code (same 400 as a wrong code) → 400

**Captured status:** `400 Bad Request`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:02:07 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"postman-unknown-account@example.invalid\",\n    \"otp\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/verify-otp",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "verify-otp"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "رمز التحقق غير صحيح أو منتهي الصلاحية.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-06-04"></a>

## 06.04 — [SAFE] 06.04 POST /auth/reset-password — short + unconfirmed password → 422

[Request reference](02-ALL-REQUESTS.md#request-06-04)

<a id="example-0081"></a>

### 06.04 / capture 1 — HTTP 422

**Postman example name:** [SAFE] POST /auth/reset-password — short + unconfirmed password → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:02:10 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"postman-unknown-account@example.invalid\",\n    \"token\": \"<redacted>\",\n    \"password\": \"<redacted>\",\n    \"password_confirmation\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/reset-password",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "reset-password"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "password": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.password | string | رسائل validation الخاصة بـ password؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-06-05"></a>

## 06.05 — [SAFE] 06.05 POST /auth/reset-password — unknown account / invalid grant → 400

[Request reference](02-ALL-REQUESTS.md#request-06-05)

<a id="example-0082"></a>

### 06.05 / capture 1 — HTTP 400

**Postman example name:** [SAFE] POST /auth/reset-password — unknown account / invalid grant → 400

**Captured status:** `400 Bad Request`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:02:49 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "3"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"postman-unknown-account@example.invalid\",\n    \"token\": \"<redacted>\",\n    \"password\": \"<redacted>\",\n    \"password_confirmation\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/reset-password",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "reset-password"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "رمز استعادة كلمة المرور غير صحيح أو منتهي الصلاحية.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-06-06"></a>

## 06.06 — [OTP] 06.06 POST /auth/forgot-password — unknown identifier: same 200 as a real account → 200

[Request reference](02-ALL-REQUESTS.md#request-06-06)

<a id="example-0083"></a>

### 06.06 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/forgot-password — unknown identifier: same 200 as a real account → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 12:44:50 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "3"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "2"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"postman-unknown-{{run_id}}@example.invalid\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/forgot-password",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "forgot-password"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "إذا كان حسابك موجودًا، فقد تم إرسال رمز التحقق.",
    "data": {
        "expires_in": 300,
        "resend_after_seconds": 120
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.expires_in | integer seconds | OTP lifetime للـ legacy issuance؛ مش صلاحية الـ session. | countdown؛ قارن otp_expires_in_seconds لو موجود. |
| data.resend_after_seconds | integer seconds | الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |

<a id="responses-06-07"></a>

## 06.07 — [OTP] 06.07 POST /auth/forgot-password — same identifier again: OTP cooldown → 429

[Request reference](02-ALL-REQUESTS.md#request-06-07)

<a id="example-0084"></a>

### 06.07 / capture 1 — HTTP 429

**Postman example name:** [OTP] POST /auth/forgot-password — same identifier again: OTP cooldown → 429

**Captured status:** `429 Too Many Requests`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 12:34:32 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "3"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "1"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"postman-unknown-{{run_id}}@example.invalid\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/forgot-password",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "forgot-password"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يرجى الانتظار قبل طلب رمز تحقق جديد.",
    "errors": {
        "retry_after_seconds": 108
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.retry_after_seconds | integer seconds | الانتظار المتبقي المعلن، لما يكون معروف. | countdown deadline في memory؛ لا auto OTP/resend. |

<a id="responses-06-08"></a>

## 06.08 — [OTP] 06.08 POST /auth/forgot-password — real account: OTP e-mailed (read it from the mail log) → 200

[Request reference](02-ALL-REQUESTS.md#request-06-08)

<a id="example-0085"></a>

### 06.08 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/forgot-password — real account: OTP e-mailed (read it from the mail log) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 12:45:16 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "3"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "1"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{admin_identifier}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/forgot-password",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "forgot-password"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "إذا كان حسابك موجودًا، فقد تم إرسال رمز التحقق.",
    "data": {
        "expires_in": 300,
        "resend_after_seconds": 120
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.expires_in | integer seconds | OTP lifetime للـ legacy issuance؛ مش صلاحية الـ session. | countdown؛ قارن otp_expires_in_seconds لو موجود. |
| data.resend_after_seconds | integer seconds | الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |

<a id="responses-06-09"></a>

## 06.09 — [OTP] 06.09 POST /auth/verify-otp — wrong code (uses one of 5 attempts) → 400

[Request reference](02-ALL-REQUESTS.md#request-06-09)

<a id="example-0086"></a>

### 06.09 / capture 1 — HTTP 400

**Postman example name:** [OTP] POST /auth/verify-otp — wrong code (uses one of 5 attempts) → 400

**Captured status:** `400 Bad Request`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 12:34:42 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{admin_identifier}}\",\n    \"otp\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/verify-otp",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "verify-otp"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "رمز التحقق غير صحيح أو منتهي الصلاحية.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-06-10"></a>

## 06.10 — [OTP] 06.10 POST /auth/verify-otp — MANUAL: code from the mail in {{otp}} → 200

[Request reference](02-ALL-REQUESTS.md#request-06-10)

<a id="example-0087"></a>

### 06.10 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/verify-otp — MANUAL: code from the mail in {{otp}} → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 12:45:40 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{admin_identifier}}\",\n    \"otp\": \"{{otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/verify-otp",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "verify-otp"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم التحقق من الرمز بنجاح.",
    "data": {
        "token": "<redacted>",
        "reset_grant_expires_in_seconds": 600
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.token | string opaque grant | single-use password-reset grant؛ مش credential. | memory فقط؛ body token في reset-password مع identifier. |
| data.reset_grant_expires_in_seconds | integer seconds | الباقي في reset grant أحادي الاستخدام. | deadline في reset form؛ لا cookie/login. |

<a id="responses-06-11"></a>

## 06.11 — [OTP] 06.11 POST /auth/reset-password — unconfirmed password with the real grant (grant kept) → 422

[Request reference](02-ALL-REQUESTS.md#request-06-11)

<a id="example-0088"></a>

### 06.11 / capture 1 — HTTP 422

**Postman example name:** [OTP] POST /auth/reset-password — unconfirmed password with the real grant (grant kept) → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 12:45:55 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{admin_identifier}}\",\n    \"token\": \"{{reset_token}}\",\n    \"password\": \"{{admin_password}}\",\n    \"password_confirmation\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/reset-password",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "reset-password"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "password": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.password | string | رسائل validation الخاصة بـ password؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-06-12"></a>

## 06.12 — [OTP] 06.12 POST /auth/reset-password — reset to the SAME password (revokes every token) → 200

[Request reference](02-ALL-REQUESTS.md#request-06-12)

<a id="example-0089"></a>

### 06.12 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/reset-password — reset to the SAME password (revokes every token) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 12:46:06 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "3"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{admin_identifier}}\",\n    \"token\": \"{{reset_token}}\",\n    \"password\": \"{{admin_password}}\",\n    \"password_confirmation\": \"{{admin_password}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/reset-password",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "reset-password"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تمت استعادة كلمة المرور بنجاح.",
    "data": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |

<a id="responses-06-13"></a>

## 06.13 — [OTP] 06.13 POST /auth/reset-password — grant is single-use → 400

[Request reference](02-ALL-REQUESTS.md#request-06-13)

<a id="example-0090"></a>

### 06.13 / capture 1 — HTTP 400

**Postman example name:** [OTP] POST /auth/reset-password — grant is single-use → 400

**Captured status:** `400 Bad Request`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 12:46:20 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "2"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{admin_identifier}}\",\n    \"token\": \"{{reset_token}}\",\n    \"password\": \"{{admin_password}}\",\n    \"password_confirmation\": \"{{admin_password}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/reset-password",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "reset-password"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "رمز استعادة كلمة المرور غير صحيح أو منتهي الصلاحية.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-06-14"></a>

## 06.14 — 06.14 GET /auth/me — old access token revoked by the reset → 401

[Request reference](02-ALL-REQUESTS.md#request-06-14)

<a id="example-0091"></a>

### 06.14 / capture 1 — HTTP 401

**Postman example name:** GET /auth/me — old access token revoked by the reset → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 12:46:40 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/me?postman_step=after-reset",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "me"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "after-reset"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-06-15"></a>

## 06.15 — [OTP] 06.15 POST /auth/login — log in again after the reset — password step (Email OTP mailed) → 200

[Request reference](02-ALL-REQUESTS.md#request-06-15)

<a id="example-0092"></a>

### 06.15 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/login — log in again after the reset — password step (Email OTP mailed) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 12:46:50 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{admin_identifier}}\",\n    \"password\": \"{{admin_password}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login?postman_step=otp-relogin",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "otp-relogin"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إرسال رمز التحقق إلى بريدك الإلكتروني.",
    "data": {
        "otp_required": true,
        "otp_token": "<redacted>",
        "otp_token_expires_in": 300,
        "otp_expires_in": 300,
        "resend_after_seconds": 120,
        "masked_email": "x***@example.invalid"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.otp_required | boolean | password اتقبل؛ OTP لسه مطلوب؛ ده مش login كامل. | انتقل pending screen؛ ماتفتحش protected UI. |
| data.otp_token | string (64 generated characters) | سر تحدّي Bearer login؛ مش access ولا reset grant. | memory pending فقط، body otp_token في verify/resend؛ never Authorization/logging. |
| data.otp_token_expires_in | integer seconds | code lifetime المعلنة للـ Bearer challenge وقت issuance؛ مفيش hard token-expiry مستقلة في model. | UI hint، مش access expiry؛ expired code قد يرجع 422 ويسمح resend حسب binding/limits؛ راجع Architecture. |
| data.otp_expires_in | integer seconds | الوقت لحد انتهاء كود login/step-up (من issuance أو timers). | deadline في UI؛ 0 يعني resend/restart حسب الحالة، مش bypass. |
| data.resend_after_seconds | integer seconds | الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |
| data.masked_email | string | عنوان مموّه للعرض؛ مكان الإرسال الفعلي يتحدد server-side. | UI مؤقتة؛ في النسخة المشتركة x***@example.invalid. |

<a id="responses-06-16"></a>

## 06.16 — [OTP] 06.16 POST /auth/login/verify — log in again after the reset — email OTP step (token pair) → 200

[Request reference](02-ALL-REQUESTS.md#request-06-16)

<a id="example-0093"></a>

### 06.16 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/login/verify — log in again after the reset — email OTP step (token pair) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 16:29:31 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp_token\": \"{{otp_token}}\",\n    \"code\": \"{{dyn_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login/verify?postman_step=otp-relogin",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login",
      "verify"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "otp-relogin"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تسجيل الدخول بنجاح.",
    "data": {
        "access_token": "<redacted>",
        "remember_token": "<redacted>",
        "user": {
            "id": 0,
            "name": "<redacted-name>",
            "email": "<redacted-email>",
            "phone": "<redacted-phone>",
            "created_at": "2000-01-01T00:00:00.000000Z"
        }
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.access_token | string opaque Sanctum token | credential بصلاحية access؛ مش JWT وماتتحلّلوش لتوقيت. | Flutter OS secure storage ضمن pair؛ React SPA لا يخزّنه ولا يستخدمه. |
| data.remember_token | string opaque Sanctum token | اسم الـ API للـ refresh-ability token؛ مش users.remember_token ولا SPA remember flag. | secure pair؛ Authorization للـ refresh فقط؛ replace atomically عند rotation. |
| data.user | object | AdminResource: id,name,email,phone,created_at؛ لا password/tokens داخل user. | profile في memory/محلي آمن حسب المنصة؛ user وحده مش credential. |
| data.user.id | integer | معرّف الحساب؛ نسخة المشاركة تستخدم synthetic0 للخصوصية. | UI identity، مش permission claim. |
| data.user.name | string | اسم Admin؛ اتعمله redaction في captures المشتركة. | display only، ممنوع logs غير لازمة. |
| data.user.email | string | الـ email الفعلي في الرد الحي؛ sanitized هنا. | اعرضه؛ بعد email change/login استخدم القيمة الجديدة الصحيحة. |
| data.user.phone | string | رقم الحساب كما هو؛ users.phone غير nullable؛ احتفظ بالـ leading zeros و+. | لا normalization تلقائي أو telemetry. |
| data.user.created_at | ISO timestamp | وقت إنشاء الحساب؛ في النسخة المشتركة synthetic2000-01-01. | display فقط؛ مش session-issued-at. |

<a id="responses-07-01"></a>

## 07.01 — [SAFE] 07.01 POST /auth/change-password — short + unconfirmed new password → 422

[Request reference](02-ALL-REQUESTS.md#request-07-01)

<a id="example-0094"></a>

### 07.01 / capture 1 — HTTP 422

**Postman example name:** [SAFE] POST /auth/change-password — short + unconfirmed new password → 422 · captured from the Laravel test stack (not Postman) — recapture to confirm

**Captured status:** `422 Unprocessable Entity`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/change-password",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-password"
    ]
  },
  "body": {
    "mode": "raw",
    "raw": "{\n    \"current_password\": \"<redacted>\",\n    \"password\": \"<redacted>\",\n    \"password_confirmation\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "password": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.password | string | رسائل validation الخاصة بـ password؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-07-02"></a>

## 07.02 — [SAFE] 07.02 POST /auth/change-password — wrong current password (nothing changes, no revocation) → 422

[Request reference](02-ALL-REQUESTS.md#request-07-02)

<a id="example-0095"></a>

### 07.02 / capture 1 — HTTP 422

**Postman example name:** [SAFE] POST /auth/change-password — wrong current password (nothing changes, no revocation) → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 12:28:18 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"current_password\": \"<redacted>\",\n    \"password\": \"<redacted>\",\n    \"password_confirmation\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/change-password",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-password"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "current_password": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.current_password | string | رسائل validation الخاصة بـ current_password؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-07-03"></a>

## 07.03 — [SAFE] 07.03 POST /auth/change-password — no token → 401

[Request reference](02-ALL-REQUESTS.md#request-07-03)

<a id="example-0096"></a>

### 07.03 / capture 1 — HTTP 401

**Postman example name:** [SAFE] POST /auth/change-password — no token → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 12:28:26 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/change-password",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-password"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-07-04"></a>

## 07.04 — [SAFE] 07.04 POST /auth/change-email — invalid + unconfirmed new_email (validation runs before any OTP) → 422

[Request reference](02-ALL-REQUESTS.md#request-07-04)

<a id="example-0097"></a>

### 07.04 / capture 1 — HTTP 422

**Postman example name:** [SAFE] POST /auth/change-email — invalid + unconfirmed new_email (validation runs before any OTP) → 422 · captured from the Laravel test stack (not Postman) — recapture to confirm

**Captured status:** `422 Unprocessable Entity`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/change-email",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-email"
    ]
  },
  "body": {
    "mode": "raw",
    "raw": "{\n    \"current_password\": \"<redacted>\",\n    \"new_email\": \"<redacted-email>\",\n    \"new_email_confirmation\": \"<redacted-email>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "new_email": "<redacted-email>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.new_email | string | رسائل validation الخاصة بـ new_email؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-07-05"></a>

## 07.05 — [SAFE] 07.05 POST /auth/change-email — wrong current password (checked before the OTP is issued) → 422

[Request reference](02-ALL-REQUESTS.md#request-07-05)

<a id="example-0098"></a>

### 07.05 / capture 1 — HTTP 422

**Postman example name:** [SAFE] POST /auth/change-email — wrong current password (checked before the OTP is issued) → 422 · captured from the Laravel test stack (not Postman) — recapture to confirm

**Captured status:** `422 Unprocessable Entity`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/change-email",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-email"
    ]
  },
  "body": {
    "mode": "raw",
    "raw": "{\n    \"current_password\": \"<redacted>\",\n    \"new_email\": \"<redacted-email>\",\n    \"new_email_confirmation\": \"<redacted-email>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "current_password": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.current_password | string | رسائل validation الخاصة بـ current_password؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-07-06"></a>

## 07.06 — [SAFE] 07.06 POST /auth/change-email — refresh token → 403

[Request reference](02-ALL-REQUESTS.md#request-07-06)

<a id="example-0099"></a>

### 07.06 / capture 1 — HTTP 403

**Postman example name:** [SAFE] POST /auth/change-email — refresh token → 403 · captured from the Laravel test stack (not Postman) — recapture to confirm

**Captured status:** `403 Forbidden`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/change-email",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-email"
    ]
  },
  "body": {
    "mode": "raw",
    "raw": "{}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "ليس لديك صلاحية لتنفيذ هذا الإجراء.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-07-07"></a>

## 07.07 — [SAFE] 07.07 POST /auth/change-email/verify — otp with the wrong length → 422

[Request reference](02-ALL-REQUESTS.md#request-07-07)

<a id="example-0100"></a>

### 07.07 / capture 1 — HTTP 422

**Postman example name:** [SAFE] POST /auth/change-email/verify — otp with the wrong length → 422 · captured from the Laravel test stack (not Postman) — recapture to confirm

**Captured status:** `422 Unprocessable Entity`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/change-email/verify",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-email",
      "verify"
    ]
  },
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "otp": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.otp | string | رسائل validation الخاصة بـ otp؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-07-08"></a>

## 07.08 — [SAFE] 07.08 POST /auth/change-phone — phone with spaces / Arabic digits + unconfirmed → 422

[Request reference](02-ALL-REQUESTS.md#request-07-08)

<a id="example-0101"></a>

### 07.08 / capture 1 — HTTP 422

**Postman example name:** [SAFE] POST /auth/change-phone — phone with spaces / Arabic digits + unconfirmed → 422 · captured from the Laravel test stack (not Postman) — recapture to confirm

**Captured status:** `422 Unprocessable Entity`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/change-phone",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-phone"
    ]
  },
  "body": {
    "mode": "raw",
    "raw": "{\n    \"current_password\": \"<redacted>\",\n    \"new_phone\": \"<redacted-phone>\",\n    \"new_phone_confirmation\": \"<redacted-phone>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "new_phone": "<redacted-phone>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.new_phone | string | رسائل validation الخاصة بـ new_phone؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-07-09"></a>

## 07.09 — [SAFE] 07.09 POST /auth/change-phone — wrong current password → 422

[Request reference](02-ALL-REQUESTS.md#request-07-09)

<a id="example-0102"></a>

### 07.09 / capture 1 — HTTP 422

**Postman example name:** [SAFE] POST /auth/change-phone — wrong current password → 422 · captured from the Laravel test stack (not Postman) — recapture to confirm

**Captured status:** `422 Unprocessable Entity`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/change-phone",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-phone"
    ]
  },
  "body": {
    "mode": "raw",
    "raw": "{\n    \"current_password\": \"<redacted>\",\n    \"new_phone\": \"<redacted-phone>\",\n    \"new_phone_confirmation\": \"<redacted-phone>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "current_password": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.current_password | string | رسائل validation الخاصة بـ current_password؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-07-10"></a>

## 07.10 — [SAFE] 07.10 POST /auth/change-phone/verify — otp missing → 422

[Request reference](02-ALL-REQUESTS.md#request-07-10)

<a id="example-0103"></a>

### 07.10 / capture 1 — HTTP 422

**Postman example name:** [SAFE] POST /auth/change-phone/verify — otp missing → 422 · captured from the Laravel test stack (not Postman) — recapture to confirm

**Captured status:** `422 Unprocessable Entity`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/change-phone/verify",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-phone",
      "verify"
    ]
  },
  "body": {
    "mode": "raw",
    "raw": "{}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "otp": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.otp | string | رسائل validation الخاصة بـ otp؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-07-11"></a>

## 07.11 — [OTP] 07.11 POST /auth/change-email/verify — verify without a pending change → 400

[Request reference](02-ALL-REQUESTS.md#request-07-11)

<a id="example-0104"></a>

### 07.11 / capture 1 — HTTP 400

**Postman example name:** [OTP] POST /auth/change-email/verify — verify without a pending change → 400 · captured from the Laravel test stack (not Postman) — recapture to confirm

**Captured status:** `400 Bad Request`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/change-email/verify",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-email",
      "verify"
    ]
  },
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "لم يتم العثور على طلب تغيير البريد الإلكتروني أو أنه قد انتهت صلاحيته.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-07-12"></a>

## 07.12 — [OTP] 07.12 POST /auth/change-email — new e-mail equal to the current one → 422

[Request reference](02-ALL-REQUESTS.md#request-07-12)

<a id="example-0105"></a>

### 07.12 / capture 1 — HTTP 422

**Postman example name:** [OTP] POST /auth/change-email — new e-mail equal to the current one → 422 · captured from the Laravel test stack (not Postman) — recapture to confirm

**Captured status:** `422 Unprocessable Entity`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/change-email",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-email"
    ]
  },
  "body": {
    "mode": "raw",
    "raw": "{\n    \"current_password\": \"{{admin_password}}\",\n    \"new_email\": \"{{admin_email}}\",\n    \"new_email_confirmation\": \"{{admin_email}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "new_email": "<redacted-email>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.new_email | string | رسائل validation الخاصة بـ new_email؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-07-13"></a>

## 07.13 — [OTP] 07.13 POST /auth/change-email — start: OTP to the NEW e-mail → 200

[Request reference](02-ALL-REQUESTS.md#request-07-13)

<a id="example-0106"></a>

### 07.13 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/change-email — start: OTP to the NEW e-mail → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 16:34:28 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"current_password\": \"{{admin_password}}\",\n    \"new_email\": \"{{new_email}}\",\n    \"new_email_confirmation\": \"{{new_email}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/change-email",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-email"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إرسال رمز التحقق.",
    "data": {
        "verification_required": true,
        "expires_in": 300,
        "otp_expires_in_seconds": 300,
        "resend_after_seconds": 120
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.verification_required | boolean | تم بدء pending email/phone change؛ التغيير لسه ماتطبقش. | verification screen مع target مؤقت. |
| data.expires_in | integer seconds | OTP lifetime للـ legacy issuance؛ مش صلاحية الـ session. | countdown؛ قارن otp_expires_in_seconds لو موجود. |
| data.otp_expires_in_seconds | integer seconds | الباقي الفعلي لكود email/phone change. | deadline في verification UI. |
| data.resend_after_seconds | integer seconds | الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |

<a id="responses-07-14"></a>

## 07.14 — [OTP] 07.14 POST /auth/change-email — resend inside the cooldown → 429

[Request reference](02-ALL-REQUESTS.md#request-07-14)

<a id="example-0107"></a>

### 07.14 / capture 1 — HTTP 429

**Postman example name:** [OTP] POST /auth/change-email — resend inside the cooldown → 429

**Captured status:** `429 Too Many Requests`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 16:34:35 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"current_password\": \"{{admin_password}}\",\n    \"new_email\": \"{{new_email}}\",\n    \"new_email_confirmation\": \"{{new_email}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/change-email",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-email"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يرجى الانتظار قبل طلب رمز تحقق جديد.",
    "errors": {
        "retry_after_seconds": 113
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.retry_after_seconds | integer seconds | الانتظار المتبقي المعلن، لما يكون معروف. | countdown deadline في memory؛ لا auto OTP/resend. |

<a id="responses-07-15"></a>

## 07.15 — [OTP] 07.15 POST /auth/change-email/verify — wrong code → 400

[Request reference](02-ALL-REQUESTS.md#request-07-15)

<a id="example-0108"></a>

### 07.15 / capture 1 — HTTP 400

**Postman example name:** [OTP] POST /auth/change-email/verify — wrong code → 400

**Captured status:** `400 Bad Request`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 16:34:40 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/change-email/verify",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-email",
      "verify"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "رمز التحقق غير صحيح أو منتهي الصلاحية.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-07-16"></a>

## 07.16 — [OTP] 07.16 POST /auth/change-email/verify — MANUAL: code from the new mailbox in {{otp}} → 200

[Request reference](02-ALL-REQUESTS.md#request-07-16)

<a id="example-0109"></a>

### 07.16 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/change-email/verify — MANUAL: code from the new mailbox in {{otp}} → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 16:35:00 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp\": \"{{dyn_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/change-email/verify",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-email",
      "verify"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تحديث البيانات بنجاح.",
    "data": {
        "reauthentication_required": true
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.reauthentication_required | boolean | التغيير اتطبق وكل sessions/tokens اتلغت. | clear local auth، ثم login جديد؛ لا token refresh. |

<a id="responses-07-17"></a>

## 07.17 — [OTP] 07.17 POST /auth/login — log in with the NEW e-mail — password step (Email OTP mailed) → 200

[Request reference](02-ALL-REQUESTS.md#request-07-17)

<a id="example-0110"></a>

### 07.17 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/login — log in with the NEW e-mail — password step (Email OTP mailed) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 16:35:30 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{new_email}}\",\n    \"password\": \"{{admin_password}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login?postman_step=otp-relogin",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "otp-relogin"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إرسال رمز التحقق إلى بريدك الإلكتروني.",
    "data": {
        "otp_required": true,
        "otp_token": "<redacted>",
        "otp_token_expires_in": 300,
        "otp_expires_in": 300,
        "resend_after_seconds": 120,
        "masked_email": "x***@example.invalid"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.otp_required | boolean | password اتقبل؛ OTP لسه مطلوب؛ ده مش login كامل. | انتقل pending screen؛ ماتفتحش protected UI. |
| data.otp_token | string (64 generated characters) | سر تحدّي Bearer login؛ مش access ولا reset grant. | memory pending فقط، body otp_token في verify/resend؛ never Authorization/logging. |
| data.otp_token_expires_in | integer seconds | code lifetime المعلنة للـ Bearer challenge وقت issuance؛ مفيش hard token-expiry مستقلة في model. | UI hint، مش access expiry؛ expired code قد يرجع 422 ويسمح resend حسب binding/limits؛ راجع Architecture. |
| data.otp_expires_in | integer seconds | الوقت لحد انتهاء كود login/step-up (من issuance أو timers). | deadline في UI؛ 0 يعني resend/restart حسب الحالة، مش bypass. |
| data.resend_after_seconds | integer seconds | الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |
| data.masked_email | string | عنوان مموّه للعرض؛ مكان الإرسال الفعلي يتحدد server-side. | UI مؤقتة؛ في النسخة المشتركة x***@example.invalid. |

<a id="responses-07-18"></a>

## 07.18 — [OTP] 07.18 POST /auth/login/verify — log in with the NEW e-mail — email OTP step (token pair) → 200

[Request reference](02-ALL-REQUESTS.md#request-07-18)

<a id="example-0111"></a>

### 07.18 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/login/verify — log in with the NEW e-mail — email OTP step (token pair) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 16:35:50 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp_token\": \"{{otp_token}}\",\n    \"code\": \"{{dyn_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login/verify?postman_step=otp-relogin",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login",
      "verify"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "otp-relogin"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تسجيل الدخول بنجاح.",
    "data": {
        "access_token": "<redacted>",
        "remember_token": "<redacted>",
        "user": {
            "id": 0,
            "name": "<redacted-name>",
            "email": "<redacted-email>",
            "phone": "<redacted-phone>",
            "created_at": "2000-01-01T00:00:00.000000Z"
        }
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.access_token | string opaque Sanctum token | credential بصلاحية access؛ مش JWT وماتتحلّلوش لتوقيت. | Flutter OS secure storage ضمن pair؛ React SPA لا يخزّنه ولا يستخدمه. |
| data.remember_token | string opaque Sanctum token | اسم الـ API للـ refresh-ability token؛ مش users.remember_token ولا SPA remember flag. | secure pair؛ Authorization للـ refresh فقط؛ replace atomically عند rotation. |
| data.user | object | AdminResource: id,name,email,phone,created_at؛ لا password/tokens داخل user. | profile في memory/محلي آمن حسب المنصة؛ user وحده مش credential. |
| data.user.id | integer | معرّف الحساب؛ نسخة المشاركة تستخدم synthetic0 للخصوصية. | UI identity، مش permission claim. |
| data.user.name | string | اسم Admin؛ اتعمله redaction في captures المشتركة. | display only، ممنوع logs غير لازمة. |
| data.user.email | string | الـ email الفعلي في الرد الحي؛ sanitized هنا. | اعرضه؛ بعد email change/login استخدم القيمة الجديدة الصحيحة. |
| data.user.phone | string | رقم الحساب كما هو؛ users.phone غير nullable؛ احتفظ بالـ leading zeros و+. | لا normalization تلقائي أو telemetry. |
| data.user.created_at | ISO timestamp | وقت إنشاء الحساب؛ في النسخة المشتركة synthetic2000-01-01. | display فقط؛ مش session-issued-at. |

<a id="responses-07-19"></a>

## 07.19 — [OTP] 07.19 POST /auth/change-email — REVERT (after the 120 s cooldown): back to the original e-mail → 200

[Request reference](02-ALL-REQUESTS.md#request-07-19)

<a id="example-0112"></a>

### 07.19 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/change-email — REVERT (after the 120 s cooldown): back to the original e-mail → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 17:06:06 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"current_password\": \"{{admin_password}}\",\n    \"new_email\": \"{{admin_email}}\",\n    \"new_email_confirmation\": \"{{admin_email}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/change-email",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-email"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إرسال رمز التحقق.",
    "data": {
        "verification_required": true,
        "expires_in": 300,
        "otp_expires_in_seconds": 300,
        "resend_after_seconds": 120
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.verification_required | boolean | تم بدء pending email/phone change؛ التغيير لسه ماتطبقش. | verification screen مع target مؤقت. |
| data.expires_in | integer seconds | OTP lifetime للـ legacy issuance؛ مش صلاحية الـ session. | countdown؛ قارن otp_expires_in_seconds لو موجود. |
| data.otp_expires_in_seconds | integer seconds | الباقي الفعلي لكود email/phone change. | deadline في verification UI. |
| data.resend_after_seconds | integer seconds | الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |

<a id="responses-07-20"></a>

## 07.20 — [OTP] 07.20 POST /auth/change-email/verify — REVERT MANUAL: code in {{otp}} → 200

[Request reference](02-ALL-REQUESTS.md#request-07-20)

<a id="example-0113"></a>

### 07.20 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/change-email/verify — REVERT MANUAL: code in {{otp}} → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 17:06:46 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp\": \"{{dyn_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/change-email/verify",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-email",
      "verify"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تحديث البيانات بنجاح.",
    "data": {
        "reauthentication_required": true
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.reauthentication_required | boolean | التغيير اتطبق وكل sessions/tokens اتلغت. | clear local auth، ثم login جديد؛ لا token refresh. |

<a id="responses-07-21"></a>

## 07.21 — [OTP] 07.21 POST /auth/login — log in again (original identifier) — password step (Email OTP mailed) → 200

[Request reference](02-ALL-REQUESTS.md#request-07-21)

<a id="example-0114"></a>

### 07.21 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/login — log in again (original identifier) — password step (Email OTP mailed) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 17:07:02 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{admin_identifier}}\",\n    \"password\": \"{{admin_password}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login?postman_step=otp-relogin",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "otp-relogin"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إرسال رمز التحقق إلى بريدك الإلكتروني.",
    "data": {
        "otp_required": true,
        "otp_token": "<redacted>",
        "otp_token_expires_in": 300,
        "otp_expires_in": 300,
        "resend_after_seconds": 120,
        "masked_email": "x***@example.invalid"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.otp_required | boolean | password اتقبل؛ OTP لسه مطلوب؛ ده مش login كامل. | انتقل pending screen؛ ماتفتحش protected UI. |
| data.otp_token | string (64 generated characters) | سر تحدّي Bearer login؛ مش access ولا reset grant. | memory pending فقط، body otp_token في verify/resend؛ never Authorization/logging. |
| data.otp_token_expires_in | integer seconds | code lifetime المعلنة للـ Bearer challenge وقت issuance؛ مفيش hard token-expiry مستقلة في model. | UI hint، مش access expiry؛ expired code قد يرجع 422 ويسمح resend حسب binding/limits؛ راجع Architecture. |
| data.otp_expires_in | integer seconds | الوقت لحد انتهاء كود login/step-up (من issuance أو timers). | deadline في UI؛ 0 يعني resend/restart حسب الحالة، مش bypass. |
| data.resend_after_seconds | integer seconds | الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |
| data.masked_email | string | عنوان مموّه للعرض؛ مكان الإرسال الفعلي يتحدد server-side. | UI مؤقتة؛ في النسخة المشتركة x***@example.invalid. |

<a id="responses-07-22"></a>

## 07.22 — [OTP] 07.22 POST /auth/login/verify — log in again (original identifier) — email OTP step (token pair) → 200

[Request reference](02-ALL-REQUESTS.md#request-07-22)

<a id="example-0115"></a>

### 07.22 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/login/verify — log in again (original identifier) — email OTP step (token pair) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 17:07:25 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp_token\": \"{{otp_token}}\",\n    \"code\": \"{{dyn_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login/verify?postman_step=otp-relogin",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login",
      "verify"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "otp-relogin"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تسجيل الدخول بنجاح.",
    "data": {
        "access_token": "<redacted>",
        "remember_token": "<redacted>",
        "user": {
            "id": 0,
            "name": "<redacted-name>",
            "email": "<redacted-email>",
            "phone": "<redacted-phone>",
            "created_at": "2000-01-01T00:00:00.000000Z"
        }
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.access_token | string opaque Sanctum token | credential بصلاحية access؛ مش JWT وماتتحلّلوش لتوقيت. | Flutter OS secure storage ضمن pair؛ React SPA لا يخزّنه ولا يستخدمه. |
| data.remember_token | string opaque Sanctum token | اسم الـ API للـ refresh-ability token؛ مش users.remember_token ولا SPA remember flag. | secure pair؛ Authorization للـ refresh فقط؛ replace atomically عند rotation. |
| data.user | object | AdminResource: id,name,email,phone,created_at؛ لا password/tokens داخل user. | profile في memory/محلي آمن حسب المنصة؛ user وحده مش credential. |
| data.user.id | integer | معرّف الحساب؛ نسخة المشاركة تستخدم synthetic0 للخصوصية. | UI identity، مش permission claim. |
| data.user.name | string | اسم Admin؛ اتعمله redaction في captures المشتركة. | display only، ممنوع logs غير لازمة. |
| data.user.email | string | الـ email الفعلي في الرد الحي؛ sanitized هنا. | اعرضه؛ بعد email change/login استخدم القيمة الجديدة الصحيحة. |
| data.user.phone | string | رقم الحساب كما هو؛ users.phone غير nullable؛ احتفظ بالـ leading zeros و+. | لا normalization تلقائي أو telemetry. |
| data.user.created_at | ISO timestamp | وقت إنشاء الحساب؛ في النسخة المشتركة synthetic2000-01-01. | display فقط؛ مش session-issued-at. |

<a id="responses-07-23"></a>

## 07.23 — [OTP] 07.23 POST /auth/change-phone/verify — verify without a pending change → 400

[Request reference](02-ALL-REQUESTS.md#request-07-23)

<a id="example-0116"></a>

### 07.23 / capture 1 — HTTP 400

**Postman example name:** [OTP] POST /auth/change-phone/verify — verify without a pending change → 400 · captured from the Laravel test stack (not Postman) — recapture to confirm

**Captured status:** `400 Bad Request`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/change-phone/verify",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-phone",
      "verify"
    ]
  },
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "لم يتم العثور على طلب تغيير رقم الهاتف أو أنه قد انتهت صلاحيته.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-07-24"></a>

## 07.24 — [OTP] 07.24 POST /auth/change-phone — new phone equal to the current one → 422

[Request reference](02-ALL-REQUESTS.md#request-07-24)

<a id="example-0117"></a>

### 07.24 / capture 1 — HTTP 422

**Postman example name:** [OTP] POST /auth/change-phone — new phone equal to the current one → 422 · captured from the Laravel test stack (not Postman) — recapture to confirm

**Captured status:** `422 Unprocessable Entity`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/change-phone",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-phone"
    ]
  },
  "body": {
    "mode": "raw",
    "raw": "{\n    \"current_password\": \"{{admin_password}}\",\n    \"new_phone\": \"{{admin_phone}}\",\n    \"new_phone_confirmation\": \"{{admin_phone}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "new_phone": "<redacted-phone>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.new_phone | string | رسائل validation الخاصة بـ new_phone؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="example-0118"></a>

### 07.24 / capture 2 — HTTP 422

**Postman example name:** [OTP] POST /auth/change-phone — new phone equal to the current one → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 17:07:59 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"current_password\": \"{{admin_password}}\",\n    \"new_phone\": \"{{admin_phone}}\",\n    \"new_phone_confirmation\": \"{{admin_phone}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/change-phone",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-phone"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "new_phone": "<redacted-phone>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.new_phone | string | رسائل validation الخاصة بـ new_phone؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-07-25"></a>

## 07.25 — [OTP] 07.25 POST /auth/change-phone — start: OTP to the CURRENT e-mail → 200

[Request reference](02-ALL-REQUESTS.md#request-07-25)

<a id="example-0119"></a>

### 07.25 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/change-phone — start: OTP to the CURRENT e-mail → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 17:09:22 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"current_password\": \"{{admin_password}}\",\n    \"new_phone\": \"{{new_phone}}\",\n    \"new_phone_confirmation\": \"{{new_phone}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/change-phone",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-phone"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إرسال رمز التحقق.",
    "data": {
        "verification_required": true,
        "expires_in": 300,
        "otp_expires_in_seconds": 300,
        "resend_after_seconds": 120
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.verification_required | boolean | تم بدء pending email/phone change؛ التغيير لسه ماتطبقش. | verification screen مع target مؤقت. |
| data.expires_in | integer seconds | OTP lifetime للـ legacy issuance؛ مش صلاحية الـ session. | countdown؛ قارن otp_expires_in_seconds لو موجود. |
| data.otp_expires_in_seconds | integer seconds | الباقي الفعلي لكود email/phone change. | deadline في verification UI. |
| data.resend_after_seconds | integer seconds | الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |

<a id="responses-07-26"></a>

## 07.26 — [OTP] 07.26 POST /auth/change-phone/verify — MANUAL: code in {{otp}} → 200

[Request reference](02-ALL-REQUESTS.md#request-07-26)

<a id="example-0120"></a>

### 07.26 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/change-phone/verify — MANUAL: code in {{otp}} → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 17:09:42 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp\": \"{{dyn_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/change-phone/verify",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-phone",
      "verify"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تحديث البيانات بنجاح.",
    "data": {
        "reauthentication_required": true
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.reauthentication_required | boolean | التغيير اتطبق وكل sessions/tokens اتلغت. | clear local auth، ثم login جديد؛ لا token refresh. |

<a id="responses-07-27"></a>

## 07.27 — [OTP] 07.27 POST /auth/login — log in after the phone change (identifier unchanged if it is the e-mail) — password step (Email OTP mailed) → 200

[Request reference](02-ALL-REQUESTS.md#request-07-27)

<a id="example-0121"></a>

### 07.27 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/login — log in after the phone change (identifier unchanged if it is the e-mail) — password step (Email OTP mailed) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 17:09:57 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{admin_email}}\",\n    \"password\": \"{{admin_password}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login?postman_step=otp-relogin",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "otp-relogin"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إرسال رمز التحقق إلى بريدك الإلكتروني.",
    "data": {
        "otp_required": true,
        "otp_token": "<redacted>",
        "otp_token_expires_in": 300,
        "otp_expires_in": 300,
        "resend_after_seconds": 120,
        "masked_email": "x***@example.invalid"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.otp_required | boolean | password اتقبل؛ OTP لسه مطلوب؛ ده مش login كامل. | انتقل pending screen؛ ماتفتحش protected UI. |
| data.otp_token | string (64 generated characters) | سر تحدّي Bearer login؛ مش access ولا reset grant. | memory pending فقط، body otp_token في verify/resend؛ never Authorization/logging. |
| data.otp_token_expires_in | integer seconds | code lifetime المعلنة للـ Bearer challenge وقت issuance؛ مفيش hard token-expiry مستقلة في model. | UI hint، مش access expiry؛ expired code قد يرجع 422 ويسمح resend حسب binding/limits؛ راجع Architecture. |
| data.otp_expires_in | integer seconds | الوقت لحد انتهاء كود login/step-up (من issuance أو timers). | deadline في UI؛ 0 يعني resend/restart حسب الحالة، مش bypass. |
| data.resend_after_seconds | integer seconds | الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |
| data.masked_email | string | عنوان مموّه للعرض؛ مكان الإرسال الفعلي يتحدد server-side. | UI مؤقتة؛ في النسخة المشتركة x***@example.invalid. |

<a id="responses-07-28"></a>

## 07.28 — [OTP] 07.28 POST /auth/login/verify — log in after the phone change (identifier unchanged if it is the e-mail) — email OTP step (token pair) → 200

[Request reference](02-ALL-REQUESTS.md#request-07-28)

<a id="example-0122"></a>

### 07.28 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/login/verify — log in after the phone change (identifier unchanged if it is the e-mail) — email OTP step (token pair) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 17:10:27 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp_token\": \"{{otp_token}}\",\n    \"code\": \"{{dyn_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login/verify?postman_step=otp-relogin",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login",
      "verify"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "otp-relogin"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تسجيل الدخول بنجاح.",
    "data": {
        "access_token": "<redacted>",
        "remember_token": "<redacted>",
        "user": {
            "id": 0,
            "name": "<redacted-name>",
            "email": "<redacted-email>",
            "phone": "<redacted-phone>",
            "created_at": "2000-01-01T00:00:00.000000Z"
        }
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.access_token | string opaque Sanctum token | credential بصلاحية access؛ مش JWT وماتتحلّلوش لتوقيت. | Flutter OS secure storage ضمن pair؛ React SPA لا يخزّنه ولا يستخدمه. |
| data.remember_token | string opaque Sanctum token | اسم الـ API للـ refresh-ability token؛ مش users.remember_token ولا SPA remember flag. | secure pair؛ Authorization للـ refresh فقط؛ replace atomically عند rotation. |
| data.user | object | AdminResource: id,name,email,phone,created_at؛ لا password/tokens داخل user. | profile في memory/محلي آمن حسب المنصة؛ user وحده مش credential. |
| data.user.id | integer | معرّف الحساب؛ نسخة المشاركة تستخدم synthetic0 للخصوصية. | UI identity، مش permission claim. |
| data.user.name | string | اسم Admin؛ اتعمله redaction في captures المشتركة. | display only، ممنوع logs غير لازمة. |
| data.user.email | string | الـ email الفعلي في الرد الحي؛ sanitized هنا. | اعرضه؛ بعد email change/login استخدم القيمة الجديدة الصحيحة. |
| data.user.phone | string | رقم الحساب كما هو؛ users.phone غير nullable؛ احتفظ بالـ leading zeros و+. | لا normalization تلقائي أو telemetry. |
| data.user.created_at | ISO timestamp | وقت إنشاء الحساب؛ في النسخة المشتركة synthetic2000-01-01. | display فقط؛ مش session-issued-at. |

<a id="responses-07-29"></a>

## 07.29 — [OTP] 07.29 POST /auth/change-phone — REVERT (after the 120 s cooldown): back to the original phone → 200

[Request reference](02-ALL-REQUESTS.md#request-07-29)

<a id="example-0123"></a>

### 07.29 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/change-phone — REVERT (after the 120 s cooldown): back to the original phone → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 19:09:03 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"current_password\": \"{{admin_password}}\",\n    \"new_phone\": \"{{admin_phone}}\",\n    \"new_phone_confirmation\": \"{{admin_phone}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/change-phone",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-phone"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إرسال رمز التحقق.",
    "data": {
        "verification_required": true,
        "expires_in": 300,
        "otp_expires_in_seconds": 300,
        "resend_after_seconds": 120
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.verification_required | boolean | تم بدء pending email/phone change؛ التغيير لسه ماتطبقش. | verification screen مع target مؤقت. |
| data.expires_in | integer seconds | OTP lifetime للـ legacy issuance؛ مش صلاحية الـ session. | countdown؛ قارن otp_expires_in_seconds لو موجود. |
| data.otp_expires_in_seconds | integer seconds | الباقي الفعلي لكود email/phone change. | deadline في verification UI. |
| data.resend_after_seconds | integer seconds | الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |

<a id="responses-07-30"></a>

## 07.30 — [OTP] 07.30 POST /auth/change-phone/verify — REVERT MANUAL: code in {{otp}} → 200

[Request reference](02-ALL-REQUESTS.md#request-07-30)

<a id="example-0124"></a>

### 07.30 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/change-phone/verify — REVERT MANUAL: code in {{otp}} → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 19:10:47 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp\": \"{{dyn_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/change-phone/verify",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "change-phone",
      "verify"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تحديث البيانات بنجاح.",
    "data": {
        "reauthentication_required": true
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.reauthentication_required | boolean | التغيير اتطبق وكل sessions/tokens اتلغت. | clear local auth، ثم login جديد؛ لا token refresh. |

<a id="responses-07-31"></a>

## 07.31 — [OTP] 07.31 POST /auth/login — final login — password step (Email OTP mailed) → 200

[Request reference](02-ALL-REQUESTS.md#request-07-31)

<a id="example-0125"></a>

### 07.31 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/login — final login — password step (Email OTP mailed) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 19:11:54 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{admin_identifier}}\",\n    \"password\": \"{{admin_password}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login?postman_step=otp-relogin",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "otp-relogin"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إرسال رمز التحقق إلى بريدك الإلكتروني.",
    "data": {
        "otp_required": true,
        "otp_token": "<redacted>",
        "otp_token_expires_in": 300,
        "otp_expires_in": 300,
        "resend_after_seconds": 120,
        "masked_email": "x***@example.invalid"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.otp_required | boolean | password اتقبل؛ OTP لسه مطلوب؛ ده مش login كامل. | انتقل pending screen؛ ماتفتحش protected UI. |
| data.otp_token | string (64 generated characters) | سر تحدّي Bearer login؛ مش access ولا reset grant. | memory pending فقط، body otp_token في verify/resend؛ never Authorization/logging. |
| data.otp_token_expires_in | integer seconds | code lifetime المعلنة للـ Bearer challenge وقت issuance؛ مفيش hard token-expiry مستقلة في model. | UI hint، مش access expiry؛ expired code قد يرجع 422 ويسمح resend حسب binding/limits؛ راجع Architecture. |
| data.otp_expires_in | integer seconds | الوقت لحد انتهاء كود login/step-up (من issuance أو timers). | deadline في UI؛ 0 يعني resend/restart حسب الحالة، مش bypass. |
| data.resend_after_seconds | integer seconds | الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |
| data.masked_email | string | عنوان مموّه للعرض؛ مكان الإرسال الفعلي يتحدد server-side. | UI مؤقتة؛ في النسخة المشتركة x***@example.invalid. |

<a id="responses-07-32"></a>

## 07.32 — [OTP] 07.32 POST /auth/login/verify — final login — email OTP step (token pair) → 200

[Request reference](02-ALL-REQUESTS.md#request-07-32)

<a id="example-0126"></a>

### 07.32 / capture 1 — HTTP 200

**Postman example name:** [OTP] POST /auth/login/verify — final login — email OTP step (token pair) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 19:13:15 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp_token\": \"{{otp_token}}\",\n    \"code\": \"{{dyn_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login/verify?postman_step=otp-relogin",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login",
      "verify"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "otp-relogin"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تسجيل الدخول بنجاح.",
    "data": {
        "access_token": "<redacted>",
        "remember_token": "<redacted>",
        "user": {
            "id": 0,
            "name": "<redacted-name>",
            "email": "<redacted-email>",
            "phone": "<redacted-phone>",
            "created_at": "2000-01-01T00:00:00.000000Z"
        }
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.access_token | string opaque Sanctum token | credential بصلاحية access؛ مش JWT وماتتحلّلوش لتوقيت. | Flutter OS secure storage ضمن pair؛ React SPA لا يخزّنه ولا يستخدمه. |
| data.remember_token | string opaque Sanctum token | اسم الـ API للـ refresh-ability token؛ مش users.remember_token ولا SPA remember flag. | secure pair؛ Authorization للـ refresh فقط؛ replace atomically عند rotation. |
| data.user | object | AdminResource: id,name,email,phone,created_at؛ لا password/tokens داخل user. | profile في memory/محلي آمن حسب المنصة؛ user وحده مش credential. |
| data.user.id | integer | معرّف الحساب؛ نسخة المشاركة تستخدم synthetic0 للخصوصية. | UI identity، مش permission claim. |
| data.user.name | string | اسم Admin؛ اتعمله redaction في captures المشتركة. | display only، ممنوع logs غير لازمة. |
| data.user.email | string | الـ email الفعلي في الرد الحي؛ sanitized هنا. | اعرضه؛ بعد email change/login استخدم القيمة الجديدة الصحيحة. |
| data.user.phone | string | رقم الحساب كما هو؛ users.phone غير nullable؛ احتفظ بالـ leading zeros و+. | لا normalization تلقائي أو telemetry. |
| data.user.created_at | ISO timestamp | وقت إنشاء الحساب؛ في النسخة المشتركة synthetic2000-01-01. | display فقط؛ مش session-issued-at. |

<a id="responses-08-01"></a>

## 08.01 — 08.01 GET /auth/csrf — CSRF bootstrap from the Admin origin (guest session) → 200

[Request reference](02-ALL-REQUESTS.md#request-08-01)

<a id="example-0127"></a>

### 08.01 / capture 1 — HTTP 200

**Postman example name:** GET /auth/csrf — CSRF bootstrap from the Admin origin (guest session) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:36:24 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "60"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "59"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/csrf",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "csrf"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إنشاء رمز الحماية.",
    "data": {
        "csrf_token": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.csrf_token | string (40 in current implementation) | CSRF سر مربوط بالـ browser session الحالي. | React memory فقط؛ X-CSRF-TOKEN للـ writes؛ Flutter native مش بيستخدمه. |

<a id="responses-08-02"></a>

## 08.02 — 08.02 GET /auth/csrf — no Origin header (not the SPA) → 403

[Request reference](02-ALL-REQUESTS.md#request-08-02)

<a id="example-0128"></a>

### 08.02 / capture 1 — HTTP 403

**Postman example name:** GET /auth/csrf — no Origin header (not the SPA) → 403

**Captured status:** `403 Forbidden`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:36:33 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "60"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "58"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/csrf",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "csrf"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "مصدر الطلب غير مسموح به.",
    "errors": {
        "code": "ORIGIN_NOT_ALLOWED"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-08-03"></a>

## 08.03 — 08.03 GET /auth/csrf — untrusted Origin → 403

[Request reference](02-ALL-REQUESTS.md#request-08-03)

<a id="example-0129"></a>

### 08.03 / capture 1 — HTTP 403

**Postman example name:** GET /auth/csrf — untrusted Origin → 403

**Captured status:** `403 Forbidden`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:36:37 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "60"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "57"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "https://evil.example.invalid"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/csrf",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "csrf"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "مصدر الطلب غير مسموح به.",
    "errors": {
        "code": "ORIGIN_NOT_ALLOWED"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-08-04"></a>

## 08.04 — 08.04 GET /auth/session — forged session cookie → 401

[Request reference](02-ALL-REQUESTS.md#request-08-04)

<a id="example-0130"></a>

### 08.04 / capture 1 — HTTP 401

**Postman example name:** GET /auth/session — forged session cookie → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:36:42 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "60"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "55"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/session?postman_case=forged-cookie",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session"
    ],
    "query": [
      {
        "key": "postman_case",
        "value": "forged-cookie"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {
        "code": "UNAUTHENTICATED"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-08-05"></a>

## 08.05 — [SPA] 08.05 POST /auth/session/login — no CSRF token → 419

[Request reference](02-ALL-REQUESTS.md#request-08-05)

<a id="example-0131"></a>

### 08.05 / capture 1 — HTTP 419

**Postman example name:** [SPA] POST /auth/session/login — no CSRF token → 419

**Captured status:** `419 unknown status`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:36:48 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"postman-unknown-{{run_id}}@example.invalid\",\n    \"password\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/session/login",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "login"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "انتهت صلاحية الجلسة. يرجى إعادة المحاولة.",
    "errors": {
        "code": "CSRF_TOKEN_MISMATCH"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-08-06"></a>

## 08.06 — [SPA] 08.06 POST /auth/session/login — invalid CSRF token → 419

[Request reference](02-ALL-REQUESTS.md#request-08-06)

<a id="example-0132"></a>

### 08.06 / capture 1 — HTTP 419

**Postman example name:** [SPA] POST /auth/session/login — invalid CSRF token → 419

**Captured status:** `419 unknown status`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:37:05 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"postman-unknown-{{run_id}}@example.invalid\",\n    \"password\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/session/login",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "login"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "انتهت صلاحية الجلسة. يرجى إعادة المحاولة.",
    "errors": {
        "code": "CSRF_TOKEN_MISMATCH"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-08-07"></a>

## 08.07 — [SPA] 08.07 POST /auth/session/login — unknown account / wrong password (generic, no pending session, no e-mail) → 422

[Request reference](02-ALL-REQUESTS.md#request-08-07)

<a id="example-0133"></a>

### 08.07 / capture 1 — HTTP 422

**Postman example name:** [SPA] POST /auth/session/login — unknown account / wrong password (generic, no pending session, no e-mail) → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:37:10 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"postman-unknown-{{run_id}}@example.invalid\",\n    \"password\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/session/login",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "login"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "identifier": [
            "بيانات الدخول غير صحيحة."
        ]
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.identifier | array<string> | رسائل validation الخاصة بـ identifier؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |
| errors.identifier[] | array<string> | رسائل validation الخاصة بـ identifier؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-08-08"></a>

## 08.08 — [SPA] 08.08 POST /auth/session/otp/verify — no pending login → 401

[Request reference](02-ALL-REQUESTS.md#request-08-08)

<a id="example-0134"></a>

### 08.08 / capture 1 — HTTP 401

**Postman example name:** [SPA] POST /auth/session/otp/verify — no pending login → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:37:14 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"code\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/session/otp/verify",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "otp",
      "verify"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "انتهت صلاحية خطوة التحقق. يرجى تسجيل الدخول مرة أخرى.",
    "errors": {
        "code": "LOGIN_CHALLENGE_INVALID"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-08-09"></a>

## 08.09 — [SPA] 08.09 POST /auth/session/otp/resend — no pending login (no e-mail sent) → 401

[Request reference](02-ALL-REQUESTS.md#request-08-09)

<a id="example-0135"></a>

### 08.09 / capture 1 — HTTP 401

**Postman example name:** [SPA] POST /auth/session/otp/resend — no pending login (no e-mail sent) → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:37:18 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "3"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "2"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/session/otp/resend",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "otp",
      "resend"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "انتهت صلاحية خطوة التحقق. يرجى تسجيل الدخول مرة أخرى.",
    "errors": {
        "code": "LOGIN_CHALLENGE_INVALID"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-08-10"></a>

## 08.10 — [SPA] 08.10 POST /auth/session/confirm/otp — guest cannot request a step-up code (no e-mail sent) → 401

[Request reference](02-ALL-REQUESTS.md#request-08-10)

<a id="example-0136"></a>

### 08.10 / capture 1 — HTTP 401

**Postman example name:** [SPA] POST /auth/session/confirm/otp — guest cannot request a step-up code (no e-mail sent) → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:37:23 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/session/confirm/otp",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "confirm",
      "otp"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-08-11"></a>

## 08.11 — [SPA] 08.11 POST /auth/session/confirm — guest cannot confirm → 401

[Request reference](02-ALL-REQUESTS.md#request-08-11)

<a id="example-0137"></a>

### 08.11 / capture 1 — HTTP 401

**Postman example name:** [SPA] POST /auth/session/confirm — guest cannot confirm → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:37:30 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"password\": \"<redacted>\",\n    \"code\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/session/confirm",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "confirm"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-08-12"></a>

## 08.12 — [SPA] 08.12 POST /auth/session/logout-all — guest cannot Logout All → 401

[Request reference](02-ALL-REQUESTS.md#request-08-12)

<a id="example-0138"></a>

### 08.12 / capture 1 — HTTP 401

**Postman example name:** [SPA] POST /auth/session/logout-all — guest cannot Logout All → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:37:35 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/session/logout-all",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "logout-all"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-08-13"></a>

## 08.13 — 08.13 GET /admin/products — admin route with a guest session → 401

[Request reference](02-ALL-REQUESTS.md#request-08-13)

<a id="example-0139"></a>

### 08.13 / capture 1 — HTTP 401

**Postman example name:** GET /admin/products — admin route with a guest session → 401

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:37:40 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/admin/products?postman_case=spa-guest",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "admin",
      "products"
    ],
    "query": [
      {
        "key": "postman_case",
        "value": "spa-guest"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {}
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |

<a id="responses-08-14"></a>

## 08.14 — [SPA] 08.14 POST /auth/session/confirm — Bearer access token on a session-only endpoint → 401

[Request reference](02-ALL-REQUESTS.md#request-08-14)

<a id="example-0140"></a>

### 08.14 / capture 1 — HTTP 401

**Postman example name:** [SPA] POST /auth/session/confirm — Bearer access token on a session-only endpoint → 401 · captured from the Laravel test stack (not Postman) — recapture to confirm

**Captured status:** `401 Unauthorized`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-Ratelimit-Limit",
    "value": "5"
  },
  {
    "key": "X-Ratelimit-Remaining",
    "value": "4"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "https://manage8.mrashraf.test"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/session/confirm",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "confirm"
    ]
  },
  "body": {
    "mode": "raw",
    "raw": "{\n    \"password\": \"<redacted>\",\n    \"code\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "يجب تسجيل الدخول أولاً.",
    "errors": {
        "code": "UNAUTHENTICATED"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-08-15"></a>

## 08.15 — [SPA] 08.15 POST /auth/login — legacy Bearer login from the SPA origin → 403

[Request reference](02-ALL-REQUESTS.md#request-08-15)

<a id="example-0141"></a>

### 08.15 / capture 1 — HTTP 403

**Postman example name:** [SPA] POST /auth/login — legacy Bearer login from the SPA origin → 403

**Captured status:** `403 Forbidden`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:37:54 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"postman-unknown-{{run_id}}@example.invalid\",\n    \"password\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login?postman_case=spa-origin",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login"
    ],
    "query": [
      {
        "key": "postman_case",
        "value": "spa-origin"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "تسجيل الدخول بالرموز غير متاح من لوحة التحكم.",
    "errors": {
        "code": "BEARER_NOT_ALLOWED"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-08-16"></a>

## 08.16 — [SPA] 08.16 POST /auth/login/verify — legacy Bearer OTP step from the SPA origin → 403

[Request reference](02-ALL-REQUESTS.md#request-08-16)

<a id="example-0142"></a>

### 08.16 / capture 1 — HTTP 403

**Postman example name:** [SPA] POST /auth/login/verify — legacy Bearer OTP step from the SPA origin → 403

**Captured status:** `403 Forbidden`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:37:59 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "3"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp_token\": \"<redacted>\",\n    \"code\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login/verify?postman_case=spa-origin",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login",
      "verify"
    ],
    "query": [
      {
        "key": "postman_case",
        "value": "spa-origin"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "تسجيل الدخول بالرموز غير متاح من لوحة التحكم.",
    "errors": {
        "code": "BEARER_NOT_ALLOWED"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-08-17"></a>

## 08.17 — [SPA] 08.17 POST /auth/login/resend — legacy Bearer OTP resend from the SPA origin → 403

[Request reference](02-ALL-REQUESTS.md#request-08-17)

<a id="example-0143"></a>

### 08.17 / capture 1 — HTTP 403

**Postman example name:** [SPA] POST /auth/login/resend — legacy Bearer OTP resend from the SPA origin → 403

**Captured status:** `403 Forbidden`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:38:04 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "3"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "1"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp_token\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login/resend?postman_case=spa-origin",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login",
      "resend"
    ],
    "query": [
      {
        "key": "postman_case",
        "value": "spa-origin"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "تسجيل الدخول بالرموز غير متاح من لوحة التحكم.",
    "errors": {
        "code": "BEARER_NOT_ALLOWED"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-08-18"></a>

## 08.18 — [SPA] 08.18 POST /auth/refresh — legacy token refresh from the SPA origin → 403

[Request reference](02-ALL-REQUESTS.md#request-08-18)

<a id="example-0144"></a>

### 08.18 / capture 1 — HTTP 403

**Postman example name:** [SPA] POST /auth/refresh — legacy token refresh from the SPA origin → 403

**Captured status:** `403 Forbidden`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:38:10 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/refresh?postman_case=spa-origin",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "refresh"
    ],
    "query": [
      {
        "key": "postman_case",
        "value": "spa-origin"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "تسجيل الدخول بالرموز غير متاح من لوحة التحكم.",
    "errors": {
        "code": "BEARER_NOT_ALLOWED"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-08-19"></a>

## 08.19 — [SPA] 08.19 POST /auth/session/logout — logout without a session is idempotent (fresh CSRF token) → 200

[Request reference](02-ALL-REQUESTS.md#request-08-19)

<a id="example-0145"></a>

### 08.19 / capture 1 — HTTP 200

**Postman example name:** [SPA] POST /auth/session/logout — logout without a session is idempotent (fresh CSRF token) → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:38:16 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "60"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "59"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/session/logout",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "logout"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تسجيل الخروج بنجاح.",
    "data": {
        "csrf_token": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.csrf_token | string (40 in current implementation) | CSRF سر مربوط بالـ browser session الحالي. | React memory فقط؛ X-CSRF-TOKEN للـ writes؛ Flutter native مش بيستخدمه. |

<a id="responses-08-20"></a>

## 08.20 — [IDENTIFIER] 08.20 POST /auth/login — upper-case e-mail → 422

[Request reference](02-ALL-REQUESTS.md#request-08-20)

<a id="example-0146"></a>

### 08.20 / capture 1 — HTTP 422

**Postman example name:** [IDENTIFIER] POST /auth/login — upper-case e-mail → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:44:30 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{dyn_ident_variant}}\",\n    \"password\": \"{{admin_password}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login?postman_case=upper-case-email",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login"
    ],
    "query": [
      {
        "key": "postman_case",
        "value": "upper-case-email"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "identifier": [
            "بيانات الدخول غير صحيحة."
        ]
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.identifier | array<string> | رسائل validation الخاصة بـ identifier؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |
| errors.identifier[] | array<string> | رسائل validation الخاصة بـ identifier؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-08-21"></a>

## 08.21 — [IDENTIFIER] 08.21 POST /auth/login — phone in Arabic-Indic digits → 422

[Request reference](02-ALL-REQUESTS.md#request-08-21)

<a id="example-0147"></a>

### 08.21 / capture 1 — HTTP 422

**Postman example name:** [IDENTIFIER] POST /auth/login — phone in Arabic-Indic digits → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:44:38 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "3"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{dyn_ident_variant}}\",\n    \"password\": \"{{admin_password}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login?postman_case=arabic-indic-digits",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login"
    ],
    "query": [
      {
        "key": "postman_case",
        "value": "arabic-indic-digits"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "identifier": [
            "بيانات الدخول غير صحيحة."
        ]
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.identifier | array<string> | رسائل validation الخاصة بـ identifier؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |
| errors.identifier[] | array<string> | رسائل validation الخاصة بـ identifier؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-08-22"></a>

## 08.22 — [IDENTIFIER] 08.22 POST /auth/login — phone in full-width digits → 422

[Request reference](02-ALL-REQUESTS.md#request-08-22)

<a id="example-0148"></a>

### 08.22 / capture 1 — HTTP 422

**Postman example name:** [IDENTIFIER] POST /auth/login — phone in full-width digits → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:44:49 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "2"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{dyn_ident_variant}}\",\n    \"password\": \"{{admin_password}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login?postman_case=full-width-digits",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login"
    ],
    "query": [
      {
        "key": "postman_case",
        "value": "full-width-digits"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "identifier": [
            "بيانات الدخول غير صحيحة."
        ]
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.identifier | array<string> | رسائل validation الخاصة بـ identifier؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |
| errors.identifier[] | array<string> | رسائل validation الخاصة بـ identifier؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-08-23"></a>

## 08.23 — [IDENTIFIER] 08.23 POST /auth/login — phone with internal spaces → 422

[Request reference](02-ALL-REQUESTS.md#request-08-23)

<a id="example-0149"></a>

### 08.23 / capture 1 — HTTP 422

**Postman example name:** [IDENTIFIER] POST /auth/login — phone with internal spaces → 422

**Captured status:** `422 Unprocessable Content`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:44:52 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "1"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{dyn_ident_variant}}\",\n    \"password\": \"{{admin_password}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login?postman_case=internal-spaces",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login"
    ],
    "query": [
      {
        "key": "postman_case",
        "value": "internal-spaces"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "البيانات المدخلة غير صحيحة.",
    "errors": {
        "identifier": [
            "بيانات الدخول غير صحيحة."
        ]
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.identifier | array<string> | رسائل validation الخاصة بـ identifier؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |
| errors.identifier[] | array<string> | رسائل validation الخاصة بـ identifier؛ شكل capture الحالي محفوظ؛ اعرضها بجانب نفس field. | لا تمسح session لمجرد validation؛ لا تعرض token/password في logs. |

<a id="responses-09-01"></a>

## 09.01 — [MANUAL-EXPIRY] 09.01 GET /auth/csrf — device f: CSRF bootstrap → 200

[Request reference](02-ALL-REQUESTS.md#request-09-01)

<a id="example-0150"></a>

### 09.01 / capture 1 — HTTP 200

**Postman example name:** [MANUAL-EXPIRY] GET /auth/csrf — device f: CSRF bootstrap → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:47:37 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "60"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "59"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/csrf?postman_step=expiry",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "csrf"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "expiry"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إنشاء رمز الحماية.",
    "data": {
        "csrf_token": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.csrf_token | string (40 in current implementation) | CSRF سر مربوط بالـ browser session الحالي. | React memory فقط؛ X-CSRF-TOKEN للـ writes؛ Flutter native مش بيستخدمه. |

<a id="responses-09-02"></a>

## 09.02 — [MANUAL-EXPIRY] 09.02 POST /auth/session/login — device f: password step → 200

[Request reference](02-ALL-REQUESTS.md#request-09-02)

<a id="example-0151"></a>

### 09.02 / capture 1 — HTTP 200

**Postman example name:** [MANUAL-EXPIRY] POST /auth/session/login — device f: password step → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:47:39 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{admin_identifier}}\",\n    \"password\": \"{{admin_password}}\",\n    \"remember\": false\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/session/login?postman_step=expiry",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "login"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "expiry"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم إرسال رمز التحقق إلى بريدك الإلكتروني.",
    "data": {
        "otp_required": true,
        "masked_email": "x***@example.invalid",
        "otp_expires_in": 300,
        "resend_after_seconds": 120,
        "pending_expires_in": 300,
        "csrf_token": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.otp_required | boolean | password اتقبل؛ OTP لسه مطلوب؛ ده مش login كامل. | انتقل pending screen؛ ماتفتحش protected UI. |
| data.masked_email | string | عنوان مموّه للعرض؛ مكان الإرسال الفعلي يتحدد server-side. | UI مؤقتة؛ في النسخة المشتركة x***@example.invalid. |
| data.otp_expires_in | integer seconds | الوقت لحد انتهاء كود login/step-up (من issuance أو timers). | deadline في UI؛ 0 يعني resend/restart حسب الحالة، مش bypass. |
| data.resend_after_seconds | integer seconds | الباقي قبل ما request resend/issuance يسمح بكود جديد. | عطّل الزر لحد deadline؛ لا dispatch تلقائي عند الصفر. |
| data.pending_expires_in | integer seconds | الوقت المتبقي في pending SPA password step. | انتهاء pending يستدعي login جديد، مش refresh Bearer. |
| data.csrf_token | string (40 in current implementation) | CSRF سر مربوط بالـ browser session الحالي. | React memory فقط؛ X-CSRF-TOKEN للـ writes؛ Flutter native مش بيستخدمه. |

<a id="responses-09-03"></a>

## 09.03 — [MANUAL-EXPIRY] 09.03 POST /auth/session/otp/verify — device f: email OTP code → 200

[Request reference](02-ALL-REQUESTS.md#request-09-03)

<a id="example-0152"></a>

### 09.03 / capture 1 — HTTP 200

**Postman example name:** [MANUAL-EXPIRY] POST /auth/session/otp/verify — device f: email OTP code → 200

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:48:04 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "5"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "4"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"code\": \"{{dyn_otp}}\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/session/otp/verify?postman_step=expiry",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "session",
      "otp",
      "verify"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "expiry"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم تسجيل الدخول بنجاح.",
    "data": {
        "user": {
            "id": 0,
            "name": "<redacted-name>",
            "email": "<redacted-email>",
            "phone": "<redacted-phone>",
            "created_at": "2000-01-01T00:00:00.000000Z"
        },
        "session": {
            "remember": false,
            "idle_timeout_seconds": 1800,
            "idle_expires_at": "2026-10-27T12:18:04Z",
            "absolute_expires_at": "2026-10-27T23:48:04Z"
        },
        "csrf_token": "<redacted>"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data.user | object | AdminResource: id,name,email,phone,created_at؛ لا password/tokens داخل user. | profile في memory/محلي آمن حسب المنصة؛ user وحده مش credential. |
| data.user.id | integer | معرّف الحساب؛ نسخة المشاركة تستخدم synthetic0 للخصوصية. | UI identity، مش permission claim. |
| data.user.name | string | اسم Admin؛ اتعمله redaction في captures المشتركة. | display only، ممنوع logs غير لازمة. |
| data.user.email | string | الـ email الفعلي في الرد الحي؛ sanitized هنا. | اعرضه؛ بعد email change/login استخدم القيمة الجديدة الصحيحة. |
| data.user.phone | string | رقم الحساب كما هو؛ users.phone غير nullable؛ احتفظ بالـ leading zeros و+. | لا normalization تلقائي أو telemetry. |
| data.user.created_at | ISO timestamp | وقت إنشاء الحساب؛ في النسخة المشتركة synthetic2000-01-01. | display فقط؛ مش session-issued-at. |
| data.session | object | public session metadata؛ مفيهوش cookie/session id. | React memory للعرض، السيرفر بيقيّم الصلاحية كل request. |
| data.session.remember | boolean | Remember Me policy للجلسة الحالية. | cookie persistence hint؛ مش refresh token. |
| data.session.idle_timeout_seconds | integer seconds | مدة inactivity المسموحة حسب remember policy. | UI hint؛ status polling لا يمدها. |
| data.session.idle_expires_at | ISO UTC timestamp | أقرب idle/absolute expiry وقت بناء الرد؛ successful activity ممكن تحدّثه. | لا تعتبره إثبات auth offline أو توقيت ثابت للأبد. |
| data.session.absolute_expires_at | ISO UTC timestamp | الحد المطلق من اكتمال login، لا يتمد بالـ activity. | UI hint؛ بعده login جديد. |
| data.csrf_token | string (40 in current implementation) | CSRF سر مربوط بالـ browser session الحالي. | React memory فقط؛ X-CSRF-TOKEN للـ writes؛ Flutter native مش بيستخدمه. |

<a id="responses-09-04"></a>

## 09.04 — [MANUAL-EXPIRY] 09.04 GET /admin/products — after expiry_wait_seconds of inactivity → 401

[Request reference](02-ALL-REQUESTS.md#request-09-04)

<a id="example-0153"></a>

### 09.04 / capture 1 — HTTP 200

**Postman example name:** [MANUAL-EXPIRY] GET /admin/products — after expiry_wait_seconds of inactivity → 200 [RECAPTURE NEEDED: saved with HTTP 200, the request expects 401]

**Captured status:** `200 OK`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Mismatch محفوظ بصراحة:** expected `401` لكن capture `200`؛ ما اتعدّلتش عشان تعدّي test.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:50:07 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  },
  {
    "key": "Set-Cookie",
    "value": "mra_lab_session=<redacted>; path=/; httponly; samesite=strict"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/admin/products?postman_step=expired",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "admin",
      "products"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "expired"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": true,
    "message": "تم جلب المنتجات بنجاح.",
    "data": [],
    "meta": {
        "path": "http://127.0.0.1:8021/api/v1/admin/products",
        "per_page": 4,
        "next_cursor": null,
        "prev_cursor": null,
        "featured_reference_time": 1793101807,
        "total_count": 0,
        "count": 0
    },
    "links": {
        "first": null,
        "last": null,
        "prev": null,
        "next": null
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| data | object / array | payload النجاح؛ {} في العمليات الفاضية، [] للـ listings. | حسب endpoint، مش auth token بحد ذاته. |
| data[] | array | عناصر resource listing؛ الـ auth captures الحالية بتوثّق empty product lists. | الـ ProductResource source يعرّف item shape؛ مش user list. |
| meta | object | listing pagination/count metadata، مش session info. | listing UI فقط. |
| meta.path | string | مسار pagination الأساسي. | pagination UI، مش auth storage. |
| meta.per_page | number | حد الصفحة الفعلي. | pagination UI، مش auth storage. |
| meta.next_cursor | nullable | cursor الصفحة التالية أو null. | pagination UI، مش auth storage. |
| meta.prev_cursor | nullable | cursor السابقة أو null. | pagination UI، مش auth storage. |
| meta.featured_reference_time | number | reference timestamp لحساب Featured في نفس traversal؛ يُعاد مع cursor. | pagination UI، مش auth storage. |
| meta.total_count | number | إجمالي المطابق للفلتر وقت القراءة؛ مش auth evidence. | pagination UI، مش auth storage. |
| meta.count | number | عدد عناصر الصفحة الحالية، مش إجمالي الجدول. | pagination UI، مش auth storage. |
| links | object | pagination links (ممكن null في بعض الحالات). | تحقق من نفس API origin قبل اتباع link؛ لا تسرّب credentials. |
| links.first | nullable | رابط البداية أو null حسب pagination. | pagination UI، مش auth storage. |
| links.last | nullable | رابط النهاية أو null. | pagination UI، مش auth storage. |
| links.prev | nullable | رابط الصفحة السابقة أو null. | pagination UI، مش auth storage. |
| links.next | nullable | رابط الصفحة التالية أو null. | pagination UI، مش auth storage. |

<a id="responses-09-05"></a>

## 09.05 — [MANUAL-CONFIG] 09.05 GET /auth/csrf — unsafe production session configuration fails closed → 503

[Request reference](02-ALL-REQUESTS.md#request-09-05)

<a id="example-0154"></a>

### 09.05 / capture 1 — HTTP 503

**Postman example name:** [MANUAL-CONFIG] GET /auth/csrf — unsafe production session configuration fails closed → 503

**Captured status:** `503 Service Unavailable`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8023"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-store, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 12:16:16 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "X-Content-Type-Options",
    "value": "nosniff"
  },
  {
    "key": "X-Frame-Options",
    "value": "DENY"
  },
  {
    "key": "Referrer-Policy",
    "value": "no-referrer"
  },
  {
    "key": "Content-Security-Policy",
    "value": "default-src 'none'; frame-ancestors 'none'"
  },
  {
    "key": "Pragma",
    "value": "no-cache"
  },
  {
    "key": "X-RateLimit-Limit",
    "value": "60"
  },
  {
    "key": "X-RateLimit-Remaining",
    "value": "58"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/csrf?postman_step=unsafe-config",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "csrf"
    ],
    "query": [
      {
        "key": "postman_step",
        "value": "unsafe-config"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "تسجيل الدخول للوحة التحكم غير متاح حاليًا بسبب إعدادات الخادم.",
    "errors": {
        "code": "SESSION_CONFIG_UNSAFE"
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.code | string | machine-readable auth error عند AuthFlowException؛ مش موجود في كل errors. | اختار recovery حسب status+code+endpoint. |

<a id="responses-09-06"></a>

## 09.06 — [LOCKOUT] 09.06 POST /auth/login — MANUAL account lockout: wrong password for the REAL Admin (repeat ≥ 10× over 2+ min) → 422/429

[Request reference](02-ALL-REQUESTS.md#request-09-06)

<a id="example-0155"></a>

### 09.06 / capture 1 — HTTP 429

**Postman example name:** [LOCKOUT] POST /auth/login — MANUAL account lockout: wrong password for the REAL Admin (repeat ≥ 10× over 2+ min) → 422/429

**Captured status:** `429 Too Many Requests`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:52:21 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"{{admin_identifier}}\",\n    \"password\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login?postman_case=account-lockout",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login"
    ],
    "query": [
      {
        "key": "postman_case",
        "value": "account-lockout"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.",
    "errors": {
        "retry_after_seconds": 13
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.retry_after_seconds | integer seconds | الانتظار المتبقي المعلن، لما يكون معروف. | countdown deadline في memory؛ لا auto OTP/resend. |

<a id="responses-09-07"></a>

## 09.07 — [RATE-LIMIT] 09.07 POST /auth/login — login: 5 / min per IP (locks the Admin login ~60 s) → 429

[Request reference](02-ALL-REQUESTS.md#request-09-07)

<a id="example-0156"></a>

### 09.07 / capture 1 — HTTP 429

**Postman example name:** [RATE-LIMIT] POST /auth/login — login: 5 / min per IP (locks the Admin login ~60 s) → 429

**Captured status:** `429 Too Many Requests`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:51:36 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"postman-burst-login@example.invalid\",\n    \"password\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.",
    "errors": {
        "retry_after_seconds": 58
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.retry_after_seconds | integer seconds | الانتظار المتبقي المعلن، لما يكون معروف. | countdown deadline في memory؛ لا auto OTP/resend. |

<a id="responses-09-08"></a>

## 09.08 — [RATE-LIMIT] 09.08 POST /auth/forgot-password — forgot-password: 3 / min per IP (route throttle, not the cooldown) → 429

[Request reference](02-ALL-REQUESTS.md#request-09-08)

<a id="example-0157"></a>

### 09.08 / capture 1 — HTTP 429

**Postman example name:** [RATE-LIMIT] POST /auth/forgot-password — forgot-password: 3 / min per IP (route throttle, not the cooldown) → 429

**Captured status:** `429 Too Many Requests`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:51:42 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"postman-burst-x-{{run_id}}@example.invalid\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/forgot-password",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "forgot-password"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.",
    "errors": {
        "retry_after_seconds": 58
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.retry_after_seconds | integer seconds | الانتظار المتبقي المعلن، لما يكون معروف. | countdown deadline في memory؛ لا auto OTP/resend. |

<a id="responses-09-09"></a>

## 09.09 — [RATE-LIMIT] 09.09 POST /auth/verify-otp — verify-otp: 5 / min per IP → 429

[Request reference](02-ALL-REQUESTS.md#request-09-09)

<a id="example-0158"></a>

### 09.09 / capture 1 — HTTP 429

**Postman example name:** [RATE-LIMIT] POST /auth/verify-otp — verify-otp: 5 / min per IP → 429

**Captured status:** `429 Too Many Requests`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:51:46 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"postman-burst-otp@example.invalid\",\n    \"otp\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/verify-otp",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "verify-otp"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.",
    "errors": {
        "retry_after_seconds": 60
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.retry_after_seconds | integer seconds | الانتظار المتبقي المعلن، لما يكون معروف. | countdown deadline في memory؛ لا auto OTP/resend. |

<a id="responses-09-10"></a>

## 09.10 — [RATE-LIMIT] 09.10 POST /auth/reset-password — reset-password: 5 / min per IP → 429

[Request reference](02-ALL-REQUESTS.md#request-09-10)

<a id="example-0159"></a>

### 09.10 / capture 1 — HTTP 429

**Postman example name:** [RATE-LIMIT] POST /auth/reset-password — reset-password: 5 / min per IP → 429

**Captured status:** `429 Too Many Requests`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:50:50 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"identifier\": \"postman-burst-reset@example.invalid\",\n    \"token\": \"<redacted>\",\n    \"password\": \"<redacted>\",\n    \"password_confirmation\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/reset-password",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "reset-password"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.",
    "errors": {
        "retry_after_seconds": 60
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.retry_after_seconds | integer seconds | الانتظار المتبقي المعلن، لما يكون معروف. | countdown deadline في memory؛ لا auto OTP/resend. |

<a id="responses-09-11"></a>

## 09.11 — [RATE-LIMIT] 09.11 GET /auth/csrf — SPA session routes: 60 / min per IP (auth-spa, bounds guest sessions) → 429

[Request reference](02-ALL-REQUESTS.md#request-09-11)

<a id="example-0160"></a>

### 09.11 / capture 1 — HTTP 429

**Postman example name:** [RATE-LIMIT] GET /auth/csrf — SPA session routes: 60 / min per IP (auth-spa, bounds guest sessions) → 429

**Captured status:** `429 Too Many Requests`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:50:23 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/csrf?postman_burst=1",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "csrf"
    ],
    "query": [
      {
        "key": "postman_burst",
        "value": "1"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.",
    "errors": {
        "retry_after_seconds": 50
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.retry_after_seconds | integer seconds | الانتظار المتبقي المعلن، لما يكون معروف. | countdown deadline في memory؛ لا auto OTP/resend. |

<a id="example-0161"></a>

### 09.11 / capture 2 — HTTP 429

**Postman example name:** [RATE-LIMIT] GET /auth/csrf — SPA session routes: 60 / min per IP (auth-spa, bounds guest sessions) → 429

**Captured status:** `429 Too Many Requests`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:50:23 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/csrf?postman_burst=1",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "csrf"
    ],
    "query": [
      {
        "key": "postman_burst",
        "value": "1"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.",
    "errors": {
        "retry_after_seconds": 50
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.retry_after_seconds | integer seconds | الانتظار المتبقي المعلن، لما يكون معروف. | countdown deadline في memory؛ لا auto OTP/resend. |

<a id="example-0162"></a>

### 09.11 / capture 3 — HTTP 429

**Postman example name:** [RATE-LIMIT] GET /auth/csrf — SPA session routes: 60 / min per IP (auth-spa, bounds guest sessions) → 429

**Captured status:** `429 Too Many Requests`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:50:23 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Access-Control-Allow-Origin",
    "value": "http://localhost:5173"
  },
  {
    "key": "Vary",
    "value": "Origin"
  },
  {
    "key": "Access-Control-Allow-Credentials",
    "value": "true"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "GET",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Origin",
      "value": "{{spa_origin}}"
    }
  ],
  "url": {
    "raw": "{{base_url}}/auth/csrf?postman_burst=1",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "csrf"
    ],
    "query": [
      {
        "key": "postman_burst",
        "value": "1"
      }
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.",
    "errors": {
        "retry_after_seconds": 50
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.retry_after_seconds | integer seconds | الانتظار المتبقي المعلن، لما يكون معروف. | countdown deadline في memory؛ لا auto OTP/resend. |

<a id="responses-09-12"></a>

## 09.12 — [RATE-LIMIT] 09.12 POST /auth/login/verify — Email OTP code steps: 5 / min per IP (auth-otp, shared with the SPA otp/verify route) → 429

[Request reference](02-ALL-REQUESTS.md#request-09-12)

<a id="example-0163"></a>

### 09.12 / capture 1 — HTTP 429

**Postman example name:** [RATE-LIMIT] POST /auth/login/verify — Email OTP code steps: 5 / min per IP (auth-otp, shared with the SPA otp/verify route) → 429

**Captured status:** `429 Too Many Requests`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:50:32 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp_token\": \"<redacted>\",\n    \"code\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login/verify",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login",
      "verify"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.",
    "errors": {
        "retry_after_seconds": 59
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.retry_after_seconds | integer seconds | الانتظار المتبقي المعلن، لما يكون معروف. | countdown deadline في memory؛ لا auto OTP/resend. |

<a id="responses-09-13"></a>

## 09.13 — [RATE-LIMIT] 09.13 POST /auth/login/resend — Email OTP resend steps: 3 / min per IP (auth-otp-resend, shared with the SPA resend / step-up routes) → 429

[Request reference](02-ALL-REQUESTS.md#request-09-13)

<a id="example-0164"></a>

### 09.13 / capture 1 — HTTP 429

**Postman example name:** [RATE-LIMIT] POST /auth/login/resend — Email OTP resend steps: 3 / min per IP (auth-otp-resend, shared with the SPA resend / step-up routes) → 429

**Captured status:** `429 Too Many Requests`؛ example ID: `absent في الـ export؛ استخدم request+capture fingerprint`.

**Headers كاملة بعد redaction للقيم الخاصة فقط:**

```json
[
  {
    "key": "Host",
    "value": "127.0.0.1:8021"
  },
  {
    "key": "Connection",
    "value": "close"
  },
  {
    "key": "X-Powered-By",
    "value": "PHP/8.5.9"
  },
  {
    "key": "Cache-Control",
    "value": "no-cache, private"
  },
  {
    "key": "Date",
    "value": "Tue, 27 Oct 2026 11:50:40 GMT"
  },
  {
    "key": "Content-Type",
    "value": "application/json"
  },
  {
    "key": "Vary",
    "value": "Origin"
  }
]
```

**Cookie snapshots:**

```json
[]
```

**originalRequest كامل بعد sanitization (مش تعريف الطلب الشغّال):**

```json
{
  "method": "POST",
  "header": [
    {
      "key": "Accept",
      "value": "application/json"
    },
    {
      "key": "Content-Type",
      "value": "application/json"
    }
  ],
  "body": {
    "mode": "raw",
    "raw": "{\n    \"otp_token\": \"<redacted>\"\n}",
    "options": {
      "raw": {
        "language": "json"
      }
    }
  },
  "url": {
    "raw": "{{base_url}}/auth/login/resend",
    "host": [
      "{{base_url}}"
    ],
    "path": [
      "auth",
      "login",
      "resend"
    ]
  }
}
```

**Body كامل:**

```json
{
    "success": false,
    "message": "تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.",
    "errors": {
        "retry_after_seconds": 60
    }
}
```

**شرح كل field والاستخدام:**

| JSON path | type | المعنى | React / Flutter storage أو action |
| --- | --- | --- | --- |
| success | boolean | نجاح business envelope؛ مش بديل عن HTTP status أو اكتمال OTP. | branch مع status؛ لا secret storage. |
| message | string | رسالة للعرض/التعريب، مش enum ثابت لكل الخطأ. | اعرضها بأمان كنص؛ ماتعملش HTML injection. |
| errors | object | payload الفشل؛ ممكن {}، field arrays، أو code/timers. | افحص keys الموجودة؛ ماتفرضش errors.code. |
| errors.retry_after_seconds | integer seconds | الانتظار المتبقي المعلن، لما يكون معروف. | countdown deadline في memory؛ لا auto OTP/resend. |
