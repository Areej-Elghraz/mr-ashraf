# 09 — Route Coverage & Open Questions

> 🕰️ **سجل تاريخي — 2026-10-08 (commit `ed79528`).** الملف ده محفوظ زي ما هو كجرد وقتها: الأرقام (89 route) وجملة "Catalog / Notifications مفيش endpoint" كانت صح **ساعتها** بس. الجرد الحالي: **96** route (12 auth + 24 public + 60 admin)، ومنهم الإشعارات ([12](12-notifications.md)) والكتالوج ([catalog-api.md](../catalog-api.md)) — شوف [00-overview.md](00-overview.md). الـ rate limits وحدود البحث والفلاتر الحالية في [08](08-errors-and-shared-rules.md#rate_limits).

## مصدر الجرد

```
php artisan route:list --path=api --except-vendor   ⇒   "Showing [89] routes"
```
`PUT|PATCH` بتاع الـ `apiResource` = route **واحد**. الجرد ده اتعمل يوم 2026-10-08 على commit `ed79528`.

| المجموعة | العدد |
|---|---|
| Auth | 12 |
| Public | 18 |
| Admin | 59 |
| **الإجمالي** | **89** |

| ملف الدليل | العدد |
|---|---|
| 01-authentication | 12 |
| 02-categories | 15 |
| 03-products | 20 |
| 04-suppliers | 17 |
| 05-platform-content | 22 |
| 06-hero | 3 |
| **الإجمالي** | **89** ✅ (كل endpoint موثّق مرة واحدة بالظبط) |

---

## الجرد الكامل

Auth: `none` = بدون token، `access` = access token، `refresh` = refresh token.

### Auth (12)
| # | Method | Path | Auth | Doc |
|---|---|---|---|---|
| 1 | POST | `/api/v1/auth/login` | none (5/min) | 01 §1 |
| 2 | POST | `/api/v1/auth/forgot-password` | none (3/min) | 01 §5 |
| 3 | POST | `/api/v1/auth/verify-otp` | none (5/min) | 01 §6 |
| 4 | POST | `/api/v1/auth/reset-password` | none | 01 §7 |
| 5 | POST | `/api/v1/auth/refresh` | refresh | 01 §2 |
| 6 | GET | `/api/v1/auth/me` | access | 01 §3 |
| 7 | POST | `/api/v1/auth/logout` | access | 01 §4 |
| 8 | POST | `/api/v1/auth/change-password` | access | 01 §8 |
| 9 | POST | `/api/v1/auth/change-email` | access | 01 §9 |
| 10 | POST | `/api/v1/auth/change-email/verify` | access | 01 §10 |
| 11 | POST | `/api/v1/auth/change-phone` | access | 01 §11 |
| 12 | POST | `/api/v1/auth/change-phone/verify` | access | 01 §12 |

### Public (18) — كلها none
| # | Method | Path | Doc |
|---|---|---|---|
| 13 | GET | `/api/v1/public/platform/about` | 05 §1 |
| 14 | GET | `/api/v1/public/platform/contact-information` | 05 §2 |
| 15 | GET | `/api/v1/public/platform/statistics` | 05 §3 |
| 16 | GET | `/api/v1/public/platform/social-links` | 05 §4 |
| 17 | GET | `/api/v1/public/platform/app-links` | 05 §5 |
| 18 | GET | `/api/v1/public/platform/faqs` | 05 §6 |
| 19 | GET | `/api/v1/public/platform/hero` | 06 §1 |
| 20 | GET | `/api/v1/public/suppliers` | 04 §1 |
| 21 | GET | `/api/v1/public/suppliers/{supplier}` | 04 §2 |
| 22 | GET | `/api/v1/public/suppliers/{supplier}/products` | 04 §3 |
| 23 | GET | `/api/v1/public/suppliers/{supplier}/categories` | 04 §4 |
| 24 | GET | `/api/v1/public/categories` | 02 §1 |
| 25 | GET | `/api/v1/public/categories/{category}` | 02 §2 |
| 26 | GET | `/api/v1/public/categories/{category}/children` | 02 §3 |
| 27 | GET | `/api/v1/public/products` | 03 §1 |
| 28 | GET | `/api/v1/public/products/{product}` | 03 §2 |
| 29 | GET | `/api/v1/public/products/{product}/similar-products` | 03 §3 |
| 30 | GET | `/api/v1/public/products/{product}/supplier-other-products` | 03 §4 |

### Admin (60) — كلها access
| # | Method | Path | Doc |
|---|---|---|---|
| 31 | GET | `/api/v1/admin/dashboard/statistics` | 05 §20 |
| 32 | GET | `/api/v1/admin/governorates` | 05 §21 |
| 33 | GET | `/api/v1/admin/trashed-counts` | 05 §22 |
| 33a | GET | `/api/v1/admin/validation-limits` | 05 §23 |
| 34 | GET | `/api/v1/admin/platform/about` | 05 §7 |
| 35 | PATCH | `/api/v1/admin/platform/about` | 05 §8 |
| 36 | GET | `/api/v1/admin/platform/hero` | 06 §2 |
| 37 | PATCH | `/api/v1/admin/platform/hero` | 06 §3 |
| 38 | GET | `/api/v1/admin/platform/contact-information` | 05 §9 |
| 39 | PUT | `/api/v1/admin/platform/contact-information` | 05 §10 |
| 40 | GET | `/api/v1/admin/platform/social-links` | 05 §11 |
| 41 | PUT | `/api/v1/admin/platform/social-links/{social_link}` | 05 §12 |
| 42 | GET | `/api/v1/admin/platform/app-links` | 05 §13 |
| 43 | PUT | `/api/v1/admin/platform/app-links/{app_link}` | 05 §14 |
| 44 | GET | `/api/v1/admin/platform/faqs` | 05 §15 |
| 45 | POST | `/api/v1/admin/platform/faqs` | 05 §16 |
| 46 | GET | `/api/v1/admin/platform/faqs/{faq}` | 05 §17 |
| 47 | PUT\|PATCH | `/api/v1/admin/platform/faqs/{faq}` | 05 §18 |
| 48 | DELETE | `/api/v1/admin/platform/faqs/{faq}` | 05 §19 |
| 49 | GET | `/api/v1/admin/categories/trashed` | 02 §12 |
| 50 | POST | `/api/v1/admin/categories/{id}/restore` | 02 §13 |
| 51 | DELETE | `/api/v1/admin/categories/{id}/force` | 02 §14 |
| 52 | GET | `/api/v1/admin/categories/{id}/delete-impact` | 02 §15 |
| 53 | POST | `/api/v1/admin/categories/{category}/hide` | 02 §10 |
| 54 | POST | `/api/v1/admin/categories/{category}/show` | 02 §11 |
| 55 | GET | `/api/v1/admin/categories/{category}/children` | 02 §9 |
| 56 | GET | `/api/v1/admin/categories` | 02 §4 |
| 57 | POST | `/api/v1/admin/categories` | 02 §5 |
| 58 | GET | `/api/v1/admin/categories/{category}` | 02 §6 |
| 59 | PUT\|PATCH | `/api/v1/admin/categories/{category}` | 02 §7 |
| 60 | DELETE | `/api/v1/admin/categories/{category}` | 02 §8 |
| 61 | GET | `/api/v1/admin/suppliers/trashed` | 04 §10 |
| 62 | POST | `/api/v1/admin/suppliers/{id}/restore` | 04 §11 |
| 63 | DELETE | `/api/v1/admin/suppliers/{id}/force` | 04 §12 |
| 64 | GET | `/api/v1/admin/suppliers/{id}/delete-impact` | 04 §13 |
| 65 | POST | `/api/v1/admin/suppliers/{supplier}/hide` | 04 §14 |
| 66 | POST | `/api/v1/admin/suppliers/{supplier}/show` | 04 §15 |
| 67 | POST | `/api/v1/admin/suppliers/{supplier}/verify` | 04 §16 |
| 68 | POST | `/api/v1/admin/suppliers/{supplier}/unverify` | 04 §17 |
| 69 | GET | `/api/v1/admin/suppliers` | 04 §5 |
| 70 | POST | `/api/v1/admin/suppliers` | 04 §6 |
| 71 | GET | `/api/v1/admin/suppliers/{supplier}` | 04 §7 |
| 72 | PUT\|PATCH | `/api/v1/admin/suppliers/{supplier}` | 04 §8 |
| 73 | DELETE | `/api/v1/admin/suppliers/{supplier}` | 04 §9 |
| 74 | GET | `/api/v1/admin/products/trashed` | 03 §10 |
| 75 | POST | `/api/v1/admin/products/{id}/restore` | 03 §11 |
| 76 | DELETE | `/api/v1/admin/products/{id}/force` | 03 §12 |
| 77 | GET | `/api/v1/admin/products/{id}/delete-impact` | 03 §13 |
| 78 | POST | `/api/v1/admin/products/{id}/hide` | 03 §14 |
| 79 | POST | `/api/v1/admin/products/{id}/show` | 03 §15 |
| 80 | POST | `/api/v1/admin/products/{id}/cancel-featured` | 03 §16 |
| 81 | POST | `/api/v1/admin/products/{id}/images` | 03 §17 |
| 82 | DELETE | `/api/v1/admin/products/{id}/images/{image}` | 03 §18 |
| 83 | PATCH | `/api/v1/admin/products/{product}/images/{image}/set-primary` | 03 §19 |
| 84 | POST | `/api/v1/admin/products/{product}/images/change-primary` | 03 §20 |
| 85 | GET | `/api/v1/admin/products` | 03 §5 |
| 86 | POST | `/api/v1/admin/products` | 03 §6 |
| 87 | GET | `/api/v1/admin/products/{product}` | 03 §7 |
| 88 | PUT\|PATCH | `/api/v1/admin/products/{product}` | 03 §8 |
| 89 | DELETE | `/api/v1/admin/products/{product}` | 03 §9 |

---

## Routes معطّلة عن قصد (5) — بترجع 404

| Route | البديل |
|---|---|
| `GET /api/v1/public/categories/{category}/products` | `GET /api/v1/public/products?category_ids[]={category}` |
| `GET /api/v1/public/categories/{category}/suppliers` | `GET /api/v1/public/suppliers?category_ids[]={category}` |
| `GET /api/v1/admin/categories/trashed/{id}` | البيانات من `GET /api/v1/admin/categories/trashed` |
| `GET /api/v1/admin/suppliers/trashed/{id}` | البيانات من `GET /api/v1/admin/suppliers/trashed` |
| `GET /api/v1/admin/products/trashed/{id}` | البيانات من `GET /api/v1/admin/products/trashed` |

## مش متنفذ (متدورش عليه)

- **Catalog** — مفيش أي endpoint.
- **Notifications** — مفيش أي endpoint.

---

## طريقة التحقق

- الـ routes، الـ middleware، الـ Form Requests، الـ Resources، الـ controllers، الـ services والـ exception handler اتقروا من الكود.
- 205 request حقيقي اتنفذوا على نسخة test (in-memory SQLite + fake storage + fake mail) وكل الـ JSON والرسائل والـ status codes في الدليل اتاخدت منهم. ده غطى كل الـ 89 endpoint، بما فيها النجاح، الـ validation، 401/403/404/405/409/422/429.
- الحاجات اللي **مش** متجربة فعلياً (مستنتجة من الكود بس):
  - 413 (محتاجة سيرفر حقيقي بـ `post_max_size`).
  - 500.
  - انتهاء الـ OTP / الـ grant بالوقت، وقفل الـ OTP بعد 5 محاولات غلط.
  - 409 على `suppliers/{supplier}/show` (مفيش سيناريو واضح يمنع إظهار مورد).
- اتأكدنا منها بعدين في المراجعة ([10](10-contract-review-and-ui-mapping.md)):
  - cooldown الـ forgot-password: identifier موجود ومجهول بياخدوا نفس الـ 200 ونفس الـ 429 بالظبط (مفتاحه الـ identifier مش الحساب).
  - ترتيب السلة: التصنيفات والموردين `deleted_at DESC, id DESC`؛ المنتجات بترتيب الـ index (المميّز ← الأحدث إنشاءً ← `id`).
  - Restore: الـ 200 = العنصر رجع فعلاً؛ الحالات المانعة 409.

---

## Inconsistencies (في الكود — اتوثقت زي ما هي؛ اللي اتصلح متعلّم **اتصلح**)

| # | الملاحظة | التأثير على الفرونت |
|---|---|---|
| 1 | حقول تايمر الـ OTP مختلفة: forgot `{expires_in, resend_after_seconds}` vs change-email/phone `{verification_required, expires_in, otp_expires_in_seconds, resend_after_seconds}` | parser مختلف لكل flow |
| 2 | `delivery.areas` غايب لو التوصيل متاح ومن غير `includes[]=deliveryAreas`، لكنه `[]` لو مش متاح | `areas ?? []` |
| 3 | ~~Public `specifications` الفاضية `[]` في الـ cursor lists~~ — **اتصلح**: دايماً `{}` في كل المسارات | — |
| 4 | ~~Admin product show بيتجاهل `mainImage`/`galleryImages`~~ — **اتصلح**: بيرجّعهم لما يتطلبوا | — |
| 5 | ~~`public/statistics` بيعد المخفي~~ — **اتصلح**: بيعد المؤهل للعرض العام بس (منتجات مؤهلة، كل التصنيفات الظاهرة رئيسية وفرعية، كل الموردين الظاهرين حتى من غير منتجات) | — |
| 6 | `years_of_experience`: `null` في about، `0` في statistics | |
| 7 | `top_growing_categories` اسم جمع لكن القيمة object أو `null` | |
| 8 | 404 messages مختلفة لنفس الحالة (`غير موجود.` vs `القسم غير متاح.`/`المورد غير متاح.`)، والـ nested supplier endpoints بيرجعوا `غير موجود.` | اعتمد على الـ status |
| 9 | Path params الصور `{id}` و `{product}` | نفس القيمة |
| 10 | ~~رسائل الـ Hero لسه "البانر الرئيسي"~~ — **اتصلح**: "الواجهة الرئيسية" | — |
| 11 | استعادة أب/مورد بترجع 200 بس ممكن تسيب أبناء/منتجات كانوا محذوفين لوحدهم في السلة (مقصود — §10.3) | refetch للسلة و `trashed-counts` |
| 12 | Public Category/Supplier بيرجعوا `is_visible`/`deleted_at`/`created_at`/`updated_at` رغم إنهم ثابتين في السياق ده | تجاهلهم |
| 13 | Supplier `logo`/`cover` بتتبني بـ `asset()` والباقي بـ `url()` (نفس النتيجة عملياً) | — |
| 14 | ترتيب `products/trashed` بترتيب الـ index (المميّز ← الأحدث إنشاءً)، بينما سلة التصنيفات والموردين `deleted_at` تنازلي | متعتمدش إن أحدث محذوف أول |
| 15 | Category resource فيه `"parent": null` جوه `supplier.categories` حتى من غير طلب | |
| 16 | Similar/Supplier-other بيتجاهلوا الفلاتر بصمت (مش 422) | متبعتش فلاتر |

## Frontend integration risks

1. **`paginate=0` مش "هات الكل"** — max 16. dropdowns الموردين/التصنيفات في الأدمن لازم search أو cursor لو العدد أكبر.
2. **refresh token يستخدم مرة واحدة** — refresh متوازي من tabs/requests مختلفة = logout. اعمل single-flight (وفكّر في التزامن بين الـ tabs).
3. **جلسة واحدة** — login من جهاز تاني بيطرد الأول (401).
4. **Booleans في multipart/query** لازم `1`/`0`.
5. **Cursor من غير `featured_reference_time`** ⇒ 422 — استخدم `links.next` (بيحمل الاتنين في كل الحالات؛ الـ bug اللي كان بيشيل `featured_reference_time` من `links.next` لما الـ GET يتبعت بـ `Content-Type: application/json` **اتصلح**).
6. **PATCH مع ملفات** لازم `POST` + `_method=PATCH`.
7. **حقل فاضي في FormData = `null` = مسح** (للحقول nullable) — متبعتش حقول فاضية مش مقصودة.
8. **Force delete شغال على عناصر نشطة** — التأكيد في الـ UI ضروري.
9. **Timezone**: السيرفر UTC؛ `featured_from/until` لازم ISO 8601 بـ `Z` أو offset، ومن غير كده 422 (شوف عقد التوقيت في 08).
10. **Product create** بأكتر من صورة كبيرة ممكن يعدي `post_max_size` ⇒ 413.

## أسئلة محتاجة تأكيد من الباك إند / البيزنس

1. ~~`public/statistics` — المؤهل بس ولا كل غير المحذوف؟~~ — **اتقرر واتنفذ**: المؤهل للعرض العام بس (راجع [05](05-platform-content.md)).
2. ~~الـ cooldown في forgot-password لـ identifier مش موجود~~ — **اتجاوب**: نفس الـ 429 بالظبط، مفيش enumeration.
3. هل `paginate=0` المفروض يرجع الكل (للـ dropdowns) ولا الحد 16 مقصود؟ (الكود والتستات: مقصود.)
4. ~~ترتيب الـ trashed lists~~ — **اتجاوب**: موثّق فوق (#14).
5. توحيد شكل `delivery.areas`؟ (`specifications` **اتصلح**.)
6. ~~تحديث رسائل الـ Hero~~ — **اتقرر واتنفذ**: "الواجهة الرئيسية".
7. ~~`CLAUDE.md` §13 و `location`~~ — **اتحل**: `CLAUDE.md` محدّث بالفعل لـ `location` نص واحد.
8. صيغة أرقام الموبايل/واتساب (مع كود الدولة ولا لأ) — السيرفر بيخزنها نص حر، والفرونت محتاج يبني `wa.me` links.
