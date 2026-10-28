# Auth V2 isolated integration execution report

Date: 2026-10-28. Status: **ISOLATED INTEGRATION VERIFIED; STOPPED BEFORE ORIGINAL/PRODUCTION INTEGRATION**.

Workspace: E:/labs/mr-ashraf-auth-v2-integration. Branch: integration/auth-v2. HEAD remains ebaa2ff9e598c002aa165499a3b4411000dbcc2c; no commits were made.

## 1. Outcome and boundaries

Authentication V2 has been curated into an independent checkout of original main. The four reviewed Auth V2 migrations are byte-identical to the lab. A genuine integration defect required one additional forward migration: the challenge table must follow the original project's UTC DATETIME invariant. **The final migration total is 45, not the audit's 44: 40 original + four reviewed Auth V2 + one remediation.**

No original or lab working files, untracked assets, credentials or Git state were modified. Original local migration history was confirmed using a READ ONLY transaction: 40 migrations, no Auth V2 applied. Hostinger was not accessed. No deployment, push, merge, real token revocation, real OTP/mail/FCM send or destructive operation on an existing project/database occurred.

No .env, APP_KEY, database credentials or runtime storage was copied. A new test-only APP_KEY and credentials were generated privately. Dependencies were copied as independent files, with matching manifests/lock; no junction/shared vendor or Git object alternate is used. The integration remote's push URL is DISABLED. The temporary integration-owned MariaDB process was gracefully stopped after verification; all scratch databases were retained on disk and all existing servers were left untouched.

## 2. Gate summary

| Gate | Result |
| --- | --- |
| Source working trees / Git preservation | PASS; hash/status manifest in .integration/source-preservation.json |
| Independent checkout | PASS; own .git directory/objects; no alternates; no source .env/runtime storage copied |
| Original FCM behavior/topic | PASS; mr_ashraf_updates preserved; NotificationPushTest and original FCM handoff unchanged |
| PHP syntax | PASS: 435 files; see .integration/final-static.json |
| Route preservation | PASS: 96 original API routes retained; 107 final API routes; 23 Auth routes; no changed original controller actions |
| Fresh final schema | PASS — 2 tests; 15 assertions, Skipped: 1. (one test intentionally skips the other database scenario) |
| Populated upgrade | PASS — 2 tests; 35 assertions, Skipped: 1. (one test intentionally skips the other database scenario) |
| Focused remediation / OTP races / FCM | PASS — 52 tests; 545 assertions |
| Full MariaDB regression | PASS — 1342 tests; 19019 assertions, Skipped: 22. |
| Full SQLite regression | PASS — 1342 tests; 18911 assertions, Skipped: 33. |
| Safety Guard / cooldown offline simulation | PASS: 7 scenarios, 0 errors; 160 scripts x four mock response shapes; unchanged safe Collection (flow/crash simulation, not live response validation) |
| Live Postman 09.04 recapture | NOT TESTED; retained captured HTTP 200 vs scenario's expected 401 |
| Real browser HTTPS/cookies/CORS, real mail delivery, React/Flutter app builds | NOT TESTED; require separate integration environments and authorization |
| Production configuration/schema/deployment | NOT TESTED; no Hostinger access |

## 3. Baseline and three-way integration

Original main: ebaa2ff9e598c002aa165499a3b4411000dbcc2c. Lab HEAD/common base: 9b6c8aae49736b1a58dc21e6f2b9c1246c889a94. Original is one commit ahead of that base. Auth V2 existed as lab working-tree changes, including untracked required files; a normal branch merge would not transfer it.

Original baseline had 0 tracked modifications and 18 untracked files; lab had 38 tracked modifications and 101 untracked files including its completed audit report. Neither source's untracked files were treated as disposable. The 14 original catalog-template assets were copied as ordinary independent files into the checkout; archives and the scratch-named original file remain untouched in their source and were not imported as release content.

Three-way comparison used git merge-file on integration-owned temporary copies, against the common base:

| File | Decision |
| --- | --- |
| .env.example | Combine Auth/session/mail template keys with original newer FCM entries; no live environment copied |
| config/mr_ashraf.php | Add Auth policy blocks while preserving original FCM topic/configuration and all existing business policy |
| docs/deployment/hostinger-production-runbook.md | Add Auth production safeguards and retain original newer FCM runbook content |

All three merged without conflicts. Other shared Auth files were unchanged in original relative to the common base and received the reviewed Auth additions. The original-newer notification/deployment/Flutter documents and NotificationPushTest were retained instead of taking the stale lab copies. Existing provider bindings, catalog/supplier/notification implementations and public/admin business route actions were preserved.

