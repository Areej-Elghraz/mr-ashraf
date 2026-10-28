> Historical lab delivery evidence. Private raw exports, canonical backups and merge-audit inventory remain in the lab. For this checkout see [the integration execution report](../../../docs/auth-v2/INTEGRATION-EXECUTION-REPORT.md); included hash-only baselines are historical, not an integration-source baseline.

# Offline delivery report

## Counts والمقارنة

| input/output | requests | folders | saved responses | requests with examples |
| --- | --- | --- | --- | --- |
| Latest manually tested export | 160 | 10 | 164 | 160 |
| Existing generated Auth V2 | 160 | 10 | 127 | 124 |
| Previous merged Collection | 160 | 10 | 160 | 156 |
| Frontend-safe Collection | 160 | 10 | 164 | 160 |

كل requests نفس الأسماء والترتيب والـ transportdefinitions والـ auth والـ scripts بعدتجاهل JSONobjectkeyorder. مفيش API behavior change. الـ latestexport مافيهوش request IDs أو example IDs؛الـ generator بيوفّر stableIDs للـ requests. نصوص exec فيكل scripts مطابقةللـ working tested export؛مفيش استبدال بنسخة قديمة.

الـ export بيغيّر metadata:PostmanID/account-exporter/workspacelink،بيحذف info.version و variable.type،و folder05displaylabel اتحوّل لـ Postmanplaceholder. نسخة المشاركة بتستخدم generatormetadata النظيفةوالـ stablefolderlabel،من غير requestorder/body/script/authchange. الـ runtimevariables مفيهاشقيممعبّاةغير missing_id؛لمتُنسخ state شخصيةللـ teammate.

Guardedappend-onlymerge ضد previousmerged: **4added /160incomingdeduplicated /0rejected**. الإضافات 07.29(phoneREVERTissuance)،07.30(phoneREVERTverify)،07.31(finalBearerpasswordlogin)،07.32(finalBearerOTPverify)،كلها captured200 بقيمهاالحقيقيةقبل redaction. كل canonicalentries القديمةمحفوظة؛الـ backup اتعملقبل write باسمهالموثقفي`example-merge-audit.json` (private lab evidence; not bundled)،والـ backup نفسهخاصبالـ lab ومشداخل sharefolder.

الثلاث duplicate-contententries القديمة موجودة للحفاظ على كل savedentry:02.06extra1،09.11extra2. No duplicateexample IDs(الـ exports مافيهاش IDs أصلًا). مجموع distinctsanitizedcaptures161 والمجموعالمحفوظ 164. كل latestcapturemultiset مطابقبعد sanitize،مشمجرد set بتتجاهلالتكرار. مفيش ambiguousassociation أو conflictingID فيالمدخلاتالفعلية. 06.10historicaloriginalRequestplaceholder`{{otp}}`بدل`{{dyn_otp}}`محفوظومعروف؛مش secret ولا transport تغييرللطلبالحي.

09.04 لسه captured**HTTP200**مع expected401 و RECAPTURENEEDED؛لا status/body اتحوّللعشان test ينجح. Capture لوحدهلايثبت backendtestpass.

## Hashes والخصوصية

Latest export (private, unchanged):1,410,934bytes،SHA-256:

```text
e9b5569a8ca80027a56d2ac0516f694b1daafa73e6cc348cd4e403edff9d8168
```

Frontend-safe output: **1,869,416 bytes**، SHA-256:

```text
88d4b5488bf6e5e002d01d8b9d57bcff9ab95bc5694b8fd31231f5e0ff291c80
```

Canonical backup before append: `postman/examples/auth-v2.saved-examples.json.before-merge-11859039714b94267a86b2480a5f773803e6e78f83f7dbc055d1167bda036244.bak`، 612,648 bytes. نسخة داخل الـ lab فقط، مش ملف مشاركة.

Hashes لكل الـ 281 ملفالموجودينقبل الشغل(backend/config/routes/bootstrap/generator/Environment/inputCollections)في[source-baseline.json](source-baseline.json). Manifest الـ 164responses و hash نسخةالمشاركةفي[documentation-manifest.json](documentation-manifest.json). دي hashes ومراجعفقط،مش secretvalues أو rawsnapshots.

