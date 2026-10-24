# MR Ashraf API: دليل النشر على Hostinger (أول مرة، داتابيز فاضية)

الدليل ده خطوات بالترتيب تعملها بنفسك. المرجع الهندسي التفصيلي هو [`docs/deployment.md`](../deployment.md)، والدليل ده مبني عليه وعلى الكود الحالي.

> **ممنوع تنفيذ أي خطوة على السيرفر أو الـ DNS أو الداتابيز من غير ما تقرر إنك بتعمل النشر.** الدليل بيوصف، مش بينفذ.

## علامات الحالة

| العلامة | المعنى |
|---|---|
| ✅ **VERIFIED LOCALLY** | اتأكدت منه على الجهاز المحلي (تستات، أو MariaDB 11.8.9 معزول) |
| 🔍 **HOSTINGER** | لازم يتأكد على Hostinger نفسه. ما نعرفش قيمته |
| 🔑 **CREDENTIALS** | محتاج بيانات سرية منك (ما تتكتبش في الدليل ولا في git) |
| ✋ **APPROVAL** | قرار منك قبل التنفيذ |
| ⛔ **BLOCKER** | النشر ما يكملش غير لما يتحل |

## القيم اللي هتكتشفها وتستخدمها (placeholders)

| Placeholder | إزاي تعرفه |
|---|---|
| `<SSH_USER>`، `<SSH_HOST>`، `<SSH_PORT>` | hPanel ← Advanced ← SSH Access |
| `<HOME>` | في SSH: `echo $HOME` |
| `<PHP_CLI>` | في SSH: `which php` وبعده `php -v`. لو الإصدار أقل من 8.4.1 دوّر على مسار تاني، مثلاً `ls /opt/alt/` أو `ls /usr/bin/php*` (🔍 المسار ده مش معروف لينا) |
| `<API_DOCROOT>` | المجلد اللي `api.mrashraf.net` بيفتح منه (الخطوة 7) |
| `<PROJECT>` | مجلد المشروع اللي هتختاره **برّه** أي `public_html`، مثلاً `<HOME>/mr-ashraf-api` |
| `<DB_NAME>`، `<DB_USER>`، `<DB_HOST>` | hPanel ← Databases ← MySQL Databases (الخطوة 10) |
| `<SERVER_IP>` | hPanel ← Websites ← الموقع ← Dashboard (IP الاستضافة) |

---

## الجزء A: قبل أي حاجة (محلي + hPanel، قراءة بس)

### 1. فحص الخطة والحساب (hPanel) 🔍
- **اعمل:** hPanel ← Websites. اتأكد إن `mrashraf.net` مضاف، وإن خطتك (Premium) فيها SSH، وCron Jobs، وMySQL/MariaDB، وإنها بتقبل subdomains.
- **النتيجة المتوقعة:** الـ 3 موجودين وSSH متاح.
- **لو فيه حاجة ناقصة:** شغّل SSH من hPanel ← Advanced ← SSH Access. لو الخطة مفيهاش، **ما تكملش**، لأن `composer` و`artisan` محتاجين SSH.

### 2. سجلات الـ DNS (مزود الـ DNS: Hostinger أو Cloudflare) 🔍 ✋
- **اعمل:** اعرف مين المسؤول عن الـ nameservers:
  ```bash
  nslookup -type=NS mrashraf.net
  ```
  - `ns1.dns-parking.com` / `ns2.dns-parking.com` (أو حاجة فيها hostinger) معناها إن الـ DNS في hPanel ← Domains ← DNS / Nameservers.
  - `*.ns.cloudflare.com` معناها إن الـ DNS في Cloudflare dashboard ← DNS.
- **السجلات المطلوبة** (القيم الحقيقية من مكان الاستضافة؛ ما تنسخش IP من هنا):

  | Name | Type | Value | ملاحظة |
  |---|---|---|---|
  | `api` | A | `<SERVER_IP>` (Hostinger) | الـ API (Laravel) |
  | `@` | A أو حسب مكان الموقع | Hostinger: `<SERVER_IP>`. Vercel: القيمة اللي Vercel بيديهالك | الموقع العام |
  | `www` | CNAME | `mrashraf.net` (أو اللي مزود الموقع بيطلبه) | بيتحوّل redirect (الخطوة 4) |
  | `manage8` | A / CNAME | حسب مكان لوحة الأدمن | لوحة الأدمن |

  ✋ **ما نعرفش الـ React بيتنشر فين.** `https://mr-ashraf.vercel.app` موجود، بس ده ما يحددش إن `mrashraf.net` و`manage8` على Vercel. حدد ده قبل ما تعدّل `@` و`www` و`manage8`.
- **التحقق:** `nslookup api.mrashraf.net` لازم يرجع IP. ممكن يحتاج وقت لحد ما ينتشر.
- **لو فشل:** استنى انتشار الـ DNS (لحد 24 ساعة)، وراجع إن الاسم مكتوب `api` بس من غير `.mrashraf.net` في الخانة.

### 3. شهادة SSL (hPanel) 🔍
- **اعمل:** hPanel ← Websites ← الموقع ← Security ← SSL. اتأكد إن فيه شهادة فعّالة تغطي `api.mrashraf.net` (وكمان `mrashraf.net` و`www` لو الموقع على Hostinger). فعّل **Force HTTPS** لـ `api.mrashraf.net`.
- **التحقق (محلي):**
  ```bash
  curl -sI https://api.mrashraf.net/ | head -5
  curl -sI http://api.mrashraf.net/ | head -5     # المتوقع 301 لـ https
  ```
- **لو فشل:** ممكن الشهادة لسه بتتصدر بعد الـ DNS. استنى، أو اطلبها تاني من نفس الصفحة.

### 4. تحويل www للدومين من غير www ✋ 🔍
- **المطلوب:** `https://www.mrashraf.net/<أي path>` يرجع **301** لـ `https://mrashraf.net/<نفس الـ path>`.
- **اعمل:** في مكان استضافة الموقع العام:
  - **Hostinger:** hPanel ← Domains ← Redirects (301، من `www.mrashraf.net` لـ `https://mrashraf.net`).
  - **Vercel:** Project ← Settings ← Domains: ضيف `www.mrashraf.net` واختار Redirect to `mrashraf.net` (308/301).
