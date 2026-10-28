# Error handling — status + optional code + endpoint

كل JSONerror في الكود الحالي بيحافظ على`success:false` و`message:string` و`errors:object`،لكن errors ممكن{}أو validationfields أو applicationcode وتايمرز. ماتكتبش`response.errors.code`علىإنهإجباري. الـ proxy/network/CORSfailure ممكنيمنع JSON تمامًا؛ميتعاملشكأنه generic401.

## القرار حسب HTTP

| status | المصدر/المعنى الفعلي | React SPA | Flutter native | retry؟ |
| --- | --- | --- | --- | --- |
| 400 | legacyOTPinvalid/expired/unknown/no pending أو reset grantinvalid/used؛ errors قدتكون{} | اعرضرسالةالسياق،ماتمسحش fullauth بسبب codeerror لوحده | لا refresh لـ publicgrant/OTPerror | تصحيح code أو restartuser-driven حسب السياق؛لا blindloop |
| 401 | missing/revoked/expiredcredential أو session/challenge state | OTP_REQUIRED→pending؛ challengeinvalid→loginstart؛ terminalsession401→guest | protectedGET فقطقديجرب single-flight refresh مرة؛ challenge401 لا refresh | لا OTPissue تلقائي؛لا infiniteauthretry |
| 403 | wrongability أو Origin/Bearerboundary أو recent-authgate | RECENT_AUTH_REQUIRED→step-up؛ Origin/config→راجع deployment؛ماتضيفش Bearer | wrongability يعني tokenconfusion؛ماتجرّبش randomtokens | لا genericautomaticretry |
| 419 | CSRF_TOKEN_MISMATCH في statefulwrite قبل controller | GETauth/csrf مرةمع cookie،ثم retry نفس الطلبمرة؛لواتكرر stop | nativeBearer مشالمفروضيمرفي CSRF؛راجع Origin/cookies المضافةبالخطأ | مرةواحدةفقطلـ CSRF المصنف |
| 422 | FormRequestvalidation أو OTP_INVALID أو credentials | errors.field arrays جنب form؛ OTPcodebranch لو errors.code موجود | نفس الفكرة؛لاتمسح tokens على validation | صحّح input بفعل المستخدم؛لا resend آلي |
| 429 | IP/account limiter،legacycooldown،OTPcooldown/send/resend/lockout | حافظعلى state،اعرض timer لو known،عطّلالفعلالمناسب | نفس الفكرة؛لا refresh لمجرد 429 | انتظار ومحاولة يدوية للفعل المقصود؛مشكل 429cooldown |
| 500 | genericunexpectedexception،ممكن legacydelivery/storage failure | اعرض serviceerror؛state/mutationoutcome قدتكون unknown | ماتمسحش pair عشوائي؛refreshoutcome قدتكون unknown | reads ممكنعرض retry؛noautomaticsensitivePOST |
| 503 | OTP_DELIVERY_FAILED أو SESSION_CONFIG_UNSAFE | configerror→ops؛pending قدتكوناتعملتقبل mailfailure | OTPfailure مش tokenissuance؛استأنفبحذر حسب الـ flow | لا rapidautomaticOTPrequests |
| 404/405/413 | featurehidden/missingroute/resource،method غلط،requestsize | مش authenticationflow طبيعي؛اعرضخطأمناسب | نفس الفكرة | لا authloop |

Captured09.04=200 مع expected401 مش protocol تعليماتتتجاهل expiry؛ده testsetup/capturemismatch محفوظ،والـ serverexpiry الفعليموثقفي AdminSession والـ tests. ماترجعش status مصطنععشانتظبطمثال.

## Application codes الفعلية

