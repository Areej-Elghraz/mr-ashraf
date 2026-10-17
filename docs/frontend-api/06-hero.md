# 06 — Hero (الواجهة الرئيسية للهوم) (3 endpoint)

Hero **واحد بس** (singleton) — عنوان + وصف + صورة. مفيش إضافة/حذف/ترتيب/إخفاء.

| # | Method | Path | Auth |
|---|---|---|---|
| 1 | GET | `/api/v1/public/platform/hero` | none |
| 2 | GET | `/api/v1/admin/platform/hero` | access |
| 3 | PATCH | `/api/v1/admin/platform/hero` | access |

## HeroResource

```json
{ "title": "أثاث فاخر لمنزلك", "description": "اكتشف أحدث تشكيلات الأثاث من أفضل الموردين", "image": "http://localhost:8000/storage/heroes/Jcpv….jpg" }
```
- مفيش `id`.
- `image` = URL كامل أو `null`.

> المصطلح المعتمد في الرسائل: "الواجهة الرئيسية".

---

## 1) GET `/api/v1/public/platform/hero` — 2) GET admin

**A.** بيانات الـ Hero. الاتنين نفس الشكل والرسالة.

**D. 200 — بعد الإعداد**
```json
{
  "success": true,
  "message": "تم جلب بيانات الواجهة الرئيسية بنجاح.",
  "data": { "title": "أثاث فاخر لمنزلك", "description": "اكتشف أحدث تشكيلات الأثاث من أفضل الموردين", "image": "http://localhost:8000/storage/heroes/Jcpv….jpg" }
}
```

**D. 200 — قبل ما الأدمن يعمله (مش 404)**
```json
{ "success": true, "message": "تم جلب بيانات الواجهة الرئيسية بنجاح.", "data": { "title": null, "description": null, "image": null } }
```

**F (Public).** لو `title`/`description`/`image` كلهم `null` ⇒ اخفي الـ section أو اعرض fallback ثابت من عندك.

**F (Admin).** لو كلهم `null` ⇒ الفورم في وضع "إنشاء" (كل الحقول required).

---

## 3) PATCH `/api/v1/admin/platform/hero`

**B.** لو فيه صورة: **`POST /api/v1/admin/platform/hero`** multipart مع `_method=PATCH`. لو نص بس: `PATCH` JSON عادي.

| Field | Type | Rules |
|---|---|---|
| `title` | string | max **30** حرف (`HERO_TITLE_MAX_LENGTH`) |
| `description` | string | max **70** حرف (`HERO_DESCRIPTION_MAX_LENGTH`) |
| `image` | file | jpeg/jpg/png/gif/webp، ≤ 2048KB |

**قاعدة الإلزام:**
- **أول مرة** (الـ Hero لسه فاضي): الـ 3 حقول **required**.
- **بعد كده**: كل حقل اختياري (`sometimes`) — ابعت اللي اتغير بس. اللي مش مبعوت بيفضل زي ما هو.
- `null` **مرفوض** دايماً (مينفعش تمسح حقل بعد ما اتعمل).

**C.**
```
POST /api/v1/admin/platform/hero   (multipart) — أول مرة
_method=PATCH
title=أثاث فاخر لمنزلك
description=اكتشف أحدث تشكيلات الأثاث من أفضل الموردين
image=<file>
```
```json
// تعديل العنوان بس
PATCH /api/v1/admin/platform/hero
{ "title": "عنوان جديد" }
```

**D. 200**
```json
{ "success": true, "message": "تم تحديث الواجهة الرئيسية بنجاح.", "data": { "title": "عنوان جديد", "description": "اكتشف أحدث تشكيلات الأثاث من أفضل الموردين", "image": "http://localhost:8000/storage/heroes/Jcpv….jpg" } }
```

**E. 422 (حقيقي)**
| الحالة | errors |
|---|---|
| أول مرة وناقص حقول | `{ "description": ["حقل الوصف مطلوب."], "image": ["حقل الصورة مطلوب."] }` |
| `title: null` | `{ "title": ["يجب أن يكون العنوان نصًا."] }` |
| وصف > 70 | `{ "description": ["يجب ألا يكون طول الوصف أكبر من 70 حرفًا."] }` |
| عنوان > 30 | `{ "title": ["يجب ألا يكون طول العنوان أكبر من 30 حرفًا."] }` |
| صورة > 2MB | `{ "image": ["يجب ألا يكون حجم الصورة أكبر من 2048 كيلوبايت."] }` |

**F.** اعمل counter للحروف (30 / 70) في الفورم. بعد النجاح حدّث الـ preview من `data.image` (اسم الملف بيتغير مع كل صورة جديدة، فمفيش مشكلة cache).

**G.** الصورة القديمة بتتمسح من السيرفر بعد الاستبدال الناجح.
