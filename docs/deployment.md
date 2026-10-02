# Deployment requirements

The application enforces the image policy (`config/mr_ashraf.php` → `images`, via
`App\Support\ImagePolicy`), but the limits and headers below live **outside** the
application and must be configured on every server.

## Canonical image policy

- Formats: `jpeg`, `jpg`, `png`, `gif`, `svg`, `webp` (MIME-aware: the real content type is checked, not only the extension).
- Max size: **2 MB per image** (`IMAGE_MAX_SIZE_KB=2048`). This is the project policy; a
  local `.env` may override it, but the test suite always runs against 2048 (`phpunit.xml`).
- Original bytes are stored as uploaded (no compression, resizing, re-encoding or conversion).
- Product Store accepts up to 7 images per request (7 × 2 MB = 14 MB of images + multipart overhead and form fields), `PRODUCT_MAX_IMAGES=7` (`images.product_max_count`). Each Product holds at most 7 images in total (Store + add-image endpoint).

## PHP (`php.ini`)

```ini
upload_max_filesize = 3M   ; slightly ABOVE the 2 MB business limit, so Laravel returns its Arabic 422
post_max_size = 20M        ; 7 images x 2 MB (14 MB) + multipart overhead and the other Product fields
max_file_uploads = 20      ; default is enough (max 7 files per request)
max_input_time = 120       ; uploads on slow links: allow time to receive the request body
memory_limit = 256M
max_execution_time = 60    ; production recommendation
```

`upload_max_filesize` must stay above 2M: a file over the PHP limit is dropped by PHP
before Laravel sees it, and validation can then only report a generic failed upload
(422) instead of the normal size message. If the whole body exceeds `post_max_size`,
the API returns **413** with `حجم البيانات المرفوعة يتجاوز الحد المسموح به.`.

## Web server request body limit (20 MB)

nginx:

```nginx
client_max_body_size 20m;
client_body_timeout 120s;
```

Apache:

```apache
LimitRequestBody 20971520
```

## SVG serving headers (REQUIRED)

SVG uploads are accepted and stored byte-for-byte (no sanitizer). An SVG can contain
script, so it must never be rendered as an active same-origin document.

`public/storage` is a symlink to `storage/app/public`; stored images are served
**directly by the web server**, never through Laravel. Application middleware
therefore **cannot** add headers to these responses — the rule below is the only
protection and must be present in production:

nginx (inside the site's `server {}` block):

```nginx
location ~* ^/storage/.+\.svg$ {
    add_header Content-Security-Policy "default-src 'none'; style-src 'unsafe-inline'" always;
    add_header X-Content-Type-Options "nosniff" always;
    types { image/svg+xml svg; }
    default_type image/svg+xml;
    try_files $uri =404;
}
```

Apache (`public/.htaccess` or vhost, requires `mod_headers`):

```apache
<IfModule mod_headers.c>
    <FilesMatch "\.svg$">
        Header always set Content-Security-Policy "default-src 'none'; style-src 'unsafe-inline'"
        Header always set X-Content-Type-Options "nosniff"
    </FilesMatch>
</IfModule>
```

Verify after deploying:

```sh
curl -sI https://<host>/storage/categories/<file>.svg | grep -i -E "content-security-policy|x-content-type-options|content-type"
```

Serving `/storage` from a separate cookieless domain is an additional hardening option.

## Orphan file cleanup

`php artisan files:clean-orphans` removes files in the image directories that no row
references, after `ORPHAN_FILE_GRACE_HOURS` (default 24).

It is **already scheduled daily** in `routes/console.php`
(`Schedule::command('files:clean-orphans')->daily()`). Do **not** add a separate cron
entry that calls `files:clean-orphans` directly. What the server needs is the Laravel
scheduler, run every minute by one cron entry:

```cron
* * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
```

The scheduler then runs `files:clean-orphans` once a day. Locally, `php artisan schedule:work`
does the same in the foreground. Without the scheduler nothing breaks; unreferenced files
simply accumulate. The command can also be run manually at any time.

## Queue worker (REQUIRED — Forgot Password OTP)

Forgot Password emails are delivered by the queued job `App\Jobs\SendPasswordResetOtp`
(so the public request does the same work for existing and unknown accounts and has no
timing side channel). The project uses the **database** queue (`QUEUE_CONNECTION=database`,
`jobs` / `failed_jobs` tables, no Redis needed). Without a running worker, no
password-reset OTP is ever sent.

Run one persistent worker under a process supervisor (e.g. Supervisor / systemd):

```sh
php artisan queue:work database --sleep=1 --timeout=60
```

- The job is encrypted (`ShouldBeEncrypted`) and only runs within the OTP lifetime
  (`retryUntil` = dispatch + `PASSWORD_RESET_OTP_EXPIRATION`); a job picked up later is
  failed without sending, so a user never receives an already-expired OTP. Delivery
  failures are retried every 30 s inside that window (`--tries` does not apply).
- Restart workers after every deploy: `php artisan queue:restart`.
- Inspect failures: `php artisan queue:failed`.
- Change-email / change-phone OTPs are still sent synchronously by their (authenticated)
  requests and do not depend on the worker.

## Admin seed credentials

`php artisan db:seed` creates the single Admin from `ADMIN_SEED_EMAIL`, `ADMIN_SEED_PHONE`
and `ADMIN_SEED_PASSWORD` (min. 8 characters) in `.env`; seeding fails if any is missing.