Shareableartifact [../../mr-ashraf-auth-v2-frontend-safe.postman_collection.json](../../mr-ashraf-auth-v2-frontend-safe.postman_collection.json)اتعملعلىمرحلتين:normaldeterministicbuilder باستخدام updatedcanonicalstore،ثم sharingtransform محددود eterministic. الـ transform يزوّد redaction للـ originalRequestbody/query/auth/headers/URL،cookieheaders/values،secretresponsefields والـ personaluserfields؛يحتفظبـ HTTPcodes،publicerrorcodes،timers،و non-secretmetadata. user.id=0 و created_at=2000-01-01 قيم synthetic للخصوصية؛schema والـ types متوضحةفيالدليل.

Existingstoresanitize بيحافظعلى snapshots القديمة؛إحنا**ماعملناش destructiverewrite للـ store عشانالشير**. الـ additionalsharingtransform بيشتغلعلى copies فقط. عشانكده futurebuilder يرجعكل captures،وعشانتطلعنسخة frontend-safe بنفس ال redaction لازم apply نفس الـ transform. rawlatestexport والـ canonicalbackups مشملفاتمشاركة.

## Files created / updated

- Updatedonlyauthorizedcanonicalstore:`postman/examples/auth-v2.saved-examples.json`بالـ append-onlymerge؛backup محليقبلها.
- Createdfinalfrontend-safeCollection،و stagingartifacts في`postman/tools/frontend-safe-build/`(Collection+empty-secretEnvironmenttemplate،لا import حصل).
- CreateddocumentationfilesREADME و 01–12،generatedrequest/response/matrixreferences،JSONinventory/manifests/validation،و React/Dartsamples داخل المجلد ده.
- Createddocumentation/sharing-onlytools:`postman/generator/frontend_safe.cjs`،`frontend_contracts.cjs`،`build_frontend_docs.cjs`،`verify_frontend.cjs`.
- **Noexistingbackend/requestgenerator/test/script/Environment/inputCollectionwasmodified.** مفيش PHP تغييرجديد،ولا Formatter اتشغّلعلى workingbackend،ولا dependencies اتضافت.

## Reproducible offline commands

من root الـ lab في PowerShell:

```powershell
$latestExport = Get-ChildItem -LiteralPath postman -Filter '*with-all-responses*' | Select-Object -ExpandProperty FullName

# The apply command below was run once, only after a successful preview and backup.
# Do not reapply against the old merged authority after the canonical store has advanced.
php postman/generator/import_examples.php --from=$latestExport --merge-against=postman/mr-ashraf-auth-v2-merged.postman_collection.json --report=postman/docs/auth-v2-frontend/example-merge-audit.json --apply

# Rebuild into staging; never overwrite either original export or existing generated/merged input.
php postman/generator/build_auth_v2.php --out=postman/tools/frontend-safe-build

# First creation refuses overwriting an existing sharing file; --check verifies future rebuilds.
node postman/generator/frontend_safe.cjs --check
node postman/generator/build_frontend_docs.cjs
node postman/generator/verify_frontend.cjs
php postman/generator/merge_examples_test.php
node postman/generator/sandbox_sim.cjs postman/mr-ashraf-auth-v2-frontend-safe.postman_collection.json auth-v2

# Exact generator-byte rebuild compatibility on the standard staged artifact:
php -d sys_temp_dir=E:/labs/mr-ashraf-auth-v2-lab/postman/tools postman/generator/verify.php --target=auth-v2 --collection=E:/labs/mr-ashraf-auth-v2-lab/postman/tools/frontend-safe-build/mr-ashraf-auth-v2.postman_collection.json --rebuild-check

# Full static/safety validation of the separately sanitized sharing artifact:
php -d sys_temp_dir=E:/labs/mr-ashraf-auth-v2-lab/postman/tools postman/generator/verify.php --target=auth-v2 --collection=E:/labs/mr-ashraf-auth-v2-lab/postman/mr-ashraf-auth-v2-frontend-safe.postman_collection.json
```

