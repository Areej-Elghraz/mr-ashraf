# Real localhost HTTP verification

The collection is executed by Newman against PHP's built-in localhost server and a new, uniquely named SQLite file under `storage/framework/testing/auth-v2-http-*`. The existing `mr_ashraf_auth_v2_test` database is never selected. The runner copies the configured Admin seed account into the disposable database; credentials remain in memory and are not exported.

## Artifacts

- Collection: `postman/mr-ashraf-auth-v2-frontend-safe.postman_collection.json`
- Non-secret local environment: `postman/environments/auth-v2-local.postman_environment.json`
- Consolidated request results: `postman/docs/auth-v2-frontend/HTTP-EXECUTION-SUMMARY.json`
- Local disposable server identity: `postman/docs/auth-v2-frontend/http-local-server.json` (generated locally, ignored by Git)

Per-run `http-*-execution.json` reports and `http-execution-latest.json` are also local-only: they contain private run-directory metadata. The sanitized collection and consolidated summary are the published evidence. The committed environment uses loopback port 8000 as a template; use the actual local server port, or let `serve` regenerate it. Credentials and runtime authentication state remain blank in exports.

All response examples labelled **HTTP verified** come from actual localhost execution and are sanitized. Authentication credentials, OTP codes, tokens, CSRF values, and Set-Cookie headers are excluded. An explicitly labelled schema is not an HTTP capture. The publisher distinguishes executed requests from skipped requests and reports each scenario's final result separately from earlier cooldown attempts.

## Reproduce without manual Postman testing

The local runner requires Newman under `storage/framework/testing/authv2-tools/node_modules/newman`. It is a testing tool, not an application dependency.

```text
node postman/generator/execute_auth_v2.cjs batch
node postman/generator/execute_auth_v2.cjs sessions
node postman/generator/execute_auth_v2.cjs bearer
node postman/generator/execute_auth_v2.cjs recovery
node postman/generator/execute_auth_v2.cjs profiles
node postman/generator/execute_auth_v2.cjs security
node postman/generator/execute_auth_v2.cjs rates
node postman/generator/execute_auth_v2.cjs expiry
node postman/generator/execute_auth_v2.cjs unsafe
node postman/generator/execute_auth_v2.cjs lockout
node postman/generator/execute_auth_v2.cjs targeted
node postman/generator/publish_http_examples.cjs
node postman/generator/verify_auth_v2.cjs
```

Each run gets a different disposable database. The runner supplies configured credentials, captures fake mail privately, associates login codes with their devices, creates fixture prerequisites, and preserves session/CSRF state. Unexpected success-flow cooldowns are respected before one retry; the original failed attempt remains in the run report. No guard flags are fabricated to bypass failed ownership or broken chains.

`batch` executes the reusable React Admin section with the real collection scripts, including public discovery, fixture creation, verification, uploads, lifecycle operations, platform edits, and cleanup. It distinguishes primary HTTP requests from helper ownership checks so a helper response cannot overwrite an example or count as the main request.

Confirmed collection fixes include resolved-URL session detection, public discovery prerequisites, preserving the governorate reference when starting fixtures, and distinguishing a repeated image DELETE from the first DELETE. The latter verifies an owned product and an absent image, with fresh ownership markers still required; it does not disable destructive guards. `targeted` rechecks the delivery/image workflow after those fixes.

`serve` provisions a fresh disposable database, starts a persistent loopback server, and writes its non-secret Postman environment. Credentials in that environment deliberately remain blank. The executable runner does not require filling exported credentials or manually running Postman. The JSON server identity records the exact process/port for later cleanup.

## Scope and limits

- Mail is locally faked. Password and OTP verification still run through the actual API; no real emails are sent.
- FCM is disabled; feed/notification database behavior is tested, external push delivery is not.
- External HTTP and storage are disabled. Catalog unavailable/status/download error paths are tested; a real remote-rendered PDF is not claimed.
- `expiry` uses a one-minute idle timeout in its disposable process and waits for real expiration.
- `unsafe` switches only the isolated process to an unsafe production-policy profile and verifies the 503 fail-closed response. No production server is accessed.
- `lockout` primes failed passwords using simulated client IPs in the test-only router, then requires the real API to return `LOGIN_LOCKED`. This verifies the account budget across IPs without disabling the route limiter.
- SQLite HTTP verification does not establish MariaDB concurrency, browser SameSite enforcement, or real external-service delivery.

For optional interactive use, import the collection and generated environment, then use **React Admin Session → Login once**. The Dashboard uses cookies; public Website/Flutter requests have No Auth. Keep destructive opt-ins disabled outside the runner's verified disposable environment.
