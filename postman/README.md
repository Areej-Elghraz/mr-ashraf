> **Auth V2 integration:** For current authentication use [the frontend-safe Collection](mr-ashraf-auth-v2-frontend-safe.postman_collection.json) and [React/Flutter integration guide](docs/auth-v2-frontend/README.md). The preserved legacy collection described below covers the original 96-route revision; its old password-only login expectations are superseded and must not be used for Auth V2. The integrated API has 107 routes, including 23 Auth routes. No collection is imported or executed automatically. See [integration verification and release limits](../docs/auth-v2/INTEGRATION-EXECUTION-REPORT.md).

# MR Ashraf API — Postman collection

A Postman Collection **v2.1** for the MR Ashraf backend API v1. It covers **all 96 routes** with
617 requests: happy paths, validation and boundary values, 401 / 403 / 404 / 409 / 422 / 429,
pagination and cursor recovery, uploads, lifecycle (hide, show, soft delete, restore, force
delete), Featured and verification notifications, catalog states and security checks.

Every expected status, field, message and limit comes from the Laravel code and
`docs/frontend-api/*`, `docs/catalog-api.md` and `CLAUDE.md`. The static checks in
`generator/verify.php` pass, and the whole collection has been run against the local API on an
isolated scratch database (see [Runtime verification](#runtime-verification-2026-10-22)).

| File | Purpose |
|---|---|
| `mr-ashraf-api.postman_collection.json` | The collection. Import it directly; you don't need the generator. |
| `environments/local.postman_environment.json` | Local environment: `http://127.0.0.1:8001/api/v1`, placeholders only. |
| `environments/hostinger-dev.postman_environment.json` | Hostinger-dev placeholder. Its host ends in `.invalid`, so it can never resolve. **Hostinger testing is not authorized.** |
| `fixtures/` | Tiny upload files: valid JPG / PNG / WebP / GIF (16×16), a text file named `.jpg`, an SVG, and an SVG named `.png`. |
| `generator/` | `build.php` regenerates the three JSON files; `verify.php` (+ `verify_safety.inc.php`) runs the static checks. Plain PHP, no Laravel bootstrap, no network. |

## Safety model

> **Default execution is read-only.** The one exception is the Admin login, which revokes any other
> session of that Admin. With every flag `false`, the collection never creates, deletes or
> overwrites a record, never sends an OTP, never exhausts a rate limit and never spends Cloudflare
> render budget.

A **collection-level pre-request guard** runs before every request: single sends in the app, the
collection runner and Newman. It decides from the request's **identity**, not its name.

1. **Classification by request identity.** At build time every request gets a signature: an
   FNV-1a hash of its method, path, query, body and auth, with variables unresolved. The guard
   carries the table of signatures and their safety tags. At run time it recomputes the
   signature and looks it up.
   - Renaming a request keeps its classification.
   - A request whose name tag differs from its registered tag is refused.
   - A non-GET request that isn't in the table (edited after generation, or hand-made) is
     **always refused**.
   - A tagged GET that was edited is also refused.
2. **Flags come only from the active environment** (`pm.environment`). Globals, collection
   variables and data files cannot enable anything. Without an active environment nothing runs.
3. **Route rules that ignore names and tags:**
   - A catalog `POST …/catalog` or `GET …/catalog/download` runs only with
     `allow_fixture_writes` **and** `allow_catalog_generation`, only on `{{fx_supplier_id}}`, and
     only after the fixture ownership check.
   - A URL taken from a response (`links.next`) must start with `base_url`.
   - On a non-local host only public read-only requests run; `allow_remote_admin` exists in no
     environment file and is not authorized.
4. **Fixture ownership is checked on the server, for every fixture write, right before it is
   sent** (see the next section).
   - The guard first points the request's `{{base_url}}` at an unresolvable `.invalid` host.
   - It then re-reads, on the server, every fixture id the write references.
   - It restores the real host only when all of them carry this run's identity.
   - On top of that, writes need a folder-level check from the last 30 minutes, and every
     `DELETE` on a live fixture also needs a per-record check from the last 120 seconds.
5. **Dependency chains.** Requests that depend on earlier steps form a chain (15 chains in
   total). After a failed or skipped step, the rest of that chain is skipped instead of producing
   false failures.
6. **Bursts are guarded twice.** The rate-limit burst scripts check `allow_rate_limit_tests`
   themselves, so a copied request can't fire them.
7. **Missing state skips.** A request whose runtime ids are empty is skipped rather than sent with
   an empty id.
8. **Unsupported clients run nothing.**
   - Without `pm.execution.skipRequest()`, the guard rewrites the URL to
     `http://blocked-by-safety-guard.invalid/`, removes `Authorization` and throws, for **every**
     request.
   - The first request of every run is a **canary** that the guard must always skip. If its test
     ever runs against a real response, it fails with "SAFETY GUARD BROKEN" — stop the run.
     With Newman, use `--bail` so this stops everything.

**Supported clients.** You need a client that implements `pm.execution.skipRequest()` in
collection-level pre-request scripts: current Postman app releases and the Newman 6 line. Check
your exact version's changelog. The canary is the real proof on your machine. The guard and its
checks only exist inside Postman / Newman: code snippets exported from Postman, or requests copied
into other tools, bypass it.

| Tag | Runs only when (active environment) | What it does |
|---|---|---|
| *(none)* | always | Read-only GET |
| `[CANARY]` | never (`allow_guard_canary` exists nowhere) | Proves the guard is enforced |
| `[SETUP]` | always (local) | Admin login: **revokes other sessions** |
| `[SAFE]` | always (local) | Registered non-GET requests that cannot write: validation-only auth checks, missing-token 401, 405 |
| `[FIXTURE]` | `allow_fixture_writes` | Starts a fixture run; creates, updates, verifies this run's fixtures |
| `[DESTRUCTIVE]` | + `allow_destructive` | Soft delete, restore, force delete and image delete, on verified fixtures only |
| `[NOTIFY]` | + `allow_notification_events` | Featured and verification changes. These create **immutable** notification rows and an FCM push when FCM is enabled |
| `[CATALOG-GEN]` | + `allow_catalog_generation` | Catalog products, POST and download on the fixture supplier. **Spends Cloudflare budget** when the catalog is enabled |
| `[MANUAL-UPLOAD]` | + `allow_manual_uploads` | Uploads over 2 MB using a locally generated file |
| `[CLEANUP]` | `allow_fixture_writes` | Force-deletes this run's verified fixtures; reports leftovers |
| `[PLATFORM]` | `allow_platform_writes` | Singleton content: invalid payloads (422), or re-saving the captured snapshot |
| `[PLATFORM-IMAGE]` | + `allow_platform_image_writes` | Replaces About / Hero images. **Irreversible** |
| `[OTP]` | `allow_otp_flows` | Real OTP mails. Changes and reverts password, e-mail and phone; revokes tokens |
| `[SESSION]` | `allow_session_rotation` | Refresh rotation, replay, password re-save, re-login, logout |
| `[RATE-LIMIT]` | `allow_rate_limit_tests` | Bursts until 429. **Locks the IP** for that limiter for about 60 s |

### Fixture ownership

Fixtures are never identified by a stored id, a base URL or the generic `PM-` prefix alone.

1. **New identity per run.** Folder 00 starts every run by clearing all runtime state kept from
   earlier runs: fixture ids, ownership markers, chains, cursors. Folder 10 then:
   - clears the fixture state again;
   - creates a unique **run prefix** of `PM-` plus 10 random characters (`fx_prefix`);
   - records the start time;
   - binds the run to the active environment's name and `base_url`.

   A fixture id is stored only from a 201 response whose name (or FAQ question) carries the new
   prefix.
2. **Folder-level check.** Folders 11, 12, 13, 14 and 90 begin with "verify fixture ownership on
   the server". It first clears the `fx_verified` marker. It then reads every live fixture back
   from the server and requires:
   - the run prefix in the name, and in the manager for the supplier or the question for the FAQ;
   - for categories and the supplier, a `created_at` within this run;
   - consistent relations: the Child's parent is Parent A, and products belong to the fixture
     supplier, whose name also carries the prefix.

   Only if everything matches does it set `fx_verified`. That marker is bound to the prefix,
   `base_url` and environment name, and lasts 30 minutes.
3. **Per-record check before every DELETE.** Right before a delete, a "verify ownership of …"
   request re-reads that record (for an image, the image's product) and sets `own_<var>`, valid
   for 120 seconds and only for that id, prefix, `base_url` and environment.
   - When identity can't be verified, the marker isn't set and the delete is skipped (fail closed).
   - **Cleanup never deletes an unverified record.**
4. **Per-write gate in the guard.** Steps 2–3 make runs readable. The binding check happens inside
   the guard on **every** fixture write, including single sends and folders picked by hand. It
   re-reads each referenced fixture with the same identity rules:
   - an active record, or one found by the run prefix in the trash for restores;
   - images must belong to the verified fixture product;
   - force-deleted ids must be absent, active **and** trashed (`delete-impact` 404).

   Until all checks pass, the request is held on `http://ownership-check-pending.invalid`. A stale
   id, another database behind the same `base_url` or an unknown fixture variable therefore can't
   write. Creating the very first fixtures of a run has nothing to check against yet. Every later
   write also re-checks an existing anchor fixture.
5. **Negative writes on unknown ids** are of two kinds:
   - requests with an invalid body, which could not write even if the id existed;
   - requests using ids that this run has just force-deleted.
6. **Leftovers.** Folder 90 ends with read-only checks that nothing with this run's prefix
   remains. It also reports, without deleting, records carrying the prefixes of earlier
   unfinished runs (`fx_prefix_history`). Remove those by hand on the disposable database after
   checking them.

**Single active session.** Each login (folders 00, 20 and 91) revokes every other token of the
Admin, so a dashboard logged in as the same Admin is signed out. Refresh is single-use and rotates
the pair. Password, e-mail and phone changes, password reset and logout revoke everything. Normal
runs avoid all of these except the setup login; they live only in the opt-in folders 20 and 91,
which log in again where needed. Folder 91 ends logged out.

**Tokens on disk.** The tokens are secret-type environment variables, written by the scripts as
*current values*. Never run Newman with `--export-environment` or `--export-collection` into the
repository: the exported files would contain live tokens and run state. In the Postman app, keep
current values local and don't share or "persist" them.

## Variables

The environment holds configuration and secrets. The collection holds runtime state, empty in the
file, plus two constants. `verify.php` checks that every `{{variable}}` is declared or set by a
script.

| Variable | Type | Default | Meaning |
|---|---|---|---|
| `base_url` | default | `http://127.0.0.1:8001/api/v1` | API root, without a trailing slash |
| `admin_identifier`, `admin_password` | **secret** | empty | The seeded test Admin's e-mail or phone, and password. Set them in the app's *current value* or with `--env-var`; never commit them |
| `access_token`, `refresh_token` | **secret** | empty | Written by login and refresh |
| `allow_*` (10 flags) | default | `false` | Opt-in switches; see the tag table |
| `public_delay_ms` | default | `550` | Pause before each public request (see below) |
| `public_rate_limit_per_minute` | default | `120` | Must match the server's `PUBLIC_API_RATE_LIMIT_PER_MINUTE`; used by the burst test |
| `catalog_enabled_expected` | default | `false` | `true` only when the server has `CATALOG_ENABLED=true` **and** a configured renderer |
| `admin_email`, `admin_phone` | **secret** | empty | Folder 20 only: the Admin's current e-mail and phone, used to revert changes |
| `new_email`, `new_phone` | default | `.invalid` / fake placeholder | Folder 20 only: temporary change targets |
| `otp` | **secret** | empty | Folder 20 only: paste each code from the mail log here |
| `missing_id` (collection) | constant | `999999999` | An id no record has (404 reads; writes with an invalid body) |
| `crafted_cursor` (collection) | constant | base64url `{"foo":1,"_pointsToNextItems":true}` | A decodable cursor that matches no ordering → `INVALID_CURSOR` on every collection |

The guard also sets boundary strings for each request: `str_<field>_max` and `str_<field>_over`.
They are built from `GET /admin/validation-limits`, falling back to the config defaults, and are
counted in code points as the backend counts them. The run prefix is 13 characters, so a content
limit below 14 would break the name-based ownership check; it then fails closed.

## Runner pacing and rate limits

- The 20 public routes share one budget of **120 requests per minute per IP**. Folder 02 alone
  sends about 160 public requests. The guard therefore waits `public_delay_ms` (550 ms) before
  each public request, which keeps a full run below the budget. Increase it if other traffic
  shares the IP. Do not raise the application limit to make tests pass.
- Newman users can use `--delay-request <ms>` instead and set `public_delay_ms=0`.
- **A delay does not help against the auth throttles or OTP rules.** These are per-IP or
  per-identifier counters, not pacing:
  - login 5, forgot-password 3, verify-otp 5 and reset-password 5 per minute;
  - the OTP cooldown of 120 s;
  - a maximum of 5 wrong OTP attempts.

  The safe auth folder (01) stays within them: login 3× including setup, forgot-password 1×,
  verify-otp 2×, reset-password 2×. Don't re-run it within a minute.
- Intentional 429 tests are isolated in folder 92 (`[RATE-LIMIT]`). Run them one at a time and
  last. The public burst blocks every public read, and the login burst locks the Admin login, for
  about a minute.
- Admin routes are not throttled, so there is nothing to test there.

## Count checks that cannot flake

- **Statistics vs. listing totals.** If they're equal, the test passes. If they differ, the
  statistics are re-read: a changed value means the data moved meanwhile, which is logged as
  inconclusive; an unchanged value is a real failure.
- **`new-count?after_id=0` vs. the feed `total_count`.** The same pattern: on a difference the feed
  is re-read, and the comparison counts only if `total_count` and `latest_id` didn't change.
- **`after_id = latest_id`.** `new_count` must be 0 while `latest_id` is unchanged; if a
  publication happened meanwhile, it must be at most `latest_id − after_id`.

## How to run

### Postman app

1. Import the collection and `environments/local.postman_environment.json`, then **select the
   environment**. Nothing runs without an active environment.
2. Set the current values of `admin_identifier` and `admin_password`.
3. Under *Settings → General → Working directory*, choose the `postman/` folder of this repository.
   Upload requests reference `fixtures/...` relative to it.
4. Run the collection. The canary should show as skipped. Tagged requests stay skipped until you
   set their flag's current value to `true`. Set it back to `false` afterwards; current values
   persist.
5. Don't edit generated requests. An edited non-GET request is refused by design. Change the
   generator and rebuild instead.

### Newman (from the repository root)

```bash
# Safe default: read-only + the Admin login. --bail stops the run if the canary fails.
newman run postman/mr-ashraf-api.postman_collection.json --bail \
  -e postman/environments/local.postman_environment.json --working-dir postman \
  --env-var "admin_identifier=$MRA_ADMIN_IDENTIFIER" --env-var "admin_password=$MRA_ADMIN_PASSWORD"

# Disposable, identity-checked test database only: fixtures, validation, images, lifecycle,
# notifications, cleanup:
#   ...same command... --env-var allow_fixture_writes=true --env-var allow_destructive=true \
#   --env-var allow_notification_events=true

# One opt-in folder at a time (examples). Folder 00 must run first in the same invocation
# (login, limits, run reset):
#   --folder "00 Setup & preflight" --folder "21 OPT-IN — Platform content" --env-var allow_platform_writes=true
#   --folder "00 Setup & preflight" --folder "91 Session rotation & logout" --env-var allow_session_rotation=true
#   --folder "00 Setup & preflight" --folder "92 MANUAL — Rate limits"      --env-var allow_rate_limit_tests=true
```

- Keep the credentials in shell variables, never on a committed line. Never add
  `--export-environment` or `--export-collection`.
- Runtime variables only resolve inside one run. Folders 11–14 and 90 need folder 10 in the same
  run, and folder 10 needs folder 00.
- Folder 20 is manual: send it request by request in the app.

## Test database (prerequisite — needs separate approval)

**Nothing below has been run.** Never run the collection's opt-in folders against the XAMPP
database, any shared database or Hostinger.

**Never assume a database is disposable because of its name.** Confirm its identity first, and
**stop** whenever the identity is uncertain.

### Recommended for full integration runs: isolated MariaDB 11.8.9

Production runs on MariaDB 11.8.9. SQLite does not reproduce:
- READ-COMMITTED isolation and `lockForUpdate`;
- the notification `type` CHECK;
- MariaDB's casting of non-numeric ids;
- collation-based LIKE for Arabic search;
- time-zone handling;
- the catalog worker's leases and locks.

1. Use a dedicated MariaDB 11.8.9 instance or scratch data directory:
   - on its own port, never 3306 or 13307;
   - bound to `127.0.0.1`;
   - with a database and a user created only for this, and grants only on that database;
   - with `transaction_isolation = READ-COMMITTED` and `innodb_snapshot_isolation = ON`, as on
     Hostinger (see `docs/deployment.md` → Platform requirements).
2. Before any migration, confirm the identity on the exact connection Laravel will use:
   ```sql
   SELECT @@version, @@port, @@datadir, DATABASE(), CURRENT_USER(), @@transaction_isolation;
   SHOW GRANTS FOR CURRENT_USER();
   ```
   - The version must be `11.8.9-MariaDB`.
   - The port, datadir, database and user must be exactly the scratch ones.
   - The isolation must be `READ-COMMITTED`.
   - The grants must cover that database only.
   - The database must contain no tables you didn't create.

   This mirrors the checks of `Tests\Support\MariaDbGate`. If any value differs or you're not
   sure, stop.
3. Then follow the shared steps below with `DB_CONNECTION=mariadb` and the scratch
   host, port, database and user. Do **not** set `DB_TIMEZONE` before the migrations; see
   `docs/deployment.md`.

### Optional lightweight smoke target: SQLite

A file such as `database/postman.sqlite`. It's good enough for the read-only and basic fixture
folders. It is not proof of MariaDB behavior.

### Shared steps

1. Create `.env.postman` in the repository root from `.env.example`. Laravel loads it instead of
   `.env` when `APP_ENV=postman` or `--env=postman` is given.
   - **It is not covered by `.gitignore`.** Add `.env.postman` to `.git/info/exclude`, which is
     local-only and not committed.
   - Settings:
     - `APP_ENV=postman`, `APP_KEY` (run `php artisan key:generate --env=postman`),
       `APP_URL=http://127.0.0.1:8001`;
     - `DB_*` for the chosen target;
     - `MAIL_MAILER=log`, `QUEUE_CONNECTION=sync`;
     - `FCM_ENABLED=false`, `CATALOG_ENABLED=false` (turn it on only for folder 14),
       `ORPHAN_CLEANUP_ENABLED=false`;
     - `ADMIN_SEED_EMAIL` / `ADMIN_SEED_PHONE` / `ADMIN_SEED_PASSWORD`: test values of your own,
       password at least 8 characters, never your real credentials.
2. **Cached configuration.** If `bootstrap/cache/config.php` exists, Laravel ignores
   `.env.postman` and `--env=postman`. A migration would then hit the cached database, probably
   your normal one. **Stop and report** instead of clearing caches on your own.
3. Confirm the target:
   - `php artisan config:show database.default --env=postman`;
   - `php artisan config:show database.connections.<driver> --env=postman`;
   - for MariaDB, also `php artisan db:show --env=postman`, together with the SQL identity check
     above.

   They must show exactly the scratch database. Anything else: stop.
4. `php artisan migrate:fresh --seed --env=postman`. This creates the Admin, the governorates and
   the platform rows.
5. `php artisan storage:link` if `public/storage` is missing.
6. Serve on a free port (not 3306 / 13307): `APP_ENV=postman php artisan serve --host=127.0.0.1
   --port=8001`. On PowerShell, set `$env:APP_ENV='postman'` first.
7. Optionally, run `php artisan notifications:sync` or `php artisan catalogs:generate` by hand
   with `--env=postman` for the scheduler-dependent paths. Never enable a cron for this.
8. To reset, repeat the identity check, then step 4.

## Oversized upload (MANUAL-UPLOAD)

A file over 2048 KB is not committed. Generate it locally as a valid JPEG with 2.1 MB of trailing
padding. It is ignored by `fixtures/.gitignore`:

```bash
php -r '$j = file_get_contents("postman/fixtures/valid.jpg"); file_put_contents("postman/fixtures/local-oversized.jpg", $j . str_repeat("\0", 2200 * 1024));'
```

Then set `allow_manual_uploads=true`. The server's `upload_max_filesize` must be at least 3M (see
`docs/deployment.md`). Otherwise PHP rejects the file before Laravel, and you get a different
error. Delete the file afterwards.

## What each folder covers

| Folder | Default | Scenarios |
|---|---|---|
| 00 Setup & preflight | runs | Canary (always skipped), run reset, login and token storage, `me`, validation limits, governorates, discovery of public ids |
| 01 Auth — safe checks | runs | Missing fields, wrong credentials (no enumeration), malformed tokens, access vs. refresh ability (401 / 403), OTP and password validation, wrong current password. No OTP is ever sent |
| 02 Public — read-only | runs | All 20 public routes. Envelope and shape: `data` is always an array, `meta.count` / `total_count`, no FK fields, public-only fields. Limits 0 / 1 / 16 / 17, search 100 / 101, arrays 50 / 51, booleans `1`/`0` vs `"true"`, include validation. Price ranges (OR), `new` / `featured` / `verified`, Parent→Child expansion. Cursor traversal, `featured_reference_time` reuse, `links.next`, `INVALID_CURSOR` with recovery, undecodable cursor, `paginate=0`. Statistics vs. listings and notification counts (non-flaky); 404 / 405, invalid bearer ignored, injection-shaped input |
| 03 Catalog — read-only | runs | Eligibility and status with `Cache-Control: private, no-store`, feature-off states, unknown and non-numeric supplier |
| 04 Admin — read-only | runs | Dashboard, trash counts, platform reads, admin indexes and trash lists with `total_trashed`, admin-only fields, the admin specification shape, `INVALID_CURSOR`, the admin search cursor that is deliberately not detected, 404s |
| 10 Fixture setup | opt-in | Fresh run identity (stale `fx_*` / `own_*` / `chain_*` copies in the environment or globals are removed so they cannot shadow this run's ids); a governorate for folder 11; 2 Parents, a Child, a supplier, 2 products, a hidden FAQ; ids saved only when the server echoes the prefix; public eligibility checked |
| 11 Fixture validation & updates | opt-in | Required fields, names at the limit and one over, the phone rule, image MIME by content, Parent / Child image and catalog-cover rules, two-level and self-parent 409s, `_method=PATCH` multipart replacement, `null` vs. omitted, delivery and Featured date rules, the optional delivery-days chain on product 1 (0–0 / null = unspecified served as `{0, 0}`, omitted days kept, one-sided or inverted effective range 422, 0–3 kept, off → `period: null`, back on without days → `{0, 0}`; Admin and Public reads; ends with delivery off as before), the optional-price chain on product 1 (price 0 accepted: Admin returns 0, Public omits the key; null clears it: Admin returns null, Public omits the key; Admin lists always carry price, price_ranges never returns it, meta total_count vs filterable_count, an omitted price stays, -1 still 422, ends back on 1500), derived supplier categories, delete-impact, empty / hidden categories 404 publicly |
| 12 Product images | opt-in | Add up to 7 (the 8th is a 422), set and re-set primary, change-primary (same row, new file), primary / only-image delete guards, another product's image → 404 |
| 13 Lifecycle | opt-in | Hide / show with `blocking_dependencies` 409, PATCH `is_visible` vs. `/show`, cascades. Cases A, B and C of the category trash, restore 409s, supplier cascade and restore, force delete of an **active** record, 404 after force delete. Featured now / past / future / cleared, cancel (idempotent, 422s), verify / unverify, and their effect on the feed and `new-count` |
| 14 Catalog — fixtures | partly opt-in | Not eligible (< 8 products), POST and download while not eligible. With `[CATALOG-GEN]`: reach 8 products, then queued / coalesced POST, polling, PDF headers, and the content-changed check |
| 20 MANUAL — OTP | opt-in, manual | Forgot / verify / reset, cooldown 429, wrong code, single-use grant, change e-mail and phone with revert, verify without a pending change |
| 21 OPT-IN — Platform | opt-in | About year bounds, Hero lengths and null, contact / link validation, snapshot re-save; image replacement (second flag) |
| 90 Fixture cleanup | opt-in | Verified force deletes, then 404s on every lifecycle route with the deleted ids, and the leftover report |
| 91 Session rotation | opt-in | Rotation, revoked old pair, replay → 401, password re-save revokes, second login revokes the first, logout revokes both |
| 92 MANUAL — Rate limits | opt-in | Public budget, catalog eligibility and status limits (with `Retry-After`), and login / forgot / verify / reset throttles (429 without `Retry-After`) |

**What each response is checked for:**
- Every request asserts more than its status code.
- Every response also passes collection-level checks:
  - the envelope: `success` matches the status, `message` is a string, `errors` or `data` is present;
  - the JSON content type, except for a 200 catalog PDF;
  - no 5xx;
  - no leak of a stack trace, SQL or file path.
- Exact Arabic messages are asserted only where the code fixes them:
  - the handler's 401 / 403 / 404 / 405 / 422 texts;
  - the catalog, category and supplier "unavailable" messages;
  - the OTP and restore conflicts, and the success messages of the session steps.

## Not reliably testable in Postman

- **Concurrency** (parallel refresh, simultaneous catalog requests, lock contention). Postman runs
  requests in sequence; these are covered by the PHPUnit / MariaDB suites. Single-use refresh and
  coalesced catalog requests are tested sequentially.
- **FCM delivery.** The API has no push endpoint. Pushes are sent by `notifications:push` and
  verified on a test device. Keep `FCM_ENABLED=false` for these runs.
- **Scheduler-dependent publication** (a future Featured start, a subject shown again later) needs
  `notifications:sync`. Catalog generation needs `catalogs:generate` and a Cloudflare token.
- **Time-based expiry**: the OTP after 5 minutes, the grant after 10 minutes, the access token after
  2 hours, the "New" window of 72 hours.
- **413** (body over `post_max_size`) depends on the server configuration.
- **Unreachable paths:**
  - change-primary with no primary image (404). A product always has exactly one primary.
  - an e-mail or phone used by another account. V1 has a single Admin.
- **Legacy over-limit values** (an unchanged stored value passes on update). The API cannot create
  them.
- **Cursor drift when data changes between pages.** It is documented as not detected, and the
  assertions don't depend on it.

## Known limitations of the safety model

- **The guard only exists in Postman / Newman.** Exported code snippets, or requests copied into
  other tools, are not protected.
- **Inherited auth.** The signature assumes that `pm.request.auth` is empty for requests that
  inherit the collection auth. If a client reports the inherited bearer instead, those registered
  requests stop matching. Non-GET ones are then refused (fail closed) and show as skipped.
- **Deliberate tampering is out of scope.** Someone who edits a request *and* the guard script,
  or sets the markers by hand, can bypass it. The design prevents accidents, not intent.
- **Single manual sends** of fixture writes rely on a folder-level ownership check from the last
  30 minutes; deletes always need one from the last 120 seconds.

## Runtime verification (2026-10-22)

Run with Newman 6.2.1 against the local API (`php -S 127.0.0.1:8001`) on an isolated MariaDB
11.8.9 scratch database. Its identity was checked first (version, port, datadir, database, user,
scoped grants, READ-COMMITTED). The database was reset and seeded, and given a small sample
catalog created through the admin API. Mail went to the `log` mailer; FCM and the catalog were off.

- All 611 requests (the collection at that date) and all 96 routes were executed and passed. The requests added afterwards (Admin `verified` filter, Admin search cursor, optional / removable Supplier catalog cover, Category without catalog cover) have passed the static checks only, not yet a runtime run. Including:
  - the default pass;
  - every write group, with fixtures fully cleaned up;
  - the OTP folder, driven in one run with codes read from the log mailer;
  - the rate-limit folder.
- The canary was never sent (`pm.execution.skipRequest()` works in Newman 6.2.1).
- The run found that the four auth throttles shared one counter per IP. They are now independent
  named limiters, and the rate-limit folder shows it: after the login burst, forgot-password
  still accepts its own 3 requests.
- Not runtime-verified: real catalog rendering (Cloudflare), real FCM delivery,
  scheduler-driven publication, time-based expiry, and Hostinger networking.

## Verification

```bash
php postman/generator/build.php                     # regenerate after changing the generator
php postman/generator/verify.php --rebuild-check    # static checks; exit code 0 = all pass
```

`verify.php` checks:
- JSON syntax and the v2.1 collection structure (required members, method / body / auth / event
  enums, unique names);
- coverage of the 96 routes from `php artisan route:list --json`;
- that every `{{variable}}` is declared or set by a script;
- the fixture files and their MIME types;
- the `noauth` / bearer inheritance, and all flags `false` in both environments;
- no tokens, real e-mails, phone numbers or keys;
- the syntax of every script (with Node);
- that every request is in the guard's registry with the tag its name shows;
- that the guard's JavaScript signature equals the PHP one for all 610 registered requests (with
  Node and SDK stand-ins);
- the ownership-check placement (folders 11 / 12 / 13 / 14 / 90, and before every live-fixture
  DELETE), the canary, the catalog route rules, the chains (one start each) and the flag source;
- a default-run simulation;
- assertion depth;
- with `--rebuild-check`, that a fresh build is byte-identical to the committed files.

It does not replace a live run.
