# استخدام Postman والفرق عن production API

## Import للـ teammate من غيرفقدان Environment

1. شاركفقط [frontend-safe Collection](../../mr-ashraf-auth-v2-frontend-safe.postman_collection.json) ومعاهاالدليل ده؛rawexport خاصبصاحبه،والـ backups والـ logs مشضمنالمشاركة.
2. في Postman اختر Import→Files والملف frontend-safe. لوفيه existingCollection بنفس ID،اختار copy/keepboth. لو المتاح replace بس،الغِالخطوة لحد ما صاحب الـ Collection يحفظ runtimevalues محليًا؛ماتفترضشإنالـ app هيحافظعليها.
3. الـ Collection مافيهاش Environmentcredentials؛اختار Environment الـ lab المصرحبيها. بالنسبة لمستخدم جديد،اعمل Environment شخصيةبـ base_url الـ labAPIprefix`/api/v1`،spa_origin المسموح،admin_identifier/admin_password و admin_email/admin_phone الحقيقية من صاحب الحساب بطريقة خاصة. حط tokens/OTPs/passwords كـ secretcurrent/localvalues فقط؛ماتعملش share/export للقيمدي.
4. خليكعلى localisolatedlab؛ماتفعّلش allow_remote_admin ولا flags الحساسةعشانتتجاوز guard. الافتراضيالمولّديسمح SPAlogin،الليقديبعت OTP فعليلوضغطت passwordstep؛Import لوحدهمش networktest،ومايشغّلش Runner تلقائي.
5. Newrun مقصودةفقط:00.01 بتشيّك health/config وتمسح runtimeCollectionstate. **ماتشغّلهاشلاستكمال run قديمة**؛صاحبالـ run لازميحتفظبكل chain/cookie/CSRF/challenge/pacingvariables بنفس قيمها ويعيدها للنسخة الجديدة بعد التحققإننفس الـ lab/الحساب/run.
6. codesteps يدوية:login_otp للـ login،step_up_otp للـ step-up،otp للـ legacyreset/email/phone. Scripts بتنقل code لـ dyn_*وتمسحه عشان ما يتعادش. SavedResponseExamples مش مصدر أكواد أو توكنات صالحة.
7. اقرااسم request وال expected status والـ flag والـ description قبل Send. بعض الطلبات مقصود تفشل 401/403/419/422/429،وبعضها يلغي كل مداخلات الحساب أو يغير credentials. teammatefrontend مشلازميشغلكل ال negativeprobes عشانينفّذ login.

مسارمشاركة examples المولّد normalizesIDs/metadata منالـ generator بعد التأكدإن currentrequestdefinitions/scripts مطابقةللـ latesttestedexport. الـ latestexport غيّر displayname لـ folder05 إلى placeholder من Postman`{{bearer_token_...}}`؛نسخة المشاركة بتستخدم الاسم الثابت`05 – Bearer Authentication`الموجودفي generator. ده displaylabel بس؛no requestname/order/auth/scriptchange. ExporteraccountID و workspacecollectionlink مابيطلعوشفي shareableartifact.

## Postman-only mechanisms — ماتنفّذهاشفي frontend

| Mechanism | وظيفتهافي Postman | مقابلهافي frontend |
| --- | --- | --- |
| SafetyGuard / request identity registry | يرفض requests متعدلة أو غير مصرح بيها قبل Send | مش serverauth؛frontend يعتمدعلى backendmiddleware |
| chain_* و*_wait | ترتيب manualtests وحفظحالة ok/paused/broken | businesspending/full/gueststates من API،مفيش chainflag يتبعت |
| pace_* | client-sidebudgethistory/delay داخل Postman | UIrate-limitpolicy وتايمرزمن server؛مايتنسخش state |
| allow_* | opt-in لـ testgroups بتبعت OTP/تغيّر state | مش permissionclaims ولاعناصر body للـ backend |
| postman_step query | يميز testscenario/signature | مش APIrequirement؛احذفهمن productioncalls |
| spa_cookie_a / spa_csrf_a وأجهزة a/b/e | محاكاة أجهزة متعددة في Postman من غير browsercookiejar التلقائي | المتصفحهوبيدير cookie؛ما تحاولشتقرأ HttpOnly |
| savedresponses | snapshots للفهموممكن expected-failure | مش APIcache ولا tokenissuer ولا testpasscertificate |
| expectedfailuretest | يثبتالرفض | ماتحوّلوشلـ UIflow ضروريوما ترجّعش 200 مصطنع |

## التحقيق:ليه 07.13 اتخطّتوالرسالةبتقول restart؟

الحالة اللي المستخدم شافها`chain_otp_email=broken`. implementation المسجل للـ chain:

