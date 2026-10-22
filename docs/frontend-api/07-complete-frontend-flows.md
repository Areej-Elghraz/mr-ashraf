# 07 — Complete Frontend Flows

كل flow هنا مبني على endpoints موثّقة في الملفات التانية. `→` = request، `⇐` = response.

---

## 1) Login + Refresh (Admin)

```
→ POST /api/v1/auth/login { identifier, password }
⇐ 200 { access_token, remember_token, user }
   خزّن الاتنين + user
```

**كل request للأدمن:** `Authorization: Bearer <access_token>`.

**Interceptor مقترح (axios):**
```js
let refreshing = null;

api.interceptors.response.use(null, async (error) => {
  const { response, config } = error;
  if (response?.status !== 401 || config._retried || config.url.endsWith('/auth/refresh')) {
    throw error;
  }
  config._retried = true;

  // single-flight: refresh مرة واحدة لكل الـ requests المتوازية
  refreshing ??= axios.post(`${BASE}/api/v1/auth/refresh`, null, {
    headers: { Accept: 'application/json', Authorization: `Bearer ${getRefreshToken()}` },
  }).then(r => {
    saveTokens(r.data.data.access_token, r.data.data.remember_token);
  }).finally(() => { refreshing = null; });

  try {
    await refreshing;
  } catch {
    clearTokens();
    redirectToLogin();
    throw error;
  }
  config.headers.Authorization = `Bearer ${getAccessToken()}`;
  return api(config);
});
```

