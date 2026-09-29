# Deployment requirements — images

The application enforces the image policy (`config/mr_ashraf.php` → `images`, via
`App\Support\ImagePolicy`), but the limits and headers below live **outside** the
application and must be configured on every server.

## Canonical image policy

- Formats: `jpeg`, `jpg`, `png`, `gif`, `svg`, `webp` (MIME-aware: the real content type is checked, not only the extension).
- Max size: **10 MB per image** (`IMAGE_MAX_SIZE_KB=10240`).
- Original bytes are stored as uploaded (no compression, resizing, re-encoding or conversion).
- Product Store accepts up to 4 images per request (4 × 10 MB + form fields).

## PHP (`php.ini`)

```ini
upload_max_filesize = 10M
post_max_size = 48M        ; >= 48M: 4 images x 10 MB + multipart overhead and fields
max_file_uploads = 20      ; default is enough (max 4 files per request)
```

If a single file exceeds `upload_max_filesize`, PHP drops it and validation reports
the image as failed to upload (422). If the whole body exceeds `post_max_size`, the
API returns **413** with `حجم البيانات المرفوعة يتجاوز الحد المسموح به.`.

## Web server request body limit (>= 48 MB)

nginx:

```nginx
client_max_body_size 48m;
```

Apache:

```apache
LimitRequestBody 50331648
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
references, after `ORPHAN_FILE_GRACE_HOURS` (default 24). Schedule it (e.g. daily).