Private raw Postman exports, canonical/private backups, lab .env files, local OTP reader/logs, SQLite databases and staging artifacts were excluded. The byte-identical frontend-safe Collection retains 160 requests and all 164 saved examples. Current API contracts, frontend Markdown/samples and hash/status-only documentation manifests were included. The historical offline report labels its private lab merge inventory as excluded. Historical G25/TOTP implementation and smoke scripts were not imported as active integration work. postman/README.md now points to the current Auth V2 artifact and clearly labels the preserved legacy collection as the original 96-route revision. The copied audit and offline delivery report remain historical evidence; this report supersedes their migration count and verification limitations where explicitly stated.

## 4. Confirmed issues and minimal remediation

### 4.1 Challenge TIMESTAMP integration defect — fixed

Root: database/migrations/2026_10_27_000000_create_admin_login_challenges_table.php uses timestamps(), producing TIMESTAMP created_at/updated_at on MariaDB. The original DateTimeStorageTest::test_no_timestamp_column_remains failed on precisely those two columns. This conflicts with the established UTC DATETIME convention and reintroduces session-timezone-dependent metadata and TIMESTAMP range limits. No OTP authorization bypass was established; expires_at/consumed_at are already DATETIME.

Fix: added database/migrations/2026_10_28_000000_convert_admin_login_challenge_timestamps_to_datetime.php. It converts only those two fields to nullable DATETIME, materializing old TIMESTAMP instants in UTC and restoring the caller's session timezone in finally. SQLite already represents these fields without MariaDB TIMESTAMP conversion, so no change is needed there. The four reviewed migrations remain immutable. down deliberately retains DATETIME rather than reintroducing the defect; schema reversal is not promised.

Focused proof: populated migration test inserts challenge metadata while session timezone is +03:00, applies the forward migration, checks correct UTC values under +00:00/+03:00/-05:00, and verifies caller timezone restoration. Fresh/upgrade tests inspect final column types, PK/FK and indexes. All public Auth request/response contracts remain unchanged.

### 4.2 Governorate fresh-install test isolation — fixed, assertions unchanged

GovernorateArabicNamesTest assumes IDs 1 through 27 for a fresh install. MariaDB does not reset its auto-increment counter after transactional rollback, unlike the test's implicit SQLite assumption. The suite initially observed Cairo id 190. A beforeRefreshingDatabase hook now requests a fresh schema for this migration/seeding test class before opening its normal test transaction. Every original assertion remains intact; no seeder or governorate business behavior changed.

An intermediate attempt using DatabaseMigrations exposed intentional historical down-migration refusal for free-form pieces_count values. That attempt was removed. The final hook retains transactional cleanup and does not run historical down migrations. Intermediate evidence is retained privately; no existing database was involved.

### 4.3 FCM image test harness context — fixed, FCM code/tests unchanged

The original NotificationPushTest negative image scenario explicitly assumes APP_URL=http://localhost. The initial integration launcher used HTTPS and caused an HTTPS image to be correctly included. The launcher now restores the original HTTP test context. The original FCM test is byte-identical, its assertions are unchanged, and newer FCM behavior/topic are preserved. This was a harness issue, not a backend FCM defect.

### 4.4 Added focused regression support

- AuthV2MigrationCompatibilityTest: distinct fresh/upgrade targets; original Admin ID/identity/hash and all non-Auth table contents preserved; auth_epoch=0; final challenge schema/index/FK checked; temporary TOTP columns absent; User morph-alias/class tokens removed and non-User tokens retained; session row/image references preserved; migration histories checked.
- AuthV2OtpConcurrencyTest + auth-v2-otp-worker.php: two committed MariaDB processes must consume a bound fake-mail OTP exactly once; two concurrent wrong-code attempts must both be counted. All worker connections pass MariaDbGate; no real mail or HTTP.
- Tests\TestCase: opt-in integration guard runs before framework refresh traits can write; MariaDB uses the unchanged strict MariaDbGate. A separate opt-in SQLite mode permits only :memory: with testing/uncached configuration, fake mail and absent external credentials. Http::preventStrayRequests protects framework HTTP calls in guarded tests.

## 5. Disposable database isolation and migration results

Dedicated MariaDB 11.8.9 instance: 127.0.0.1:13329; data directory E:/labs/mr-ashraf-auth-v2-integration/.integration/mariadb-data. No service was installed and the existing port-3306 server was not restarted/stopped. Binaries were reused read-only; no old scratch datadir or credentials were reused.

The installer initially granted PUBLIC access to test databases. The unchanged safety gate refused all migrations until those installer-default grants were removed on this NEW instance only. Each test account is scoped to exactly its scratch database and can see only information_schema plus that database. Live checks verify port, bind address, datadir, version, account, database, grants, uncached testing config and absence of external credentials. An initial empty timezone override was removed from the launcher before migration; no application data was written under it.