- ممكن كمان تعمل refresh استباقي (الـ access token عمره ساعتين افتراضياً)، بس الـ response مبيرجّعش وقت الانتهاء والجلسة ممكن تتلغي بدري — الـ 401 هو المرجع الأساسي، وأي refresh استباقي لازم يمشي في نفس الـ single-flight ([01](01-authentication.md#frontend_integration)).
- refresh رجع 401 ⇒ الجلسة خلصت (14 يوم، أو login من مكان تاني، أو تغيير باسورد) ⇒ صفحة الدخول.
- 403 من endpoint أدمن = غالباً بعت refresh token بالغلط — bug في الفرونت، مش انتهاء جلسة.
- عند فتح التطبيق: `GET /api/v1/auth/me` للتأكد إن الجلسة شغالة.

> التفاصيل الكاملة في [01 — دليل الربط للفرونت](01-authentication.md#frontend_integration):
> - **Remember Me** اختيار تخزين في الفرونت (الباك إند مالوش `remember_me`؛ كل login بيرجّع الـ pair كامل).
> - **الـ refresh token بيستخدم مرة واحدة** وكل refresh ناجح بيبدّل الاتنين — عشان كده الـ single-flight اللي فوق.
> - **جلسة واحدة:** login من جهاز تاني بيلغي الـ tokens القديمة فوراً (401 من أول request).
> - **مفيش CSRF ولا cookies:** متناديش `/sanctum/csrf-cookie` ومتبعتش `withCredentials`.

---

## 2) Forgot Password → Reset

```
[شاشة 1: إدخال الإيميل/الموبايل]
→ POST /api/v1/auth/forgot-password { identifier }
⇐ 200 { expires_in: 300, resend_after_seconds: 120 }   (دايماً، حتى لو الحساب مش موجود)
⇐ 429 { errors.retry_after_seconds }  ⇒ اعرض عداد

[شاشة 2: OTP]
   عداد "إعادة الإرسال" = resend_after_seconds
   عداد الصلاحية = expires_in
   زرار إعادة الإرسال ⇒ نفس forgot-password
→ POST /api/v1/auth/verify-otp { identifier, otp: "123456" }
⇐ 200 { token, reset_grant_expires_in_seconds: 600 }
⇐ 400 "رمز التحقق غير صحيح أو منتهي الصلاحية."  ⇒ امسح الحقل، خليه يحاول تاني
   (بعد 5 محاولات غلط الكود بيبطل ⇒ لازم "إعادة إرسال")

[شاشة 3: باسورد جديد] (خلال 10 دقايق)
→ POST /api/v1/auth/reset-password { identifier, token, password, password_confirmation }
⇐ 200 ⇒ صفحة الدخول + "تمت استعادة كلمة المرور بنجاح."
⇐ 400 ⇒ الـ grant انتهى/اتستخدم ⇒ ارجع لشاشة 1
⇐ 422 ⇒ أخطاء الباسورد
```

---

## 3) Change Password

```
→ POST /api/v1/auth/change-password { current_password, password, password_confirmation }
⇐ 200 ⇒ كل الـ tokens اتلغت: clearTokens() ⇒ صفحة الدخول برسالة نجاح
⇐ 422 current_password / password
```
⚠️ متعملش refresh بعد النجاح — الـ refresh token كمان اتلغى.

---

## 4) Change Email

```
→ POST /api/v1/auth/change-email { current_password, new_email, new_email_confirmation }
⇐ 200 { verification_required: true, expires_in, otp_expires_in_seconds, resend_after_seconds }
   الكود اتبعت على الإيميل **الجديد**
⇐ 429 cooldown ⇒ retry_after_seconds

→ POST /api/v1/auth/change-email/verify { otp }
⇐ 200 { reauthentication_required: true } ⇒ clearTokens() ⇒ login بالإيميل الجديد
⇐ 400 كود غلط  /  400 "لم يتم العثور على طلب تغيير البريد الإلكتروني…" ⇒ ارجع للخطوة الأولى
```

## 5) Change Phone

نفس change email بالظبط مع:
- `new_phone`, `new_phone_confirmation`
- الكود بيتبعت على **الإيميل الحالي** (اكتب ده للمستخدم صراحة).
- verify: `POST /api/v1/auth/change-phone/verify`.

---

## 6) Create Product (مع الصور)

```
[تحميل الفورم]
→ GET /api/v1/admin/suppliers?paginate=0&limit=16&search=…     (dropdown بالبحث)
→ GET /api/v1/admin/categories?parent_only=1&includes[]=children&children_limit=16&paginate=0&limit=16
→ GET /api/v1/admin/governorates

[الحفظ — multipart]
→ POST /api/v1/admin/products
   name, price, supplier_id, category_id,
   images[0][file], images[0][is_primary]=1,
   images[1][file], images[1][is_primary]=0, …
   (اختياري) delivery_available=1, delivery_from_days, delivery_to_days, delivery_areas[]
   (اختياري) specs + *_visible, featured_from + featured_until, is_visible
⇐ 201 product (فيه images/supplier/category)
⇐ 422 ⇒ map errors على الحقول:
     errors["images"] ⇒ تحت منطقة الصور
     errors["images.2.file"] ⇒ على الصورة رقم 3
```
- Validation في الفرونت: 1..7 صور، كل صورة ≤ 2MB، primary واحدة.
- ⚠️ dropdowns الموردين/التصنيفات max 16 في الطلب الواحد — لو أكتر استخدم search أو cursor.

---

## 7) Edit Product + الصورة الرئيسية

```
→ GET /api/v1/admin/products/{id}?includes[]=images&includes[]=supplier&includes[]=category&includes[]=deliveryAreas

[حفظ البيانات — JSON، ابعت المتغير بس]
→ PATCH /api/v1/admin/products/{id} { price, color, description: null, … }

[إدارة الصور — كل واحدة بترجع المنتج بـ images محدثة]
إضافة:        POST   /api/v1/admin/products/{id}/images                     (multipart image)   ⇐ 201
تعيين رئيسية: PATCH  /api/v1/admin/products/{id}/images/{imageId}/set-primary                     ⇐ 200
حذف:          DELETE /api/v1/admin/products/{id}/images/{imageId}                                  ⇐ 200
استبدال ملف الرئيسية: POST /api/v1/admin/products/{id}/images/change-primary (multipart image)  ⇐ 200
```

**حذف الصورة الرئيسية:** ممنوع مباشرة (422). الخطوات: set-primary لصورة تانية ⇒ delete القديمة.
**حذف آخر صورة:** ممنوع (422 `لا يمكن حذف الصورة الوحيدة للمنتج.`).
**الحد 7:** اقفل زرار الإضافة لما `images.length === 7`.
**مفيش reorder.**

**Featured:**
- تفعيل/تعديل: `PATCH { featured_from, featured_until }`
- إنهاء بدري: `POST /api/v1/admin/products/{id}/cancel-featured`
- مسح الجدول: `PATCH { featured_from: null, featured_until: null }`

---

## 8) Deletions (Soft → Trash → Restore / Force)

```
[قبل الحذف]
→ GET /api/v1/admin/{module}/{id}/delete-impact
   categories ⇐ { categories_count, products_count }
   suppliers  ⇐ { products_count }
   products   ⇐ { products_count: 1, product_images_count }
   ⇒ dialog: "هيتم حذف X منتج و Y تصنيف…"

[حذف للسلة]
→ DELETE /api/v1/admin/{module}/{id}   body { "confirm": true }

[السلة]
→ GET /api/v1/admin/trashed-counts                     (badges)
→ GET /api/v1/admin/{module}/trashed?limit=16
   meta.total_trashed = إجمالي المحذوفات

[استعادة]
→ POST /api/v1/admin/{module}/{id}/restore
⇐ 200 ⇒ العنصر رجع (data.deleted_at = null). اعمل refetch للسلة و trashed-counts:
          استعادة أب/مورد ممكن تسيب أبناء/منتجات كانوا محذوفين لوحدهم في السلة
⇐ 409 ⇒ اعرض الـ message (مثلاً التصنيف الأب أو المورد لسه محذوف)

[حذف نهائي]
→ DELETE /api/v1/admin/{module}/{id}/force   body { "confirm": true }
⇐ 200 data: {}
```
- `{module}` = `categories` | `suppliers` | `products`.
- DELETE ببودي: في axios `api.delete(url, { data: { confirm: true } })`، أو `?confirm=1` في الـ query.
- FAQs: `DELETE` مباشر ونهائي، من غير confirm ومن غير سلة.

**Hide / Show:**
```
→ POST /api/v1/admin/{module}/{id}/hide   ⇐ 200
→ POST /api/v1/admin/{module}/{id}/show   ⇐ 200 | 409 { blocking_dependencies: [...] }
```

---

## 9) Public Browsing / Search / Filter / Pagination

**الهوم:**
```
→ GET /api/v1/public/platform/hero
→ GET /api/v1/public/categories?parent_only=1&paginate=0&limit=16
→ GET /api/v1/public/products?featured=1&paginate=0&limit=8&includes[]=mainImage
→ GET /api/v1/public/products?new=1&paginate=0&limit=8&includes[]=mainImage
→ GET /api/v1/public/suppliers?paginate=0&limit=8
→ GET /api/v1/public/platform/statistics
```

**الفوتر/الكونتاكت (مرة واحدة واعمل cache):**
```
→ GET /api/v1/public/platform/contact-information
→ GET /api/v1/public/platform/social-links
→ GET /api/v1/public/platform/app-links
```

**صفحة المنتجات (بحث + فلاتر + infinite scroll):**
```
state = { search, category_ids[], supplier_ids[], price_ranges[], featured, new }

[أول صفحة أو أي تغيير في الفلتر]
→ GET /api/v1/public/products?{filters}&limit=12&includes[]=mainImage
⇐ data[], meta.total_count, links.next
   items = data

[scroll]
→ GET {links.next}       (فيه cursor + featured_reference_time جاهزين)
   items.push(...data)
   وقف لما links.next === null
```
- الـ search: ابعت اللي المستخدم كتبه زي ما هو (debounce ~300ms). السيرفر بيعمل الـ matching.
- **حد الـ search 100 حرف:** اعمل العدّ بـ `[...value].length` (Unicode code points — زي السيرفر)، مش `value.length` ولا `maxlength` في HTML (بيعدّوا UTF-16 units)، ومتعملش `normalize()` للنص. أكتر من 100 ⇒ 422 `errors.search`. نفس الحد في بحث الموردين والتصنيفات.
- كل فلتر array (`category_ids[]`, `supplier_ids[]`, `price_ranges[]`) **max 50 عنصر** ⇒ غير كده 422 ([08](08-errors-and-shared-rules.md#filter_limits)).
- اختيار تصنيف رئيسي بيشمل أبناؤه أوتوماتيك.
- Price ranges: `price_ranges[0][min]=0&price_ranges[0][max]=5000&price_ranges[1][min]=10000`.
- **422 `INVALID_CURSOR`** وانت بتعمل scroll (`errors.code === "INVALID_CURSOR"`) ⇒ ابدأ من الصفحة الأولى مرة واحدة بنفس الفلاتر من غير `cursor` ومن غير `featured_reference_time` — الخطوات بالتفصيل في [08 — INVALID_CURSOR](08-errors-and-shared-rules.md#invalid_cursor).
- **429:** كل الـ public routes (ما عدا الكتالوج) بتتشارك **120 طلب/دقيقة لكل IP**. لو جه 429 ⇒ وقّف الـ scroll/الطلبات الجديدة، اقرا `errors.retry_after_seconds` (مفيش header `Retry-After`)، استنى المدة دي وبعدين كمّل؛ متعملش retry أوتوماتيك في loop. الهوم فوق = ~6 طلبات، فالاستخدام العادي بعيد عن الحد ([08](08-errors-and-shared-rules.md#rate_limits)).

**صفحة التصنيف:**
```
→ GET /api/v1/public/categories/{id}?includes[]=children&children_limit=16
→ GET /api/v1/public/products?category_ids[]={id}&limit=12&includes[]=mainImage
```

**صفحة المورد:**
```
→ GET /api/v1/public/suppliers/{id}
→ GET /api/v1/public/suppliers/{id}/categories?paginate=0&limit=16
→ GET /api/v1/public/suppliers/{id}/products?limit=12&includes[]=mainImage[&category_ids[]=…]
```

**صفحة المنتج:**
```
→ GET /api/v1/public/products/{id}?includes[]=supplier&includes[]=category&includes[]=mainImage&includes[]=galleryImages&includes[]=deliveryAreas
→ GET /api/v1/public/products/{id}/similar-products?limit=8&includes[]=mainImage
→ GET /api/v1/public/products/{id}/supplier-other-products?limit=8&includes[]=mainImage
```
- 404 ⇒ صفحة "المنتج غير متاح".
- التواصل مع المورد: `supplier.phone` / `supplier.whatsapp` (مثلاً `https://wa.me/2${whatsapp}` — صيغة الرقم مش متوحدة من السيرفر).

---

## 10) Hero Configuration (Admin)

```
→ GET /api/v1/admin/platform/hero
   لو title/description/image كلهم null ⇒ وضع "إنشاء": الـ 3 حقول required
   غير كده ⇒ وضع "تعديل": كل حقل اختياري

[حفظ مع صورة]
→ POST /api/v1/admin/platform/hero   multipart: _method=PATCH, title, description, image
[حفظ نص بس]
→ PATCH /api/v1/admin/platform/hero  { title }   أو  { description }

⇐ 200 { title, description, image }
⇐ 422 ⇒ title ≤ 30، description ≤ 70، image ≤ 2MB، null مرفوض
```

---

## 11) Notifications و Catalog PDF

- **الإشعارات (Flutter):** الـ flow كامل (أول تشغيل، الـ badge بـ `new-count`، الـ feed، والـ FCM) في [12-notifications.md](12-notifications.md). `notifications` و`new-count` بيتحسبوا من رصيد الـ 120 طلب/دقيقة — خلّي الـ polling بتاع `new-count` على فترات معقولة (مثلاً لما التطبيق يفتح أو كل دقيقة أو أكتر)، مش كل ثانية.
- **إشعارات التمييز المستقبلي:** منتج تمييزه بيبدأ في وقت مستقبلي، أو منتج/مورد كان مخفي وقت التفعيل واتظهر بعدين، بيتنشر إشعاره من الـ scheduler بتاع السيرفر بس. طول ما الـ cron بتاع السيرفر مش شغال، الإشعارات دي **مش مضمون تتنشر** (التمييز نفسه وعلامة `is_featured` شغالين عادي). الإشعار اللي بيتنشر وقت الحفظ (منتج ظاهر تمييزه بدأ دلوقتي، أو مورد ظاهر اتوثّق) مش محتاج الـ scheduler.
- **كتالوج المورد PDF:** الـ flow (eligibility ⇒ request ⇒ polling بالـ status ⇒ download) والحالات والأخطاء في [catalog-api.md](../catalog-api.md). routes الكتالوج ليها حدودها الخاصة وبتبعت `Retry-After`، ومش بتسحب من رصيد الـ 120.