- **التحقق:** `curl -sI https://www.mrashraf.net/test` المفروض يرجع `301` (أو `308`) و`location: https://mrashraf.net/test`.
- **ليه مهم للـ API:** الـ browser بعد التحويل بيبعت `Origin: https://mrashraf.net`، فالـ CORS **مش محتاج** `www`. وده ✅ VERIFIED LOCALLY في التستات: `www` مرفوض.

### 5. هل فيه proxy أو CDN قدام PHP؟ (Cloudflare DNS proxy / Hostinger CDN) 🔍
فيه حاجتين مختلفتين تماماً ليهم اسم Cloudflare:
- **Cloudflare Browser Rendering (Browser Run):** API بيستخدمه الـ worker عشان يطلع PDF. ده **خارج من** السيرفر بتاعك، ومالوش علاقة بالـ DNS ولا بالـ IP اللي بيوصل للـ API.
- **Cloudflare DNS proxy (السحابة البرتقالي) أو Hostinger CDN:** ده **قدام** السيرفر. الزوار بيكلموه هو، وهو بيكلم Hostinger. لو موجود:
  - PHP هيشوف IP الـ proxy مش IP الزائر، وكل حدود الطلبات (rate limits) هتبقى مشتركة بين الزوار؛
  - وممكن PHP يشوف الطلب `http`، فروابط الصور تطلع `http://` وتتمنع على المواقع اللي بـ HTTPS.

**الفحص:**
1. لو الـ DNS في Cloudflare: افتح DNS ← سجل `api`. لو **Proxied** (برتقالي) يبقى فيه proxy. لو **DNS only** (رمادي) يبقى مفيش.
2. hPanel ← Websites ← Performance ← CDN: مفعّل ولا لا؟
3. محلي:
   ```bash
   curl -sI https://api.mrashraf.net/up
   ```
   - `server: cloudflare` أو `cf-ray:` معناها Cloudflare proxy.
   - أي header تاني بيذكر CDN معناه إن فيه CDN (سجّله).
4. الفحص الحاسم بعد رفع الكود في **الخطوة 20**.

---

## الجزء B: السيرفر والملفات

### 6. PHP: الإصدار والإضافات للويب والـ CLI (SSH + hPanel) 🔍
- **المطلوب من المشروع:** ✅ VERIFIED LOCALLY (`composer check-platform-reqs --no-dev --lock`)
  - **PHP 8.4.1 أو أحدث**. الـ dependencies المقفولة (Symfony 8) محتاجاها، رغم إن `composer.json` كاتب `^8.3`.
  - **Extensions:** `ctype`، `curl`، `dom`، `fileinfo`، `filter`، `gd` (JPEG + PNG إجباري، وWebP وGIF للصور من النوع ده)، `hash`، `iconv`، `json`، `libxml`، `mbstring`، `openssl`، `pcre`، `pdo_mysql`، `session`، `tokenizer`، `zlib`.
- **اعمل:**
  - **الويب:** hPanel ← Advanced ← PHP Configuration ← اختار 8.4 أو 8.5 لـ `api.mrashraf.net`، وفي تبويب Extensions اتأكد من القايمة.
  - **الـ CLI (SSH):**
    ```bash
    <PHP_CLI> -v
    <PHP_CLI> -m | grep -iE '^(ctype|curl|dom|fileinfo|filter|gd|hash|iconv|json|libxml|mbstring|openssl|pcre|pdo_mysql|session|tokenizer|zlib)$' | sort
    <PHP_CLI> -r 'var_dump(gd_info());'                     # JPEG Support / PNG Support / WebP Support = true
    <PHP_CLI> -i | grep -E '^(disable_functions|memory_limit|max_execution_time|curl.cainfo|openssl.cafile)'
    ```
- **النتيجة المتوقعة:**
  - إصدار الويب والـ CLI **واحد**؛
  - الـ 17 extension كلهم موجودين؛
  - `symlink` و`link` مش في `disable_functions`.
- **لو فشل:**
  - **إصدار الـ CLI قديم:** استخدم المسار الكامل للإصدار الصح في كل الأوامر وفي الـ cron.
  - **extension ناقص:** فعّله من PHP Configuration. لو مش متاح، **⛔ BLOCKER** لـ `gd` و`pdo_mysql` و`curl`.

### 7. اكتشاف جذر الموقع الحقيقي لـ `api.mrashraf.net` (hPanel + SSH) 🔍 ⛔
**القاعدة:** الزائر لازم يشوف محتوى `public/` بتاع Laravel **بس**. أي ترتيب يخلّي `.env` أو `storage/` أو `vendor/` أو الكود متاح من الويب يبقى **⛔ BLOCKER**.

- **اعمل:**
  1. hPanel ← Domains ← Subdomains: أنشئ `api` لو مش موجود، وسجّل **المجلد** اللي hPanel بيقول عليه. ده `<API_DOCROOT>`.
  2. SSH: `ls -la <API_DOCROOT>`، وبعدين حط ملف اختبار:
     ```bash
     echo "docroot-check" > <API_DOCROOT>/docroot-check.txt
     curl -s https://api.mrashraf.net/docroot-check.txt      # المتوقع: docroot-check
     rm <API_DOCROOT>/docroot-check.txt
     ```
- **لو الملف ظهر:** يبقى `<API_DOCROOT>` هو الجذر الفعلي. كمّل في الخطوة 8.

### 8. ترتيب المجلدات الآمن 🔍 ✋
الكود كله في `<PROJECT>` **برّه** `public_html`، والجذر بيعرض `<PROJECT>/public` بس. اختار **أول** طريقة تنفع على حسابك:

| الطريقة | إزاي | إزاي تتأكد |
|---|---|---|
| **A (الأفضل):** الجذر = `<PROJECT>/public` | لو hPanel بيسمح تختار مجلد الـ subdomain، اختار `<PROJECT>/public` | الخطوة 7 بملف اختبار جوه `<PROJECT>/public` |
| **B:** `<API_DOCROOT>` يبقى symlink | `mv <API_DOCROOT> <API_DOCROOT>.orig && ln -s <PROJECT>/public <API_DOCROOT>` (لو `<API_DOCROOT>` فاضي) | `curl https://api.mrashraf.net/up` يرجع 200 بعد الرفع. LiteSpeed لازم يتبع الـ symlinks 🔍 |
| **C (آخر حل):** نسخ `public/` | تنسخ **محتوى** `<PROJECT>/public` لـ `<API_DOCROOT>`، وتعدّل في النسخة `index.php` المسارات `__DIR__.'/../vendor/autoload.php'` و`__DIR__.'/../bootstrap/app.php'` (وكمان `maintenance.php`) للمسار الكامل لـ `<PROJECT>` | لازم تعيد النسخ مع كل نشر. ✋ وافق عليها بس لو A وB فشلوا |