Final targets: mr_authv2_fresh2_scratch_20261028 (empty-to-45 migration install), mr_authv2_upgrade3_scratch_20261028 (original 40 + four reviewed Auth migrations + UTC forward fix), and mr_authv2_regression_scratch_20261028. Earlier scratch targets were retained, not dropped. Test credentials/runtime metadata are private under ignored .integration; never distribute that directory as release content.

| Schema/data item | Verified result |
| --- | --- |
| Old 40 migration files | Unchanged from original |
| Four reviewed Auth migrations | Byte-identical to lab |
| users | Existing identity and bcrypt hash preserved; auth_epoch initialized 0 |
| admin_login_challenges | 13 columns; nullable UTC DATETIME audit fields; unique(purpose,binding_hash), expiry index, PK, supporting user_id index, FK users(id) ON DELETE CASCADE |
| Temporary two_factor_* fields | Absent after forward history; no final TOTP behavior |
| User access/remember tokens | Intentionally revoked once by reviewed data migration |
| Non-User token | Preserved in populated-upgrade fixture |
| Existing non-Auth rows/relations/image paths/session row | Snapshot-identical across Auth upgrade |
| Existing PAT/session/cache/password_reset_tokens schemas | Retained |
| Final migration count | 45 |

This is synthetic representative data, not a production data clone. No existing Admin credentials or uploads were copied. Production history/schema remains unknown. The final forward fix adds no database reset requirement.

## 6. Reproducible verification and evidence

From the integration root, using its existing generated private runtime configuration. The owned test server is STOPPED; restart it with `node .integration/run.cjs start` before MariaDB commands (SQLite mode does not require it):

~~~powershell
node .integration/run.cjs preflight regression
node .integration/run.cjs lint
node .integration/run.cjs php regression .integration/route-audit.php
node .integration/run.cjs test fresh tests/Feature/AuthV2MigrationCompatibilityTest.php
# Upgrade test deliberately refuses a nonempty target; provision a NEW authorized scratch target before rerunning.
node .integration/run.cjs test upgrade tests/Feature/AuthV2MigrationCompatibilityTest.php
node .integration/run.cjs test regression --filter 'DateTimeStorage|GovernorateArabicNames|NotificationPush|AuthV2OtpConcurrency'
node .integration/run.cjs test regression
node .integration/run.cjs testsqlite regression
node .integration/run.cjs php regression vendor/bin/pint --dirty --format agent
node .integration/sandbox_sim.cjs postman/mr-ashraf-auth-v2-frontend-safe.postman_collection.json auth-v2
~~~

Migrations use node .integration/run.cjs migrate <scenario> only after a positive preflight. Initial setup/provision scripts refuse existing target databases; do not rerun them blindly. Private runtime/generated credentials are not a deployment .env. The SQLite suite writes only in-memory SQL and integration-owned fake storage. Do not run direct database-refresh tests against either source project.

Evidence retained privately:

- .integration/before-remediation-tests-regression-full.log and matching JUnit: first complete run, 1340 tests, 19000 assertions, three failures, 22 skips; no errors. All three causes are explained above.
- .integration/tests-fresh-focused.log and junit-fresh-focused.xml: final fresh-schema check.
- .integration/tests-upgrade-focused.log and junit-upgrade-focused.xml: final populated upgrade including UTC conversion.
- .integration/focused-remediation-and-concurrency-pass.log: 52 tests, 545 assertions, zero failures/errors/skips.
- .integration/tests-regression-full.log / junit-regression-full.xml: final complete MariaDB run.
- .integration/tests-sqlite-full.log / junit-sqlite-full.xml: complementary complete SQLite run.
- .integration/route-audit.json, merge-decisions.json, source-baseline.json, source-preservation.json, postman-sandbox.log and original-history-readonly.json.

Across both engines and dedicated migration scenarios, 1327 of 1342 unique cases passed at least once. The remaining 15 are pre-existing intentionally disabled endpoints, individually confirmed to call skipDisabledEndpoint(); Appendix B lists them. Skipped tests must be interpreted by engine/scenario. Existing SQLite-only DDL tests must run on SQLite; MariaDB-only type/concurrency tests must run on MariaDB. Fresh/upgrade migration tests intentionally run on their own dedicated targets. Existing disabled-endpoint skips remain; no original assertions or expected response codes were weakened.

## 7. Postman 09.04 and frontend compatibility

09.04's captured HTTP 200 remains untouched. A 65-second template wait does not establish expiry under the default 30-minute non-remember idle policy. The actual historical configuration is not proven. Backend lifecycle tests separately verify idle/absolute expiry, passive activity, cookie/session boundaries and reauthentication. No new live capture is claimed.

