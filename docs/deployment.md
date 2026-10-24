# Deployment requirements

Step-by-step first production deployment on Hostinger (Egyptian Arabic, with commands and
checks): [`docs/deployment/hostinger-production-runbook.md`](deployment/hostinger-production-runbook.md).

The application enforces the image policy (`config/mr_ashraf.php` → `images`, via
`App\Support\ImagePolicy`), but the limits and headers below live **outside** the
application and must be configured on every server.

## Target environment and data policy

- **Target:** the existing Hostinger (Premium shared hosting) **development domain**. There is
  no separate staging environment; checks that need a real server are done there.
- **Database strategy (selected): fresh initialization.** A new, empty database is created
  from the current migrations (see [Fresh database initialization](#fresh-database-initialization)).
  The old development database (32 migrations, schema of `origin/main` `bb40c28`) is **not**
  upgraded in place.
- **Development data is disposable.** No export or backup of the existing Hostinger
  development database is required before the fresh initialization.
- **Production is different.** Once real production data exists, its retention and backup
  policy is decided before go-live; the destructive-operation warnings in this document
  (rollbacks, owner resets, purges, restores) keep applying there.

## Platform requirements

**PHP.** `composer.json` declares `^8.3`, but the locked dependencies (Symfony 8 components in
`composer.lock`) require **PHP >= 8.4.1**. Verified on Hostinger: PHP CLI **8.5.11**. The web
PHP and the CLI PHP used by cron must be the same version and run as the same user.

**PHP extensions.** From `composer.lock`: `ctype`, `dom`, `fileinfo`, `filter`, `hash`, `iconv`,
`json`, `libxml`, `mbstring`, `openssl`, `pcre`, `session`, `tokenizer`, `zlib`. From the
application: `pdo_mysql` (database), `gd` with JPEG and PNG (catalog image derivatives; WebP
and GIF only affect images of that type), `curl` for outbound HTTPS (Cloudflare Browser Run,
FCM; see the checks in those sections). Check with `php -m` (CLI) and a `phpinfo()` page
removed right after use (web).

**MariaDB 11.8.9 (verified).** On an isolated local MariaDB 11.8.9 instance all **40 migrations**
ran on a clean database (2026-10-24; the 39 earlier ones also on 2026-10-21), and the MariaDB test
groups passed under both REPEATABLE-READ and READ-COMMITTED.

- Observed on Hostinger: `11.8.9-MariaDB-log`, `@@tx_isolation = READ-COMMITTED`,
  `@@innodb_snapshot_isolation = 1`, `utf8mb4_unicode_ci`. The application does not set an
  isolation level (it uses the server default); only the catalog snapshot read uses an explicit
  `REPEATABLE READ, READ ONLY` transaction, which never updates. Under REPEATABLE READ with
  snapshot isolation, an update of a row changed after the transaction's snapshot fails with
  error 1020; Laravel treats it as a retryable concurrency error.
- Notification guard: MariaDB refuses a `CHECK` on a column whose foreign key has an
  `ON DELETE` action (error 1901). The `platform_notifications` CHECK therefore only restricts
  `type`; the type/subject pairing is enforced by the `PlatformNotification` model, and the
  `nullOnDelete()` foreign keys keep the force-delete behavior (history kept, subject `NULL`).

**Optional MariaDB verification tests (never against a real database).**
`tests/Feature/CatalogGenerationMariaDbTest.php` (and its worker
`tests/Fixtures/catalog-mariadb-worker.php`) run only with `MARIADB_VERIFY=1` and pass
`Tests\Support\MariaDbGate` before `migrate:fresh`. The gate requires
`MARIADB_EXPECTED_{PORT,DATABASE,USER,DATADIR,VERSION}` to match the live server and refuses
port 3306, a database name without `scratch`, any host other than `127.0.0.1`, a URL or socket,
real mail or external services, extra grants, and any visible database other than the scratch
one. Every test command must receive the complete scratch environment. Only that test class
asserts the gate itself: run another suite against MariaDB only with the same verified
environment, and exclude tests that run DDL inside the test transaction (MariaDB commits DDL
implicitly): `ContactLocationTest`, `GovernorateArabicNamesTest`, `HeroTest`,
`NotificationPushTest`, `ProductColorSizeTest`, `ProductNewFeaturedTest`,
`SupplierDescriptionTest`, `DropLegacyCategoryCatalogCoverMigrationTest`,
`MaintenanceHygieneTest::test_a_database_failure_fails_the_command`,
`OrphanImageCleanerTest::test_database_failure_is_a_hard_stop` and
`ProductForceDeleteTest::test_failed_force_delete_rolls_back_and_keeps_files`
(`PlatformNotificationTest` skips its DDL tests itself on MariaDB). Four other tests still
assume SQLite (quoting `"x"`, fresh auto-increment ids, an in-memory default connection) and
fail on MariaDB without a product defect: `AdminCategoryOrderingTest::test_admin_index_query_has_an_explicit_newest_first_order`,
`GovernorateEndpointTest::test_lists_governorates_for_the_admin_as_id_and_name_only`,
`ProductForceDeleteTest::test_force_delete_cleans_overlapping_provenance_but_not_other_entities_with_the_same_id`
and `PhoneNumberValidationTest::test_audit_command_fails_clearly_when_the_database_is_unavailable`.

## Fresh database initialization

Selected strategy for the Hostinger development domain. **Nothing here runs without explicit
deployment approval**; the order matters.

**Prepare in advance (no server or database change):**

- The commit to deploy, and `php -v` / `php -m` of the CLI and web PHP (see
  [Platform requirements](#platform-requirements)).
- The credentials of a **new, empty** MariaDB database. Do not point the new code at the old
  32-migration database: `php artisan migrate` would then try an in-place upgrade, which is not
  the selected approach.
- The production `.env` values: `APP_ENV=production`, `APP_DEBUG=false`, the final `APP_URL`,
  `DB_*`, `CACHE_STORE=database`, `MAIL_*`, the log settings of
  [Maintenance and resource hygiene](#maintenance-and-resource-hygiene-s84), `ADMIN_SEED_*`
  ([Admin seed credentials](#admin-seed-credentials)), and the feature flags left off
  (`CATALOG_ENABLED=false`, `ORPHAN_CLEANUP_ENABLED=false`, `FCM_ENABLED=false`) until their own
  checks pass. Leave `DB_TIMEZONE` unset for now.
- An inventory of the hPanel cron entries (read only). Every application cron entry stays
  **off** during the initialization (see [Cron and scheduler](#cron-and-scheduler)).

**During the approved deployment:**

1. Upload the code, then `composer install --no-dev --optimize-autoloader`.
2. Write `.env`. On the first install only, `php artisan key:generate --force` (never
   regenerate `APP_KEY` afterwards: OTP and grant HMACs, the orphan-cleanup owner marker and
   encrypted values depend on it).
3. `php artisan migrate --force` on the empty database, then `php artisan migrate:status`:
   all **40** migrations `Ran`. `DB_TIMEZONE` stays **unset** for the whole run. The only dated row
   the TIMESTAMP → DATETIME migration (`2026_10_16_100000_convert_timestamp_columns_to_datetime`)
   converts is the `heroes` row (id 1) that the earlier migration
   `2026_10_09_000000_rename_hero_banners_to_heroes` inserted into its then-`TIMESTAMP` columns;
   it is converted correctly because it was written and is converted in the same (server
   default) time zone. The supplier-description check finds no supplier, and no notification is
   created.
4. Set `DB_TIMEZONE=+00:00` and run `php artisan config:clear`. Every date column is
   `DATETIME` at this point, so the "never while still `TIMESTAMP`" rule of
   [Dates](#dates-datetime-columns-and-a-utc-database-session) is satisfied; verify the
   session zone as described there.
5. `php artisan db:seed --force` (`DatabaseSeeder`: the single Admin from `ADMIN_SEED_*`, then
   `GovernorateSeeder` and `PlatformContentSeeder`). Then remove `ADMIN_SEED_PASSWORD` from
   `.env`.
6. Storage link: the web root must expose `storage` → `storage/app/public`.
   `php artisan storage:link` creates `public/storage`; where the web root is
   `public_html/api`, verify (or create) the `storage` link there instead. `storage/` itself
   stays outside the web root.
7. `php artisan config:cache`, `php artisan route:cache`, `php artisan view:cache` (repeat
   `config:cache` after every later `.env` change).
8. Smoke checks: `GET /up`, a public collection (`/api/v1/public/products`), Admin login.
9. Cron stays off. Turning on `schedule:run` (and, separately, the catalog cron entries) is a
   later, explicit step: [Cron and scheduler](#cron-and-scheduler).

## Cron and scheduler

**Current state:** the Hostinger `schedule:run` cron entry is **disabled** (removed in hPanel).
It stays **off** until (1) the new code is deployed, (2) the
[deploy gate](#maintenance-and-resource-hygiene-s84) passes, and (3)
`php artisan schedule:list` has been inspected and shows exactly the tasks in the schedule
table of [Maintenance and resource hygiene](#maintenance-and-resource-hygiene-s84). Enabling it
is a separate, explicit decision.

Then add **one** entry, using the full path of the CLI PHP that matches the site
(PHP >= 8.4.1, check with `<php-path> -v`):

```cron
* * * * * /path/to/php /path/to/project/artisan schedule:run >> /dev/null 2>&1
```

Never add separate cron entries for scheduled commands (`notifications:sync`,
`notifications:push`, `files:clean-orphans`, `maintenance:prune-cache`,
`sanctum:prune-expired`). Requirements: the panel allows an every-minute entry (a larger
interval only delays notifications; record it), and `CACHE_STORE` is a shared store (not
`array`) because `withoutOverlapping` keeps its locks in the cache. Locally,
`php artisan schedule:work` runs the scheduler in the foreground.

Without the scheduler: notifications recorded at write time still publish, but future Featured
schedules and subjects shown after being hidden are never published; expired cache rows and
tokens are not pruned; orphan cleanup never runs. The two catalog commands are **separate**
direct cron entries ([Supplier catalog PDF](#supplier-catalog-pdf-s6-worker-s7-public-api)),
also a separate decision.

## Public API rate limits

- All 20 public read routes (`public/platform/*`, `public/suppliers` and
  `public/suppliers/{id}`, `/products`, `/categories`, `public/categories/*`,
  `public/products/*`, `public/notifications/*`) share one budget per client IP: the named
  limiter `public-api`, default **120 requests per minute**
  (`PUBLIC_API_RATE_LIMIT_PER_MINUTE`; change it in `.env`, then `php artisan config:cache`).
- The 4 catalog routes keep only their own limits (`config/mr_ashraf.php` →
  `catalog.public.rate_limits` / `client_rate_limits`) and do not consume that budget.
- Auth: login 5, forgot-password 3, verify-otp 5, reset-password 5 requests per minute per IP,
  each endpoint with its own counter (named limiters `auth-*`, `AppServiceProvider::AUTH_RATE_LIMITS`;
  fixed values). Admin routes are not throttled.
- Index validation (code, not env): `search` at most 100 characters, `category_ids[]` /
  `supplier_ids[]` / `price_ranges[]` at most 50 items (`config/mr_ashraf.php` →
  `index_filters`, `App\Support\LimitPolicy`).
- All limits key on the connection's address (no trusted proxies): many users behind one
  address (mobile carrier NAT, a CDN or proxy) share one bucket. See check 4 of
  [Supplier catalog PDF](#supplier-catalog-pdf-s6-worker-s7-public-api) before putting a proxy in
  front. Rate-limiter keys live in the database cache and are removed by
  `maintenance:prune-cache` once the scheduler runs.

## Environment variables not listed in `.env.example`

All have safe defaults (features off); set them only when the feature is enabled.

| Key | Default | Purpose |
|---|---|---|
| `PUBLIC_API_RATE_LIMIT_PER_MINUTE` | `120` | [Public API rate limits](#public-api-rate-limits) |
| `ORPHAN_CLEANUP_ENABLED` | `false` | [Orphan file cleanup](#orphan-file-cleanup) |
| `CATALOG_ENABLED` | `false` | Catalog PDF feature ([Supplier catalog PDF](#supplier-catalog-pdf-s6-worker-s7-public-api)) |
| `CLOUDFLARE_ACCOUNT_ID`, `CLOUDFLARE_BROWSER_RUN_TOKEN` | none | Catalog renderer credentials (secret; never commit) |
| `CATALOG_*` tuning keys | see the catalog section | Worker, lease, retry, memory and render budget overrides |
| `PUSH_MAX_AGE_MINUTES` | `60` | A notification is pushed only within this time after publication |
| `PUSH_MAX_ATTEMPTS` | `5` | Maximum attempts per notification (retried only after a definite, not-sent failure) |
| `PUSH_BATCH_SIZE` | `20` | Notifications per `notifications:push` run |
| `PUSH_STALE_SENDING_MINUTES` | `5` | A `sending` claim older than this becomes `unknown` (never retried) |
| `PUSH_RUN_DEADLINE_SECONDS` | `45` | Run deadline (capped at 50) |
| `PUSH_BREAKER_FAILURES` | `3` | Consecutive failures that stop the current run |

## Canonical image policy

- Formats: `jpeg`, `jpg`, `png`, `gif`, `webp` (MIME-aware: the real content type is checked, not only the extension). **SVG is not accepted** (client decision): it is rejected with the standard 422 whatever its file name or browser-sent MIME type.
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

## SVG serving headers (kept for SVG files stored earlier)

New SVG uploads are **no longer accepted** (and no SVG sanitizer is used any more). The
headers below are kept as protection for SVG files that may have been stored before
that change: such a file is still served from `/storage` and must never be rendered as an
active same-origin document (an SVG can contain script). If you have confirmed that no
`.svg` file exists under `storage/app/public` and no database row references one, the
headers are harmless and can stay.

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

Apache / LiteSpeed (e.g. Hostinger) — **already included in `public/.htaccess`** (requires
`mod_headers`; the `<IfModule>` guard means a server without it silently sends NO headers,
so the verification below is mandatory):

```apache
<IfModule mod_mime.c>
    AddType image/svg+xml .svg
</IfModule>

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

Expected: `Content-Type: image/svg+xml`, `Content-Security-Policy: default-src 'none';
style-src 'unsafe-inline'` and `X-Content-Type-Options: nosniff`. Check it on the REAL
production URL after `php artisan storage:link`, using an SVG file already stored (new SVG uploads are rejected; to test, copy any harmless `.svg` into `storage/app/public/categories/` and remove it afterwards):

- The rules only apply when the API document root is `public/` (so `public/.htaccess` is
  read) and the `/storage` symlink is followed (`Options +FollowSymLinks` or
  `SymLinksIfOwnerMatch`, allowed on Hostinger). A 403/404 on the SVG means the symlink is
  not followed; missing headers mean `.htaccess` is not applied or `mod_headers` is missing.
- If a CDN/proxy (e.g. Cloudflare, Hostinger CDN) sits in front, run the check through it as
  well: it must pass the headers through and must not cache an older response without them.
- LiteSpeed caches `.htaccess`; if headers do not appear right after deploying, restart
  LiteSpeed / purge the cache from hPanel and re-check.
- If the headers cannot be made to appear and stored SVG files exist, replace those images (re-upload as PNG/JPEG/WebP) or report it before
  going live (the headers are a required second layer, not optional).

Serving `/storage` from a separate cookieless domain is an additional hardening option.

## Catalog covers

Migration `2026_10_18_000000_add_catalog_cover_to_suppliers_and_categories` adds one nullable
column, `suppliers.catalog_cover` (no backfill, no index). Run it with the code
(`php artisan migrate`). There is no Category catalog cover: a Parent category's `image` is its
catalog cover page. Migration `2026_10_24_000000_drop_legacy_catalog_cover_from_categories`
removes the obsolete `categories.catalog_cover` column from a database migrated before that
change (it is a no-op on a fresh database). It drops the column values only; files a database
may still hold in `categories/catalog_covers` become unreferenced (handled by
`files:clean-orphans`, off by default).

- The Supplier `catalog_cover` is **optional** (multipart file, same image policy). Without one,
  the catalog uses the approved default cover `catalog-templates/assets/images/default-supplier-cover.webp`
  (deployed with the code; a required design file — if it is missing, catalogs answer
  `temporarily_unavailable` and `catalog.assets_unavailable` is logged). `remove_catalog_cover=1`
  on Supplier update returns a Supplier to the default cover.
- Files: `suppliers/catalog_covers` on the `public` disk, registered in `files:clean-orphans`.
  A Supplier Create sends up to 4 images (max 8 MB), within `post_max_size = 20M`.

## Orphan file cleanup

`php artisan files:clean-orphans` (`App\Services\OrphanImageCleaner`) moves public images
that **no row references** (soft-deleted rows included) and that are **at least 24 hours old**
(the later of mtime and ctime) into a **private quarantine**
(`storage/app/private/orphan-quarantine/{batch}/…`), and permanently deletes quarantine
batches **7 days** later — re-checking the database right before, so a file referenced again
is never deleted. **It is OFF by default** (`ORPHAN_CLEANUP_ENABLED=false`): the scheduler
skips it and a manual real run is refused. `--dry-run` always works and changes nothing (no
lock, no move, no purge, no state). The catalog cleanup (`catalogs:clean`) is separate and
unchanged.

Scanned: `product_images`, `categories` (recursive), `suppliers/logos`,
`suppliers/covers`, `suppliers/catalog_covers`, `about`, `heroes`, legacy `products`.
References: `categories.image`, `suppliers.logo` / `cover` / `catalog_cover`, `product_images.path`, `abouts.image`, `heroes.image`. Symlinks, dotfiles and
unexpected names are never touched.

**Safety (nothing is changed when a check fails; the run exits non-zero and logs
`storage.orphan_cleanup` with the reason):**

- Hard stops (no approval overrides them): database unavailable; another run holds the lock;
  a storage root missing, symlinked or on another device than the quarantine; an image
  directory that is a symlink, a junction or a file (`directory_outside_root`); invalid
  `state.json`; **owner mismatch** or missing `APP_KEY` (below); **a non-canonical stored image
  path** (e.g. a leading `/`, `storage/…`, a URL — reported with its column, never modified:
  fix the data first); more than 50,000 files; no reference at all while files exist; every
  reference missing; the deadline (below).
- Candidate check: more than `max(1, floor(20 % of scanned files))` eligible orphans blocks
  **new quarantine moves** (an exact approval can bypass it for one manual run).
- Missing-reference check: more than `max(1, floor(10 % of distinct references))` referenced
  files missing from disk blocks **moves and purge** (never bypassable).
- At most 200 files moved and 1,000 purged per run; a move needs 10 MB free. The 120 s
  deadline is checked throughout the scan and before every destructive phase and operation:
  when it is reached during the scan or before a phase, the run stops (`deadline_reached`)
  without starting anything destructive; reached during moves or purge, no further operation
  starts and the completed ones are reported (provisional limits until measured on the Hostinger
  development domain).
- Each move and each purge re-checks references and the file identity (inode / size) just
  before acting. A corrupt, incomplete or unexpected batch is never purged (reported in
  `purge.invalid_batches`); an interrupted batch is reconciled on the next run with what was
  really moved (completed renames are not undone).

**Environment owner.** The first approved run — only when it fully succeeds (`status: ok`,
`initialization: recorded`; a blocked or incomplete approved run records nothing and the next
attempt needs a new approval) — writes `orphan-quarantine/state.json` and the marker
`storage/app/public/.orphan-cleanup-owner`. Both hold an **HMAC-SHA256 keyed with `APP_KEY`**
of the database name, `APP_URL` and the real public-storage path. The marker must live in the
public storage it protects (a marker in private storage would not be seen by another
environment sharing only the public storage); keyed, it reveals nothing even if the web server
serves it. Every later run requires both to match this environment (`owner_mismatch`,
`owner_marker_invalid`, `app_key_missing` otherwise). A mismatch is **never overwritten
automatically**.

What changes the owner (and therefore stops the cleanup until a deliberate reset):
`APP_URL` (including `http://` → `https://` at go-live), `APP_KEY`, the database name (also a
restore into another database), or the real path of `storage/app/public`. **Activate only after
the final `APP_URL` and `APP_KEY` are in place.**

Owner reset, after such a legitimate change: (1) verify the public storage really belongs to
this environment; (2) delete **both** `storage/app/private/orphan-quarantine/state.json` and
`storage/app/public/.orphan-cleanup-owner`; (3) repeat steps 4–5 below. The first approved run
after a reset **does not reconcile or purge** existing quarantine batches (the dry-run reports
`would.purge_batches: 0` and lists them under `expired_batches`); they are handled by the
following, fully checked runs. Deleting only `state.json` keeps the marker check; deleting only
the marker stops the run.

**Dry-run and first activation (on the Hostinger development domain first, then production;
never skip a step):**

1. Data copies: none needed for the disposable development data
   ([Target environment and data policy](#target-environment-and-data-policy)). With real
   production data, follow the production retention policy first (copies of
   `storage/app/public` kept longer than the 7-day quarantine).
2. With cleanup still disabled: `php artisan files:clean-orphans --dry-run`. Check `status`,
   `reason`, `scan`, `references` (`missing_samples`), `checks`, every `would quarantine:`
   line and every `referenced but missing:` line. Investigate anything unexpected.
3. Set `ORPHAN_CLEANUP_ENABLED=true` in `.env`, then `php artisan config:cache`. Scheduled runs
   now scan, but do nothing destructive (`awaiting_first_approval`) until step 4.
4. `php artisan files:clean-orphans --dry-run` again (the selection must be what you checked),
   then immediately `php artisan files:clean-orphans --approve=<fingerprint>`. Any change in
   between (a new orphan, a changed file) rejects the stale fingerprint
   (`approval_mismatch`): repeat step 4.
5. From then on (once the scheduler is enabled — [Cron and scheduler](#cron-and-scheduler)) the
   scheduler runs it daily at **02:30 UTC** (`withoutOverlapping`, after the
   notification commands) with every check. A candidate anomaly is resolved the same way:
   dry-run, review, `--approve=<fingerprint>` (one run only; repeat as needed).

To stop it: `ORPHAN_CLEANUP_ENABLED=false` + `php artisan config:cache`. Disable it before any
backup restore and run a dry-run afterwards.

**Restore** (works while disabled; never overwrites, never deletes):

```bash
php artisan files:restore-quarantine <batch> --dry-run
php artisan files:restore-quarantine <batch> --path=product_images/x.jpg
php artisan files:restore-quarantine <batch>            # the whole batch
```

Batches are the `{Ymd}-{His}-{hex}` directories under `storage/app/private/orphan-quarantine`;
each `manifest.json` lists the original paths. A restored file nobody references becomes a
candidate again after 24 h.

- No overwrite: the file is hard-linked to its original path (`link()` fails atomically when
  the path exists, even if it appeared a moment earlier), then removed from the quarantine.
  An existing file is left as it is (`exists`). If PHP's `link()` is disabled
  (`disable_functions`) or the filesystem has no hard links, nothing is moved
  (`no_clobber_unavailable`): restore by hand with `mv -n <batch>/<path> storage/app/public/<path>`
  and verify the result. `restored_copy_kept` means the quarantine name could not be removed
  (both names are the same file; a later purge only removes the quarantine name).
- Every destination directory is verified to be a real directory inside
  `storage/app/public` before anything is created (a symlink or junction is refused: `unsafe`).
- The command exits non-zero when any entry was not restored.

Runs from the single `schedule:run` cron entry ([Cron and scheduler](#cron-and-scheduler));
do **not** add a separate cron entry for it.

## Notification sync (scheduler, every minute)

`php artisan notifications:sync` records Featured schedules that have started and Supplier
verifications that have no notification yet, and publishes recorded notifications whose
subject has become publicly visible. It is idempotent and safe to run concurrently. It is
**already scheduled** in `routes/console.php`
(`Schedule::command('notifications:sync')->everyMinute()->withoutOverlapping(5)`). The single
`schedule:run` cron entry ([Cron and scheduler](#cron-and-scheduler)) runs it; do **not** add a
separate cron entry for it. While that entry is disabled on Hostinger, the cases below are not
published.

Without the scheduler, writes still notify immediately (featuring a product now, verifying a
visible supplier), but a **future** Featured schedule is never notified when it starts, and
a subject that was hidden when it was featured/verified is never published once shown.

**Local development:** there is no cron locally. To see future Featured schedules (and
subjects shown again) publish, keep the scheduler running in a separate terminal:

```bash
php artisan schedule:work
```

It runs `notifications:sync` (and the disabled-by-default `notifications:push`) every minute.
A single manual run is `php artisan notifications:sync`. Featured dates are sent as ISO 8601
with `Z` or an offset (naive values are rejected with 422) and are compared in UTC, so a
schedule starting at `2026-10-16T08:10:00Z` publishes at 08:10 UTC (11:10 in UTC+3), within
about a minute while the scheduler runs. `published_at` is that publication time.

Checks to do on the server before relying on it (nothing here is assumed about Hostinger):

1. The cron requirements of [Cron and scheduler](#cron-and-scheduler) are met (every-minute
   entry or a recorded larger interval, the CLI PHP path matching the site, e.g. `/usr/bin/php`
   or `/opt/alt/php85/usr/bin/php`, and a shared `CACHE_STORE`).
2. `php artisan schedule:list` shows `notifications:sync`, `notifications:push`,
   `files:clean-orphans` (02:30 UTC; it only runs once `ORPHAN_CLEANUP_ENABLED=true`),
   `maintenance:prune-cache` (03:15 UTC) and `sanctum:prune-expired --hours=24` (03:25 UTC); see
   "Maintenance and resource hygiene".
3. Run `php artisan notifications:sync` once by hand. It prints
   `Notifications recorded: N, published: M.`

Migrations (`2026_10_15_100000_create_platform_notifications_table`,
`2026_10_15_200000_add_activation_sequences_to_products_and_suppliers`) create no
notification. Existing active or expired Featured schedules and already verified Suppliers
are never notified retrospectively. A still-valid **future** Featured schedule is notified
once, when it starts (by the scheduler). Deploy the code and run the migrations together.

Rollback: while `platform_notifications` has rows, rolling back
`2026_10_15_200000_add_activation_sequences_to_products_and_suppliers` (alone with
`--step=1`, or as part of its batch) is **refused and changes nothing**: resetting the
activation numbers could make obsolete notifications current again. Rolling the feature
back with data present means discarding the notification history. If that is the
decision, empty `platform_notifications` deliberately first (export it first if the history
must be kept, e.g. with production data), then roll back. Never re-run the activation migration on its own while notifications exist.

## Push notifications (Firebase Cloud Messaging)

`php artisan notifications:push` sends every **published, currently publicly visible**
notification once to an FCM topic (HTTP v1, OAuth2 through `google/auth`). It is scheduled
right after `notifications:sync` (`everyMinute()->withoutOverlapping(10)`) and runs from the
same single `schedule:run` cron entry: **no queue worker**, no extra cron entry. It never
runs inside a web request or an admin write, so an FCM outage cannot affect admin
operations, publication or the public feed.

It does nothing until `FCM_ENABLED=true`. Settings (`.env`):

| Key | Value |
|---|---|
| `FCM_ENABLED` | `false` by default. Set `true` only after the checks below |
| `FCM_PROJECT_ID` | the Firebase project id |
| `FCM_TOPIC` | **production: `mr_ashraf_production`; every other environment: `mr_ashraf_testing`** |
| `FCM_CREDENTIALS_PATH` | absolute path of the service-account JSON file |

Topic guard: when `APP_ENV=production` the topic must be `mr_ashraf_production`; in any
other environment it must be `mr_ashraf_testing`, and `mr_ashraf_production` is refused
outside production whatever the configuration says. Both names are fixed in
`config/mr_ashraf.php` (no environment override). A mismatch blocks pushing **before
anything else** — no recovery/expiry write, no token request, no claim, no HTTP request;
a warning is logged and the command exits non-zero. This prevents a local or staging copy
from notifying real users.

Service-account file:

- It **must** be outside the project directory and outside the public directory: pushing
  is refused (`credentials_inside_project`) for a file inside either of them, and for a
  missing, unreadable or non-file path (`credentials_unreadable`). Paths are compared after
  `realpath()` (`..`, symlinks resolved; case-insensitive on Windows). Store it e.g. at
  `/home/<user>/private/fcm-service-account.json`, readable only by the account
  (`chmod 600`). Never commit it, never copy it into the project, never paste its content
  anywhere. Only its path goes into `.env` (single-quote paths with backslashes on Windows;
  an unquoted backslash path makes `.env` unparsable).
- It is read only when a token is needed; its content, the access token and FCM response
  bodies are never logged (logs carry notification ids and short codes only).

Delivery rules (`config/mr_ashraf.php` `push`): at most 20 per run, 3 consecutive failures
stop the run, at most 5 attempts, retry delays 1 / 2 / 5 / 10 min, a notification is only
pushed within **60 minutes** of its publication, and a claim left `sending` for 5 minutes
is closed as `unknown`.

Run time: timeouts are bounded (`FCM_CONNECT_TIMEOUT` 1–10 s, default 3; `FCM_TIMEOUT`
2–20 s, default 10; zero, negative or invalid values fall back to the default). A request
— the token request included — is started only when the remaining run budget
(`PUSH_RUN_DEADLINE_SECONDS`, default 45, capped at 50) can absorb its full timeout, and a
401 is retried with a fresh token only when two more requests fit. A run therefore ends
within the deadline plus database time (≤ about 50 s), before the next minute's run.

**Limitations (by design):**

- **At most once.** A push is retried only when FCM certainly did not accept it
  (connection never established, 429, 503 UNAVAILABLE, 401 after a token refresh, 403/404
  configuration). A timeout after connecting, a 500/502/504, or a crash after the request
  may have been sent is final (`unknown`): such a push **may occasionally be missed**, but
  it is never sent twice by the server.
- FCM topic delivery itself is best effort: no delivery receipts, offline devices receive it
  only within the TTL (60 min), the OS or the user can suppress notifications.
- A notification hidden before its push waits (up to 60 min from publication) and is pushed
  if it becomes visible again with the same activation; after 60 min it is never pushed.
  Hiding and showing after the push never pushes again.
- Visibility and the current activation are rechecked (read-only) for each notification
  immediately before it is claimed. A hide or cancellation committed in the few
  milliseconds between that check and the request can still be pushed once; the app must
  handle a subject that is no longer available.
- Redirects are never followed (a 3xx is an ambiguous outcome) and every push uses a fresh
  connection (Laravel builds a new client per request), so a transport-level resend of an
  already-delivered request cannot happen across pushes.

Push images: a notification push carries the subject's current image (Product primary image or
Supplier logo) only when its URL is HTTPS. The push runs from the CLI, where Laravel builds
URLs from `APP_URL`, so production `APP_URL` must be the public **https://** API domain
(`http://localhost` produces pushes without images). Android shows images up to 1 MB; iOS
needs a Notification Service Extension in the app (see docs/frontend-api/12-notifications.md).
If HTTPS is terminated by a proxy/CDN in front of PHP, make sure Laravel sees the request as
HTTPS (trusted proxies) so the feed `image_url` values are https as well.

Checks before setting `FCM_ENABLED=true` in production (nothing here is assumed about the
host):

1. Outbound HTTPS (443) to `oauth2.googleapis.com` and `fcm.googleapis.com` works from PHP
   CLI on the server; PHP CLI has the `openssl` and `curl` extensions.
2. The server clock is synchronized (the OAuth2 assertion is time-bound).
3. The cron entry runs `schedule:run` every minute; `CACHE_STORE` is a shared store (not
   `array`) so `withoutOverlapping` works.
4. Run `php artisan notifications:push --dry-run`: it shows the status, the topic and the
   exact payloads it would send, without requesting a token, sending, or writing anything.
5. First enable it with `FCM_TOPIC=mr_ashraf_testing` on a non-production environment and
   a test build of the app subscribed to `mr_ashraf_testing`.
6. `php artisan migrate` adds the push-state columns
   (`2026_10_16_000000_add_push_state_to_platform_notifications_table`). Notifications
   published before FCM is enabled are older than 60 minutes by then and are never pushed.

## Dates: DATETIME columns and a UTC database session

The application works in UTC (`config('app.timezone')`), the API returns ISO 8601 UTC
(`2026-10-16T07:00:00.000000Z`) and `featured_from` / `featured_until` must carry `Z` or an
offset. On MySQL / MariaDB every date column is `DATETIME` (stores the UTC value as written, no
session conversion, range up to 9999) since
`2026_10_16_100000_convert_timestamp_columns_to_datetime`. Before it, the columns were
`TIMESTAMP`: converted through the connection's session time zone and limited to 2038 (a
featured date after 2038 returned 500).

**Fresh (empty) database — the selected Hostinger approach:** the ordering still matters.
The earlier migration `2026_10_09_000000_rename_hero_banners_to_heroes` inserts the `heroes`
row (id 1) while its date columns are still `TIMESTAMP`, and the conversion migration converts
that row under the server's global time zone. Keep `DB_TIMEZONE` **unset throughout
`php artisan migrate`**, and set `DB_TIMEZONE=+00:00` only after all migrations have completed
(step 4 of [Fresh database initialization](#fresh-database-initialization)). Setting it earlier
on a server whose global zone is not UTC would shift that row's `created_at` / `updated_at` by
the offset. No export is needed for the disposable development database.

**In-place upgrade of an existing database that still has `TIMESTAMP` columns (for example a
local copy; not the Hostinger approach) — do not change this order:**

1. If its data must be kept, export it first: `mysqldump --single-transaction --routines
   --triggers --events --hex-blob --databases <db> > backup.sql` (`--tz-utc` is the default and
   keeps `TIMESTAMP` instants portable), and check it restores into a scratch database.
2. Deploy the code and run `php artisan migrate` **while `DB_TIMEZONE` is still unset**. The
   migration converts the 50 `TIMESTAMP` columns of 20 tables under the server's global time
   zone (the zone the data was written in, because the connection never set one), keeps
   nullability, `DEFAULT CURRENT_TIMESTAMP` and indexes, and refuses (changing nothing) when a
   zero date exists. On SQLite it does nothing.
3. Only then set `DB_TIMEZONE=+00:00` in `.env` and run `php artisan config:clear` (or
   `config:cache` in production). Verify on a new connection:
   `php artisan tinker --execute="echo DB::selectOne('select @@session.time_zone tz')->tz;"`
   prints `+00:00`.

Do **not** set `DB_TIMEZONE` while the columns are still `TIMESTAMP`: a UTC session reads
every existing value shifted by the server offset (−3 h on an Asia/Riyadh server). Leave the
key absent (not an empty value) to keep the server default.

- Rollback (`migrate:rollback`) converts back to `TIMESTAMP` and refuses while any value is
  outside 1970–2038; unset `DB_TIMEZONE` before rolling back. Otherwise, restore the export (if
  one was taken).
- New migrations must use `dateTime()` / `datetimes()` / `softDeletesDatetime()` instead of
  `timestamp()` / `timestamps()` / `softDeletes()`. `tests/Feature/DateTimeStorageTest.php`
  (MySQL / MariaDB runs) fails if a `TIMESTAMP` column appears.

## OTP email delivery (no queue worker required)

V1 sends every OTP email synchronously over SMTP; **no queue worker or scheduled queue
processing is needed** (a deliberate decision for shared hosting such as Hostinger Premium).
Laravel's queue configuration stays in place but no application feature pushes jobs to it.

- **Change Email / Change Phone**: the OTP is stored, then the email is sent during the
  (authenticated) request. An SMTP failure returns the generic 500 and releases that
  request's own OTP and cooldown.
- **Forgot Password**: to avoid an account-existence timing side channel, the request itself
  never looks the account up nor talks to SMTP. It registers the `SendPasswordResetOtp` job
  for EVERY accepted request and returns; the job runs **in the same PHP process right after
  the response has been sent** (account lookup, OTP issue, SMTP). SMTP failures are logged
  (`storage/logs`) and release only that code's own OTP and account cooldown.

**Server requirement (Forgot Password):** the PHP SAPI must be able to finish the HTTP
response before the script ends: **LiteSpeed (LSAPI, used by Hostinger)** via
`litespeed_finish_request()`, or **PHP-FPM** via `fastcgi_finish_request()`. Under SAPIs
without either (e.g. `php artisan serve`, Apache mod_php) the response still arrives, but the
client connection stays open until SMTP finishes, so the timing difference becomes visible.
Use such SAPIs for local development only.

Keep SMTP fast and reliable (the change-email/phone requests wait for it, and PHP's
`max_execution_time` also bounds the after-response delivery).

## Maintenance and resource hygiene (S8.4)

**Schedule (`routes/console.php`, all times UTC).** Nothing here runs until the single
`schedule:run` cron entry exists on the server — it is currently **not** configured on
Hostinger, and reactivating it is a separate, explicit decision (without it, notification
sync/push and every task below stay inactive). Procedure and preconditions:
[Cron and scheduler](#cron-and-scheduler).

| Task | When (UTC) | Overlap protection |
|---|---|---|
| `notifications:sync` / `notifications:push` | every minute | `withoutOverlapping(5)` / `(10)` |
| `files:clean-orphans` | 02:30 daily (only with `ORPHAN_CLEANUP_ENABLED=true`) | `withoutOverlapping(15)` |
| `maintenance:prune-cache` | 03:15 daily | `withoutOverlapping(30)` + its own cache lock |
| `sanctum:prune-expired --hours=24` | 03:25 daily | `withoutOverlapping(30)` |

Direct cron entries (unchanged, not through the scheduler): `catalogs:generate` every minute,
`catalogs:clean` hourly at `:00`.

**`maintenance:prune-cache`** deletes only **expired** rows of the database cache store
(`cache` and `cache_locks`, `expiration <= now` — exactly the rows Laravel already treats as
absent / free). Laravel's database store removes an expired row only when the same key is read
again, so one-off keys (catalog rate limiters per IP and per IP + Supplier, login / OTP
throttles, forgot-password cooldowns per identifier) otherwise accumulate forever. Unexpired
entries — OTP codes and grants, cooldowns, active throttles, render budget / pause keys, held
locks, scheduler mutexes, `forever` values — are never touched. Batches of 500 keys (each
delete re-checks the expiry, so a key rewritten meanwhile is kept), at most 200 batches / 60 s
per run, no transaction, no table lock; a larger backlog continues on the next run. It does
nothing when the cache store is not `database`, and is skipped in maintenance mode.
`php artisan maintenance:prune-cache --dry-run` only counts the expired rows. **Never use
`php artisan cache:clear` for this** (it would delete valid OTPs, cooldowns, locks and budgets).

**Sanctum:** the built-in `sanctum:prune-expired --hours=24` deletes tokens whose `expires_at`
passed more than 24 hours ago. Valid access (2 h) and refresh (14 days) tokens are never touched;
token lifetimes and authentication are unchanged. Its warning about `sanctum.expiration` not
being set is expected (tokens carry their own `expires_at`).

**Production logs (`.env` only, no code change).** Today `LOG_STACK=single` writes one
`storage/logs/laravel.log` that is never rotated (catalog downloads alone add one line each).
Set in the production `.env`:

```dotenv
LOG_CHANNEL=stack
LOG_STACK=daily
LOG_DAILY_DAYS=14
LOG_LEVEL=info
```

then `php artisan config:cache`. Logs go to `storage/logs/laravel-YYYY-MM-DD.log`; files older
than 14 days are removed automatically. `info` keeps the catalog, cleanup and maintenance
summary lines that are needed for troubleshooting (`warning` would drop them; the application
writes no `debug` lines). The existing `laravel.log` is **not** touched by the rotation:
download / archive it when convenient and remove it by hand only after that. The web PHP and the
CLI PHP must run as the same user so either can create the day's file.

**Maintenance mode and deploys.** Scheduler tasks never run in maintenance mode.
`catalogs:generate` and `catalogs:clean` (direct cron) skip new runs too (exit 0,
`catalog.skipped_maintenance` in the log), and a real `files:clean-orphans` run is refused
(`maintenance_mode`; `--dry-run` still works). A run that **already started** before
`php artisan down` is not interrupted: a catalog worker holds the `catalog-pdf-worker` lock for
the whole attempt (up to `CATALOG_WORKER_LOCK_SECONDS`, 900 s) and its row lease (up to
`CATALOG_LEASE_SECONDS`, 600 s); a normal attempt ends well before (image preparation ≤ 240 s,
render ≤ 120 s). **Elapsed time is not proof that a process has finished**, and a row's
`status = 'generating'` alone is not a gate either: a worker that died leaves its row
`generating` until the next `catalogs:generate` run recovers it — and that run is skipped in
maintenance mode.

**Deploy gate (all checks must pass; nothing here changes data).** It applies to every deploy
onto a running installation and must pass before the scheduler is enabled. The first fresh
initialization follows [Fresh database initialization](#fresh-database-initialization) (with
every cron entry off, steps 2–3 below are expected to find nothing):

1. `php artisan down`.
2. **No application process is running** (the definitive check). In SSH, as the site's user:

   ```bash
   ps -eo pid,etime,args | grep -E 'artisan (catalogs:|files:clean-orphans|files:restore-quarantine|maintenance:prune-cache|sanctum:prune-expired|notifications:|schedule:run)' | grep -v grep
   ```

   It must print nothing. If it lists a process, do not deploy; check again later.
3. **No active catalog worker lock and no active generation lease** (read-only SQL):

   ```sql
   SELECT COUNT(*) FROM cache_locks
    WHERE `key` LIKE '%catalog-pdf-worker' AND expiration > UNIX_TIMESTAMP();
   SELECT COUNT(*) FROM supplier_catalogs
    WHERE status = 'generating' AND lease_expires_at > UTC_TIMESTAMP();
   ```

   Both must be 0. The lock key carries the cache prefix (`CACHE_PREFIX`, by default
   `{APP_NAME slug}-cache-`), hence the `LIKE`. `lease_expires_at` is stored in UTC.
4. A row that is `generating` with an **expired** lease while no process is running (step 2) is
   a worker that ended abnormally. It does **not** block the deploy: after `php artisan up`, the
   next `catalogs:generate` run recovers it through the existing lease rules (retry with backoff,
   or failed after the maximum attempts).
5. **A process that does not finish** (still listed long after its expected end, e.g. beyond the
   15-minute worker lock): stay in maintenance mode and **investigate manually** (its log lines,
   what it is waiting for, database and network state) before deciding anything. Do not kill it
   as a routine step, and do not deploy around it.
6. Only then: update the code, `composer install --no-dev`, `php artisan migrate --force`,
   `php artisan config:cache` (and `route:cache` / `view:cache` as usual).
7. `php artisan up`. Leases, retries, the worker lock and every cleanup rule continue unchanged.

**Verify on the Hostinger development domain before relying on this gate:** that `ps` (with `-eo pid,etime,args`)
lists the account's own CLI processes started by hPanel cron in SSH, that the exact
`cache_locks.key` value of the worker lock matches the `LIKE` pattern (inspect it once while a
worker runs), and that `lease_expires_at` compares correctly with `UTC_TIMESTAMP()` on the
production MariaDB session time zone.

## Admin seed credentials

`php artisan db:seed` creates the single Admin from `ADMIN_SEED_EMAIL`, `ADMIN_SEED_PHONE`
and `ADMIN_SEED_PASSWORD` (min. 8 characters) in `.env`. When no User exists yet, seeding
fails before writing anything if any of them is missing or invalid.

Re-running `db:seed` is safe: once an Admin exists, Admin seeding is skipped (the existing
Admin is never modified or duplicated, and the `ADMIN_SEED_*` values are not required), while
the governorate and platform-content seeders only create missing rows and never overwrite
Admin-edited content. If more than one User exists (a violation of the single-Admin
invariant), seeding aborts with an error and changes no accounts.

After the first successful seed, remove `ADMIN_SEED_PASSWORD` from the production `.env`
before running `php artisan config:cache`, so the plaintext password is not kept on the
server or in `bootstrap/cache/config.php`.

## Supplier catalog PDF (S6 worker, S7 public API)

Public visitors request a supplier's catalog through the API (contract and client state
machine: `docs/catalog-api.md`); the PDF is generated on demand by a cron-driven worker
through Cloudflare Browser Run and stored privately. Nothing is generated on Admin edits, and
no queue worker, WebSocket, Redis or long-running process is involved.

**Cron (Hostinger Custom Cron, two separate entries — not through `schedule:run`).** They are
independent of the Laravel scheduler: `schedule:run` is currently **not** configured on
Hostinger (see "Maintenance and resource hygiene"), and adding it back — or changing any cron
entry — is a separate, explicit decision.

```cron
* * * * *  /path/to/php /path/to/project/artisan catalogs:generate >> /dev/null 2>&1
0 * * * *  /path/to/php /path/to/project/artisan catalogs:clean >> /dev/null 2>&1
```

- `catalogs:generate` makes **at most one** generation attempt per run (global cache lock plus
  fenced row leases; overlapping runs are harmless), so throughput is about one catalog per
  minute. With N different catalogs requested at once, the last one waits about N minutes; the
  public status reports waits known to exceed the 10-minute polling window as `delayed` and
  generation continues. It exits non-zero
  on `retry` / `failed` / `lease_lost` / missing renderer, parser or image library
  (`image_library_unavailable`: GD without JPEG + PNG support; nothing is claimed, the public
  status is the existing `temporarily_unavailable`). A GD build without WebP or GIF only
  affects images of that type (they fail explicitly as `unsupported`).
- `catalogs:clean` deletes only private files no row references any more and older than
  `CATALOG_CLEAN_GRACE_MINUTES` (default 60), so a download in progress is never cut off.
- Both skip new runs while the application is in maintenance mode (exit 0); a run already in
  progress finishes under its lease — see "Maintenance and resource hygiene" for the deploy order.
- Uses the full path of the PHP **CLI** binary matching the site's PHP (8.4.1 or later; the
  locked dependencies need it). No subprocess is used (`proc_open` may stay disabled).

**Settings (`.env`):** `CATALOG_ENABLED=true` (off by default), `CLOUDFLARE_ACCOUNT_ID`,
`CLOUDFLARE_BROWSER_RUN_TOKEN` (an API token with the Browser Run permission only). Optional
overrides with their defaults: `CATALOG_LEASE_SECONDS=600`, `CATALOG_WORKER_LOCK_SECONDS=900`,
`CATALOG_MAX_ATTEMPTS=4`, `CATALOG_FAILED_COOLDOWN_SECONDS=3600`, `CATALOG_MAX_CHURN=3`,
`CATALOG_PREPARE_DEADLINE_SECONDS=240`, `CATALOG_IMAGE_MEMORY_LIMIT_MB=512`,
`CATALOG_CLEAN_GRACE_MINUTES=60`, `CATALOG_RENDER_DAILY_BUDGET_SECONDS=540`.

**Public API settings (`config/mr_ashraf.php` → `catalog.public`, S7 / S7.1).** Initial V1
values, no `.env` override (changing one is a code change and a `config:cache`):

| Key | Default | Unit | Purpose |
|---|---|---|---|
| `poll_interval_seconds` | 5 | s | Minimum `poll_after_seconds` hint (also while generating) |
| `max_poll_interval_seconds` | 30 | s | Maximum `poll_after_seconds` hint |
| `delayed_threshold_seconds` | 600 | s | Polling window: a known minimum wait beyond it is `delayed` (stop) |
| `seconds_per_queued_catalog` | 60 | s | Minimum wait per catalog ahead in the queue (one per cron minute) |
| `stall_threshold_seconds` | 180 | s | No worker opportunity for this long: `delayed` / `temporarily_unavailable` |
| `repair_cooldown_seconds` | 600 | s | At most one repair of an unusable stored PDF per supplier |
| `request_lock_seconds` / `request_lock_wait_seconds` | 10 / 3 | s | Per-supplier request lock |
| `rate_limits.{status,eligibility,request,download}` | 120 / 30 / 6 / 10 | requests per minute | Per client IP + supplier |
| `client_rate_limits.{status,eligibility,request,download}` | 240 / 120 / 20 / 30 | requests per minute | Per client IP across all suppliers (both limits apply) |

The approved S6 values stay as they are (`catalog.min_products` 8, `generation.max_attempts` 4,
`backoff_seconds` 60 / 300 / 900, `failed_cooldown_seconds` 3600, `lease_seconds` 600, the
renderer budget, pauses, timeouts and PDF limits). The frontend polling schedule (5 / 10 / 20 s
floors, upward-only jitter, 10-minute stop) is a frontend rule documented in
`docs/catalog-api.md`, not a Laravel setting.

**Storage:** PDFs live on the private `catalogs` disk (`storage/app/private/catalogs`, never
served by URL, no symlink); downloads always go through the application, which recomputes the
content key first. `storage/` must stay outside the public web root and writable by both the
web PHP and the CLI PHP user.

**Before enabling in production (S8 checks, nothing here is assumed about the host):**

1. The CLI PHP verifies TLS: it has a CA bundle (`curl.cainfo` / `openssl.cafile` or the
   system default). Without one every render fails with cURL error 60. The CLI PHP has GD with
   JPEG, PNG, GIF and WebP support (`php -r 'var_dump(gd_info());'`), and `disable_functions`
   is known (`php -i | grep disable_functions`): `link` is needed for the no-overwrite quarantine
   restore; `disk_free_space` is optional (free space is then treated as unknown).
2. `memory_limit` and real process memory for `catalogs:generate` with a large catalog; the
   web PHP `max_execution_time` and LiteSpeed buffering with a large PDF download (streamed in
   64 KB chunks through PHP).
3. `CACHE_STORE` is a shared store (`database`): the worker lock, the per-supplier request
   lock, the repair cooldown and the rate limiters live there (a rate-limited request costs a
   few small cache queries).
4. **The real client IP seen by Laravel (required before production).** No trusted proxies
   are configured, so `X-Forwarded-For` is ignored and the limits key on the connection's
   address. If Hostinger's CDN, Cloudflare or another proxy sits in front of PHP, every visitor
   behind one proxy address shares one bucket — the per-client limits across suppliers would
   then throttle real users. Verify with a few real requests (log `REMOTE_ADDR` briefly, never
   keep it); if a proxy is in front, trust only that proxy's published address ranges
   (`bootstrap/app.php`, `trustProxies(at: …)`, a separately approved change) — never `*`, and
   never read `CF-Connecting-IP` / `X-Forwarded-For` from an untrusted connection.
5. Latency: measure `curl -s -o /dev/null -w '%{http_code} %{time_starttransfer} %{time_total}\n'`
   for the eligibility, status, request and download endpoints of a real (large) supplier, and the
   `catalog.download_served` / `catalog.repair_requested` log lines.
6. The real Cloudflare 429 / 401 / 403 responses and the daily reset (only mocked so far).
