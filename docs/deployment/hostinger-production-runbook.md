# MR Ashraf API: دليل إعادة النشر النظيف على Hostinger (داتابيز جديدة فاضية)

> **Auth V2 release warning — existing production data is NOT disposable.** The fresh-install instructions below are historical and must not be followed as an upgrade runbook. The owner reports all 40 original migrations applied, MariaDB 11.8.9, PHP CLI 8.5.12, database sessions/cache, and two existing Admin Bearer tokens. These are owner-reported server facts, not checks performed by this repository.
>
> Preserve the production-only FCM configuration change, existing `.env` and `APP_KEY`, database records, uploads, catalog files, and storage links. Verify database/environment/file backups and rehearse the exact release on a separate restored database. Review the five new Auth V2 migrations before `migrate --force`: they add `users.auth_epoch` and login challenges, revoke existing Admin Bearer tokens, remove historical TOTP columns, and convert challenge metadata timestamps. No seeding, key generation, database replacement, destructive cleanup, or blind migration rollback is part of this upgrade. Expect Admin reauthentication.
>
> React Admin now uses session cookies and Email OTP, with `credentials: 'include'`, exact `ADMIN_SPA_ORIGINS`, CSRF bootstrap at `/api/v1/auth/csrf`, and the latest returned CSRF token after login/verification. The historical Bearer-only frontend instructions below do not apply. Website and Flutter public requests remain unauthenticated. The complete integration has 45 migration files and 107 API routes; old counts below describe the historical release. See [React integration](../auth-v2/REACT-INTEGRATION.md) and [real HTTP verification limitations](../../postman/docs/auth-v2-frontend/14-REAL-HTTP-EXECUTION.md).

الدليل ده خطوات بالترتيب **إنت اللي بتنفذها بنفسك** على Hostinger. المرجع الهندسي التفصيلي هو [`docs/deployment.md`](../deployment.md)، والدليل ده مبني عليه وعلى الكود الحالي (`main` = `afde573ffa9722d3b8a91c706bced78be9ee11a6`).

> **ممنوع تنفيذ أي خطوة 🟠 أو 🔴 على السيرفر أو الـ DNS أو الداتابيز من غير ما تقرر إنك بتعمل النشر.** الدليل بيوصف، مش بينفذ.
>
> **قرار متسجّل:** النشر القديم على Hostinger وبياناته **disposable**، ومش محتاج backup. بس قبل أي مسح لازم تتأكد من **اسم الداتابيز والمسار بالظبط**. ممنوع تلمس ملفات أو داتابيز مشروع تاني، أو إعدادات الحساب، أو الـ SSL، أو الدومينات، أو `~/.ssh`.

## علامات الحالة

| العلامة | المعنى |
|---|---|
| 🟢 **READ ONLY** | قراءة بس، مش بيغيّر حاجة |
| 🟠 **CHANGES SERVER** | بيغيّر ملفات أو إعدادات على السيرفر |
| 🔴 **DESTRUCTIVE: محتاج تأكيد** | بيمسح أو بيكتب فوق حاجة. **لازم تتأكد من الاسم والمسار بالظبط قبل التنفيذ** |
| 🔑 **REQUIRES CREDENTIALS** | محتاج بيانات سرية منك (ما تتكتبش في الدليل ولا في git ولا في أي محادثة) |
| ✋ **REQUIRES ACTIVATION APPROVAL** | تفعيل خاصية أو قرار، ومحتاج موافقتك قبل التنفيذ |
| ✅ **VERIFIED LOCALLY** | اتأكدت منه على الجهاز المحلي (تستات، أو MariaDB 11.8.9 معزول) |
| 🔍 **HOSTINGER** | لازم يتأكد على Hostinger نفسه. ما نعرفش قيمته |
| 👁️ **OBSERVED** | شفناه في screenshots الـ File Manager بس، ولسه ما اتأكدش بأمر |

## الوضع الحالي على Hostinger: الحقايق مقابل الافتراضات

| البند | الحالة |
|---|---|
| الـ home فيه `mrashraf-backend/` و`domains/` | 👁️ |
| `~/mrashraf-backend` فيه `.git`، `.env`، `app/`، `bootstrap/`، `config/`، `database/`، `public/`، `storage/`، `vendor/`، `artisan` | 👁️ |
| `~/domains/mrashraf.net/public_html` فيه `admin/`، `api/`، `assets/`، `.htaccess`، `index.html`، `404.html`، `robots.txt`، `sitemap.xml` | 👁️ |
| الجذر الفعلي لـ `api.mrashraf.net` (هل هو `public_html/api`؟ وهل هو symlink ولا نسخة؟) | 🔍 الخطوة 7 |
| الجذر الفعلي لـ `manage8.mrashraf.net` (هل هو `public_html/admin`؟) | 🔍 الخطوة 1 |
| الـ commit الموجود على السيرفر (المتوقع `bb40c28` أو أقدم) | 🔍 الخطوة 1 |
| الداتابيز القديمة: 32 migration (نسخة `bb40c28`) | 🔍 الخطوة 1 |
| مفيش cron بيشغّل `schedule:run` (اتقفل قبل كده حسب `deployment.md`) | 🔍 الخطوة 1 |
| Hostinger كان عليه قبل كده: PHP CLI `8.5.11`، و MariaDB `11.8.9-MariaDB-log`، و`READ-COMMITTED`، و`utf8mb4_unicode_ci` | مسجّل في `deployment.md`. أعد التأكد في الخطوة 6 والخطوة 10 |

**حقايق من المشروع** ✅ VERIFIED LOCALLY:
- **40 migration** (الـ 32 القديمة ما اتعدلتش + 8 جديدة)، و**96 route** تحت `api/v1`.
- **5 مهام** في الـ scheduler.
- **اللي اتغير في `public/` من `bb40c28`:** `public/.htaccess` بس (+14 سطر لحماية SVG).
- **`.env`:** النسخة الجديدة محتاجة مفاتيح جديدة، ومفيش مفتاح اتشال. أهمها:
  - `CORS_ALLOWED_ORIGINS`، و`DB_TIMEZONE` (بعد الـ migrate)؛
  - `MAIL_SCHEME`؛
  - `CATALOG_ENABLED`، و`CLOUDFLARE_*`؛
  - `FCM_*`، و`ORPHAN_CLEANUP_ENABLED`؛
  - حدود المحتوى (`*_MAX_LENGTH`، اختيارية).
- **الـ seed:** `DatabaseSeeder` = الأدمن الأول + 27 محافظة + محتوى المنصة (contact، statistics، 3 social links، 2 app links). صف الـ hero بيتعمل من migration.
- **مفيش dev seeders في الإنتاج:** `DevDataSeeder` عمره ما بيتنده من `DatabaseSeeder`، ومرفوض في production.
- **⚠️ ممنوع `php artisan optimize:clear` و`cache:clear`:**
  - `optimize:clear` في Laravel 13 بيشغّل `cache:clear` جواه.
  - مع `CACHE_STORE=database` على داتابيز فاضية بيفشل (جدول `cache` لسه مش موجود).
  - وفي الإنتاج بيمسح الـ OTP والـ locks والميزانيات.
  - **استخدم دايماً الأوامر الفردية:** `config:clear` و`route:clear` و`view:clear` و`event:clear`.

## القيم اللي هتكتشفها وتستخدمها

ابدأ كل جلسة SSH بالمتغيرات دي (hPanel ← Advanced ← SSH Access):
```bash
ssh -p <SSH_PORT> <SSH_USER>@<SSH_HOST>
APP=~/mrashraf-backend
PHP=<PHP_CLI>        # المسار الكامل لـ PHP CLI 8.4.1+ (الخطوة 6)
DOCROOT=<API_DOCROOT> # جذر api.mrashraf.net الفعلي (الخطوة 7)
```

| Placeholder | إزاي تعرفه |
|---|---|
| `<SSH_USER>`، `<SSH_HOST>`، `<SSH_PORT>` | hPanel ← Advanced ← SSH Access |
| `<PHP_CLI>` | الخطوة 6 (`which php`، `ls -d /opt/alt/php8*/usr/bin/php`) |
| `<API_DOCROOT>` | الخطوة 7 (hPanel ← Subdomains + ملف اختبار) |
| `<OLD_DB_NAME>` | الخطوة 1.7 (من `.env` القديم، بقراية بس) |
| `<NEW_DB_NAME>`، `<NEW_DB_USER>`، `<NEW_DB_HOST>` | hPanel ← Databases (الخطوة 10). Hostinger بيضيف prefix `u…_` |
| `<SERVER_IP>` | hPanel ← Websites ← الموقع ← Dashboard |

## ترتيب التنفيذ الفعلي

أرقام الخطوات ثابتة (فيه docs تانية بتشاور على 19 و20 و21). **نفّذ بالترتيب ده:**

| المرحلة | الخطوات |
|---|---|
| 1. فحص كامل (قراءة بس) | 1 ← 2 ← 3 ← 4 ← 5 ← 6 ← 7 ← 8 ← **ابعت النتايج / قرر** |
| 2. الكود | 9 (maintenance ثم ff-only ثم composer ثم clear) |
| 3. الداتابيز والإعداد | 10 ← 11 ← 12 ← 13 |
| 4. الملفات والكاش | 14 ← 16 ← 15 (الكاش + routes + اختبار بالـ secret + `up`) |
| 5. التحقق | 17 (SMTP) ← 20 (الـ proxy) ← 22 (smoke tests) |
| 6. التشغيل | 18 (cron) ✋ |
| 7. التفعيل لاحقاً | 19 (الكاتالوج) ✋، 21 (FCM) ✋ |
| 8. التنضيف | 24 (بعد 24–48 ساعة شغل سليم) ← 25 (checklist) |