React: initialize CSRF, use exact HTTPS Admin Origin and credentials, complete password + email OTP before full session, restore via session status, support recent-auth step-up, expiry, current logout and logout-all. Do not use Bearer tokens for cookie SPA operations or store SPA tokens in localStorage. All writes from the allowed Admin Origin enter CSRF protection, including otherwise public writes.

Flutter: password login yields an OTP challenge, not tokens; complete login/verify before storing access/remember pair in secure storage. Access token authorizes API calls; remember token is refresh-only and rotates. Handle reauthentication after security changes and uncertain refresh outcomes. Preserve exact identifier matching; do not lowercase/normalize silently.

Both clients: errors.code is optional; handle 401/403/419/422/429 by endpoint contract. Display retry_after_seconds where valid; never automatically resend OTP or blindly retry mutations. chain_*, pace_*, allow_*, postman_step and Safety Guard are Postman-only. See postman/docs/auth-v2-frontend/README.md and the current API contracts.

## 8. Production requirements and proposed deployment order — NOT EXECUTED

1. Obtain explicit approval for original-project integration, version control actions and production read-only preflight. Recheck original HEAD/uncommitted work; do not overwrite it with this checkout.
2. Coordinate React/Flutter mandatory OTP release and verify Admin mailbox access; ensure emergency operator access and mailbox MFA. Real SMTP delivery/SPF/DKIM/DMARC and HTTPS/browser-cookie behavior remain untested here.
3. Back up exact code including uncommitted/untracked work, encrypted config/APP_KEY, consistent database/schema/history/objects and all public/private storage/catalogs; restore-test in isolation. A Git bundle alone omits working changes and runtime storage. Never mirror the empty lab storage.
4. Verify actual target migration history and schema, MariaDB/PHP compatibility, least-privilege account, timezone and required indexes. Production could differ from local facts. Preserve APP_KEY; do not copy local .env values.
5. Configure database sessions, SESSION_ENCRYPT=true, __Host- cookie name, Secure=true, Path=/, no cookie domain, exact HTTPS Admin origins, intended SameSite/CORS credentials policy, real mail transport and shared cache/queue state. Validate AuthPolicy timers. DB_TIMEZONE=+00:00 only after the original historical timestamp migration is already confirmed applied. Local template defaults are not production settings.
6. Approve maintenance/write freeze and quiesce old web Auth writers/workers before the one-time token revocation; mixed old/new releases could mint password-only credentials after deletion. Resolve pending OTP/grant cache flows deliberately; do not blanket-clear shared catalog caches/locks. Require client reauthentication.
7. Deploy reviewed code/dependencies/config, apply FIVE pending Auth migrations in order, then run auth:check-session-config and approved schema/smoke checks. No migrate:fresh, db:wipe or blanket seed is needed. Existing Admin bcrypt credentials remain valid; old User tokens intentionally do not.
8. Verify original modules, image/catalog references, public/admin routes, FCM topic mr_ashraf_updates and scheduling, including 03:35 UTC pruning. Resume traffic/workers/scheduler in planned order; monitor redacted logs/mail failures. Live mutating tests need separate authorization.

Rollback: prefer a forward fix or reviewed compatible code with additive schema retained. The token deletion has no inverse; the UTC migration intentionally does not restore TIMESTAMP. Old-code rollback reopens password-only login and needs an explicit security decision. Avoid blanket migrate:rollback: historical down migrations can legitimately refuse current business values. If a full restore is necessary, restore DB and matching storage/config under maintenance, reconcile post-backup writes, and avoid resurrecting revoked credentials from old backups.

A reset remains **unnecessary and not recommended for Auth integration**. A separately named fresh production DB is an optional business decision only after explicit approval for every affected module and storage/cache/queue reconciliation. No such action was performed.

## 9. Remaining approvals and limitations

No further work on original main, commit/push/merge, Hostinger access, deployment, production migration, real OTP/mail/FCM testing, existing-session/token invalidation, database reset or storage deletion is authorized by this isolated-integration result. Wait for explicit approval.

Actual browser/native app builds, real SMTP, live Postman recapture, production schema/configuration, load/performance and a production backup/restore drill are NOT claimed as completed. This report's completed gates are local isolated tests, not production certification.

## Appendix A. Exact added/modified release-review files

Private .integration evidence/runtime and ignored vendor/test storage are excluded. The original's copied untracked catalog assets are listed as preserved assets, not Auth business changes. The report itself is generated and has no self-referential content hash.

