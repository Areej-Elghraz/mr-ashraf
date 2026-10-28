# Integration checklist وترتيب التنفيذ

القائمةديخطة integrationtests للمشروعالعميل،مشادعاءإنالـ requests اتنفّذتهنا. أيخطوةبتبعت OTP أوتغيّر authstate تحتاج lab مصرحبيهو explicituseraction؛ المهمة الحالية اختبارات static/mock فقط.

## ترتيب React المقترح

1. اتفقعلى APIbase و Admin Origin و same-siteHTTPS/cookietopology؛راجع Origin/CORS مع backendowner من غيرتعطيل security.
2. نفّذ JSONAPIclient مع credentials:include و in-memoryCSRF،errorobject بيتحمل errors{}ومشروط code،و CSRF419recovery واحدة.
3. نفّذ checking/guest/pending/authenticatedstates و restore عبر GETcsrf ثم GETsession؛مفيش auto-login/OTP في effects.
4. نفّذ password/OTPforms والـ countdowns و single-submit؛ successfulOTP فقطيفتح protectedUI.
5. اربط protecteddataerrors بـ authstore؛401 يرجّع login حيثينطبق،و 422/429/network يحافظواعلى state المعروفة.
6. نفّذ logoutcurrent،step-up/logout-all،وبعدين reset/profile-securityflows الموثقة؛clearstate بعد confirmedrevocation فقط.
7. اختبر browserCORS/cookies/CSRF و multiple-tabs/devices بإذنمستقل؛Postman الناجحمشبديل browserE2E.

## ترتيب Flutternative المقترح

1. APItransportHTTPS بلا Admin Origin/cookies،ومنع credentialredirectcross-host.
2. OSsecurestorageadapter يخزن pair كوحدة atomic،من غير logs أو plaintextfallback.
3. password→otp_token→code→pairflow؛تمييز otp_token/remember_token/reset grant بالنوعوالاستعمال.
4. protectedGETrestore عبر me؛single-flight refresh بـ remember_token،replacepair،GETretry مرةواحدة.
5. unknownrotationoutcome/401/403/422/429branches و explicitreauthentication؛لابتكرار refreshPOST أوتخمينرموز.
6. logout الحقيقي/local-onlylogout بدلالخلطبينهم،وبعدين passwordreset و email/phonechanges مع accountwiderevocation.
7. compile/analyze و mocktransport/storageconcurrencytests في SDK الفعلية،ثم approvedlabintegration. مفيش Bearerlogout-allroute اتضافتمنالعميل.

## Contract checklist

- [ ] كل 160requestscenario مراجعفي[02](02-ALL-REQUESTS.md)،وكل 164capture في[03](03-ALL-RESPONSES.md)؛الـ duplicate-lookingtests مشمتشالة.
- [ ] Exactidentifier بدون lowercase/digitconversion؛loginpasswordmin6،reset/changepasswordmin8؛code/otpstring تحافظعلى leadingzeros.
- [ ] Required/optional/conditionalfields متطابقةمع FormRequest،وبتظهر errors قدام field المناسب.
- [ ] passwordconfirmation اسمه password_confirmation؛new_email_confirmation/new_phone_confirmation موجودينعندالمطلوب.
- [ ] Nativebearerverify/resendbody فيه otp_token؛مش Authorization. refreshAuthorization فيه remember_token،وباقي protectedcallsaccess_token.
- [ ] React بيقرأ JSONcsrf_token،ومايحاولشيقرأ HttpOnlycookie أو XSRF-TOKENcookie مشمتولدة.
- [ ] PublicresetPOST من Admin Origin بيحتاج statefulCSRF برضه؛ما تفترضش public يعنيبلا CSRF فيمسار SPA.
- [ ] 401OTP_REQUIRED مايعملش logoutloop،و LOGIN_CHALLENGE_INVALID مايتعالجش Bearerrefresh.
- [ ] 429 من غير errors.code أو Retry-After متغطية؛الـ countdown لو secondsknown،مشكل 429 نفس السبب.
- [ ] OTP_SEND_LIMIT/OTP_RESEND_LIMIT/OTP_LOCKED/LOGIN_LOCKED لهم UX واضحةومفيش automaticresend عندالصفر.
- [ ] آخر wrongcode قديرجع 422 ويبطل challenge؛422 مشضمانإن prerequisites لسه valid.
- [ ] Forgotpassword200 عامومش evidence علىوجودالحسابأو maildelivery.
- [ ] Resetgrantsingle-use ومش credential؛422 قبل controller مايستهلكهاش،400 بعد successfulconsumption متوقعة.
- [ ] ChangeemailOTP للـ newmailbox؛changephoneOTP للـ currentmailbox،مش SMS.
- [ ] Init200 مايغيّرش profile محليًا؛verify200reauthentication_required=true يمسح auth ويطلب login جديد.
- [ ] Change-password200 و reset-password200 يلغوا sessions/tokens؛مفيش refresh للـ credential الملغي.
- [ ] SPAcurrentlogout مايلغيش device تاني؛SPAlogout-all يلغيالكلوبمافيهم Bearer.
- [ ] Bearerlogin/refresh يترك pair واحدةفعالة؛السلوك ده واضح للمستخدم على أكتر من mobiledevice.
- [ ] ProtectedUI لايفتحعلى cacheduser بس؛serverauthorization هيالمرجع.
- [ ] Network/CORS/5xx مش 401 مصطنعة؛لا cleartokens ولا replaymutations بلامراجعة.
- [ ] لا secret في localStorage/URLs/analytics/crashreports/console،ولا rawexport/Environment داخل sharebundle.
- [ ] لا chain_*/pace_*/allow_*/postman_step في productionauthcontract.

## Offline checks الليممكنتتكررمن غير server state

الأوامرفي[12](12-OFFLINE-REPORT.md). مصادرالـ backendtests في[11](11-VERIFICATION-MATRIX.md)للقراءة فقط في المهمة دي؛تشغيلهاقديكتب DB حتى SQLite،فلمتُشغّل. Clientfetchtests هناكلها mocked. Browser/Dartbuildtests ومحاولات SMTP/OTP الحقيقيةبراالـ scope الحالي ومحتاجة بيئة وصلاحية متفق عليهم.

## أسئلة deployment لازم مالك المشروع يثبتها قبل production

- ActualAPIbase و Adminoriginallowlists و same-sitecookiedelivery في browser؛لا infer من values في captures.
- maildelivery والـ effectivepolicyconfig؛الأرقامالموثقة defaults مشقراءة liveproductionconfig.
- React/router نسخالمشروعو Flutter/DartSDK و securestorageadapter؛مفيشدُفعت dependencies لـ Laravellab.
- إمتى product يحب UX تعرض reauthentication أو explicitrestart بعد Bearerchallengecodeexpiry؛الـ backend الحاليمافيهوش hardchallenge-tokenexpiry مستقلةعن code TTL.
- لو nativeglobal-logout مطلوب:API مخصصةمشمتاحةبالـ Bearer حاليًا؛أيإضافةمحتاجة backendproposal وموافقةمنفصلة.