---

## الجزء A: الفحص قبل أي تغيير (كله 🟢 READ ONLY إلا لو متعلّم)

### 1. جرد السيرفر والنشر القديم (SSH + hPanel) 🟢
**1.1 الـ home ومسار Laravel:**
```bash
whoami; echo "$HOME"; ls -la ~; ls -la ~/domains
ls -la "$APP" | head -40
```
المتوقع: `mrashraf-backend` و`domains` موجودين، و`$APP` فيه `artisan` و`.env` و`vendor`.

**1.2 Git على السيرفر:**
```bash
cd "$APP"
git rev-parse --abbrev-ref HEAD
git log -1 --format='%H %ad %s' --date=iso
git remote -v | sed -E 's#(https?://)[^@/]*@#\1***@#'
git status --short | wc -l; git status --short | grep -v '^??' | head -30
git stash list | head
```
- **المتوقع:** branch `main`، والـ HEAD = `bb40c28…` (أو أقدم)، والـ remote على GitHub (`Areej-Elghraz/mr-ashraf`)، ومفيش سطور ` M`.
- **سجّل:** الـ HEAD، وهل فيه ` M`، وشكل الـ remote (من غير توكن). ده بيحدد الخطوة 9.

**1.3 الـ Cron الموجود:** hPanel ← Advanced ← **Cron Jobs**: اكتب كل السجلات. وفي SSH: `crontab -l 2>&1`.
- لو لقيت سجل بيشغّل `artisan`، سجّله، وهتقفله في الخطوة 9 قبل أي تغيير.

**1.4 الـ `.env` القديم (أسماء ومعلومات مش سرية بس):**
```bash
cd "$APP"
grep -E '^(APP_ENV|APP_DEBUG|APP_URL|DB_CONNECTION|DB_HOST|DB_PORT|DB_DATABASE|DB_USERNAME|CACHE_STORE|SESSION_DRIVER|QUEUE_CONNECTION|MAIL_MAILER|MAIL_HOST|MAIL_PORT|MAIL_SCHEME|MAIL_ENCRYPTION|MAIL_FROM_ADDRESS|LOG_STACK)=' .env
grep -cE '^DB_PASSWORD=.+' .env; grep -cE '^APP_KEY=base64:.+' .env; grep -E '^DB_TIMEZONE' .env || echo "DB_TIMEZONE not set"
grep -oE '^[A-Z0-9_]+' .env | sort | paste -sd' '          # أسماء المفاتيح بس
```

**1.5 الصلاحيات وحجم الملفات القديمة:**
```bash
stat -c '%A %U:%G %n' "$APP" "$APP/.env" "$APP/storage" "$APP/bootstrap/cache"
find "$APP/storage" "$APP/bootstrap/cache" -maxdepth 2 -type d ! -writable -print
du -sh "$APP/storage/app/public" "$APP/storage/logs" 2>/dev/null
ls -la "$APP/public/storage" 2>&1
```

**1.6 هل الباك إند مربوط بتطبيقات تانية؟**
```bash
grep -rlE "mrashraf-backend" ~/domains --include='*.php' 2>/dev/null
for d in ~/domains/mrashraf.net/public_html/assets ~/domains/mrashraf.net/public_html/admin; do echo "== $d"; grep -rhoE 'https?://[a-z0-9.-]*mrashraf[a-z0-9./-]*' "$d" 2>/dev/null | sort | uniq -c | head; done
```
- **وكمان في hPanel:** Websites (مواقع تانية؟)، وDatabases (كل الداتابيز)، وDomains ← **Subdomains** (الـ folder بتاع `api` و`manage8`).
- **المتوقع:** الـ React builds بتنادي `https://api.mrashraf.net/api/v1`، ومفيش مشروع تاني بيستخدم `mrashraf-backend`.

**1.7 هوية الداتابيز القديمة (من غير باسوردات):**
```bash
cd "$APP"
$PHP artisan tinker --execute="echo json_encode(DB::selectOne('select database() db, current_user() u, @@version v, @@time_zone tz, @@global.time_zone gtz, @@tx_isolation iso'));"
$PHP artisan migrate:status 2>&1 | grep -c Ran      # المتوقع 32 (النسخة القديمة)
```
**سجّل `db`:** ده `<OLD_DB_NAME>`، اللي هتمسحه في الخطوة 24 بعد التأكد. (`$PHP` من الخطوة 6.)

**✅ نقطة توقف:** راجع نتايج الخطوات 1 و6 و7 قبل الخطوة 9.

### 2. سجلات الـ DNS 🟢 (والتعديل 🟠 ✋)
- **اعرف مين المسؤول عن الـ nameservers:**
  ```bash
  nslookup -type=NS mrashraf.net
  ```
  - `dns-parking.com` أو حاجة فيها hostinger ⇒ hPanel ← Domains ← DNS.
  - `*.ns.cloudflare.com` ⇒ Cloudflare dashboard ← DNS.
- **السجلات المطلوبة** (كل المكونات على Hostinger؛ خد القيم من hPanel، وما تنسخش IP من هنا):

  | Name | Type | Value |
  |---|---|---|
  | `api` | A | `<SERVER_IP>` |
  | `@` | A | `<SERVER_IP>` |
  | `www` | CNAME | `mrashraf.net` (بيتحوّل 301 في الخطوة 4) |
  | `manage8` | A | `<SERVER_IP>` |

- **التحقق:** `nslookup api.mrashraf.net` و`nslookup manage8.mrashraf.net` لازم يرجعوا IP الاستضافة.
- **لو فشل:** استنى انتشار الـ DNS (لحد 24 ساعة)، وراجع إن الاسم مكتوب `api` بس من غير `.mrashraf.net` في الخانة.

### 3. شهادة SSL و HTTPS (hPanel + جهازك) 🟢
- **hPanel:** Websites ← الموقع ← Security ← SSL. لازم يكون فيه شهادة فعّالة تغطي `mrashraf.net` و`www` و`api` و`manage8`.
- **Force HTTPS** لـ `api.mrashraf.net`: 🟠 لو مش مفعّل.
- **التحقق (من جهازك):**
  ```bash
  for u in https://api.mrashraf.net/up http://api.mrashraf.net/up https://mrashraf.net/ https://www.mrashraf.net/x https://manage8.mrashraf.net/; do printf '%-36s ' "$u"; curl -s -o /dev/null -w '%{http_code} -> %{redirect_url}\n' "$u"; done
  ```
  المتوقع: `api` بـ https = 200 (أو 503 وقت الـ maintenance)، وhttp = 301 لـ https.
- **لو فشل:** الشهادة ممكن تكون لسه بتتصدر. اطلبها تاني من نفس الصفحة.

### 4. تحويل www للدومين من غير www (hPanel) 🟠 ✋
- **المطلوب:** `https://www.mrashraf.net/<path>` يرجع **301** لـ `https://mrashraf.net/<path>`.
- **اعمل:** hPanel ← Domains ← Redirects (301، من `www.mrashraf.net` لـ `https://mrashraf.net`)، أو قاعدة في `.htaccess` الموقع العام (بعد ما تراجعه في الخطوة 7).
- **التحقق:** `curl -sI https://www.mrashraf.net/test` بيرجع `301` و`location: https://mrashraf.net/test`.
- **ليه مهم للـ API:** المتصفح بعد التحويل بيبعت `Origin: https://mrashraf.net`، فالـ CORS **مش محتاج** `www`. ✅ VERIFIED LOCALLY: `www` مرفوض في التستات.

### 5. هل فيه proxy أو CDN قدام PHP؟ 🟢
فيه حاجتين مختلفتين تماماً ليهم اسم Cloudflare:
- **Cloudflare Browser Rendering (Browser Run):** API بيستخدمه الـ worker عشان يطلع PDF. ده **خارج من** السيرفر بتاعك، ومالوش علاقة بالـ DNS ولا بالـ IP اللي بيوصل للـ API.
- **Cloudflare DNS proxy (السحابة البرتقالي) أو Hostinger CDN:** ده **قدام** السيرفر. لو موجود:
  - PHP هيشوف IP الـ proxy، وحدود الطلبات هتبقى مشتركة بين كل الزوار؛
  - وممكن PHP يشوف الطلب `http`، فروابط الصور تطلع `http://` وتتمنع.

**الفحص:**
1. لو الـ DNS في Cloudflare: سجل `api` **Proxied** (برتقالي) ولا **DNS only** (رمادي)؟
2. hPanel ← Websites ← Performance ← **CDN**: مفعّل ولا لا؟
3. من جهازك: `curl -sI https://api.mrashraf.net/up | grep -iE '^(server|cf-ray|x-.*cdn|via):'`. لو ظهر `server: cloudflare` أو `cf-ray` يبقى Cloudflare proxy.
4. **الفحص الحاسم** بعد رفع الكود في **الخطوة 20**.