| Path | Status vs original HEAD | SHA-256 prefix | Reason |
| --- | --- | --- | --- |
| .env.example | modified | 2abbb6ce3508 | Three-way merged original FCM and Auth additions |
| app/Console/Commands/CheckSessionConfig.php | added | 55e3a9bd26e0 | Added Auth V2 source/test/migration |
| app/Console/Commands/PruneAdminSessions.php | added | 35f292b680ca | Added Auth V2 source/test/migration |
| app/Console/Commands/RevokeAdminAccess.php | added | 71d20cd1d450 | Added Auth V2 source/test/migration |
| app/Exceptions/AuthFlowException.php | added | 56a0758477e7 | Added Auth V2 source/test/migration |
| app/Http/Controllers/AuthController.php | modified | 142548d39880 | Applied Auth change; original unchanged from common base |
| app/Http/Controllers/SessionAuthController.php | added | d2dd6eefc566 | Added Auth V2 source/test/migration |
| app/Http/Middleware/AdminAccess.php | added | 526648a88fa6 | Added Auth V2 source/test/migration |
| app/Http/Middleware/AdminSpa.php | added | 98ba42bf319b | Added Auth V2 source/test/migration |
| app/Http/Middleware/BearerOnly.php | added | 1fe1f7c100c0 | Added Auth V2 source/test/migration |
| app/Http/Middleware/EnsureAdminSpaRequestsAreStateful.php | added | 463c8258cb00 | Added Auth V2 source/test/migration |
| app/Http/Middleware/HandleCors.php | added | 28389e25ef31 | Added Auth V2 source/test/migration |
| app/Http/Middleware/SecurityHeaders.php | added | 37acada20ab4 | Added Auth V2 source/test/migration |
| app/Http/Middleware/ValidateAdminCsrfToken.php | added | 233996de81b9 | Added Auth V2 source/test/migration |
| app/Http/Requests/Auth/BearerOtpResendRequest.php | added | 2b16f41683ea | Added Auth V2 source/test/migration |
| app/Http/Requests/Auth/BearerOtpVerifyRequest.php | added | 9b40a2e61bb3 | Added Auth V2 source/test/migration |
| app/Http/Requests/Auth/OtpCodeRequest.php | added | b6a8d9a1a1cd | Added Auth V2 source/test/migration |
| app/Http/Requests/Auth/SessionConfirmRequest.php | added | 990d17d30f38 | Added Auth V2 source/test/migration |
| app/Http/Requests/Auth/SessionLoginRequest.php | added | f1178eab1812 | Added Auth V2 source/test/migration |
| app/Jobs/SendPasswordResetOtp.php | modified | 901ab0cefc8c | Applied Auth change; original unchanged from common base |
| app/Mail/OtpMail.php | modified | a3baab008361 | Applied Auth change; original unchanged from common base |
| app/Models/AdminLoginChallenge.php | added | ee043fc257d6 | Added Auth V2 source/test/migration |
| app/Models/User.php | modified | dc069a9c90ed | Applied Auth change; original unchanged from common base |
| app/Providers/AppServiceProvider.php | modified | f3260cd750cd | Applied Auth change; original unchanged from common base |
| app/Services/AuthService.php | modified | 1c4c24d23b89 | Applied Auth change; original unchanged from common base |
| app/Services/LoginOtpService.php | added | a630cb20d814 | Added Auth V2 source/test/migration |
| app/Session/AdminStartSession.php | added | 769fd925e9ef | Added Auth V2 source/test/migration |
| app/Support/Auth/AdminSession.php | added | 76cfadb96bff | Added Auth V2 source/test/migration |
| app/Support/Auth/AdminSessionConfig.php | added | bd404ad87dfa | Added Auth V2 source/test/migration |
| app/Support/Auth/ExactIdentifier.php | added | b92ef7247b70 | Added Auth V2 source/test/migration |
| app/Support/AuthPolicy.php | modified | 425e2b7dfe66 | Applied Auth change; original unchanged from common base |
| bootstrap/app.php | modified | f558c5499a46 | Applied Auth change; original unchanged from common base |
| catalog-templates/assets/images/category-cover.jpg | added | 425a72a0373c | Preserve original untracked catalog asset as independent copy |
| catalog-templates/assets/images/cover.jpg | added | 425a72a0373c | Preserve original untracked catalog asset as independent copy |
| catalog-templates/assets/images/feature-1.jpg | added | 6afc67c1aab9 | Preserve original untracked catalog asset as independent copy |
| catalog-templates/assets/images/feature-2.jpg | added | cd1c670e46c7 | Preserve original untracked catalog asset as independent copy |
| catalog-templates/assets/images/feature-3.jpg | added | bcc9b6ef9e54 | Preserve original untracked catalog asset as independent copy |
| catalog-templates/assets/images/feature-4.jpg | added | 7e9ea6f3b130 | Preserve original untracked catalog asset as independent copy |
| catalog-templates/assets/images/feature-5.jpg | added | 425a72a0373c | Preserve original untracked catalog asset as independent copy |
| catalog-templates/assets/images/feature-6.jpg | added | 425a72a0373c | Preserve original untracked catalog asset as independent copy |
| catalog-templates/assets/images/logo.svg | added | 0791ca30e69a | Preserve original untracked catalog asset as independent copy |
| catalog-templates/assets/images/thumb-01.svg | added | ded9b72ae0d0 | Preserve original untracked catalog asset as independent copy |
| catalog-templates/assets/images/thumb-02.svg | added | 44cce7da3eed | Preserve original untracked catalog asset as independent copy |
| catalog-templates/assets/images/thumb-03.svg | added | 914f91c0e7c5 | Preserve original untracked catalog asset as independent copy |
| catalog-templates/assets/images/thumb-04.svg | added | 5fcc62111588 | Preserve original untracked catalog asset as independent copy |
| catalog-templates/assets/images/thumb-05.svg | added | 08ad88aa569f | Preserve original untracked catalog asset as independent copy |
| config/mail.php | modified | 9b69a77411e9 | Applied Auth change; original unchanged from common base |
| config/mr_ashraf.php | modified | 01a493668fb7 | Three-way merged original FCM and Auth additions |
| config/sanctum.php | modified | 958628918ac0 | Applied Auth change; original unchanged from common base |
| config/session.php | modified | be9fcc847fb8 | Applied Auth change; original unchanged from common base |
| database/migrations/2026_10_26_000000_add_admin_session_and_mfa_columns_to_users.php | added | f9f1826b057a | Added Auth V2 source/test/migration |
| database/migrations/2026_10_26_000001_revoke_pre_mfa_admin_tokens.php | added | 7a3f97c454e8 | Added Auth V2 source/test/migration |
| database/migrations/2026_10_27_000000_create_admin_login_challenges_table.php | added | 609d5e156efb | Added Auth V2 source/test/migration |
| database/migrations/2026_10_27_000001_drop_two_factor_columns_from_users.php | added | 313fde529831 | Added Auth V2 source/test/migration |
| database/migrations/2026_10_28_000000_convert_admin_login_challenge_timestamps_to_datetime.php | added | 1e76ecf86d34 | Forward UTC DATETIME remediation |
| docs/auth-v2/API-CONTRACT.md | added | 76208dfb8535 | Current Auth contracts / frontend documentation |
| docs/auth-v2/IMPLEMENTATION.md | added | f14ed4bda209 | Current Auth contracts / frontend documentation |
| docs/auth-v2/INTEGRATION-AUDIT-AND-MERGE-PLAN.md | added | c33255d79aaf | Current Auth contracts / frontend documentation |
| docs/auth-v2/LOST-MAILBOX-RUNBOOK.md | added | ab6347131757 | Current Auth contracts / frontend documentation |
| docs/auth-v2/MOBILE.md | added | dac3e15aa496 | Current Auth contracts / frontend documentation |
| docs/auth-v2/POSTMAN-AUTH-V2-COLLECTION.md | added | 16cf7c77013f | Current Auth contracts / frontend documentation |
| docs/auth-v2/POSTMAN.md | added | a55d3fcdf9bf | Current Auth contracts / frontend documentation |
| docs/auth-v2/REACT-INTEGRATION.md | added | 8609820cf60c | Current Auth contracts / frontend documentation |
| docs/auth-v2/TESTING.md | added | fc0c9c633852 | Current Auth contracts / frontend documentation |
| docs/deployment/hostinger-production-runbook.md | modified | 522796ad2013 | Three-way merged original FCM and Auth additions |
| docs/frontend-api/01-authentication.md | modified | 66579781cf18 | Applied Auth change; original unchanged from common base |
| phpunit.xml | modified | 59b6eb440c58 | Applied Auth change; original unchanged from common base |
| postman/docs/auth-v2-frontend/01-AUTH-ARCHITECTURE.md | added | e87e5848305e | Current Auth contracts / frontend documentation |
| postman/docs/auth-v2-frontend/02-ALL-REQUESTS.md | added | 2bc46b00392f | Current Auth contracts / frontend documentation |
| postman/docs/auth-v2-frontend/03-ALL-RESPONSES.md | added | 5e09027ab95e | Current Auth contracts / frontend documentation |
| postman/docs/auth-v2-frontend/04-REACT-SPA-GUIDE.md | added | e279eadce016 | Current Auth contracts / frontend documentation |
| postman/docs/auth-v2-frontend/05-FLUTTER-BEARER-GUIDE.md | added | 2e6b940e8bb2 | Current Auth contracts / frontend documentation |
| postman/docs/auth-v2-frontend/06-OTP-AND-PASSWORD-RESET.md | added | fafd4959b96d | Current Auth contracts / frontend documentation |
| postman/docs/auth-v2-frontend/07-PROFILE-AND-SECURITY.md | added | 0d4535966c99 | Current Auth contracts / frontend documentation |
| postman/docs/auth-v2-frontend/08-ERROR-HANDLING.md | added | a914b28b8f67 | Current Auth contracts / frontend documentation |
| postman/docs/auth-v2-frontend/09-POSTMAN-USAGE.md | added | eed2adb92c61 | Current Auth contracts / frontend documentation |
| postman/docs/auth-v2-frontend/10-END-TO-END-CHECKLIST.md | added | 6404a892b333 | Current Auth contracts / frontend documentation |
| postman/docs/auth-v2-frontend/11-VERIFICATION-MATRIX.md | added | bc5e0ce66136 | Current Auth contracts / frontend documentation |
| postman/docs/auth-v2-frontend/12-OFFLINE-REPORT.md | added | 57dc73650a0a | Current Auth contracts / frontend documentation |
| postman/docs/auth-v2-frontend/documentation-manifest.json | added | 4d9d572835af | Current Auth contracts / frontend documentation |
| postman/docs/auth-v2-frontend/offline-validation.json | added | 2d83eff674d0 | Current Auth contracts / frontend documentation |
| postman/docs/auth-v2-frontend/README.md | added | e06f53fbda57 | Current Auth contracts / frontend documentation |
| postman/docs/auth-v2-frontend/samples/AuthProvider.jsx | added | 14eaaf3f6284 | Current Auth contracts / frontend documentation |
| postman/docs/auth-v2-frontend/samples/bearer_client.dart | added | 4147e834c485 | Current Auth contracts / frontend documentation |
| postman/docs/auth-v2-frontend/samples/spa-client.mjs | added | bc7eea60557e | Current Auth contracts / frontend documentation |
| postman/docs/auth-v2-frontend/source-baseline.json | added | 2bc44dbee99e | Current Auth contracts / frontend documentation |
| postman/mr-ashraf-auth-v2-frontend-safe.postman_collection.json | added | 88d4b5488bf6 | Unchanged sanitized Collection; 160 requests, 164 examples |
| postman/README.md | modified | c619a83cd699 | Point to current Auth V2 guide; label preserved legacy Auth expectations |
| routes/api.php | modified | f3d83efa9c35 | Applied Auth change; original unchanged from common base |
| routes/console.php | modified | 81e7061918fd | Applied Auth change; original unchanged from common base |
| tests/Concerns/InteractsWithAdminOtp.php | added | bbd7598d3960 | Added Auth V2 source/test/migration |
| tests/Concerns/InteractsWithAdminSpa.php | added | 59d65f27b1e3 | Added Auth V2 source/test/migration |
| tests/Feature/AdminSeedCredentialsTest.php | modified | ff6321bd804b | Applied Auth change; original unchanged from common base |
| tests/Feature/AuthHardeningTest.php | modified | b690e4abb4be | Applied Auth change; original unchanged from common base |
| tests/Feature/AuthTest.php | modified | 71a4085784e0 | Applied Auth change; original unchanged from common base |
| tests/Feature/AuthV2MigrationCompatibilityTest.php | added | b6e0f9bc7f47 | Fresh/populated upgrade and UTC conversion proof |
| tests/Feature/AuthV2OtpConcurrencyTest.php | added | 531ffada28b3 | Final email-OTP process concurrency proof |
| tests/Feature/BearerOtpTest.php | added | 565963af3952 | Added Auth V2 source/test/migration |
| tests/Feature/ExactIdentifierTest.php | added | 5755f43a9beb | Added Auth V2 source/test/migration |
| tests/Feature/GovernorateArabicNamesTest.php | modified | f2bdaa7828e4 | Fresh-schema test isolation; original assertions retained |
| tests/Feature/MaintenanceHygieneTest.php | modified | 09090c438351 | Applied Auth change; original unchanged from common base |
| tests/Feature/PhoneNumberValidationTest.php | modified | 0219bd7cf465 | Applied Auth change; original unchanged from common base |
| tests/Feature/ProductFeaturedReferenceTimeTest.php | modified | fd57a91fe354 | Applied Auth change; original unchanged from common base |
| tests/Feature/ProductionHttpPolicyTest.php | modified | 6a131a303878 | Applied Auth change; original unchanged from common base |
| tests/Feature/ScratchTest.php | modified | 64213e1201f5 | Applied Auth change; original unchanged from common base |
| tests/Feature/SessionAuthLifecycleTest.php | added | c009dfaffe96 | Added Auth V2 source/test/migration |
| tests/Feature/SessionAuthLoginTest.php | added | 84190f41ecd0 | Added Auth V2 source/test/migration |
| tests/Feature/SessionAuthRemediationTest.php | added | a69c621a1b5f | Added Auth V2 source/test/migration |
| tests/Feature/SessionAuthSecurityTest.php | added | 97d38807132e | Added Auth V2 source/test/migration |
| tests/Fixtures/auth-v2-otp-worker.php | added | cef9d224fd37 | Final email-OTP process concurrency proof |
| tests/TestCase.php | modified | 93124f2219c4 | Opt-in pre-refresh resource/HTTP isolation guard |
| docs/auth-v2/INTEGRATION-EXECUTION-REPORT.md | added | generated | Integration evidence, remediation and release plan |