| errors.code | status | action |
| --- | --- | --- |
| UNAUTHENTICATED | 401 | SPAguest؛مفيش full session |
| SESSION_EXPIRED | 401 | idle/absoluteexpiry؛clearuser ثم login جديد |
| SESSION_REVOKED | 401 | epochmismatch؛clearuser؛لا Bearerrefresh للـ SPA |
| OTP_REQUIRED | 401 | passwordstep موجودة؛resumependingUI من errors.timers،مش logoutloop |
| LOGIN_CHALLENGE_INVALID | 401 | unknown/consumed/missing/revoked/expiredpending؛clearpendingchallenge؛explicitloginstart |
| OTP_INVALID | 422 | wrong/expiredcode؛اطلبتصحيح code؛ممكنآخر attempt تبطل challenge |
| OTP_LOCKED | 429 | accountOTPfailurelock؛waitretry_after_seconds؛لاتطلب codes لتجاوز lock |
| OTP_RESEND_COOLDOWN | 429 | knownsamechallengecooldown؛retainprerequisites وانتظرثمزر resend يدوي |
| OTP_RESEND_LIMIT | 429 | cap للـ binding؛restartlogin بقرارالمستخدم،ماتتجاوزش accountsendbudget |
| OTP_SEND_LIMIT | 429 | hourlyaccountbudget؛احترم timer وبلاش restartspam |
| OTP_DELIVERY_FAILED | 503 | لا code موثوقوصل؛راجع provider/service؛noautoOTPloops |
| RECENT_AUTH_REQUIRED | 403 | full session لسهصالحة؛confirm/otp ثم confirm ثمالفعلالمقصود |
| ORIGIN_NOT_ALLOWED | 403 | Origin/statefulconfiguration؛مش wrongpassword |
| BEARER_NOT_ALLOWED | 403 | client خلط SPA مع Bearer-onlyroute؛صحّحمسارالتكامل |
| LOGIN_LOCKED | 429 | credential/current-passwordaccountbudget؛انتظرمن غيرتكرار |
| SESSION_CONFIG_UNSAFE | 503 | unsafeproductioncookie/sessionconfig؛opsfix مش securitybypass |
| CSRF_TOKEN_MISMATCH | 419 | token/session مابيطابقوش؛GETcsrf ثم retry واحدة |

قائمة AuthFlowException في[المصدر](../../../app/Exceptions/AuthFlowException.php)،و CSRFmarker من[bootstrap](../../../bootstrap/app.php). `INVALID_CURSOR`في adminproductpagination موجودفيالعامةللـ API،مش authcode؛ restartpagination منأولصفحةمش sessionlogin.

## Full error shapes

LegacyOTP400 و genericBearer401 ممكن errors{}:

```json
{"success":false,"message":"رمز التحقق غير صحيح أو منتهي الصلاحية.","errors":{}}
```

```json
{"success":false,"message":"يجب تسجيل الدخول أولاً.","errors":{}}
```

Validation422:

```json
{"success":false,"message":"البيانات المدخلة غير صحيحة.","errors":{"identifier":["بيانات الدخول غير صحيحة."]}}
```

TypedOTPerror422:

```json
{"success":false,"message":"رمز التحقق غير صحيح أو منتهي الصلاحية.","errors":{"code":"OTP_INVALID"}}
```

Pendingstatus401،timers داخل errors:

```json
{"success":false,"message":"يرجى إدخال رمز التحقق المرسل إلى بريدك الإلكتروني.","errors":{"code":"OTP_REQUIRED","masked_email":"x***@example.invalid","pending_expires_in":250,"otp_expires_in":250,"resend_after_seconds":70}}
```

Legacycooldown429 من غير code:

```json
{"success":false,"message":"يرجى الانتظار قبل طلب رمز تحقق جديد.","errors":{"retry_after_seconds":25}}
```

Route429 بنفس secondsstructure لكن messagegeneric:

```json
{"success":false,"message":"تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.","errors":{"retry_after_seconds":25}}
```

Typedresend429:

```json
{"success":false,"message":"يرجى الانتظار قبل طلب رمز تحقق جديد.","errors":{"code":"OTP_RESEND_COOLDOWN","retry_after_seconds":25}}
```

CSRF419:

```json
{"success":false,"message":"انتهت صلاحية الجلسة. يرجى إعادة المحاولة.","errors":{"code":"CSRF_TOKEN_MISMATCH"}}
```

Generic500:

```json
{"success":false,"message":"حدث خطأ غير متوقع. يرجى المحاولة مرة أخرى لاحقًا.","errors":{}}
```

دي schematemplates مبنيةعلى handler/controllers،مش captures ملفقة. كل actualcapture بال status وال body وال header في[03](03-ALL-RESPONSES.md). الـ handler بيخفي trace/SQL/filepaths؛client هوكمانلايسجّل sensitivebodies بعدمايوصلوله error.