الـ checks الآليةونتيجتهافي[offline-validation.json](offline-validation.json). fullstaticstaging بيشمل deterministicrebuild،والـ sharingtransform له bytecheck مستقللأن redactedbodies مش بالضرورةنفس JSONbytes بتاعة normalbuilder. Directrebuildcomparison بين frontend-safe والـ normalbuilder مشاختبارصحيح؛لازم same2-stagepipeline.

## النتائج الفعلية للـ validation

- Normal staged Collection: **16/16 checks passed**، بما فيها deterministic byte-identical rebuild.
- Frontend-safe Collection: **15/15 checks passed** (نفس static/safety checks بدون المقارنة الخاطئة بين redacted artifact وnormal builder).
- Sharing transform `--check`: byte-identical، وكل latest saved-capture multiset محفوظ تحت request الصحيحة.
- Frontend offline verifier: **8 checks passed**؛ source baseline، full documentation coverage، secret scan، nested snapshot redaction، links/anchors، real guard simulation، وmock fetch flows.
- Existing sandbox: **7 scenarios، 0 errors**، وكل160 response script اتجرّبت ضد4 mock response shapes؛ issuance matrix وexact paused retry وunclassified429 fail-closed شغالين.
- Existing pure merge tests: passed. JavaScript syntax checks على الأدوات الجديدة و`spa-client.mjs`: passed.
- JSX compiler وDart SDK مش متاحين؛ لا ادعاء إن JSX/Dart اتبنوا أو اتجرّبوا فيbrowser/native runtime. مفيش dependency install اتعمل.

الـglobal secret scan بيفحص قيم المصدر الخاصة من غير ما يطبعها. لو اسم الحساب كلمة role عامة زيAdmin، ظهورها فيrequesttitles مشتسريباسمشخصي؛ كل`data.user.name` نفسه لازم يكون`<redacted-name>`، ومعاهid/date/email/phoneمتحققمنهمstructurally. Fixedwrong-code/wrong-passwordfixturesفي**live request definitions** مقصودةلـnegative tests ومشأسرارحقيقية؛فضلتزيماهيعشانمايتغيرشالسلوك. SavedoriginalRequestcopiesاتعمللهاredactionبشكلأوسع.

## Broken-chain conclusion والحدود

السبب المحدد: **07.11 هي registered chain start**. عنوان 07.13 فيه positive issuance “start”، لكن start flag بتاعتها0. حالةbroken بتمنع07.13 قبل أيHTTP. فيه intended restart من أولrequest مسجّلة؛ الرسالة ممكن تتفهم غلط بسبب أسماءsteps. تغيير الحالة يدويًا لـok بيتجاوز Postman prerequisite state، مش backend authorization. لم يتم تطبيق patch أو restart أو تعديل للـchain. التفاصيل في[09](09-POSTMAN-USAGE.md).

مفيش backend defect مثبت من سلوكskip اللي المستخدم وصفه، ولاbackend patch اتطبق. اختلاف معنىBearer challenge TTL الموضح فيArchitecture مصدرهcode والـtests، ومش إثبات علىvulnerability مرتبطة بمشكلةالـchain. لو مطلوب تغيير سياسةhard expiry، ده يحتاج قرار وتصميم واختبارات منفصلة قبل أيpatch.

React fetch sample اتختبر بـmock transport، مشbrowser integration. JSX/Dart محتاجينSDK/build/tooling في مشروع العميل؛ مفيشinstallation أوnetwork حصلوا هنا. Backend test methods اتقرت لكن لم تُشغّل لأنDB writes خارج التصريح. Effective production config، CORS/SameSite delivery، mail delivery، وreal OTP/session/token revocation لم تُختبر هنا. دولintegration checklist، مش ادعاء بنجاحlive.

**لم يتم إرسالHTTP، إصدارOTP، تعديلDB، تغييرbackend أوPostman behavior، الكتابة فوقoriginal exports، الوصول لـproduction، أوعملcommits/deployments.**