Review manifest: 29 tracked modified files and 83 added files including this report. No source file deletion is proposed.

## Appendix B. Regression coverage by engine

Groups partition the full-suite case names; these counts are executions, not extra unique tests. Dedicated fresh/upgrade runs additionally cover their scenario-gated tests.

| Engine | Area | Tests | Passed | Skipped | Failed |
| --- | --- | ---: | ---: | ---: | ---: |
| mariadb | Authentication/security | 170 | 167 | 3 | 0 |
| mariadb | Catalog generation/assets | 289 | 287 | 2 | 0 |
| mariadb | Categories | 77 | 77 | 0 | 0 |
| mariadb | Image/storage lifecycle | 128 | 128 | 0 | 0 |
| mariadb | Maintenance | 16 | 16 | 0 | 0 |
| mariadb | Notifications/FCM | 84 | 82 | 2 | 0 |
| mariadb | Products | 196 | 192 | 4 | 0 |
| mariadb | Public/platform/other | 334 | 325 | 9 | 0 |
| mariadb | Suppliers | 48 | 46 | 2 | 0 |
| sqlite | Authentication/security | 170 | 165 | 5 | 0 |
| sqlite | Catalog generation/assets | 289 | 279 | 10 | 0 |
| sqlite | Categories | 77 | 77 | 0 | 0 |
| sqlite | Image/storage lifecycle | 128 | 126 | 2 | 0 |
| sqlite | Maintenance | 16 | 16 | 0 | 0 |
| sqlite | Notifications/FCM | 84 | 83 | 1 | 0 |
| sqlite | Products | 196 | 192 | 4 | 0 |
| sqlite | Public/platform/other | 334 | 325 | 9 | 0 |
| sqlite | Suppliers | 48 | 46 | 2 | 0 |