### 6. PHP و Composer: الإصدار والإضافات للويب والـ CLI 🟢
**المطلوب من المشروع** ✅ VERIFIED LOCALLY (`composer check-platform-reqs --no-dev --lock`):
- **PHP 8.4.1 أو أحدث**، لأن الـ dependencies المقفولة (Symfony 8) محتاجاها، رغم إن `composer.json` كاتب `^8.3`.
- **17 extension:** `ctype`، `curl`، `dom`، `fileinfo`، `filter`، `gd` (JPEG + PNG إجباري، وWebP/GIF للصور من النوع ده)، `hash`، `iconv`، `json`، `libxml`، `mbstring`، `openssl`، `pcre`، `pdo_mysql`، `session`، `tokenizer`، `zlib`.

**الـ CLI (SSH):**
```bash
which php; php -v | head -1
ls -d /opt/alt/php8*/usr/bin/php 2>/dev/null       # مسارات تانية محتملة
PHP=/المسار/اللي/إصداره/8.4.1+ ; $PHP -v | head -1
$PHP -m | grep -ciE '^(ctype|curl|dom|fileinfo|filter|gd|hash|iconv|json|libxml|mbstring|openssl|pcre|pdo_mysql|session|tokenizer|zlib)$'   # المتوقع 17
$PHP -r 'var_dump(gd_info()["JPEG Support"], gd_info()["PNG Support"], gd_info()["WebP Support"]);'
$PHP -i | grep -E '^(disable_functions|memory_limit|max_execution_time|upload_max_filesize|post_max_size|curl.cainfo|openssl.cafile) '
$PHP -r 'foreach (["symlink","link"] as $f) echo $f, "=", function_exists($f) ? "yes" : "no", PHP_EOL;'
composer --version; $PHP "$(command -v composer)" --version
```
- **الويب:** hPanel ← Advanced ← PHP Configuration. لازم **نفس إصدار الـ CLI** لـ `api.mrashraf.net`، وفي Extensions نفس القايمة.
- **المتوقع:** 8.4.1 أو أحدث، والعدد 17، وJPEG وPNG = true، و`symlink` و`link` = yes، و Composer 2.x.
- **لو فشل:**
  - **CLI قديم:** استخدم المسار الكامل للإصدار الصح في كل الأوامر وفي الـ cron.
  - **extension ناقص:** فعّله من PHP Configuration. لو `gd` أو `pdo_mysql` أو `curl` مش متاحين: **النشر ما يكملش**.
  - **Composer مش موجود:** 🟠 نزّل `composer.phar` في الـ home حسب https://getcomposer.org/download/ واستخدمه بـ `$PHP ~/composer.phar`.

### 7. جذر `api.mrashraf.net` الفعلي 🟢 (+ ملف اختبار مؤقت 🟠)
**القاعدة:** الزائر لازم يشوف محتوى `public/` بتاع Laravel **بس**. أي ترتيب يخلّي `.env` أو `storage/` أو `vendor/` أو الكود متاح من الويب يبقى **النشر ما يكملش**.

1. hPanel ← Domains ← **Subdomains**: سجّل الـ folder بتاع `api` (ده `<API_DOCROOT>`، 👁️ غالباً `~/domains/mrashraf.net/public_html/api`، بس **ما تفترضش**).
2. SSH:
   ```bash
   DOCROOT=<الـ folder من hPanel>
   ls -la "$DOCROOT"; readlink -f "$DOCROOT"
   grep -nE "require|__DIR__|maintenance" "$DOCROOT/index.php"
   diff <(sed 's/[[:space:]]*$//' "$APP/public/index.php") <(sed 's/[[:space:]]*$//' "$DOCROOT/index.php") && echo "index.php = نفس ملف Laravel"
   find ~/domains/mrashraf.net/public_html -maxdepth 3 -type l -printf '%p -> %l\n'
   cat ~/domains/mrashraf.net/public_html/.htaccess
   cat "$DOCROOT/.htaccess" 2>/dev/null | head -60; diff "$APP/public/.htaccess" "$DOCROOT/.htaccess" 2>/dev/null && echo "same"
   ls -la "$DOCROOT/storage" 2>&1; readlink -f "$DOCROOT/storage" 2>/dev/null
   ```
3. ملف اختبار 🟠 (بيتمسح على طول):
   ```bash
   echo docroot-ok > "$DOCROOT/zz-docroot-check.txt"; curl -s https://api.mrashraf.net/zz-docroot-check.txt; rm "$DOCROOT/zz-docroot-check.txt"
   ```
   المتوقع: `docroot-ok`، وبعد المسح يرجع 404.

**اتأكد كمان:**
- `.htaccess` الموقع العام ما بيعملش rewrite لـ `/api` على `index.html` (عشان الـ React SPA).
- `.htaccess` الـ API فيه `RewriteRule ^ index.php` وتمرير `Authorization`.

### 8. نوع الجذر 🟢 (التغيير 🟠 ✋)
حسب نتيجة الخطوة 7، الجذر هيبقى واحد من دول. **ما تغيّرش الترتيب الشغال** إلا لو كان غلط:

| النوع | الشكل | اللي هتعمله في الخطوة 14 |
|---|---|---|
| **A** | الـ subdomain مضبوط على `$APP/public` مباشرة | `storage:link` العادي |
| **S** | `$DOCROOT` نفسه symlink لـ `$APP/public` | `storage:link` العادي |
| **C** | `$DOCROOT` فيه **نسخة** من ملفات `public/`، و`index.php` بيشاور على `…/mrashraf-backend/vendor/autoload.php` و`bootstrap/app.php` | رابط `storage` جوه `$DOCROOT`، وتنسخ `.htaccess` الجديد (من غير ما تلمس `index.php` بتاع الجذر) |

**بعد أي نوع** (من جهازك، دلوقتي وبعد النشر):
```bash
for p in .env composer.json storage/logs/laravel.log artisan; do printf '%s ' $p; curl -s -o /dev/null -w '%{http_code}\n' https://api.mrashraf.net/$p; done   # كلهم 404
```
أي `200` معناه إن **الجذر غلط**، وده **النشر ما يكملش**.

---

## الجزء B: تحديث الكود

### 9. تحديث `~/mrashraf-backend` لـ `afde573` (SSH) 🟠
**الطريقة المختارة:** تحديث الـ checkout الموجود بـ **fast-forward بس**.
- **ليه:** GitHub `main` اتقدم من `bb40c28` لـ `afde573` بـ fast-forward. لو السيرفر على `bb40c28` (أو أقدم) ومفيش تعديلات متتبعة، الـ merge مش بيمسح ولا بيكتب فوق أي حاجة بتاعتك.
- **بيحافظ على:** `.env` و`storage/` والـ docroot والـ symlinks، لأنهم untracked أو ignored.
- **ليه مش re-clone:** محتاج credentials جديدة ونقل `.env` وإعادة بناء الروابط.

**حسب نتيجة 1.2:**

| الحالة | الإجراء |
|---|---|
| HEAD = `bb40c28` أو أقدم، ومفيش ` M` | ✅ كمّل تحت |
| فيه ` M` (تعديلات على ملفات متتبعة) | اعرضها: `git diff --stat`. 🔴 امسحها **بعد تأكيدك**: `git restore --staged --worktree .` (`.env` و`storage` مش متتبعين ومش هيتأثروا) |
| HEAD diverged (الـ ff-only فشل) | 🔴 **بعد تأكيدك**: `git reset --hard afde573ffa9722d3b8a91c706bced78be9ee11a6` (بيرمي commits السيرفر المحلية بس) |
| `git fetch` فشل (repo private ومفيش credentials) | 🔑 Deploy key read-only (GitHub ← Settings ← Deploy keys)، أو الطريقة البديلة تحت |

**الأوامر (بالترتيب):**

| # | الأمر | النوع | المتوقع، وإزاي تتأكد | لو فشل |
|---|---|---|---|---|
| 9.1 | لو لقيت في 1.3 cron بيشغّل `artisan`: اقفله مؤقتاً من hPanel | 🟠 | مفيش سجلات `artisan` شغالة | — |
| 9.2 | `cd "$APP" && git fetch origin main && git rev-parse origin/main` | 🟠 (بيحدّث `origin/main` بس) | `afde573ffa9722d3b8a91c706bced78be9ee11a6` | جدول الحالات فوق |
| 9.3 | `git merge-base --is-ancestor HEAD origin/main && echo FF-OK` | 🟢 | `FF-OK` | جدول الحالات |
| 9.4 | `$PHP artisan down --retry=60 --secret="$(head -c 16 /dev/urandom \| od -An -tx1 \| tr -d ' \n')"` (**سجّل الـ secret**) | 🟠 | `Application is now in maintenance mode.`، و`curl -sI https://api.mrashraf.net/up` = 503 | لو artisan بايظ على الكود القديم: كمّل (القديم disposable) |
| 9.5 | `git merge --ff-only origin/main && git rev-parse HEAD` | 🟠 | `afde573ffa9722d3b8a91c706bced78be9ee11a6`، و`git status --short \| grep -v '^??'` فاضي | `Not possible to fast-forward` ⇒ جدول الحالات |
| 9.6 | `$PHP "$(command -v composer)" install --no-dev --optimize-autoloader --no-interaction` | 🟠 | `Generating optimized autoload files` و`package:discover` من غير أخطاء | `requires php >=8.4.1` ⇒ `$PHP` غلط. **ما تعملش `composer update`** |
| 9.7 | `$PHP artisan config:clear; $PHP artisan route:clear; $PHP artisan view:clear; $PHP artisan event:clear` | 🟠 | كل واحد `… cleared` | **ما تستخدمش `optimize:clear`** (فوق) |

