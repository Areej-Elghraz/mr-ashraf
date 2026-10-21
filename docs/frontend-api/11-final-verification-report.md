# 11 — Final Verification Report (Frontend handoff)

> 🕰️ **سجل تاريخي — 2026-10-09 (commit `ed79528`).** التقرير محفوظ زي ما هو؛ أرقامه (89 route، 545 test) وقتها. الحالي: **96** route ([00-overview.md](00-overview.md))، ومعاهم الإشعارات والكتالوج والـ rate limits وحدود البحث/الفلاتر ([08](08-errors-and-shared-rules.md#rate_limits)).

> **نوع المراجعة:** قراءة فقط — الملف ده هو الحاجة الوحيدة اللي اتعملت. مفيش تعديل في الكود أو التستات أو الداتابيز أو باقي ملفات الدليل.
> **التاريخ:** 2026-10-09 — على `main` (`ed79528`) + التعديلات غير المتعملها commit (قسم 8).
> **الطريقة:**
> - `route:list` + سكريبت مقارنة مع جرد ملف 09.
> - 205 request حقيقي (harness مؤقت في الـ scratchpad برّه الريبو، in-memory SQLite) اتقارنت رسايلهم بالدليل.
> - probe إضافي للحالات الحساسة.
> - تشغيل التستات و Pint.

---

## 0. الخلاصة

| | النتيجة |
|---|---|
| Endpoints شغالة (`route:list`) | **89** |
| Endpoints موثّقة في الجرد (09) | **89** — تطابق 1:1، مفيش ناقص ولا زيادة ولا تكرار |
| موثّقة في المرجع (01–06) | **89/89** — كل path موجود، وكل endpoint ليه قسم واحد |
| Disabled (متعمدة) | 5 — متوثقين ومتميزين |
| غير متنفذ | Catalog، Notifications — متوثقين كـ "مش موجود" |
| رسايل حقيقية مش موجودة في الدليل | 2 (رسايل validation فرعية) |
| تناقضات بين الدليل والكود | **2** (قسم 3) — مش blockers |
| Full test suite | ✅ 545 tests — 530 passed، 15 skipped (متعمدة)، 0 failed |
| Pint `--test` | ملف واحد بس: `NestedProductController.php` (الـ `foreach` المحفوظ عن قصد) |
| **الحكم** | ✅ **جاهز للتسليم** مع ملاحظات توثيق بسيطة (قسم 9) |

---

## 1. Active endpoint count

```
php artisan route:list --path=api --except-vendor   ⇒   Showing [89] routes
```

| المجموعة | العدد | Auth |
|---|---|---|
| `auth/*` | 12 | 4 none (login/forgot/verify-otp/reset)، 1 refresh token، 7 access token |
| `public/*` | 18 | none |
| `admin/*` | 59 | access token (`auth:sanctum` + `abilities:access`) |
| **الإجمالي** | **89** | |

## 2. Documented endpoint count

**تحقق آلي (سكريبت على `route:list --json` وجرد 09):**
| الفحص | النتيجة |
|---|---|
| صفوف الجرد في 09 | 89، أرقام 1..89، كلها مختلفة |
| موجود في `route:list` ومش في الجرد | ∅ |
| موجود في الجرد ومش في `route:list` | ∅ |
| paths موجودة في `route:list` ومش مذكورة في 01–06 | ∅ |
| عناوين أقسام مكررة لنفس الـ endpoint | ∅ |

**عناوين الأقسام لكل ملف:** 01=12، 02=15، 03=20، 04=16، 05=19، 06=2 ⇒ 84 عنوان لـ 89 endpoint.

الفرق 5 = أقسام **مجمّعة** (endpoint اتنين في قسم واحد) — كل endpoint موثّق **مرة واحدة**:
| الملف | المجمّع |
|---|---|
| 04 | `verify` + `unverify` (§16–17) |
| 05 | public + admin `contact-information` GET (§2/§9) |
| 05 | §5 public app-links GET و §13 admin app-links GET — عناوين من غير الـ path الكامل (بس الـ path مذكور في جدول الملف) |
| 06 | public + admin `hero` GET (§1–2) |

**Disabled (5)** — متوثقين في 00 و 09 كـ "معطّلة عن قصد" مع البديل، ومش داخلين في الـ 89:
- `GET public/categories/{category}/products`
- `GET public/categories/{category}/suppliers`
- `GET admin/{categories,suppliers,products}/trashed/{id}`

**غير متنفذ:** Catalog و Notifications — مذكورين في 00 و 09 كـ "مش موجود"، ومفيش endpoints متخترعة.

---

## 3. Missing or mismatched contracts

### 3.1 تناقضات (الدليل بيقول حاجة والكود بيعمل غيرها)

| # | الملف | الدليل بيقول | الكود فعلياً (متجرب) | الخطورة |
|---|---|---|---|---|
| M1 | `02-categories.md` §7 (`is_visible` في PATCH) | "`true` = show (**زي endpoints hide/show**)" | `PATCH {is_visible:true}` لما الأب مخفي ⇒ **200** `تم تحديث التصنيف بنجاح.` و `data.is_visible: false`. **مش 409** زي `POST /show` | متوسطة — الفرونت ممكن يفتكر إن الإظهار نجح |
| M1 | `03-products.md` §8 (`is_visible: true = show`) | نفس المعنى (ضمني) | `PATCH {is_visible:true}` لما المورد مخفي ⇒ **200** `تم تحديث المنتج بنجاح.` و `data.is_visible: false`، بينما `POST /products/{id}/show` ⇒ **409** `لا يمكن إظهار المنتج قبل إظهار المورد التابع له.` | متوسطة |
| M1 | `04-suppliers.md` §8 | نفس المعنى (ضمني) | نفس المنطق (`setSelfVisibility`) — بيشيل سبب الإخفاء الذاتي بس، ومن غير 409 | منخفضة (المورد مالوش dependencies) |
| M2 | `06-hero.md` جدول 422 | `{ "title": [...max 30...] }` (placeholder) | `{ "title": ["يجب ألا يكون طول العنوان أكبر من 30 حرفًا."] }` | منخفضة |

**تعليق M1:** السلوك نفسه **مطابق للقواعد** (`CLAUDE.md` §10.2: "`is_visible=true` must never bypass another active visibility cause") — الغلط في **الوصف** بس. التوصيف الصح:
- PATCH بـ `is_visible:true` بيشيل سبب الإخفاء اللي مصدره العنصر نفسه.
- لو فيه سبب تاني (أب/مورد/تصنيف مخفي) العنصر **يفضل مخفي** والـ response **200**.
- الفرونت لازم يتشيّك على `data.is_visible`، أو يستخدم `POST …/show` عشان ياخد 409 بـ `blocking_dependencies`.

### 3.2 رسايل حقيقية مش موجودة نصاً في الدليل

| الرسالة | الحقل | ملاحظة |
|---|---|---|
| `حقل أقصى مدة للتوصيل بالأيام مطلوب عندما يكون توفر التوصيل هو true.` | `delivery_to_days` | الدليل بيذكر نظيرتها لـ `delivery_from_days` بس |
| `يجب ألا يكون طول اللون أكبر من 500 حرفًا.` | `color` | الدليل بيقول "max 500" من غير النص |
| (من الـ probe) `يجب أن يكون أقصى مدة للتوصيل بالأيام أكبر من أو يساوي 5.` | `delivery_to_days` | rule `gte` — الرقم ديناميك (= `delivery_from_days`) |

باقي **كل** رسايل النجاح والخطأ اللي طلعت من الـ 205 request موجودة نصاً في الدليل، والـ status codes اللي اتشافت كانت: 200، 201، 400، 401، 403، 404، 405، 409، 422، 429.

### 3.3 التحقق من العقود اللي اتغيرت مؤخراً (كلها ✅ مطابقة)

| التعديل | الكود (متجرب) | الدليل |
|---|---|---|
| H — Admin product show includes | `?includes[]=mainImage&includes[]=galleryImages` ⇒ المفتاحين موجودين | 03 §7 ✅ |
| D — empty `specifications` | 0 مرة `"specifications":[]` و 19 مرة `"specifications":{}` في كل الـ responses | 03، 08، 09 ✅ |
| L — `links.next` | الـ harness بيبعت `Content-Type: application/json` في الـ GET، و `links.next` فيه `featured_reference_time` في `public/products` و `admin/products` و `suppliers/{id}/products` | 03، 08، 09 ✅ |
| B — Public statistics | مورد مخفي + تصنيف مخفي ⇒ كل الأرقام 0؛ والـ tests بتثبت التساوي مع `meta.total_count` بتاع الـ listings | 05 ✅، `CLAUDE.md` §13 ✅ |
| I — Hero messages | `تم جلب بيانات الواجهة الرئيسية بنجاح.` (GET public/admin)، `تم تحديث الواجهة الرئيسية بنجاح.` (PATCH) | 06 ✅ |

### 3.4 باقي المجموعات (مطابقة)

| المجموعة | النتيجة |
|---|---|
| Auth/OTP | مطابق: حقول التايمر (forgot: 2، change: 4)، cooldown + `retry_after_seconds`، grant 600s، الـ OTP يستخدم مرة، إلغاء الـ tokens، 403 لنوع token غلط، 401 بعد refresh/logout |
| Multipart / `POST` + `_method=PATCH` | مطابق: hero, about, category, supplier, product images |
| Restore / force | مطابق: 409 للـ guards، 200 = العنصر رجع، `confirm` مطلوب، `data: {}` في force |
| Errors envelope | مطابق: `errors: {}` فاضي، `data: {}` للعمليات من غير بيانات، `[]` للـ collections |

---

## 4. Documentation coverage gaps (الفرونت ممكن يخمّن)

| # | الفجوة | فين | الأثر |
|---|---|---|---|
| G1 | سلوك PATCH `is_visible:true` لما فيه مانع (M1) | 02/03/04 | الفرونت ممكن يعرض "تم الإظهار" والعنصر لسه مخفي |
| G2 | نص رسالة max للـ Hero title (M2) + رسايل 3.2 | 06، 03 | بسيطة — الفرونت المفروض يعرض نص السيرفر |
| G3 | مفيش JSON كامل لبعض responses بتاعة الأدمن: supplier trashed item، admin categories index/children، hide/show/verify (مكتوب "+ Resource") | 02، 04 | بسيطة — الشكل = الـ Resource الموثّق فوق |
| G4 | CORS مش متوثق | — | الفعلي (Laravel default): `paths: api/*`، `allowed_origins: *`، `supports_credentials: false` ⇒ React من أي origin بـ Bearer token **شغال**. ممكن الإنتاج يحتاج تقييد (قرار deployment) |
| G5 | بعض الأقسام مجمّعة أو عناوينها من غير الـ path الكامل (05 §5/§13) | 05 | تنظيمية |
| G6 | ملف 10 فيه أقسام "قبل التصليح" بنصوص قديمة ("البانر"، `Product::count()`، `specifications: []`) | 10 | تاريخية ومعلّمة ✅ — بس ممكن تلخبط القارئ لو قرأها لوحدها. المرجع الحالي = 00–09 |

**Flows (07):** login/refresh/logout، forgot→reset، change email/phone/password، product create/edit/images، deletions، public browsing/search/filter/pagination، hero — **كاملة**. الـ restore flow اتحدّث (refetch). Platform content مغطي في 05 + 07 §9.

---

## 5. Frontend integration blockers

**مفيش blockers.**

مفيش endpoint موثّق مش شغال، ولا عقد متكسر، ولا flow ناقص خطوة. الفجوات في قسم 4 بتتحل بقراءة الـ response (`data.is_visible`، رسالة السيرفر).

---

## 6. Remaining known limitations (مقصودة / محتاجة قرار — مش bugs)

| # | القيد | المرجع |
|---|---|---|
| 1 | مفيش sort selector (ترتيب ثابت)، مفيش numbered pagination، مفيش بحث موحّد | 10 §2 |
| 2 | `paginate=0` max 16 (default 4) | 08، 10 F |
| 3 | `delivery.areas` غايب لو التوصيل متاح ومش مطلوب `deliveryAreas` | 03، 10 C |
| 4 | حقول OTP مختلفة بين forgot و change-* (المشترك: `expires_in` + `resend_after_seconds`) | 01، 10 E |
| 5 | أرقام الموبايل/واتساب: قاعدة واحدة (أرقام ASCII و `+` اختيارية، max 20 حرف، `PHONE_MAX_LENGTH`) للأدمن والمورد والمنصة | 10 K |
| 6 | `years_of_experience`: `null` في about و `0` في statistics | 05 |
| 7 | ترتيب سلة المنتجات = ترتيب الـ index، مش `deleted_at` | 03، 09 |
| 8 | الـ 429 مفيهوش header `Retry-After` (الـ body بس) | 08 |
| 9 | مفيش contact form، خريطة، Terms of Service، Dealing Guide endpoints (و`CLAUDE.md` §13 بيعتبر ToS مطلوبة) | 10 §2.8–2.9 |
| 10 | `suppliers/{id}/products` في GET من غير JSON Content-Type: `links.next` فيه `supplier_ids[0]={id}` زيادة (نفس الفلتر — مش مؤذي) | 10 L |
| 11 | `SendPasswordResetOtp`: `release()` no-op تحت `dispatchSync` (مفيش retry لفشل إرسال الإيميل) | 10 §6 |
| 12 | Dead code: `StoreSupplierContactRequest`، `PlatformStatistic.launch_date`، attribute `address` في lang | 10 §6 |
| 13 | `change-email` بيعتبر تغيير حالة الحروف بس إيميل جديد | 10 §6 |

---

## 7. Test results

| التشغيل | النتيجة |
|---|---|
| Focused (التعديلات الأخيرة): `ProductIncludesAndSpecificationsShapeTest`، `CursorLinksContentTypeTest`، `PublicStatisticsEligibilityTest`، `HeroTest` | ✅ **70/70** passed (739 assertions) |
| Full suite `php artisan test --compact` | ✅ **545 tests: 530 passed، 15 skipped، 0 failed** (4435 assertions) |
| الـ 15 skipped | متعمدة: `tests/TestCase.php` ⇒ `markTestSkipped('Endpoint intentionally disabled for future use.')` لتستات الـ 5 routes المعطّلة |
| `vendor/bin/pint --test` (الريبو كله، من غير تعديل) | ❌ ملف واحد: `app/Http/Controllers/Public/NestedProductController.php` (`no_trailing_comma_in_singleline`, `whitespace_after_comma_in_array`) — ده الـ `foreach` المحفوظ بطلب صريح ومتلمسش. كل الملفات المتعدلة نظيفة |
| Read-only harness (205 request) + probe | ✅ مفيش تعديل في الريبو أو الداتابيز (in-memory SQLite) |

---

## 8. Changed / untracked file summary (`git status`)

**Modified (tracked):**
| الملف | التعديل |
|---|---|
| `app/Http/Controllers/Admin/ProductController.php` | H: `mainImage`, `galleryImages` في allow-list الـ show |
| `app/Http/Resources/ProductResource.php` | D: الـ items من `resolve()` في `formatCollectionData` |
| `app/Models/Product.php` | L: `featured_reference_time` في الـ query bag |
| `app/Models/PlatformStatistic.php` | B: counts بالـ public eligibility scopes |
| `app/Http/Controllers/Admin/PlatformContent/HeroController.php` | I: رسالتين |
| `app/Http/Controllers/Public/PlatformContent/HeroController.php` | I: رسالة |
| `tests/Feature/HeroTest.php` | I: 3 assertions |
| `CLAUDE.md` | §13: قاعدة الـ public statistics |

**Untracked (جديد):**
| الملف | |
|---|---|
| `tests/Feature/ProductIncludesAndSpecificationsShapeTest.php` | 14 test (H، D) |
| `tests/Feature/CursorLinksContentTypeTest.php` | 17 test (L) |
| `tests/Feature/PublicStatisticsEligibilityTest.php` | 14 test (B) |
| `docs/frontend-api/` (00–11) | الدليل + المراجعة + التقرير ده |
| `docs/frontend-api.rar`، `docs/frontend-api.zip` | ⚠️ **مش من عملنا** — أرشيفات اتعملت برّه الجلسة؛ غالباً نسخ **قديمة** من الدليل قبل التصليحات الأخيرة. متتسلمش للفرونت من غير ما تتحدّث أو تتشال |

مفيش migrations، ولا تغيير في الداتابيز، ولا commit/push.

---

## 9. Final handoff readiness verdict

### ✅ READY FOR FRONTEND HANDOFF — مع 4 ملاحظات توثيق غير مانعة

1. **G1 / M1 (أهمها):** بلّغ الفرونت إن `PATCH … {is_visible:true}` ممكن يرجع 200 والعنصر لسه مخفي — يعتمد على `data.is_visible`، أو يستخدم `POST …/show` عشان ياخد 409 بالسبب.
2. **M2 + 3.2:** نصوص رسايل validation ناقصة في الدليل (الفرونت يعرض رسالة السيرفر).
3. **G4:** CORS مفتوح (`*`) من غير credentials — شغال مع Bearer؛ قرار تقييد الـ origins في الإنتاج.
4. **الأرشيفات** `docs/frontend-api.{rar,zip}` ممكن تكون قديمة — سلّم فولدر `docs/frontend-api/` الحالي.

**اقتراح (يحتاج موافقة — مش متعمل):** تعديل توثيق صغير لـ M1 و M2 و 3.2 في 02/03/04/06، ثم commit منطقي للتعديلات (H، D، L، B، I + tests + docs).

---

## 10. Post-report documentation corrections (2026-10-09)

اتطبقت بعد التقرير ده (توثيق بس — مفيش تغيير في الكود):

| البند | التصحيح | الملف |
|---|---|---|
| M1 / G1 | جدول مقارنة PATCH `is_visible:true` (200 + `data.is_visible: false` لو فيه مانع) vs `POST …/show` (409 + `blocking_dependencies`) للمنتجات والتصنيفات؛ والمورد متوثق لوحده (مالوش مانع خارجي ⇒ PATCH بيظهّره، والـ show مبيرجعش 409 عملياً) | 02، 03، 04، 08 |
| M2 | رسالة الـ Hero الحقيقية: `يجب ألا يكون طول العنوان أكبر من 30 حرفًا.` | 06 |
| 3.2 | رسالتين `delivery_to_days` + رسالة `color` max 500 بالنص | 03 |
| G3 | JSON كامل حقيقي بدل "+ Resource": product store/hide، category update/hide/destroy/restore/admin index، supplier store/public show/trashed | 02، 03، 04 |
| G4 | قسم CORS (الإعداد الافتراضي، من غير credentials، وتقييد الإنتاج قرار deployment) | 08 |