Cases without a pass in either full engine run or dedicated migration runs:

- Tests\Feature\IncludePreviewConsistencyTest::test_trashed_supplier_products_preview_index_and_show_follow_provenance - mariadb: skipped, sqlite: skipped
- Tests\Feature\IncludePreviewConsistencyTest::test_trashed_supplier_show_include_validation - mariadb: skipped, sqlite: skipped
- Tests\Feature\IncludePreviewConsistencyTest::test_trashed_category_children_preview_is_the_same_on_index_and_show - mariadb: skipped, sqlite: skipped
- Tests\Feature\IncludePreviewConsistencyTest::test_trashed_category_products_preview_follows_provenance - mariadb: skipped, sqlite: skipped
- Tests\Feature\IncludePreviewConsistencyTest::test_trashed_category_show_products_include_validation - mariadb: skipped, sqlite: skipped
- Tests\Feature\ProductNewFeaturedTest::test_reference_metadata_on_disabled_category_collections - mariadb: skipped, sqlite: skipped
- Tests\Feature\ProductPhaseVerificationTest::test_category_suppliers_semantics - mariadb: skipped, sqlite: skipped
- Tests\Feature\ProductPhaseVerificationTest::test_nested_category_products_endpoint - mariadb: skipped, sqlite: skipped
- Tests\Feature\ProductRelationContextTest::test_public_category_products_collection_uses_public_supplier_counts - mariadb: skipped, sqlite: skipped
- Tests\Feature\ResponseContractTest::test_paginate_zero_has_no_links_for_category_suppliers_collection - mariadb: skipped, sqlite: skipped
- Tests\Feature\ResponseContractTest::test_category_nested_collections_return_404_for_unavailable_parents - mariadb: skipped, sqlite: skipped
- Tests\Feature\SupplierContextTest::test_public_category_suppliers_counts_use_publicly_eligible_products - mariadb: skipped, sqlite: skipped
- Tests\Feature\SupplierTest::test_suppliers_by_category_filters - mariadb: skipped, sqlite: skipped
- Tests\Feature\TrashContextTest::test_product_trashed_show_relationships - mariadb: skipped, sqlite: skipped
- Tests\Feature\TrashContextTest::test_supplier_and_category_trashed_show - mariadb: skipped, sqlite: skipped