**بعد أي طريقة:**
```bash
curl -s -o /dev/null -w '%{http_code}\n' https://api.mrashraf.net/.env              # المتوقع 404
curl -s -o /dev/null -w '%{http_code}\n' https://api.mrashraf.net/composer.json     # المتوقع 404
curl -s -o /dev/null -w '%{http_code}\n' https://api.mrashraf.net/storage/logs/laravel.log   # المتوقع 404
```
أي `200` هنا معناه **⛔ BLOCKER**: الجذر غلط.

### 9. SSH وComposer وتجهيز الملفات (محلي + SSH)
- **محلي:** اتأكد إن الـ commit اللي هتنشره هو اللي عايزه:
  ```bash
  git status --short          # المفروض مفيش ملفات متعدلة غير الملفات الخاصة بيك
  git log --oneline -1
  git archive --format=zip -o mr-ashraf-api.zip HEAD    # git بس: من غير .env ولا vendor ولا storage الفعلي
  ```
  `git archive` بياخد الملفات المتسجلة في git بس، فـ `.env`، والـ logs، والـ PDFs، وملف Firebase، والملفات اللي برّه git **مش هيدخلوا**. ✅ VERIFIED LOCALLY: `.gitignore` بيمنع `.env` و`*.log` و`storage/*` و`/public/storage` و`*firebase-adminsdk*.json`.
- **SSH:**
  ```bash
  ssh -p <SSH_PORT> <SSH_USER>@<SSH_HOST>
  composer --version          # 🔍 لو مش موجود: نزّل composer.phar في <HOME> حسب https://getcomposer.org/download/
  mkdir -p <PROJECT>
  ```
- **ارفع** `mr-ashraf-api.zip` لـ `<PROJECT>` (hPanel File Manager، أو `scp -P <SSH_PORT> mr-ashraf-api.zip <SSH_USER>@<SSH_HOST>:<PROJECT>/`) وبعدين:
  ```bash
  cd <PROJECT> && unzip -q mr-ashraf-api.zip && rm mr-ashraf-api.zip
  <PHP_CLI> $(command -v composer) install --no-dev --optimize-autoloader --no-interaction
  ```
- **النتيجة المتوقعة:** `composer install` يخلص من غير `Your requirements could not be resolved`.
- **لو فشل بـ PHP version:** شغّل composer بـ `<PHP_CLI>` الصح (فوق)، وما تعملش `composer update`.

### 10. داتابيز MariaDB جديدة وفاضية (hPanel) 🔑
- **اعمل:** hPanel ← Databases ← MySQL Databases. أنشئ داتابيز جديدة + يوزر جديد بباسورد قوي، واربطهم بصلاحيات كاملة على الداتابيز دي بس.
- **مهم:** **ما تستخدمش** داتابيز التطوير القديمة اللي على Hostinger (فيها 32 migration). الـ `migrate` هيحاول يعمل upgrade، وده مش المسار اللي اخترناه.
- **التحقق (SSH):**
  ```bash
  mysql -h <DB_HOST> -u <DB_USER> -p <DB_NAME> -e "SELECT VERSION(), @@character_set_server, @@collation_server, @@time_zone, @@global.time_zone; SHOW TABLES;"
  ```
  - **المتوقع:** إصدار `11.x` (الـ doc سجّل قبل كده `11.8.9-MariaDB-log`)، وقايمة جداول **فاضية**.
  - ✅ VERIFIED LOCALLY على MariaDB 11.8.9: الـ 40 migration اتنفذوا على داتابيز فاضية.

---

## الجزء C: الإعداد والنشر

### 11. ملف `.env` للإنتاج 🔑
أنشئه في `<PROJECT>/.env` (مش في الجذر العام)، وبعدين `chmod 600 <PROJECT>/.env`. القيم اللي بين `<...>` بتحطها إنت. **ما تحطش القيم الحقيقية في git ولا في أي محادثة.**

```dotenv
APP_NAME="MR Ashraf"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://api.mrashraf.net
APP_LOCALE=ar
APP_FALLBACK_LOCALE=en
APP_MAINTENANCE_DRIVER=file

# CORS: الأصول المسموحة بالظبط (من غير / في الآخر)
# نسخة Vercel للاختبار (نسخة الموقع العام) مبنية على baseURL = https://api.mrashraf.net/api/v1
# (اتأكدنا من الـ bundle المنشور بتاريخ 2026-10-24)، فلازم تتحط هنا عشان تشتغل.
# لو بطّلت تستخدم الـ API الحقيقي، شيلها. ما تحطش localhost هنا.
CORS_ALLOWED_ORIGINS=https://mrashraf.net,https://manage8.mrashraf.net,https://mr-ashraf.vercel.app

BCRYPT_ROUNDS=12

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_DAILY_DAYS=14
LOG_LEVEL=info
LOG_DEPRECATIONS_CHANNEL=null

DB_CONNECTION=mysql
DB_HOST=<DB_HOST>
# DB_PORT من hPanel (غالباً 3306، اتأكد)
DB_PORT=<DB_PORT>
DB_DATABASE=<DB_NAME>
DB_USERNAME=<DB_USER>
DB_PASSWORD=<DB_PASSWORD>
# DB_TIMEZONE: ما تضيفهوش غير بعد الـ migrate (الخطوة 13)

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_PATH=/
SESSION_DOMAIN=null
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

# الخصائص: كلها مقفولة لحد فحصها
CATALOG_ENABLED=false
CLOUDFLARE_ACCOUNT_ID=
CLOUDFLARE_BROWSER_RUN_TOKEN=
ORPHAN_CLEANUP_ENABLED=false
FCM_ENABLED=false
FCM_PROJECT_ID=
FCM_TOPIC=mr_ashraf_production
FCM_CREDENTIALS_PATH=
```