## Retry policy عملية

1. Networkfailure في read: حافظعلى knownstate،واعرض retry؛مفيشدليلإن userlogout.
2. Authmutationunknownoutcome: stopautomaticreplay؛reconcile من read-onlystate/profile أو explicitreauthentication حسبنوعالعملية.
3. Confirmed419 قبل controller:CSRFrefresh مرة،retry مرة،ثم stop.
4. GenericprotectedGET401 على native: single-flight refresh برمز remember مرة،replacepair،GETretry مرة. على SPA مفيش Bearerrefresh.
5. OTPverify/reset grant401/400: مفيش refresh. UI يصنفحسب endpoint ويطلب code صحأو start جديد.
6. 422: صحّح input؛400/422legacyverify مش evidence إنالـ codevalid/prerequisitesalive.
7. 429 بلا seconds: ما تخترعش countdown ولا defaultretrytime؛اعرض رسالة انتظار واحتفظ بالرد،وخليالمحاولةيدوية.
8. NeverautoissueOTP/resend عندانتهاء timer. UseAbortController للـ reads/staleUI؛abort لـ POST مشضمانإن server مااشتغلش.

Expiry/revocation مشدايمًا machine-coded401 في Bearer؛اعمل robuststatushandling،وما تفضحشهل identifier الحساب موجود من فروع الـ UI.

## Headers و cookie fields الليهتشوفهافي captures

| field | المعنى والاستخدام |
| --- | --- |
| Content-Type | JSON expected للـ auth؛ proxyHTMLfailure مش authsuccess؛ parser لازميرفض shape غيرالمتوقع |
| Date | HTTPcapturetimestamp؛مش token/sessionexpiry ومش modified-at لكل example |
| Cache-Control: no-store, private | authsessionresponses لايتخزنواكـ sharedcache؛client بردهلايسجل secrets |
| Set-Cookie | browser بيستقبل sessioncredential؛HttpOnly يمنع JS منقرائتها؛قيمة captureredacted معالإبقاءعلى attributes |
| Cookie | requestsnapshot كانفيه sessioncredential؛browser يديرها،Postman بيحاكيهابـ devicevariables |
| Path / Domain / Secure / HttpOnly / SameSite | cookieinfrastructurepolicy؛__Host-في production يفرض Path=/و noDomain و Secure؛SameSiteStrict/Lax يتطلب topology مناسبة |
| expires / Max-Age | cookiepersistencehint؛serveridle/absolute/epochchecks لسهالحكم |
| X-CSRF-TOKEN / X-XSRF-TOKEN | secretrequestheader؛هذا backend يوصي JSONcsrf_token مع X-CSRF-TOKEN؛مفيش readableXSRFcookie |
| Authorization | Beareraccess أو remember حسب endpoint؛neverlog،savedheadersredacted |
| Retry-After | typedflow قديبعته،لكن generichandler قديستبعده؛CORSexposed_headers فاضية؛bodyretry_after_seconds هوالفرعالمتاحللـ UI |
| Access-Control-Allow-Origin / Allow-Credentials / Vary | browserCORSpolicy؛response قدمايكونشمتاحلـ JS لو Origin/config غلط؛ماتضيفش Origin يدويفي browser |
| X-Content-Type-Options / X-Frame-Options / Referrer-Policy / Content-Security-Policy | defense-in-depthheaders؛مش credentials ولا authstates |
| Server / X-Powered-By / Content-Length / Transfer-Encoding / Connection | transportmetadata؛لا frontendbranch للـ auth عليها |
| Host | اسم host في الـ capture أو snapshot، مش هوية المستخدم ولا credential |
| Pragma | legacy cache directive؛ لا تخزن auth responses مهما كانت سياسة cache العامة |
| X-RateLimit-Limit / X-Ratelimit-Limit | budget معلن للـ route limiter؛ مش OTP attempts remaining |
| X-RateLimit-Remaining / X-Ratelimit-Remaining | requests باقية في route window؛ وجودها أو سهولة قراءتها من browser مش مضمون، ومش بديل لـ body timers |

Cookie objects المحفوظة داخل Postman هي capture metadata، مش frontend storage instructions. الـsharing transform بيعملredaction لقيمheader وcookie object وoriginalRequest body/query/auth، مشresponse body بس.
