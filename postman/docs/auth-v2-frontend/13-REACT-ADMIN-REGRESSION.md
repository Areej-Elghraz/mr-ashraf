# React Admin session and API regression

Import `postman/mr-ashraf-auth-v2-frontend-safe.postman_collection.json` using a current Postman client supporting `pm.execution.skipRequest()`. All 107 registered routes have examples: 23 authentication, 60 Admin, 24 public. Coverage is not a claim that every request has passed.

React Dashboard authenticates with session cookies and email OTP. React Website and current Flutter use public APIs without login. Bearer scenarios remain separate backend compatibility tests.

## Login once

Select a LOCAL environment. Set current values manually: `base_url` ending in `/api/v1`, `spa_origin` matching the exact configured scheme/host/port (no trailing slash), `admin_identifier`, `admin_password`, and `allow_spa_login=true`. Keep other `allow_*` flags false. No environment files are generated or changed.

Under **React Admin Session → Login once**, send individually:

1. **CSRF bootstrap**: expect 200; guest cookie and JSON `data.csrf_token` are saved.
2. **Password login**: expect 200 with `otp_required`; not authenticated yet.
3. Enter the emailed six-digit code in environment `login_otp`, then send **Verify email OTP**. Expect 200 and `data.user`. The used OTP variable is cleared on success.
4. **Check authenticated session**: expect 200.

Then use the Admin reference/read requests or fixture workflows without logging in again. Shared scripts use **No Auth**, remove Authorization, send the session Cookie and exact Origin, and attach the latest `X-CSRF-TOKEN` on writes. Responses save rotated cookies and CSRF tokens. Runtime state is bound to base URL, environment, and Origin. Changing these requires login again.

The cookie jar is disabled to isolate the reusable session from public/security scenarios. Browser React code instead uses browser-managed HttpOnly cookies with `credentials: "include"`; it must not construct or read the Cookie header. Send the JSON CSRF token in `X-CSRF-TOKEN`.

Public folders use No Auth and omit Authorization, Cookie, explicit Origin, and CSRF. Website and Flutter require no login. Public detail examples may need IDs captured from earlier public lists. Catalog generation/download repair remains fixture-only opt-in.

## Mutations and cleanup

Use a separate disposable local database for every mutation folder. Localhost alone does not imply disposable data.

- Enable `allow_fixture_writes=true`; run **10 Fixture setup** to create PM-prefixed categories, supplier, products/images, and hidden FAQ. Select files under `postman/fixtures` for uploads.
- Follow folder prerequisites and ownership verification requests. Server-side names/timestamps/relationships must identify this run's fixtures. DELETE needs a fresh ownership marker.
- Enable `allow_destructive`, `allow_notification_events`, `allow_catalog_generation`, and `allow_manual_uploads` only for the corresponding reviewed scenarios. Notification scenarios can send pushes on a real server; leave them disabled unless captured/disabled there.
- **21 OPT-IN — Platform content** modifies existing singleton/fixed configuration. It needs `allow_platform_writes` and sometimes `allow_platform_image_writes`; use a disposable database and disposable uploads only.
- Run **90 Fixture cleanup** before logout with fixture opt-in still enabled. Only owned fixtures are removed; inspect reported leftovers.
- Set `allow_session_rotation=true`, send **Logout current Admin session**, then **Verify logout**. Expect 200 then 401. Other devices are unaffected.

Do not blindly run the entire collection. Existing negative, multi-device, and Bearer scenarios are preserved and may reset state/revoke credentials; re-login afterward. Guard skips are not passing HTTP tests. Never export populated credentials/cookies/tokens.

## Errors

- 419: bootstrap CSRF and deliberately retry once; do not automatically replay mutations.
- 401 session expiry/revocation: restart password and email OTP login.
- 429: respect JSON `errors.retry_after_seconds`; `Retry-After` is also preserved.
- Optional Bearer expired challenge verification/resend: 401 `LOGIN_CHALLENGE_INVALID`, requiring fresh password login. Valid resends retain cooldown and resend caps.

## Verification tools

`node postman/generator/extend_auth_v2.cjs` rebuilds the reusable section from preserved business examples without Laravel bootstrap or network requests. It leaves the legacy collection unchanged.

`node postman/generator/verify_auth_v2.cjs` checks script syntax, safety identities, session/public handling, and route coverage using `artisan route:list`; no HTTP requests.

`node tests/Fixtures/run-auth-v2-regression.cjs --preflight` verifies SQLite `:memory:` and isolated storage. Pass explicit test paths to run focused tests. A synthetic process-only key leaves the configured APP_KEY untouched. Mail/cache use arrays, queue is synchronous, external credentials are disabled, and stray Laravel HTTP calls are blocked. SQLite does not prove MariaDB concurrency or migration-upgrade behavior.