**الطريقة البديلة** (لو الـ fetch مستحيل): من جهازك المحلي على `main` = `afde573`، `git archive --format=zip -o mr-ashraf-api.zip HEAD`. ده بيحتوي على الملفات المتسجلة في git بس (من غير `.env` ولا vendor ولا storage ولا ملف Firebase). ارفعه وفكّه في مجلد **جديد** (مثلاً `~/mrashraf-backend-new`)، وانقل `.env`، وبعدين بدّل أسماء المجلدات 🔴 **بعد تأكيدك**.

---

## الجزء C: الداتابيز والإعداد

### 10. داتابيز MariaDB جديدة وفاضية (hPanel) 🟠 🔑
- **الطريقة المختارة:** داتابيز **جديدة** + يوزر جديد.
  - مفيش أي أمر مسح، ومفيش خطر إنك تمسح داتابيز غلط.
  - الـ migrations بتبدأ من صفر بالترتيب الصح للتوقيت.
  - القديمة بتفضل لحد ما الجديدة تتأكد، وبتتمسح في الخطوة 24.
- **البديل** (لو الخطة وصلت لحد عدد الداتابيز): 🔴 `php artisan db:wipe --force` على القديمة، **بعد ما تتأكد بالاسم** من `database()`. **مش مستحسن.**
- **اعمل:** hPanel ← Databases ← Management ← Create a new MySQL database and user. اسم جديد، ويوزر جديد، وباسورد قوي (في مدير باسوردات). سجّل الـ host اللي hPanel بيقول عليه.
- **التحقق** 🟢:
  ```bash
  mysql -h <NEW_DB_HOST> -u <NEW_DB_USER> -p <NEW_DB_NAME> -e "SELECT DATABASE(), CURRENT_USER(), VERSION(), @@character_set_database, @@collation_database; SHOW TABLES;"
  ```
  المتوقع: اسم الداتابيز **الجديدة**، وإصدار `11.x`، وجداول **فاضية**. ✅ VERIFIED LOCALLY: الـ 40 migration اتنفذوا على MariaDB 11.8.9 فاضية.

### 11. ملف `.env` للإنتاج (SSH) 🟠 🔑
**ما تمسحش الـ `.env` الحالي.** عدّله في مكانه:
```bash
cp "$APP/.env" ~/env-pre-redeploy.txt && chmod 600 ~/env-pre-redeploy.txt   # 🟠 نسخة مرجعية مؤقتة برّه المشروع (بتتمسح في الخطوة 24)
nano "$APP/.env"
```
- **`APP_KEY`:** **سيب القديم** لو `base64:` موجود. الداتا القديمة disposable، فمفيش سبب تغيّره. لو فاضي: `key:generate` في الخطوة 12.
- **SMTP:** خد القيم من القديم لو شغالة، وحوّل `MAIL_ENCRYPTION` لـ `MAIL_SCHEME`.

```dotenv
APP_NAME="MR Ashraf"
APP_ENV=production
APP_KEY=<الموجود base64:... — ما تغيروش>
APP_DEBUG=false
APP_URL=https://api.mrashraf.net
APP_LOCALE=ar
APP_FALLBACK_LOCALE=en
APP_MAINTENANCE_DRIVER=file

# CORS: الأصول المسموحة بالظبط (من غير / في الآخر). نسخة Vercel للاختبار (الموقع العام)
# مبنية على baseURL = https://api.mrashraf.net/api/v1 (اتأكدنا من الـ bundle المنشور 2026-10-24)،
# فلازم تتحط هنا عشان تشتغل. لو بطّلت تستخدم الـ API الحقيقي، شيلها. ما تحطش localhost هنا.
CORS_ALLOWED_ORIGINS=https://mrashraf.net,https://manage8.mrashraf.net,https://mr-ashraf.vercel.app

BCRYPT_ROUNDS=12

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_DAILY_DAYS=14
LOG_LEVEL=info
LOG_DEPRECATIONS_CHANNEL=null

DB_CONNECTION=mysql
DB_HOST=<NEW_DB_HOST>
# DB_PORT من hPanel (غالباً 3306، اتأكد)
DB_PORT=<DB_PORT>
DB_DATABASE=<NEW_DB_NAME>
DB_USERNAME=<NEW_DB_USER>
DB_PASSWORD=<NEW_DB_PASSWORD>
# DB_TIMEZONE: امسح أي سطر DB_TIMEZONE دلوقتي، وضيف +00:00 بعد الـ migrate بس (الخطوة 13)

# Auth V2: الإنتاج بيرفض الـ SPA session (503 SESSION_CONFIG_UNSAFE) لو أي سطر من دول اتغير.
# رمز الدخول (Email OTP) بيتبعت بالإيميل: MAIL_MAILER لازم يكون smtp (مش log ولا array) وإلا الدخول واقف (fail closed، مفيش bypass).
# MAIL_TIMEOUT=10 (ثواني) عشان طلب الدخول ما يتعلقش لو الـ SMTP بطيء. وبعد الـ deploy: php artisan auth:check-session-config
# صندوق الأدمن لازم يكون عليه 2-step verification (الصندوق هو العامل التاني). الطوارئ: docs/auth-v2/LOST-MAILBOX-RUNBOOK.md
# اتأكد بعد الـ deploy: php artisan auth:check-session-config
SESSION_DRIVER=database
SESSION_LIFETIME=10080
SESSION_ENCRYPT=true
SESSION_PATH=/
SESSION_DOMAIN=null
SESSION_COOKIE=__Host-mra_admin
SESSION_SECURE_COOKIE=true
AUTH_SESSION_ENABLED=true
ADMIN_SPA_ORIGINS=https://manage8.mrashraf.net
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local
BROADCAST_CONNECTION=log

MAIL_MAILER=smtp
# Laravel 13 بيقرا MAIL_SCHEME (مش MAIL_ENCRYPTION): smtps مع 465، أو smtp مع 587 (STARTTLS تلقائي)
MAIL_SCHEME=<smtps|smtp>
MAIL_HOST=<SMTP_HOST>
MAIL_PORT=<465|587>
MAIL_USERNAME=<SMTP_USER>
MAIL_PASSWORD=<SMTP_PASSWORD>
MAIL_FROM_ADDRESS=<no-reply@mrashraf.net>
MAIL_FROM_NAME="MR Ashraf"

# أول seed بس، وبعدين امسح ADMIN_SEED_PASSWORD (الخطوة 13)
ADMIN_SEED_EMAIL=<admin-email>
ADMIN_SEED_PHONE=<admin-phone-digits>
ADMIN_SEED_PASSWORD=<at-least-8-chars>

# الخصائص: كلها مقفولة لحد الموافقة على تفعيلها
CATALOG_ENABLED=false
CLOUDFLARE_ACCOUNT_ID=
CLOUDFLARE_BROWSER_RUN_TOKEN=
ORPHAN_CLEANUP_ENABLED=false
FCM_ENABLED=false
FCM_PROJECT_ID=
FCM_TOPIC=mr_ashraf_updates
FCM_CREDENTIALS_PATH=
```

- **ملاحظات:**
  - **سيبهم فاضيين (الافتراضي كويس):**
    - Sanctum: `ACCESS_TOKEN_EXPIRATION_MINUTES` (120)، `REFRESH_TOKEN_EXPIRATION_DAYS` (14). `SANCTUM_STATEFUL_DOMAINS` **مش محتاجه**: الـ stateful domains بتتحسب من `ADMIN_SPA_ORIGINS` (Auth V2).
    - الـ OTP: `PASSWORD_RESET_OTP_*`، `OTP_MAX_FAILED_ATTEMPTS`.
    - الصور: `IMAGE_MAX_SIZE_KB` (2048)، `PRODUCT_MAX_IMAGES` (7).
    - حدود المحتوى (`*_MAX_LENGTH`)، و`PUBLIC_API_RATE_LIMIT_PER_MINUTE` (120)، و`CATALOG_RENDER_DAILY_BUDGET_SECONDS` (540).
  - **`APP_ENV=production`** إجباري: الـ FCM topic guard والـ seeder معتمدين عليه.
  - **`APP_URL`** لازم `https://api.mrashraf.net` بالظبط، لأن الـ CLI (الـ cron وFCM) بيبني منه روابط الصور.
  - **`FCM_TOPIC`** في الإنتاج لازم `mr_ashraf_updates`. أي قيمة تانية بتوقف الـ push (topic guard ✅).
  - **ليه localhost مش في الإنتاج:**
    - الـ CORS بيحدد مين يقدر **يقرا** ردود الـ API من المتصفح. لو localhost مسموح، أي حاجة شغالة على جهاز حد على البورت ده تقدر تكلّم الـ API الحقيقي بتوكن حقيقي.
    - التطوير المحلي بيستخدم backend محلي.
    - **CORS مش authentication:** الأدمن لسه محتاج Bearer token، والـ rate limits والـ validation شغالين.
  - **TrustProxies:** **مش متفعّل، وما تفعّلهوش** إلا لو الخطوة 20 أثبتت إن فيه proxy.
- **التحقق** 🟢:
  ```bash
  grep -E '^(APP_ENV|APP_DEBUG|APP_URL|DB_DATABASE|CORS_ALLOWED_ORIGINS|MAIL_SCHEME|CATALOG_ENABLED|FCM_ENABLED|FCM_TOPIC|LOG_STACK)=' "$APP/.env"; grep -c '^DB_TIMEZONE=' "$APP/.env"   # المتوقع 0
  chmod 600 "$APP/.env"
  ```