| request | المعنى | chainStart في registry |
| --- | --- | --- |
| **07.11** POSTchange-email/verify | verifywithoutpending،expected400negativeprerequisite | **1** |
| **07.12** POSTchange-email | newemail=current،expected422negativeprerequisite | 0 |
| **07.13** POSTchange-email | عنوانه start:OTPtoNEWemail،expected200 | **0** |
| 07.19 | revertissuance بعد cooldown | 0 |

المصدر:[folder_otp()](../../../postman/generator/folders_write.php) بيحط chain('otp_email')حوالين 07.11 وما بعدها. [req()](../../../postman/generator/lib.php) بيدي startflag لـ**أول request داخل chain**،مشأول positiveissuance. [collection_prerequest()](../../../postman/generator/scripts.php) بيعمل reset للـ ok فقطللـ startflag،وبيمنعباقي requests لو state مش ok أو pausedresumable.

فـ“run the first request of the chain”المقصودبيها**07.11**،مشالـ request07.13 الليعنوانه start. الرسالة ممكن تكون مضللة للمستخدم بالذات عشان title07.13؛دي Collectionstatemanagement/wordingissue،مش backenddefect. الـ skippedrequest ما اتبعتتشأصلًا،فالـ backend مشمسؤولعن skip. offlineguardcheck أكد broken→07.13blocked،و 07.11 عنده intendedrestartflag،والـ sameguardstillblocksflag/authidentityviolations.

## manuallysettingok عملإيه؟

نقطة scope مهمة: الـguard بيقرأ `chain_otp_email` صراحةً من **`pm.collectionVariables`**. وجود Environment variable بنفس الاسم مش هو مصدر قرار الـguard. الـexport الحالي قيمruntime فيه فاضية، فمش ممكن نعرف منه لوحده أنهي scope اتغيّر يدويًا وقت الاختبار. لو اللي اتغيّر هو Collection state، ده بيسمح بتجاوز تاريخPrerequisites الخاص بـPostman؛ تغيير Environment copy بس مش general reset للـchain.

وبالنسبة للـ429 القديمة على07.19: `OtpService::claimCooldown()` بيرفض قبل كتابةOTP أو تعديلpending target، و`AuthController::changeEmailInitiate()` بيكتبpending email بعد نجاحالإصدار فقط. metadata المتاحة في الرد اللي المستخدم عرضه متوافقة معcooldown صحيحة منالسيرفر، منغيردليل علىbackenddefect. ده تحليل source والرد السابق، مش إعادةتنفيذ للطلب.

تغييرالحالةلـ ok سمحبتجاوز**تاريخ prerequisites الخاصباختبارات Postman**07.11 و 07.12،وبعدها الطلبالـ positive اتنفذبـ credentials الفعلية. دهمايلغيش serverchecks للـ accessability/full session/current password/validation/cooldown/OTPbinding/revocation؛عشان كده مفيش استنتاج إن backendauth اتكسرت. لكنهبرضهمش generalrecovery آمنة:ممكنيتجاوز failedstate/assertions أو pendingchange قديمويطلب OTP غيرمقصود.

وجود restartmechanism في الـ firstregisteredstep مش معناه إنه آمن يتم إعادة إرساله في مرحلة عشوائية:07.11expectednopending،وممكن pending غيرالمتوقعةتستهلك wrongcodeattempt وتفشل messageassertion. ما تعملش flagfabrication أوتبدأ emailchange من غير review للـ actualcurrentidentity/email والـ history والـ pending state. GETauth/me يتحققمناسمالحسابوال email الحالي،لكنه**مايثبتشعدموجود pendingchange ولاكل negativeassertions القديمة**.

المستخدم أكد إن workflow كملت واشتغلت؛لم يتم إعادة ضبط chain أو إعادة تشغيل أي request في المهمة دي. لم يتعدّل working Collection لعلاج مشكلة label. الـ frontend مالوش chain variables أصلاً؛يعتمدعلىالأوضاعوال codes الحقيقية في[React](04-REACT-SPA-GUIDE.md)و[errors](08-ERROR-HANDLING.md). احتفظ بالـ broken لو مفيش evidence كافية؛ما تفترضشإن ok هيترجم backend state.

## Cooldownfix المحفوظ

429 المصنف بدقة من issuance route ينقل chain لـ paused،waitmarker يسمي نفس request،ويعرض seconds. guard يسمح لنفس waiting request فقط مع باقي flag/identity/dependencychecks؛لا autosend. HTTP test تفضل failed،expected status+assertions لازم ينجحوا عشان resume. Unknown429/sendlimit/resendlimit تفضل fail-closed broken. Missingmanualcodepause لسه شغالة؛laterstep مايتجاوزش wait.

09.04savedexample لسه 200 ومعلّمعليه RECAPTURENEEDED بدل expected401. All164captures محفوظة،includingexistingduplicatecontent،من غيرأيتغييرلـ actualHTTPcodes.