- **ملاحظات:**
  - **القيم الافتراضية كويسة** للمفاتيح دي (ما تكتبهاش إلا لو عايز تغيّرها):
    - التوكن: `ACCESS_TOKEN_EXPIRATION_MINUTES` (120)، `REFRESH_TOKEN_EXPIRATION_DAYS` (14)؛
    - الـ OTP: `PASSWORD_RESET_OTP_*`، `OTP_MAX_FAILED_ATTEMPTS`؛
    - الصور: `IMAGE_MAX_SIZE_KB` (2048)، `PRODUCT_MAX_IMAGES` (7)؛
    - حدود المحتوى، و`PUBLIC_API_RATE_LIMIT_PER_MINUTE` (120).
  - **`APP_URL`** لازم يبقى `https://api.mrashraf.net` بالظبط. الـ CLI (الـ cron وFCM) بيبني منه روابط الصور.
  - **`FCM_TOPIC`** في الإنتاج لازم يبقى `mr_ashraf_production`. أي قيمة تانية بتوقف الـ push ✅ (topic guard).

### 12. أوامر أول نشر بالترتيب (SSH، جوه `<PROJECT>`) ✋
```bash
cd <PROJECT>
<PHP_CLI> artisan key:generate --force      # أول مرة بس. ما تعيدهاش أبداً بعد كده
<PHP_CLI> artisan about --only=environment  # Environment: production، Debug Mode: OFF
```
- **ممنوع إعادة `key:generate`:** الـ OTP والـ grants ومعرّف تنظيف الصور والبيانات المشفرة كلها معتمدة على `APP_KEY`. خد منه **نسخة احتياطية سرية** (مدير باسوردات)، مش في git.
- **لو `about` قال Debug ON:** راجع `.env` (`APP_DEBUG=false`)، و`<PHP_CLI> artisan config:clear`.