### 12. التأكد من البيئة و APP_KEY (SSH) 🟢 / 🟠
```bash
cd "$APP"
grep -cE '^APP_KEY=base64:.+' .env || $PHP artisan key:generate --force   # 🟠 بس لو المفتاح فاضي
$PHP artisan about --only=environment     # Environment: production، Debug Mode: OFF، URL: api.mrashraf.net
```
- **ممنوع إعادة `key:generate`** بعد كده: الـ OTP والـ grants ومعرّف تنظيف الصور والبيانات المشفرة كلها معتمدة على `APP_KEY`. خد منه **نسخة سرية** (مدير باسوردات)، مش في git.
- **لو `about` قال Debug ON:** راجع `.env`، وبعدين `$PHP artisan config:clear`.

### 13. الـ migrations والتوقيت والـ seed (SSH) 🟠 ✅ اتجربت كلها محلياً بنفس الترتيب
```bash
cd "$APP"
# 0) البوابة 🟢: لازم يطلع اسم الداتابيز الجديدة و tables=0. لو طلع <OLD_DB_NAME>: قف
$PHP artisan tinker --execute="echo DB::selectOne('select database() d')->d, ' tables=', count(DB::select('show tables'));"

# 1) والـ DB_TIMEZONE لسه مش موجود في .env
$PHP artisan migrate --force
$PHP artisan migrate:status | grep -c Ran          # المتوقع: 40
$PHP artisan migrate:status | grep -ci pending     # المتوقع: 0

# 2) بعد الـ migrate بس: ضيف السطر ده في .env
#    DB_TIMEZONE=+00:00
$PHP artisan config:clear
$PHP artisan tinker --execute="echo DB::selectOne('select @@session.time_zone tz')->tz;"   # المتوقع: +00:00

# 3) الـ seed: الأدمن والمحافظات ومحتوى المنصة (DatabaseSeeder بس)
$PHP artisan db:seed --force
$PHP artisan tinker --execute="echo json_encode(['users'=>DB::table('users')->count(),'gov'=>DB::table('governorates')->count(),'social'=>DB::table('social_links')->count(),'app'=>DB::table('app_links')->count(),'contact'=>DB::table('contact_information')->count(),'stats'=>DB::table('platform_statistics')->count(),'hero'=>DB::table('heroes')->count()]);"
# المتوقع: {"users":1,"gov":27,"social":3,"app":2,"contact":1,"stats":1,"hero":1}

# 4) امسح سطر ADMIN_SEED_PASSWORD من .env قبل أي config:cache
grep -c '^ADMIN_SEED_PASSWORD=.' .env    # المتوقع 0
```
- **ليه الترتيب ده:** migration قديمة بتضيف صف `heroes` (id 1) والأعمدة لسه `TIMESTAMP`. لو `DB_TIMEZONE` اتحط قبل الـ migrate على سيرفر توقيته مش UTC، الصف ده يتزحزح بفرق التوقيت ([التفاصيل](../deployment.md#dates-datetime-columns-and-a-utc-database-session)).
- **إعادة `db:seed` آمنة** ✅: لا بتكرر الأدمن ولا بتكتب فوق محتوى عدّلته.
- **ما تشغّلش أي seeder تاني** (مثلاً `--class=Database\\Seeders\\Dev\\DevDataSeeder`). ده للتطوير بس، ومرفوض في production.
- **لو فشل:**
  - **`Admin seed credentials are missing or invalid`:** راجع الـ 3 مفاتيح `ADMIN_SEED_*` (الباسورد 8 حروف أو أكتر، والتليفون أرقام بس و`+` اختياري).
  - **`Access denied`:** اليوزر لازم ALL PRIVILEGES على الداتابيز الجديدة.

---

## الجزء D: الملفات والكاش

### 14. صلاحيات الـ storage والـ symlink (SSH) 🟠
```bash
cd "$APP"
find storage bootstrap/cache -type d -exec chmod 775 {} \;
find storage bootstrap/cache -type f -exec chmod 664 {} \;
chmod 600 .env
```
- **حسب نوع الجذر (الخطوة 8):**
  ```bash
  # النوع A أو S: الجذر هو public/
  $PHP artisan storage:link        # public/storage → storage/app/public
  # النوع C: الجذر نسخة
  [ -e "$DOCROOT/storage" ] || ln -s "$APP/storage/app/public" "$DOCROOT/storage"
  diff "$APP/public/.htaccess" "$DOCROOT/.htaccess" || cp "$APP/public/.htaccess" "$DOCROOT/.htaccess"   # .htaccess الجديد (حماية SVG). index.php بتاع الجذر ما يتلمسش
  ```
- **التحقق:**
  ```bash
  echo ok > storage/app/public/zz-link-check.txt; curl -s https://api.mrashraf.net/storage/zz-link-check.txt; rm storage/app/public/zz-link-check.txt   # المتوقع: ok
  ```
- **لو `symlink()` معطّل** (`disable_functions`): الصور مش هتشتغل، والنشر ما يكملش. اسأل دعم Hostinger يفعّله، أو يعمل الرابط ليك.
- **الويب والـ CLI لازم يشتغلوا بنفس اليوزر** 🔍: الاتنين بيكتبوا في `storage/logs` والكاش والـ PDFs. على Hostinger غالباً نفس اليوزر، فـ 755/644 ممكن يبقوا كفاية (راجع 1.5).
- **صور الداتابيز القديمة** في `storage/app/public/*` ما بقاش ليها أي صف. مسحها في الخطوة 24.

### 15. الكاش، والـ routes، والاختبار قبل الفتح، وبعدين `up` (SSH + جهازك) 🟠 ✅ اتجرب محلياً
```bash
cd "$APP"
$PHP artisan config:cache && $PHP artisan route:cache && $PHP artisan view:cache   # 3 × "successfully"
$PHP artisan route:list --path=api/v1 | tail -1                                   # المتوقع: Showing [96] routes
```
- **من جهازك وانت لسه في الـ maintenance** (بالـ secret من 9.4):
  ```bash
  curl -c jar.txt -s -o /dev/null https://api.mrashraf.net/<SECRET>
  curl -b jar.txt -s https://api.mrashraf.net/api/v1/public/platform/hero   # {"success":true,…"data":{"title":null,"description":null,"image":null}}
  curl -b jar.txt -s "https://api.mrashraf.net/api/v1/public/products?limit=2" | head -c 200
  rm jar.txt
  ```
- **وبعدين** 🟠: `$PHP artisan up`، وبعدها `curl -s -o /dev/null -w '%{http_code}\n' https://api.mrashraf.net/up` المتوقع 200.
- **مهم:**
  - أي تعديل في `.env` بعد كده محتاج `config:cache` تاني.
  - **ما تستخدمش أبداً** `cache:clear` ولا `optimize:clear`. التنضيف بيتم بـ `maintenance:prune-cache`.
- **لو `route:list` أقل من 96:** الكود مش `afde573`. ارجع لـ 9.5.

### 16. php.ini وحدود الرفع (hPanel) 🟠 🔍
- **اعمل:** hPanel ← PHP Configuration ← PHP Options:

  | الإعداد | القيمة المطلوبة |
  |---|---|
  | `upload_max_filesize` | `3M` (أكبر من حد الـ 2MB، عشان Laravel يرجع رسالته العربي) |
  | `post_max_size` | `20M` (7 صور × 2MB + الحقول) |
  | `max_file_uploads` | `20` |
  | `max_input_time` | `120` |
  | `memory_limit` | `256M` |
  | `max_execution_time` | `60` |

- **التحقق:** `$PHP -i | grep -E 'upload_max_filesize|post_max_size|memory_limit'` (ده للـ CLI، والويب بيظهر في hPanel).
- **حد الـ body في LiteSpeed:** لو رفع منتج بـ 7 صور رجّع `413` قبل Laravel، يبقى فيه حد في السيرفر أصغر من 20MB. اسأل الدعم 🔍.

### 17. SMTP واختبار آمن (SSH) 🔑
```bash
$PHP artisan tinker --execute="Illuminate\Support\Facades\Mail::raw('MR Ashraf SMTP test', fn (\$m) => \$m->to('<your-own-email>')->subject('SMTP test'));"
tail -n 20 "$APP/storage/logs/laravel-$(date -u +%F).log"
```
- **المتوقع:** الإيميل يوصلك (افحص الـ spam كمان)، والـ log مفيهوش أخطاء mailer أو transport.
- **لو فشل:**
  - **timeout:** البورت مقفول. جرّب `587` مع `MAIL_SCHEME=smtp`.
  - **`authentication failed`:** يوزر أو باسورد غلط.
  - **رسالة عن TLS:** `MAIL_SCHEME` مش مناسب للبورت.
  - **بعد أي تعديل:** `config:cache`.
- **Forgot Password:** بيتبعت **بعد** الـ response في نفس الـ process، من غير queue worker ✅. ده محتاج LiteSpeed يدعم `litespeed_finish_request()` 🔍. اختباره في الخطوة 22.

---

## الجزء E: المهام المجدولة (Cron)

### 18. الـ Cron (hPanel ← Advanced ← Cron Jobs) 🟠 ✋
- **الأول** 🟢: `$PHP artisan schedule:list` لازم يعرض **5 مهام بالظبط** ✅ VERIFIED LOCALLY:

  | المهمة | التوقيت (UTC) |
  |---|---|
  | `notifications:sync` | كل دقيقة |
  | `notifications:push` | كل دقيقة (ما بيعملش حاجة لحد `FCM_ENABLED=true`) |
  | `files:clean-orphans` | 02:30 (ما بيشتغلش لحد `ORPHAN_CLEANUP_ENABLED=true`) |
  | `maintenance:prune-cache` | 03:15 |
  | `sanctum:prune-expired --hours=24` | 03:25 |

- **سجل الـ cron الأساسي** (بعد ما الخطوات 12–17 و22 ينجحوا، وبعد قرارك ✋). **سجل واحد بس**، بمسارات كاملة:
  ```cron
  * * * * * <PHP_CLI> /home/<SSH_USER>/mrashraf-backend/artisan schedule:run >> /dev/null 2>&1
  ```
- **سجلات الكاتالوج** (منفصلة، وبس بعد الخطوة 19 ✋):
  ```cron
  * * * * * <PHP_CLI> /home/<SSH_USER>/mrashraf-backend/artisan catalogs:generate >> /dev/null 2>&1
  0 * * * * <PHP_CLI> /home/<SSH_USER>/mrashraf-backend/artisan catalogs:clean >> /dev/null 2>&1
  ```
- **ما تضيفش** سجلات منفصلة لـ `notifications:*` أو `files:clean-orphans` أو `maintenance:prune-cache` أو `sanctum:prune-expired`.
- **التوقيت:** التطبيق UTC (`config/app.php`)، فـ 02:30 UTC = 05:30 بتوقيت مصر الصيفي و04:30 الشتوي. توقيت الـ cron في hPanel ما يفرقش طالما السجل كل دقيقة.
- **التحقق** 🟢:
  - `$PHP artisan schedule:run` يدوي مرة بيطبع `Running [… notifications:sync]`.
  - بعد دقيقتين: `$PHP artisan notifications:sync` بيطبع `Notifications recorded: N, published: M.`، والـ log اليومي من غير أخطاء.
- **لو ما اشتغلش:** `<PHP_CLI>` لازم مسار كامل بإصدار 8.4.1+. والـ panel لازم يسمح بـ "كل دقيقة" 🔍 (لو أقل، الإشعارات المستقبلية بس هي اللي بتتأخر).

---

## الجزء F: الخصائص الخارجية (كلها مقفولة لحد الموافقة)

### 19. Cloudflare Browser Rendering (كاتالوج PDF) 🔑 ✋
**الحالة:**
- ✅ VERIFIED LOCALLY: الكود جاهز، و14 render حقيقي ناجح قبل كده (88 صفحة أكبر واحد، 10.6 ثانية وقت متصفح).
- `CatalogGenerationMariaDbTest` 10/10 على MariaDB 11.8.9.
- **الخاصية مقفولة** (`CATALOG_ENABLED=false`). وهي مقفولة، كل endpoints الكاتالوج بترجع `temporarily_unavailable`، ومفيش أي طلب لـ Cloudflare.

**إزاي الكود شغال:**
- 4 endpoints عامة: `eligibility`، و`POST` (طلب)، و`GET` (الحالة)، و`download`.
- الطلب بيتسجل في `supplier_catalogs`.
- `catalogs:generate` (cron **منفصل** كل دقيقة) بيعمل محاولة واحدة لكل run، تحت lock (900 ثانية) و lease (600 ثانية).
- الـ render: `POST https://api.cloudflare.com/client/v4/accounts/<ACCOUNT_ID>/browser-run/pdf` بـ Bearer token.
- **التحقق قبل النشر:** عدد الصفحات = المتوقع بالظبط، وكل صفحة A4.
- **التخزين:** disk **خاص** `storage/app/private/catalogs`، من غير URL عام.
- **التجديد:** بيتعمل من جديد لما المحتوى يتغير (content key)، و`catalogs:clean` بيمسح القديم بعد 60 دقيقة.
- **الشروط:** 8 منتجات مؤهلة، ولوجو، وصورة لكل قسم رئيسي.

**الحماية** ✅ (تستات بـ mocks):
- طلب كل 10 ثواني على الأقل، وميزانية **540 ثانية** وقت متصفح في اليوم (الـ Free tier = 600)، والاستهلاك الفعلي من `X-Browser-Ms-Used` متسجل في `catalog_render_usage`.
- **الأعطال:**

  | العطل | اللي بيحصل |
  |---|---|
  | `429` | backoff من 60 ثانية لحد 3600 |
  | `401` / `403` | إيقاف ساعة |
  | `408` / `5xx` | retry بـ backoff 60 ثم 300 ثم 900 ثانية، لحد 4 محاولات |
  | timeout | اتصال 10 ثواني، وطلب 120 ثانية |

- ⚠️ **ما اتجربش حقيقي:** ردود Cloudflare الفعلية لـ `401` و`403` و`429`، والتجديد اليومي.

**إعداد الحساب (Cloudflare dashboard) 🔑:**
1. **Account ID:** Account Home ← ⋯ ← Copy Account ID.
2. **التوكن:** My Profile ← API Tokens ← Create Token ← Custom token:
   - **Permissions:** Account ← **Browser Rendering** (ممكن تظهر **Browser Run**) ← **Edit** بس. من غير DNS أو Zone.
   - **Account Resources:** Include ← حسابك بس.
   - (اختياري) Client IP Address Filtering بـ IP الخروج بتاع Hostinger، لو عرفته 🔍.
3. في `.env` بس، وبعدين `$PHP artisan config:cache`:
   ```dotenv
   CLOUDFLARE_ACCOUNT_ID=<ACCOUNT_ID>
   CLOUDFLARE_BROWSER_RUN_TOKEN=<TOKEN>
   ```
   **ما تفعّلش لسه.**

**فحص السيرفر قبل التفعيل (SSH) 🟢:**
```bash
$PHP -r 'var_dump(gd_info()["JPEG Support"], gd_info()["PNG Support"], gd_info()["WebP Support"]);'
$PHP -r '$c=curl_init("https://api.cloudflare.com/client/v4/"); curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>1,CURLOPT_NOBODY=>1]); curl_exec($c); echo curl_errno($c)." ".curl_getinfo($c,CURLINFO_RESPONSE_CODE).PHP_EOL;'
```
- **المتوقع:** `true` للـ 3، و`0 <code>` (TLS والـ CA bundle شغالين).
- **`60`** معناها CA bundle ناقص، والكاتالوج ما ينفعش يشتغل.
- الطلب التاني بيوصل لـ `api.cloudflare.com` (TLS بس، من غير render ومن غير توكن ومن غير ميزانية). ✋ لو مش عايز أي اتصال، أجّله لحد التفعيل.

**التفعيل المتحكم فيه ✋:**
1. `CATALOG_ENABLED=true`، وبعدين `$PHP artisan config:cache`.
2. ضيف سجلين الكاتالوج من الخطوة 18.
3. من الموقع، اطلب كتالوج **مورد واحد** فيه 8 منتجات ظاهرة أو أكتر.
4. **المتابعة:**
   ```bash
   grep -E 'catalog\.(render_request|published|assets_unavailable|skipped_maintenance)' "$APP/storage/logs/laravel-$(date -u +%F).log" | tail
   $PHP artisan tinker --execute="dump(DB::table('catalog_render_usage')->orderByDesc('day')->limit(3)->get());"
   ```
   المتوقع: `catalog.render_request` (`outcome: ok`، `browser_ms`)، وبعده `catalog.published`. نزّل الـ PDF وافتحه.

**المشاكل الشائعة:**

| المشكلة | السبب |
|---|---|
| `temporarily_unavailable` | الخاصية مقفولة، أو التوكن ناقص، أو الـ renderer متوقف، أو ملف تصميم ناقص (`catalog.assets_unavailable`) |
| `image_library_unavailable` | GD ناقص |
| `cURL error 60` | CA bundle |
| `delayed` | الميزانية خلصت (بترجع بعد 00:00 UTC + 5 دقايق) أو الطابور طويل |

- **للإيقاف:** `CATALOG_ENABLED=false` وبعدين `config:cache`.

### 20. الـ Proxy والـ headers و TrustProxies (SSH + جهازك) 🟢 (+ ملف مؤقت 🟠) ✋
**الوضع الحالي:**
- ✅ مفيش `trustProxies` في `bootstrap/app.php`، فـ Laravel بيتجاهل `X-Forwarded-*` وبيستخدم IP الاتصال المباشر.
- ✅ VERIFIED LOCALLY (تست): روابط الصور بتاخد scheme وhost **الطلب نفسه**. طلب `http` يطلع روابط `http://`، وده **mixed content** على مواقع HTTPS.

**الفحص الحاسم (بعد رفع الكود، 10 دقايق بالكتير):**
1. 🟠 ملف مؤقت باسم عشوائي في الجذر العام. بيعرض قيم عامة بس، من غير أي سر:
   ```bash
   N=diag-$(head -c 8 /dev/urandom | od -An -tx1 | tr -d ' \n')
   cat > "$DOCROOT/$N.php" <<'EOF'
   <?php
   header('Content-Type: text/plain');
   foreach (['REMOTE_ADDR','HTTPS','SERVER_PORT','REQUEST_SCHEME','HTTP_X_FORWARDED_FOR','HTTP_X_FORWARDED_PROTO','HTTP_X_REAL_IP','HTTP_CF_CONNECTING_IP','HTTP_CF_RAY','HTTP_VIA'] as $k) echo $k.'='.($_SERVER[$k] ?? '-')."\n";
   echo 'litespeed_finish_request='.(function_exists('litespeed_finish_request') ? 'yes' : 'no')."\n";
   EOF
   echo "https://api.mrashraf.net/$N.php"
   ```
   (`$DOCROOT` هو الجذر الفعلي من الخطوة 7. في النوع A أو S، ده `$APP/public`.)
2. افتحه من جهازك، وقارن `REMOTE_ADDR` بـ IP جهازك (`curl -s https://ifconfig.me`).
3. 🟠 **امسحه فوراً:** `rm "$DOCROOT/$N.php"`، واتأكد إنه بيرجع 404.

**القرار حسب النتيجة:**

| النتيجة | المعنى | الإجراء |
|---|---|---|
| `REMOTE_ADDR` = IP جهازك، و`HTTPS=on` | مفيش proxy | **ما تغيرش حاجة** |
| `REMOTE_ADDR` مش IP جهازك، و`HTTP_CF_CONNECTING_IP` = IP جهازك | Cloudflare proxy | ✋ تعديل مستقل يتوافق عليه: `trustProxies` بنطاقات Cloudflare **المنشورة** بس (https://www.cloudflare.com/ips/)، أو خلّي سجل `api` يبقى DNS only |
| `REMOTE_ADDR` مش IP جهازك، و`HTTP_X_FORWARDED_FOR` فيه IP جهازك | CDN أو proxy تاني (Hostinger CDN مثلاً) | ✋ نطاقاته الرسمية من المزود، أو **اقفل الـ CDN لـ `api`**. ما تثقش في `*` |
| `HTTPS` فاضي أو `off` و`HTTP_X_FORWARDED_PROTO=https` | TLS بيخلص عند الـ proxy | نفس قرار السطر اللي فوق. من غيره روابط الصور هتبقى `http://` |

**الشكل المشروط** (للمراجعة بس، **مش متنفذ**):
```php
// bootstrap/app.php → withMiddleware (only after the check above proves a proxy, with its published ranges)
$middleware->trustProxies(
    at: ['<published proxy range 1>', '<published proxy range 2>'],
    headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT,
);
```
- **ممنوع:** `at: '*'`، وقراية `CF-Connecting-IP` أو `X-Forwarded-For` من اتصال مش موثوق.
- **Trusted Hosts:** مش مفعّل ومش مطلوب لـ V1. مفيش روابط في الإيميل (الـ OTP كود)، ومفيش signed URLs.

### 21. Firebase FCM (إشعارات push) 🔑 ✋
**الحالة:**
- ✅ VERIFIED LOCALLY (تستات بـ mocks):
  - HTTP v1 (`https://fcm.googleapis.com/v1/projects/<id>/messages:send`) بـ OAuth2 من service account عن طريق `google/auth` (scope `https://www.googleapis.com/auth/firebase.messaging`)؛
  - الإرسال لـ **topic** (مفيش device tokens على السيرفر)؛
  - من الـ scheduler بس (`notifications:push` كل دقيقة)؛
  - at-most-once، لحد 5 محاولات، وخلال 60 دقيقة من النشر بس.
- **الـ feed** (`public/notifications` و`/new-count`): شغال **من غير Firebase**، وبيتولد لما منتج يتميز أو مورد يتوثق. ومحتاج `schedule:run` عشان التمييزات اللي بتبدأ في المستقبل.
- **مقفول** (`FCM_ENABLED=false`): `notifications:push` ما بيعملش أي حاجة.

**الإعداد (Firebase console) 🔑:**
1. Project settings ← General: **Project ID**، وده `FCM_PROJECT_ID`.
2. Project settings ← Service accounts ← **Generate new private key**: ملف JSON. **ما تبعتوش لأي حد، وما تحطوش في المشروع ولا git.**
3. 🟠 ارفعه لمكان **برّه** `$APP` وبرّه `domains`:
   ```bash
   mkdir -p ~/private && chmod 700 ~/private
   # ارفعه بـ scp أو File Manager لـ ~/private/fcm-service-account.json
   chmod 600 ~/private/fcm-service-account.json
   ```
   ✅ الكود بيرفض أي ملف جوه المشروع أو جوه الجذر العام (`credentials_inside_project`)، وأي ملف مش موجود أو مش مقروء (`credentials_unreadable`).
4. في `.env`:
   ```dotenv
   FCM_PROJECT_ID=<PROJECT_ID>
   FCM_TOPIC=mr_ashraf_updates
   FCM_CREDENTIALS_PATH=/home/<SSH_USER>/private/fcm-service-account.json
   ```
   (اختياري: `FCM_ANDROID_CHANNEL_ID` الافتراضي `mr_ashraf_notifications`، و`FCM_IOS_SOUND` الافتراضي `default`. لازم يطابقوا تطبيق الموبايل.)

**فحص من غير إرسال (SSH) 🟢:**
```bash
date -u                                  # الساعة مظبوطة (الـ OAuth حساس للوقت)
$PHP artisan config:cache
$PHP artisan notifications:push --dry-run   # الحالة والـ topic والـ payloads، من غير token ولا إرسال ولا كتابة
```

**التفعيل المتحكم فيه ✋:**
- **في production الـ topic لازم `mr_ashraf_updates`** (الكود بيرفض غيره)، يعني أي إرسال بيوصل **لكل المشتركين**.
  - **الطريقة الأأمن:** جرّب الأول على بيئة **مش production** بـ `mr_ashraf_testing` ونسخة اختبار من التطبيق.
  - **أو في الإنتاج:** قبل ما التطبيق يتنشر للناس، والمشتركين نسخ اختبار بس.
- **الخطوات:**
  1. `FCM_ENABLED=true` وبعدين `config:cache`.
  2. ميّز منتج واحد من اللوحة.
  3. خلال دقيقة الـ log فيه سطر الإرسال، والإشعار بيوصل لجهاز مشترك.
- **محتاج:** cron الـ `schedule:run`، واتصال خارج على 443 لـ `oauth2.googleapis.com` و`fcm.googleapis.com`، و`APP_URL` بـ `https://` (عشان صورة الإشعار).
- **Flutter:**
  - اشترك في topic **واحد** حسب الـ flavor.
  - ما تبعتش device token للباك إند (مفيش endpoint).
  - عند الضغط: اعمل fetch للعنصر من جديد.
  - iOS محتاج Notification Service Extension للصورة.
- **React:** الـ feed و`new-count` بس، ومن غير polling أسرع من مرة كل دقيقة تقريباً.
- **للإيقاف:** `FCM_ENABLED=false` وبعدين `config:cache`.

---

## الجزء G: الفحص والإطلاق

### 22. فحوصات التكامل والـ smoke tests (جهازك + الفرونت) 🟢
- **الفرونت:**
  - الـ base URL في React (الموقع واللوحة) = `https://api.mrashraf.net/api/v1`.
  - **ما تستخدمش** `withCredentials` ولا `credentials: 'include'` (Bearer بس).
  - ⚠️ **`/api/v1/public/search` مش موجود (404)، ومش هيتعمل.** البحث = `search=` على `public/products` و`public/suppliers` و`public/categories` ([التفاصيل](../changes/search-ordering-and-pagination.md)).

```bash
A=https://api.mrashraf.net/api/v1
curl -s -o /dev/null -w 'up %{http_code}\n' https://api.mrashraf.net/up
curl -s "$A/public/platform/statistics"; echo
curl -s "$A/public/products?limit=2" | head -c 300; echo
curl -s "$A/public/products?search=test&limit=2" | head -c 200; echo
curl -s "$A/public/suppliers?verified=1&limit=2" | head -c 200; echo
curl -s "$A/public/categories?parent_only=1&limit=2" | head -c 200; echo
curl -s "$A/public/notifications/new-count"; echo
# CORS preflight من اللوحة (المتوقع: access-control-allow-origin: https://manage8.mrashraf.net)
curl -si -X OPTIONS "$A/admin/products" -H 'Origin: https://manage8.mrashraf.net' -H 'Access-Control-Request-Method: GET' -H 'Access-Control-Request-Headers: authorization' | grep -i '^access-control'
# origin مش مسموح: المتوقع 0
curl -si -X OPTIONS "$A/admin/products" -H 'Origin: https://evil.example' -H 'Access-Control-Request-Method: GET' | grep -ci '^access-control-allow-origin'
# Login الأدمن (الباسورد في ملف مؤقت عشان ما يظهرش في الـ history)
curl -s -X POST "$A/auth/login" -H 'Accept: application/json' -H 'Content-Type: application/json' --data @login.json | head -c 300   # login.json: {"identifier":"<email>","password":"<pw>"}
rm login.json
```

| الفحص | فين | المتوقع |
|---|---|---|
| تسجيل الدخول | `https://manage8.mrashraf.net` | يدخل، ومفيش CORS error في الـ Console |
| حدود الإدخال | `GET /admin/validation-limits` بالتوكن | فيه `collections` |
| رفع صورة | اللوحة: قسم رئيسي جديد بصورة | `image_url` يبدأ بـ `https://api.mrashraf.net/storage/` والصورة بتفتح |
| رفع منتج بـ 7 صور | اللوحة | ينجح، من غير `413` |
| المنتجات والموردين والأقسام | إنشاء من اللوحة (مورد + 8 منتجات) | بيظهروا في `https://mrashraf.net`، ومفيش mixed content |
| البحث، والفلاتر، والـ pagination | الموقع | `links.next` بيجيب الصفحة اللي بعدها. فلتر القسم والمورد والسعر شغالين |
| Forgot password | `POST /api/v1/auth/forgot-password` | الرد سريع، والـ OTP يوصل، و`verify-otp` ثم `reset-password` ينجحوا |
| Refresh | `POST /auth/refresh` بالـ remember token | توكن جديد |
| الإشعارات | ميّز منتج | الـ feed فيه الإشعار، و`new-count` زاد |
| HTTPS | الخطوة 3 تاني | http بيتحول 301 لـ https، و`www` بيتحول 301 |
| الأمان | الخطوة 8 تاني، و`about` (Debug OFF)، و`ADMIN_SEED_PASSWORD` اتمسح، و`.env` صلاحيته 600 | كله سليم |
| الـ logs | `ls "$APP/storage/logs/"` | `laravel-YYYY-MM-DD.log`، من غير `ERROR` |
| Scheduler / الكتالوج / FCM | بعد الخطوة 18 / 19 / 21 | زي ما هو موصوف هناك |
| حدود الطلبات | — | لو مستخدمين كتير بياخدوا `429` بسرعة، يبقى غالباً فيه proxy (الخطوة 20) |

### 23. مشاكل الاستضافة المشتركة المعروفة

| العَرَض | السبب الغالب | الحل |
|---|---|---|
| `500` بعد الـ merge | `bootstrap/cache` قديم، أو vendor ما اتحدثش، أو `.env` ناقص | 9.6 ثم 9.7، و`tail "$APP"/storage/logs/laravel-*.log` |
| `requires php >=8.4.1` | composer أو الـ CLI بإصدار قديم | المسار الكامل من الخطوة 6 |
| `Table '…cache' doesn't exist` | `optimize:clear` أو `cache:clear` قبل الـ migrate | الأوامر الفردية (9.7) |
| `Permission denied` في `storage/logs` | الصلاحيات، أو يوزر الـ cron مختلف | الخطوة 14، و1.5 |
| الصور `404` | الـ symlink مش في الجذر الفعلي | الخطوة 14 (النوع C) |
| الصور `http://` | proxy مش متعرّف | الخطوة 20 |
| `413` عند الرفع | `post_max_size` أو حد LiteSpeed | الخطوة 16 |
| الـ OTP ما وصلش | `MAIL_SCHEME` أو البورت | الخطوة 17 |
| CORS error | الـ origin مش في `CORS_ALLOWED_ORIGINS`، أو فيه `/` في الآخر، أو `config:cache` ما اتعملش | صحّح وبعدين `config:cache` |
| `git fetch` بيطلب باسورد | repo private | Deploy key (الخطوة 9) |
| الـ cron مش شغال | `php` من غير مسار كامل، أو إصدار قديم | الخطوة 18 |
| `/up` = 503 | لسه في maintenance | `$PHP artisan up` |
| `cURL error 60` في الكاتالوج | CA bundle | الخطوة 19، والدعم |
| الـ log بيكبر | `LOG_STACK=single` | `daily` + `LOG_DAILY_DAYS=14` |

### 24. التنضيف الآمن، والـ Rollback، والـ backups بعد كده
**تنضيف النشر القديم** (بعد **24–48 ساعة** شغل سليم. مفيش backup حسب قرارك):

| البند | الإجراء | النوع |
|---|---|---|
| الداتابيز القديمة | 🟢 الأول: `grep '^DB_DATABASE=' "$APP/.env"` لازم **≠** `<OLD_DB_NAME>`. بعدين hPanel ← Databases ← امسح `<OLD_DB_NAME>` **بالاسم من 1.7 بالظبط** | 🔴 |
| يوزر الداتابيز القديم | نفس المكان، لو مش مستخدم في داتابيز تانية | 🔴 |
| صور الداتابيز القديمة | 🟢 اعرض الأول: `ls -la "$APP/storage/app/public"`. وبعدين امسح الملفات القديمة بس (اللي قبل تاريخ النشر) في `categories` و`suppliers` و`product_images` و`heroes` و`about`. ✋ ما تلمسش `.orphan-cleanup-owner` لو موجود | 🔴 |
| الـ log القديم | `rm "$APP/storage/logs/laravel.log"` (الـ logs الجديدة يومية) | 🔴 |
| النسخة المرجعية | `rm ~/env-pre-redeploy.txt` | 🔴 |
| cron قديم اتقفل في 9.1 | امسحه لو مش مطلوب | 🔴 |
| `backup/pre-production-2026-10-24` على GitHub | **سيبه** | — |

**الـ Rollback:**
- **الكود:** `git -C "$APP" checkout bb40c28` (أو الـ branch `backup/pre-production-2026-10-24`)، وبعدين `composer install --no-dev`، وبعدين `config:cache`. وده **مش متوافق** مع الداتابيز الجديدة.
- **الداتابيز:** رجّع `.env` للداتابيز القديمة (لو لسه ما اتمسحتش).
- **الأسلم:** صلّح وانت قدام، وخلّي الداتابيز القديمة لحد ما الجديدة تتأكد.

**بعد ما يبقى فيه بيانات حقيقية (كل نشر جاي):**
1. **backup:**
   ```bash
   mysqldump --single-transaction --routines --triggers --events --hex-blob -h <DB_HOST> -u <DB_USER> -p <DB_NAME> > ~/backups/db-$(date -u +%Y%m%d-%H%M).sql
   tar -czf ~/backups/storage-$(date -u +%Y%m%d-%H%M).tgz -C "$APP" storage/app
   ```
   + hPanel ← Backups، ونسخة سرية من `.env` (فيها `APP_KEY`) برّه السيرفر.
2. **الـ deploy gate** ([deployment.md → Maintenance](../deployment.md#maintenance-and-resource-hygiene-s84)): `php artisan down`، وبعدين تتأكد إن مفيش process شغال، ومفيش lock للكاتالوج، ومفيش lease. وبعدين `git merge --ff-only`، وبعدها `composer install --no-dev`، وبعدها `migrate --force`، وبعدها الكاش، وبعدها `php artisan up`.
- **ممنوع:** `migrate:rollback` على بيانات حقيقية من غير ما تقرا [deployment.md](../deployment.md) (فيه migrations بترفض الـ rollback عمداً).

### 25. Checklist الإطلاق النهائي، والمعلومات المطلوبة منك

| # | البند | الحالة |
|---|---|---|
| 1 | PHP 8.4.1+ للويب والـ CLI بنفس الإصدار، والـ 17 extension | 🔍 |
| 2 | الجذر = `public/` بس، و`/.env` و`/composer.json` بيرجعوا 404 | 🔍 (لو فشل: النشر ما يكملش) |
| 3 | SSL، وForce HTTPS لـ `api`، وتحويل `www` بـ 301 | 🔍 |
| 4 | الكود على `afde573` (`git -C "$APP" rev-parse HEAD`)، و96 route | ✅ محلياً / 🔍 |
| 5 | داتابيز جديدة، و`migrate:status` = 40 Ran، و`@@session.time_zone` = `+00:00` | ✅ محلياً / 🔍 |
| 6 | الـ seed = `{"users":1,"gov":27,"social":3,"app":2,"contact":1,"stats":1,"hero":1}`، و`ADMIN_SEED_PASSWORD` اتمسح | 🔑 |
| 7 | `APP_ENV=production`، `APP_DEBUG=false`، `APP_URL=https://api.mrashraf.net`، و`APP_KEY` محفوظ سري | 🔑 |
| 8 | `storage` شغال، والصور https | 🔍 |
| 9 | `config:cache` و`route:cache` و`view:cache` | ✅ محلياً |
| 10 | SMTP اتجرب، والـ OTP وصل | 🔑 🔍 |
| 11 | CORS: اللوحة والموقع و Vercel شغالين، وorigin غريب مرفوض | ✅ محلياً / 🔍 |
| 12 | فحص الـ proxy اتعمل، والقرار اتسجل | 🔍 ✋ |
| 13 | Cron `schedule:run` شغال، و`schedule:list` = 5 مهام | ✋ |
| 14 | الكاتالوج: مقفول، أو اتفعل بعد الخطوة 19 | ✋ |
| 15 | FCM: مقفول، أو اتفعل بعد الخطوة 21 | ✋ |
| 16 | تنظيف الصور اليتيمة: مقفول (تفعيله إجراء منفصل في [deployment.md](../deployment.md#orphan-file-cleanup)) | ✋ |
| 17 | التنضيف (الخطوة 24) اتعمل بعد التأكد | 🔴 |

**معلومات لازم تجمعها من السيرفر** (الخطوة 1 و6 و7):
1. `<SSH_USER>` و`<SSH_HOST>` و`<SSH_PORT>`، ومسار `<PHP_CLI>` (8.4.1+)، وإصدار PHP بتاع الويب.
2. الـ HEAD على السيرفر، وهل فيه ` M`، وشكل الـ remote، وهل الـ repo **private**.
3. الـ folder الفعلي لـ `api` و`manage8` من hPanel، ونوع الجذر (A أو S أو C).
4. `<OLD_DB_NAME>`، والداتابيز الجديدة (الاسم، واليوزر، والـ host).
5. هل فيه Cloudflare proxy أو Hostinger CDN (الخطوة 5 و20).
6. بيانات SMTP (465 ولا 587)، وإيميل وتليفون الأدمن الأول.
7. سجلات الـ cron الموجودة.
8. (للتفعيل بعد كده) Cloudflare Account ID والتوكن، وFirebase Project ID وملف الـ service account.