### 13. الـ migrations والتوقيت والـ seed (SSH) ✅ اتجربت كلها محلياً بنفس الترتيب
```bash
# 1) والـ DB_TIMEZONE لسه مش موجود في .env
<PHP_CLI> artisan migrate --force
<PHP_CLI> artisan migrate:status | grep -c Ran          # المتوقع: 40

# 2) بعد الـ migrate بس: ضيف السطر ده في .env
#    DB_TIMEZONE=+00:00
<PHP_CLI> artisan config:clear
<PHP_CLI> artisan tinker --execute="echo DB::selectOne('select @@session.time_zone tz')->tz;"   # المتوقع: +00:00

# 3) الـ seed: الأدمن والمحافظات ومحتوى المنصة
<PHP_CLI> artisan db:seed --force
<PHP_CLI> artisan tinker --execute="echo App\Models\User::count().' '.DB::table('governorates')->count();"  # المتوقع: 1 27

# 4) امسح سطر ADMIN_SEED_PASSWORD من .env (أو خليه فاضي) قبل أي config:cache
```
- **ليه الترتيب ده:** migration قديمة بتضيف صف `heroes` (id 1) والأعمدة لسه `TIMESTAMP`. لو `DB_TIMEZONE` اتحط قبل الـ migrate على سيرفر توقيته مش UTC، الصف ده يتزحزح بفرق التوقيت ([التفاصيل](../deployment.md#dates-datetime-columns-and-a-utc-database-session)).
- **إعادة `db:seed` آمنة:** ✅ لا بتكرر الأدمن ولا بتكتب فوق محتوى عدّلته.
- **لو `db:seed` فشل بـ "Admin seed credentials are missing or invalid":** راجع الـ 3 مفاتيح `ADMIN_SEED_*`. الباسورد لازم 8 حروف على الأقل.

### 14. صلاحيات الـ storage والـ symlink (SSH) 🔍
```bash
cd <PROJECT>
find storage bootstrap/cache -type d -exec chmod 775 {} \;
find storage bootstrap/cache -type f -exec chmod 664 {} \;
chmod 600 .env
<PHP_CLI> artisan storage:link        # بيعمل public/storage → storage/app/public
ls -la public/storage
```
- **لو الطريقة C (نسخ `public/`):** اعمل الرابط جوه الجذر الفعلي:
  ```bash
  ln -s <PROJECT>/storage/app/public <API_DOCROOT>/storage
  ```
- **التحقق:**
  ```bash
  echo ok > storage/app/public/link-check.txt && curl -s https://api.mrashraf.net/storage/link-check.txt && rm storage/app/public/link-check.txt
  ```
  المتوقع: `ok`.
- **لو `symlink()` معطّل** (`disable_functions`): **⛔ BLOCKER** للصور. اسأل دعم Hostinger يفعّله، أو يعمل الرابط ليك.
- **الويب والـ CLI لازم يشتغلوا بنفس اليوزر** 🔍: الاتنين بيكتبوا في `storage/logs`، والـ cache، والـ PDFs.

### 15. تحسين الأداء بالكاش (SSH) ✅ اتجرب محلياً (`config:cache` و`route:cache` و`view:cache` نجحوا وبعدين `optimize:clear`)
```bash
<PHP_CLI> artisan config:cache
<PHP_CLI> artisan route:cache
<PHP_CLI> artisan view:cache
```
- **مهم:** أي تعديل في `.env` بعد كده محتاج `config:cache` تاني. وما تستخدمش `cache:clear` أبداً: بيمسح الـ OTP والـ locks والميزانيات (استخدم `maintenance:prune-cache`).
- **اختبار سريع:**
  ```bash
  curl -s -o /dev/null -w '%{http_code}\n' https://api.mrashraf.net/up                       # 200
  curl -s https://api.mrashraf.net/api/v1/public/products | head -c 200                       # {"success":true,...
  ```

### 16. إعداد php.ini وحدود الرفع (hPanel) 🔍
- **اعمل:** hPanel ← PHP Configuration ← PHP Options:

  | الإعداد | القيمة المطلوبة |
  |---|---|
  | `upload_max_filesize` | `3M` (أكبر من حد الـ 2MB، عشان Laravel يرجع رسالته العربي) |
  | `post_max_size` | `20M` (7 صور × 2MB + الحقول) |
  | `max_file_uploads` | `20` |
  | `max_input_time` | `120` |
  | `memory_limit` | `256M` |
  | `max_execution_time` | `60` |

- **التحقق:** `<PHP_CLI> -i | grep -E 'upload_max_filesize|post_max_size|memory_limit'`. ده للـ CLI، وقيم الويب بتظهر في hPanel.
- **حد الـ body في LiteSpeed:** لو رفع منتج بـ 7 صور رجّع `413` قبل Laravel، يبقى فيه حد في السيرفر أصغر من 20MB. اسأل الدعم (🔍).

### 17. SMTP واختبار آمن (SSH) 🔑
```bash
<PHP_CLI> artisan tinker --execute="Illuminate\Support\Facades\Mail::raw('MR Ashraf SMTP test', fn (\$m) => \$m->to('<your-own-email>')->subject('SMTP test'));"
tail -n 20 storage/logs/laravel-$(date -u +%F).log
```
- **المتوقع:** الإيميل يوصلك (افحص الـ spam كمان)، والـ log مفيهوش أخطاء mailer أو transport.
- **لو فشل:**
  - **timeout:** البورت مقفول. جرّب `587` مع `MAIL_SCHEME=smtp`.
  - **`authentication failed`:** يوزر أو باسورد غلط.
  - **رسالة عن TLS:** `MAIL_SCHEME` مش مناسب للبورت.
  - **بعد أي تعديل:** `config:cache` تاني.
- **Forgot Password:** بيتبعت **بعد** الـ response في نفس الـ process، من غير queue worker ✅. ده محتاج LiteSpeed يدعم `litespeed_finish_request()` (🔍). اختباره في الخطوة 22.

---

## الجزء D: المهام المجدولة (Cron)

### 18. الـ Cron: الأوامر بالظبط (hPanel ← Advanced ← Cron Jobs) ✋
- **الأول:** `<PHP_CLI> artisan schedule:list` لازم يعرض **5 مهام بالظبط** ✅ VERIFIED LOCALLY:

  | المهمة | التوقيت (UTC) |
  |---|---|
  | `notifications:sync` | كل دقيقة |
  | `notifications:push` | كل دقيقة (ما بيعملش حاجة لحد `FCM_ENABLED=true`) |
  | `files:clean-orphans` | 02:30 (ما بيشتغلش لحد `ORPHAN_CLEANUP_ENABLED=true`) |
  | `maintenance:prune-cache` | 03:15 |
  | `sanctum:prune-expired --hours=24` | 03:25 |

- **سجل الـ cron الأساسي** (اعمله بعد ما الخطوات 12–17 تنجح، وبعد قرارك ✋):
  ```cron
  * * * * * <PHP_CLI> <PROJECT>/artisan schedule:run >> /dev/null 2>&1
  ```
- **سجلات الكاتالوج** (منفصلة، وما تتعملش غير بعد الخطوة 19 ✋):
  ```cron
  * * * * * <PHP_CLI> <PROJECT>/artisan catalogs:generate >> /dev/null 2>&1
  0 * * * * <PHP_CLI> <PROJECT>/artisan catalogs:clean >> /dev/null 2>&1
  ```
- **ما تضيفش** سجلات منفصلة لـ `notifications:*` أو `files:clean-orphans` أو `maintenance:prune-cache` أو `sanctum:prune-expired`. الـ scheduler هو اللي بيشغلهم.
- **التوقيت:**
  - التطبيق شغال UTC (`config/app.php`)، ومواعيد الجدول بتوقيت UTC مهما كان توقيت السيرفر. يعني 02:30 UTC = 05:30 بتوقيت مصر الصيفي و04:30 الشتوي.
  - توقيت الـ cron في hPanel ما يفرقش طالما السجل كل دقيقة. سجل `0 * * * *` بيشتغل أول كل ساعة بتوقيت السيرفر، وده مقبول.
- **التحقق:**
  - بعد دقيقتين: `<PHP_CLI> artisan notifications:sync` يدوي بيطبع `Notifications recorded: N, published: M.`؛
  - و`storage/logs` ما فيهاش أخطاء.
- **لو الـ cron ما اشتغلش:** راجع إن `<PHP_CLI>` مسار كامل وإصداره 8.4.1 أو أحدث، وإن الـ panel بيسمح بـ "كل دقيقة" 🔍. لو أقل من كده، الإشعارات المستقبلية بس هي اللي هتتأخر.

---

## الجزء E: الخصائص الخارجية (كلها مقفولة لحد الفحص)

### 19. Cloudflare Browser Rendering (كاتالوج PDF) 🔑 ✋
**الحالة:**
- ✅ VERIFIED LOCALLY: الكود جاهز، واتعمل قبل كده 14 render حقيقي ناجح (88 صفحة أكبر واحد).
- الـ endpoint ثابت في الكود: `https://api.cloudflare.com/client/v4/accounts/<ACCOUNT_ID>/browser-run/pdf`.
- الخاصية **مقفولة** (`CATALOG_ENABLED=false`). وهي مقفولة، كل endpoints الكاتالوج بترجع `temporarily_unavailable`، ومفيش أي طلب لـ Cloudflare.

**إعداد الحساب (Cloudflare dashboard) 🔑:**
1. **Account ID:** Cloudflare dashboard ← Account Home ← ⋯ ← Copy Account ID.
2. **التوكن:** My Profile ← API Tokens ← Create Token ← Custom token:
   - **Permissions:** Account ← **Browser Rendering** (ممكن يكون اسمها في الواجهة **Browser Run**) ← **Edit**. الصلاحية دي **بس**، من غير أي صلاحية DNS أو Zone.
   - **Account Resources:** Include ← حسابك بس.
   - (اختياري) **Client IP Address Filtering** بـ IP الخروج بتاع Hostinger، لو عرفته (🔍).
3. حط القيم في `.env` بس:
   ```dotenv
   CLOUDFLARE_ACCOUNT_ID=<ACCOUNT_ID>
   CLOUDFLARE_BROWSER_RUN_TOKEN=<TOKEN>
   ```
   **ما تفعّلش لسه.**

**فحص السيرفر قبل التفعيل (SSH) 🔍:**
```bash
<PHP_CLI> -r 'var_dump(gd_info()["JPEG Support"], gd_info()["PNG Support"], gd_info()["WebP Support"]);'
<PHP_CLI> -r '$c=curl_init("https://api.cloudflare.com/client/v4/"); curl_setopt($c, CURLOPT_RETURNTRANSFER, true); curl_setopt($c, CURLOPT_NOBODY, true); curl_exec($c); echo curl_errno($c)." ".curl_getinfo($c, CURLINFO_RESPONSE_CODE).PHP_EOL;'
```
- **المتوقع:** `true` للـ 3، و`0 <code>` (`curl_errno` = 0 معناه TLS والـ CA bundle شغالين).
- `60` معناها CA bundle ناقص، وده **⛔ BLOCKER** للكاتالوج.
- الطلب ده ما بيعملش render ومش محسوب من الميزانية. ✋ لو مش عايز أي اتصال بـ Cloudflare، سيبه للتفعيل.

**الحماية الموجودة ✅ VERIFIED LOCALLY (تستات بـ mocks):**
- محاولة واحدة لكل run تحت global lock وlease.
- طلب واحد كل 10 ثواني على الأقل.
- ميزانية يومية **540 ثانية** وقت متصفح (`CATALOG_RENDER_DAILY_BUDGET_SECONDS`، تحت حد الـ Free tier اللي هو 600 ثانية)، وبيتسجل الفعلي من `X-Browser-Ms-Used`.
- **الأعطال وإيه اللي بيحصل:**

  | العطل | اللي بيحصل |
  |---|---|
  | `429` | backoff من 60 ثانية لحد 3600 |
  | `401` / `403` | إيقاف ساعة |
  | `408` / `5xx` | retry بـ backoff 60 ثم 300 ثم 900 ثانية، لحد 4 محاولات |
  | timeout | الاتصال 10 ثواني، والطلب 120 ثانية |

- الـ PDF على disk **خاص** (`storage/app/private/catalogs`، من غير رابط عام)، وبيتعمل validate (عدد الصفحات + مقاس A4) قبل ما يتنشر.
- الكاتالوج بيتعمل من جديد لما المحتوى يتغير (content key)، و`catalogs:clean` بيمسح القديم بعد 60 دقيقة.
- ⚠️ **ما اتجربش حقيقي:** ردود Cloudflare الفعلية لـ `401` و`403` و`429` والتجديد اليومي (اتجربوا بـ mocks بس).

**التفعيل المتحكم فيه ✋:**
1. `CATALOG_ENABLED=true`، وبعدين `<PHP_CLI> artisan config:cache`.
2. أضف سجلات الكاتالوج في الخطوة 18.
3. من الموقع، اطلب كاتالوج **مورد واحد** فيه 8 منتجات ظاهرة أو أكتر.
4. راقب `storage/logs/laravel-YYYY-MM-DD.log`، المفروض يظهر `catalog.render_request` (`outcome: ok`، `browser_ms`) وبعده `catalog.published`.
5. نزّل الـ PDF وافتحه.
6. راقب الاستهلاك:
   ```bash
   <PHP_CLI> artisan tinker --execute="dump(DB::table('catalog_render_usage')->orderByDesc('day')->limit(3)->get());"
   ```
- **للإيقاف:** `CATALOG_ENABLED=false` وبعدين `config:cache`.

### 20. الـ Proxy والـ headers وTrustProxies (SSH + محلي) 🔍 ✋
**الوضع الحالي:**
- ✅ مفيش `trustProxies` في `bootstrap/app.php`، فـ Laravel بيتجاهل `X-Forwarded-*` وبيستخدم IP الاتصال المباشر.
- ✅ VERIFIED LOCALLY (تست): روابط الصور بتاخد scheme وhost **الطلب نفسه**. طلب `http` يطلع روابط `http://`، وده **mixed content** على مواقع HTTPS.

**الفحص الحاسم (بعد رفع الكود، 10 دقايق بالكتير):**
1. أنشئ ملف مؤقت باسم عشوائي في الجذر العام. بيعرض قيم عامة بس، من غير أي سر:
   ```bash
   N=diag-$(head -c 8 /dev/urandom | od -An -tx1 | tr -d ' \n')
   cat > <API_DOCROOT>/$N.php <<'EOF'
   <?php
   header('Content-Type: text/plain');
   foreach (['REMOTE_ADDR','HTTPS','SERVER_PORT','REQUEST_SCHEME','HTTP_X_FORWARDED_FOR','HTTP_X_FORWARDED_PROTO','HTTP_X_REAL_IP','HTTP_CF_CONNECTING_IP','HTTP_CF_RAY','HTTP_VIA'] as $k) echo $k.'='.($_SERVER[$k] ?? '-')."\n";
   EOF
   echo "https://api.mrashraf.net/$N.php"
   ```
   (لو الطريقة C، الجذر هو `<API_DOCROOT>`. لو A أو B، حطه في `<PROJECT>/public`.)
2. افتح الرابط من جهازك، وقارن `REMOTE_ADDR` بـ IP جهازك (مثلاً `curl -s https://ifconfig.me`).
3. **امسحه فوراً:** `rm <API_DOCROOT>/$N.php` (أو `<PROJECT>/public/$N.php`)، واتأكد إنه بيرجع 404.

**القرار حسب النتيجة:**

| النتيجة | المعنى | الإجراء |
|---|---|---|
| `REMOTE_ADDR` = IP جهازك، و`HTTPS=on` | مفيش proxy | **ما تغيرش حاجة** (الوضع الحالي صح) |
| `REMOTE_ADDR` مش IP جهازك، و`HTTP_CF_CONNECTING_IP` = IP جهازك | Cloudflare proxy قدام السيرفر | ✋ تعديل مستقل يتوافق عليه: `trustProxies` بنطاقات Cloudflare **المنشورة** بس (https://www.cloudflare.com/ips/)، أو قفل الـ proxy (DNS only) لسجل `api` |
| `REMOTE_ADDR` مش IP جهازك، و`HTTP_X_FORWARDED_FOR` فيه IP جهازك | CDN أو proxy تاني (Hostinger CDN مثلاً) | ✋ اعرف نطاقات IP الرسمية بتاعته من المزود. لو مفيش نطاقات منشورة، **اقفل الـ CDN لـ `api`**. ما تثقش في `*` |
| `HTTPS` فاضي أو `off` و`HTTP_X_FORWARDED_PROTO=https` | TLS بيخلص عند الـ proxy | نفس قرار السطر اللي فوق. من غيره روابط الصور هتبقى `http://` |

**الشكل المشروط** (للمراجعة بس، **مش متنفذ**):
```php
// bootstrap/app.php → withMiddleware (only after the check above proves a proxy, with its published ranges)
$middleware->trustProxies(
    at: ['<published proxy range 1>', '<published proxy range 2>'],
    headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT,
);
```
**ممنوع:** `at: '*'`، وقراية `CF-Connecting-IP` أو `X-Forwarded-For` من اتصال مش موثوق.

**Trusted Hosts:** مش مفعّل. الـ API بيرد بس على الـ vhost بتاع `api.mrashraf.net` على Hostinger، ومفيش روابط بتتبعت في الإيميل (الـ OTP كود مش لينك)، ومفيش signed URLs في الكود. يبقى مش مطلوب لـ V1.

### 21. Firebase FCM (إشعارات push) 🔑 ✋
**الحالة:**
- ✅ VERIFIED LOCALLY (تستات بـ mocks):
  - HTTP v1 (`https://fcm.googleapis.com/v1/projects/<id>/messages:send`) بـ OAuth2 من service account عن طريق `google/auth` (scope `https://www.googleapis.com/auth/firebase.messaging`)؛
  - الإرسال لـ **topic** (مفيش device tokens متخزنة في السيرفر)؛
  - من الـ scheduler بس، ومش جوه أي request.
- **مقفول** (`FCM_ENABLED=false`): `notifications:push` ما بيعملش أي حاجة.

**الإعداد (Firebase console) 🔑:**
1. Firebase console ← المشروع ← Project settings ← General: **Project ID** هو `FCM_PROJECT_ID`.
2. Project settings ← Service accounts ← Generate new private key. هينزل ملف JSON. **ما تبعتوش لأي حد، وما تحطوش في المشروع ولا git.**
3. ارفعه لمكان **برّه** `<PROJECT>` وبرّه أي `public_html`:
   ```bash
   mkdir -p <HOME>/private && chmod 700 <HOME>/private
   # ارفع الملف بـ scp أو File Manager لـ <HOME>/private/fcm-service-account.json
   chmod 600 <HOME>/private/fcm-service-account.json
   ```
   ✅ الكود بيرفض أي ملف جوه المشروع أو جوه الجذر العام (`credentials_inside_project`)، وأي ملف مش موجود أو مش مقروء (`credentials_unreadable`).
4. في `.env`:
   ```dotenv
   FCM_PROJECT_ID=<PROJECT_ID>
   FCM_TOPIC=mr_ashraf_production
   FCM_CREDENTIALS_PATH=<HOME>/private/fcm-service-account.json
   ```
   (اختياري: `FCM_ANDROID_CHANNEL_ID` الافتراضي `mr_ashraf_notifications`، و`FCM_IOS_SOUND` الافتراضي `default`. لازم يطابقوا تطبيق الموبايل.)

**فحص قبل التفعيل (SSH) 🔍:**
```bash
date -u                                  # الساعة مظبوطة (الـ OAuth حساس للوقت)
<PHP_CLI> artisan config:cache
<PHP_CLI> artisan notifications:push --dry-run   # بيعرض الحالة والـ topic والـ payloads من غير token ولا إرسال ولا كتابة
```

**التفعيل المتحكم فيه ✋:**
- **الطريقة الآمنة** حسب [`deployment.md`](../deployment.md#push-notifications-firebase-cloud-messaging): جرّب الأول على بيئة **مش production** بـ `FCM_TOPIC=mr_ashraf_testing`، ونسخة تجريبية من التطبيق مشتركة في `mr_ashraf_testing`.
- **في الإنتاج:**
  1. `FCM_ENABLED=true` وبعدين `config:cache`.
  2. ميّز منتج (Featured) من الأدمن.
  3. خلال دقيقة الـ log يظهر فيه سطر الإرسال، والإشعار يوصل لجهاز مشترك في `mr_ashraf_production`.
- ⚠️ **ده هيبعت لكل المستخدمين الحقيقيين المشتركين.** محتاج موافقتك على التوقيت.
- **للإيقاف:** `FCM_ENABLED=false` وبعدين `config:cache`.
- **صور الإشعار:** بتظهر بس لو `APP_URL` بـ `https://` (الخطوة 11).

---

## الجزء F: الفحص والإطلاق

### 22. فحوصات التكامل والـ smoke tests (محلي + الفرونت)
- **الفرونت:**
  - الـ base URL في React (الموقع واللوحة) = `https://api.mrashraf.net/api/v1`.
  - التوثيق في `docs/frontend-api/`.
  - **ما تستخدمش** `withCredentials` ولا `credentials: 'include'` (Bearer بس).

```bash
# 1) Health + public
curl -s -o /dev/null -w '%{http_code}\n' https://api.mrashraf.net/up
curl -s 'https://api.mrashraf.net/api/v1/public/platform/statistics'

# 2) CORS preflight من اللوحة (المتوقع: access-control-allow-origin: https://manage8.mrashraf.net)
curl -si -X OPTIONS https://api.mrashraf.net/api/v1/admin/products \
  -H 'Origin: https://manage8.mrashraf.net' -H 'Access-Control-Request-Method: GET' \
  -H 'Access-Control-Request-Headers: authorization' | grep -i '^access-control'
# origin مش مسموح: المتوقع مفيش access-control-allow-origin
curl -si -X OPTIONS https://api.mrashraf.net/api/v1/admin/products \
  -H 'Origin: https://evil.example' -H 'Access-Control-Request-Method: GET' | grep -ci '^access-control-allow-origin'

# 3) Login الأدمن (من غير ما الباسورد يبان في الـ history: اكتبه في ملف مؤقت واقرأه)
curl -s -X POST https://api.mrashraf.net/api/v1/auth/login -H 'Accept: application/json' \
  -H 'Content-Type: application/json' --data @login.json | head -c 300   # login.json: {"identifier":"<email>","password":"<pw>"}
rm login.json
```

| الفحص | فين | المتوقع |
|---|---|---|
| تسجيل الدخول من اللوحة | `https://manage8.mrashraf.net` | يدخل. مفيش CORS error في Console المتصفح |
| رفع صورة | اللوحة: قسم رئيسي جديد بصورة | الـ `image_url` يبدأ بـ `https://api.mrashraf.net/storage/` والصورة بتفتح |
| رفع منتج بـ 7 صور | اللوحة | ينجح، من غير `413` |
| Forgot password | اللوحة/API: `POST /api/v1/auth/forgot-password` | الرد سريع، والـ OTP يوصل الإيميل، و`verify-otp` ثم `reset-password` ينجحوا |
| الموقع العام | `https://mrashraf.net` | المنتجات والأقسام والصور بتظهر، ومفيش mixed content |
| Refresh | انتظر أو جرّب `POST /auth/refresh` بالـ remember token | توكن جديد |
| الكاتالوج (لو اتفعل) | الموقع: صفحة مورد | `queued` ثم `generating` ثم `ready`، والتحميل PDF |
| حدود الطلبات | — | لو مستخدمين كتير بياخدوا `429` بسرعة، يبقى غالباً فيه proxy (الخطوة 20) |

### 23. مشاكل الاستضافة المشتركة المعروفة

| العَرَض | السبب الغالب | الحل |
|---|---|---|
| `500` في كل الصفحات بعد الرفع | `.env` ناقص، أو `APP_KEY` فاضي، أو صلاحيات `storage` | `tail storage/logs/laravel-*.log`، والخطوات 12 و14 |
| `Your requirements could not be resolved` / `requires php >=8.4.1` | composer أو الـ CLI بإصدار قديم | شغّل بـ `<PHP_CLI>` الصح |
| الصور `404` | الـ symlink مش في الجذر الفعلي | الخطوة 14 |
| الصور `http://` | proxy مش متعرّف | الخطوة 20 |
| `413` عند الرفع | `post_max_size` أو حد LiteSpeed | الخطوة 16 |
| الـ OTP ما بيوصلش | SMTP | الخطوة 17 والـ log |
| الإشعارات المجدولة ما بتتنشرش | الـ cron مش شغال أو المسار غلط | الخطوة 18 |
| `cURL error 60` في الكاتالوج | CA bundle | الخطوة 19، والدعم |
| الـ CORS error في المتصفح | الـ origin مش في `CORS_ALLOWED_ORIGINS`، أو بـ `/` في الآخر، أو `config:cache` ما اتعملش | صحّح القيمة وبعدين `config:cache` |
| الـ log بيكبر | `LOG_STACK=single` | `daily` + `LOG_DAILY_DAYS=14` (الخطوة 11) |

### 24. النسخ الاحتياطي والـ Rollback ✋
- **قبل أي نشر بعد كده** (لما يبقى فيه بيانات حقيقية):
  ```bash
  mysqldump --single-transaction --routines --triggers --events --hex-blob -h <DB_HOST> -u <DB_USER> -p <DB_NAME> > <HOME>/backups/db-$(date -u +%Y%m%d-%H%M).sql
  tar -czf <HOME>/backups/storage-$(date -u +%Y%m%d-%H%M).tgz -C <PROJECT> storage/app
  ```
  - وكمان hPanel ← Backups.
  - احتفظ بنسخة سرية من `.env` (فيها `APP_KEY`) برّه السيرفر.
- **أول نشر (داتابيز فاضية):** الرجوع = تمسح الداتابيز وتعمل واحدة جديدة، وتمسح `<PROJECT>`، وترجّع الـ subdomain زي ما كان. مفيش بيانات تضيع.
- **بعد كده:** ارفع النسخة الجديدة في مجلد جديد بجانب القديم، وبعدين حوّل الـ symlink أو الجذر. الرجوع = ترجّع الـ symlink للقديم.
  - **ممنوع:** `migrate:rollback` على بيانات حقيقية من غير ما تقرا [deployment.md](../deployment.md) (فيه migrations بترفض الـ rollback عمداً).
- **قبل أي نشر على نظام شغال:** نفّذ **deploy gate** ([deployment.md → Maintenance](../deployment.md#maintenance-and-resource-hygiene-s84)): `php artisan down`، وبعدين تتأكد إن مفيش process شغال، وإن مفيش lock للكاتالوج، وبعدين تنشر، وبعدين `php artisan up`.

### 25. Checklist الإطلاق النهائي

| # | البند | الحالة |
|---|---|---|
| 1 | PHP 8.4.1+ للويب والـ CLI بنفس الإصدار، والـ 17 extension موجودين | 🔍 |
| 2 | الجذر = `public/` بس، و`/.env` و`/composer.json` بيرجعوا 404 | 🔍 ⛔ لو فشل |
| 3 | SSL وForce HTTPS لـ `api`، وتحويل `www` بـ 301 | 🔍 |
| 4 | الداتابيز جديدة، و`migrate:status` = 40 Ran، و`@@session.time_zone` = `+00:00` | ✅ محلياً / 🔍 |
| 5 | أدمن واحد بس، و`ADMIN_SEED_PASSWORD` اتمسح من `.env` | 🔑 |
| 6 | `APP_ENV=production`، `APP_DEBUG=false`، `APP_URL=https://api.mrashraf.net`، و`APP_KEY` محفوظ احتياطي | 🔑 |
| 7 | `storage:link` شغال والصور https | 🔍 |
| 8 | `config:cache` و`route:cache` و`view:cache` | ✅ محلياً |
| 9 | SMTP اتجرب، والـ OTP وصل | 🔑 🔍 |
| 10 | CORS: اللوحة والموقع شغالين، وorigin غريب مرفوض | ✅ محلياً / 🔍 |
| 11 | فحص الـ proxy اتعمل، والقرار اتسجل | 🔍 ✋ |
| 12 | Cron `schedule:run` شغال، و`schedule:list` = 5 مهام | ✋ |
| 13 | الـ logs يومية، `LOG_LEVEL=info` | ✅ في الـ template |
| 14 | الكاتالوج: مقفول، أو اتفعل بعد الخطوة 19 | ✋ |
| 15 | FCM: مقفول، أو اتفعل بعد الخطوة 21 | ✋ |
| 16 | تنظيف الصور اليتيمة: مقفول (تفعيله إجراء منفصل في [deployment.md](../deployment.md#orphan-file-cleanup)) | ✋ |
| 17 | Backups شغالة، ونسخة `.env` السرية برّه السيرفر | 🔑 |
