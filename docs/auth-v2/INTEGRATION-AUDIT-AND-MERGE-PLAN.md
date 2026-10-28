# Auth V2 pre-merge audit and execution plan

Date: 2026-10-28. Status: audit complete; integration NOT authorized or executed.

Lab: `E:\labs\mr-ashraf-auth-v2-lab`
Original: `E:\apiCourse\API_Projects\mr-ashraf`

## 1. Scope, interruption recovery, and recommendation

The interrupted audit completed the source comparison, migration review, local database read-only inspection, and safe offline checks. The report itself was outstanding. On continuation, the current file inventory, working trees, migration definitions, and Git ancestry were verified again. The database observations and earlier successful checks below are retained as observations from the preceding audit segment, not represented as newly executed checks. In-memory tool data did not survive interruption; no database was reconnected to reconstruct it.

Recommend preserving the existing database and applying the four Auth V2 migrations in a rehearsed maintenance cutover. A reset is NOT required by Auth V2. Deployment remains conditional on target schema/configuration verification, client compatibility, backups, and disposable-database upgrade/regression tests.

No application source, credentials, database, Git state, Collection, or production resource was changed by this audit. This report is the sole new deliverable authorized by the original audit request. No merge, commit, migration, seeding, deployment, OTP request, or state-changing HTTP request was performed.

## 2. Actual Git relationship and working trees

| Item | Lab | Original |
| --- | --- | --- |
| Branch | auth-v2-lab | main |
| HEAD | 9b6c8aae49736b1a58dc21e6f2b9c1246c889a94 | ebaa2ff9e598c002aa165499a3b4411000dbcc2c |
| Tracked working-tree modifications | 38 | 0 |
| Untracked files, recursive inventory | 100 | 18 |
| Existing Git-visible regular files | 656 | 574 |

These are separate repositories, not linked worktrees. The original repository contains the lab HEAD as an ancestor and is exactly one commit ahead. The lab object database does not contain the newer original commit; ancestry was verified in the original repository. Auth V2 is uncommitted working-tree content, including required untracked source files. A normal branch merge would not carry these working changes.

Across both current trees: 512 byte-identical files, one line-ending-only difference, 43 modified files, 100 lab-only files, and 18 original-only files; 674 paths in the union. No original tracked source file is removed by the lab. Appendix A lists every differing path with content fingerprints and disposition.

The source inventory uses Git tracked plus nonignored untracked regular files. Ignored dependencies, runtime storage, private environment files, and database files are excluded from that inventory; relevant runtime configuration, installed dependencies, local schemas, and public storage were inspected separately. No ignored PHP source was found under app, routes, config, migrations, or tests.

### Preserve the original's newer FCM work

Original HEAD changes eight files: .env.example, config/mr_ashraf.php, docs/changes/notifications-and-fcm.md, docs/deployment.md, docs/deployment/hostinger-production-runbook.md, docs/frontend-api/12-notifications.md, docs/frontend-api/14-flutter-handoff.md, and tests/Feature/NotificationPushTest.php.

The original production topic is `mr_ashraf_updates`; the lab has stale `mr_ashraf_production`. Preserve the original value and Flutter handoff. Both sides changed .env.example, config/mr_ashraf.php, and the Hostinger runbook: integrate their Auth V2 hunks deliberately against the common base. No conflict-free merge has been claimed or attempted.

The original's 14 untracked catalog image/SVG assets, three documentation archives, and one scratch-named file must remain untouched. Do not delete them or assume their absence from Git means they are disposable.

## 3. Backend integration scope

Integrate 27 new backend/migration files and the Auth V2 portions of 14 modified shared backend/configuration/route files. Exact paths are in Appendix A.

| Area | Actual changes and integration considerations |
| --- | --- |
| Controllers | AuthController changes password login into an OTP challenge and adds Bearer verify/resend; new SessionAuthController implements cookie SPA lifecycle and step-up. Preserve existing unrelated controller behavior. |
| Services | New LoginOtpService owns bound login/step-up challenges, HMAC codes, attempt/resend controls. AuthService adds exact identifiers, account-wide session revocation and current-password throttling. Existing OtpService and AccountLock are unchanged. |
| Middleware/bootstrap | New AdminAccess, AdminSpa, BearerOnly, EnsureAdminSpaRequestsAreStateful, HandleCors, SecurityHeaders, ValidateAdminCsrfToken; wire aliases and stateful pipeline exactly as reviewed in bootstrap/app.php. Middleware cannot be copied without its session/support dependencies. |
| FormRequests | Five new Auth request classes validate Bearer verify/resend, OTP codes, SPA login and confirmation. Existing validations outside Auth remain intact. |
| Models/support | New AdminLoginChallenge, AdminSession, AdminSessionConfig, ExactIdentifier and AdminStartSession; User adds auth_epoch casting. Password hashed cast and existing Admin resource shape remain unchanged. |
| Mail/jobs | OtpMail and SendPasswordResetOtp adapt email OTP/security flow; SMTP timeout configuration is additive. Do not copy lab mail transport or credentials. |
| Provider/policy | AppServiceProvider retains existing catalog bindings, morph map and unrelated limiters while adding Auth/session behavior; AuthPolicy centralizes timers and limits. Preserve original FCM configuration. |
| Commands/schedule | CheckSessionConfig is a deployment configuration gate. RevokeAdminAccess is a mutating emergency tool requiring separate authorization. PruneAdminSessions is mutating scheduled maintenance, including challenge cleanup; routes/console.php adds its 03:35 UTC schedule. None was executed here. |
| Routes | Original 12 auth routes remain; 11 are added (two Bearer OTP and nine SPA/CSRF/session routes), giving 23 Auth routes. Public/admin business route definitions remain, but admin access enforcement becomes stricter. Counts are source-review findings, not a fresh booted route-list assertion. |
| Dependencies | composer.json/lock and JS package manifests unchanged. Both installed Composer package maps matched (119 packages). Laravel 13.32.0, Sanctum 4.3.3, PHPUnit 12.5.35; audit PHP CLI 8.5.9. No dependency upgrade is part of Auth V2 integration. Verify production platform independently. |

### Client compatibility changes

- Password POST /auth/login no longer returns usable access/remember tokens immediately. Handle otp_required, otp_token, masked destination and timers; submit the challenge token and code to /auth/login/verify. Resend uses /auth/login/resend. Distinguish the challenge token from both access and remember tokens.
- Flutter uses Bearer access tokens for protected requests and the remember token only for refresh. Store the rotated pair atomically in secure storage. A lost refresh response is ambiguous: do not blindly replay; reauthenticate if rotation cannot be reconciled.
- React SPA uses the new CSRF/session endpoints, browser credentials and exact allowed Origin. Do not substitute Bearer tokens for SPA cookies or store SPA authentication tokens in localStorage. Restore auth with session status after reload; support pending OTP and recent-auth confirmation.
- All writes from an allowed Admin SPA Origin enter the stateful CSRF pipeline, even public API writes such as reset requests. Regression-test this interaction with public/catalog clients. Native clients and unrelated public origins remain stateless.
- ExactIdentifier uses byte-exact comparison after global request trimming, replacing reliance on case-insensitive MariaDB lookups. Do not silently lowercase emails or normalize identifiers differently in clients.
- Full login OTP, multiple SPA devices, current-session logout, logout-all, epoch revocation, refresh rotation, timeouts, and step-up must be reflected in UI state. There is no new native Bearer logout-all endpoint to invent.
- Verified email/phone changes already required reauthentication in the original contract. Auth V2 extends revocation to SPA sessions as well as tokens; do not misdescribe the existing response flag as new.
- errors.code is optional. Distinguish validation, authentication, CSRF, cooldown, and nonretryable rate limits using the actual endpoint contract. Never automatically replay sensitive OTP issuance on an unclassified 429.
- Postman chain_*, pace_*, allow_*, Safety Guard and postman_step mechanisms are collection tooling, not frontend/API requirements.

See the existing frontend guides in ../../postman/docs/auth-v2-frontend/ and current API-CONTRACT.md, REACT-INTEGRATION.md and MOBILE.md. Historical G25/TOTP documents are superseded and are not proof of the final email-OTP implementation.

## 4. Verified local databases versus unknown production

Earlier read-only inspection used direct PDO SELECT metadata inside a read-only MariaDB transaction with rollback, and SQLite OPEN_READONLY/PRAGMA. No Laravel application boot, migrations, row updates, or secret values were needed.

| Property | Original local | Lab local |
| --- | --- | --- |
| Selected database | MariaDB mr-ashraf on 127.0.0.1:3306 | database/lab.sqlite |
| Engine observed | MariaDB 10.4.32, local XAMPP mysqld process | SQLite 3.53.2 |
| Tables | 30 | 31 |
| Applied migrations | 40 | 44 |
| Auth V2 final columns/table | Absent | users.auth_epoch + admin_login_challenges present |
| Legacy temporary TOTP columns | Absent | Absent |
| Admin records | 1 | 1 |
| Password algorithm aggregate | bcrypt: 1 | bcrypt: 1 |
| PAT rows / session rows | 2 / 1 | 0 / 203 |

Row counts do not prove credentials or sessions are active. These local observations do not establish any Hostinger state. Production was not contacted. The runbook's MariaDB 11.8.9 target has not been confirmed on the live host.

Configuration was inspected without printing passwords, usernames, APP_KEY or auth values. Both local environments had no cached configuration and no DB_URL override at inspection. Original uses local MySQL, database sessions/cache/queue, SMTP, and SESSION_ENCRYPT=false; no explicit SPA-enable/origin configuration. Lab uses SQLite, database sessions/cache, synchronous queue, log mail, local-only SPA origins and encrypted cookies with an intentionally insecure local cookie setting. Neither local configuration is a valid production template. Do not copy .env or APP_KEY between projects.

Original's unused database/database.sqlite is not its configured database. Production schema, migration history, grants, storage state, SMTP delivery and effective cached config remain unknown pending explicit approval for a production read-only preflight.

### Local schema and data matrix

Counts below are physical rows from the preceding read-only inspection. All common tables retain their column-name sets except users; engine-specific types, indexes, locking and check enforcement still require MariaDB rehearsal.

| Table | Original rows | Lab rows | Auth V2 schema effect |
| --- | ---: | ---: | --- |
| users | 1 | 1 | Adds auth_epoch default 0; no identity/password mutation |
| admin_login_challenges | absent | 18 | New bound OTP challenge table |
| personal_access_tokens | 2 | 0 | Schema unchanged; migration revokes User tokens |
| sessions | 1 | 203 | Schema unchanged; new session semantics |
| password_reset_tokens | 0 | 0 | Unchanged; existing custom OTP flow does not use this table |
| cache | 32 | 6 | Schema unchanged; new Auth keys share existing cache |
| cache_locks | 0 | 0 | Unchanged |
| migrations | 40 | 44 | Four new migration records after execution |
| abouts | 1 | 0 | None |
| app_links | 2 | 2 | None |
| catalog_render_usage | 3 | 0 | None |
| categories | 43 | 0 | None |
| contact_information | 1 | 1 | None |
| deletion_blocks | 5 | 0 | None |
| failed_jobs | 0 | 0 | None |
| faqs | 4 | 0 | None |
| governorates | 27 | 27 | None |
| heroes | 1 | 1 | None |
| jobs | 0 | 0 | None |
| job_batches | 0 | 0 | None |
| platform_notifications | 59 | 0 | None |
| platform_notification_locks | 1 | 1 | None |
| platform_statistics | 1 | 1 | None |
| products | 147 | 0 | None |
| product_delivery_areas | 2504 | 0 | None |
| product_images | 539 | 0 | None |
| social_links | 3 | 3 | None |
| suppliers | 14 | 0 | None |
| supplier_catalogs | 3 | 0 | None |
| supplier_contacts | 28 | 0 | None |
| visibility_blocks | 6 | 0 | None |

Existing local non-auth foreign keys remain unchanged: category parent SET NULL; product category/supplier RESTRICT; delivery-area product/governorate RESTRICT; image product RESTRICT; supplier catalogs/contacts CASCADE; notification product/supplier SET NULL. Existing single-hero, notification-subject and catalog JSON checks are unaffected. No local MariaDB triggers, routines or events were found. Production must be inspected independently.

Original public storage contains 791 files / 129,247,063 bytes, while lab public storage contains only one 14-byte file. These are filesystem counts, not a proof every file is referenced. Never mirror lab storage onto the original.

## 5. Migration and compatibility matrix

All 40 pre-existing migration files are identical. None is removed or edited. Original local migration history has those 40 applied; lab has all 44. Original's latest existing migration is 2026_10_24_000000_drop_legacy_catalog_cover_from_categories. Lab Auth migrations were applied in batches 2 and 3; target batch numbers may differ. Never copy the lab migrations table.

| New migration | Exact forward effects | Compatibility and rollback |
| --- | --- | --- |
| 2026_10_26_000000_add_admin_session_and_mfa_columns_to_users.php | users.auth_epoch UNSIGNED INT NOT NULL DEFAULT 0; temporary nullable two_factor_secret TEXT, two_factor_recovery_codes TEXT, two_factor_confirmed_at DATETIME, two_factor_last_used_step UNSIGNED BIGINT | Existing Admin rows receive epoch 0; identity/hash unchanged. down drops all five fields and cannot restore their data. Do not squash this historical step. |
| 2026_10_26_000001_revoke_pre_mfa_admin_tokens.php | DELETE personal_access_tokens for both User morph alias and User class; no DDL | Intentional compatibility break: pre-OTP access AND remember tokens must cease working. down does nothing; revoked credentials cannot be restored safely. |
| 2026_10_27_000000_create_admin_login_challenges_table.php | Creates challenge columns, PK, composite unique, expiration index and user FK described below | Additive business schema. down destroys pending/consumed challenges. Verify MariaDB DDL/locking and FK index creation. |
| 2026_10_27_000001_drop_two_factor_columns_from_users.php | Drops the four temporary TOTP fields when present; retains auth_epoch | Final product uses email OTP, not TOTP. down only recreates nullable columns, not lost secrets. Inspect target for any partial/historical installation first. |

New challenge columns: id UNSIGNED BIGINT auto-increment PK; user_id UNSIGNED BIGINT NOT NULL; purpose VARCHAR(16) NOT NULL; binding_hash CHAR(64) NOT NULL; code_hash CHAR(64) NOT NULL; epoch UNSIGNED INT NOT NULL DEFAULT 0; attempts and resend_count UNSIGNED SMALLINT NOT NULL DEFAULT 0; expires_at DATETIME NOT NULL; last_sent_at and consumed_at nullable DATETIME; created_at and updated_at nullable framework timestamps. There are 13 columns.

Constraints/indexes: UNIQUE(purpose,binding_hash), INDEX(expires_at), PRIMARY(id), FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE. InnoDB requires a supporting user_id index; verify its actual generated name and structure on the disposable target. HMAC code hashes use APP_KEY; never rotate APP_KEY as an incidental deployment step.

Existing users email/phone uniqueness, password VARCHAR(255), PAT token uniqueness/polymorphic index/expiry index, and session indexes remain. sessions.user_id is indexed but is not a foreign key. PAT is polymorphic and has no user FK. No non-auth table, column, relationship or index is changed.

### Compatibility conclusions

- Existing Admin IDs, names, emails, phones and bcrypt passwords remain valid. No reset or reseed is required. Verify mailbox ownership/delivery privately before mandatory OTP cutover.
- Old Bearer credentials are intentionally revoked once. **Quiesce old login/refresh writers before this migration**, otherwise the old release could issue a password-only token after the one-time deletion. Do not run mixed old/new Auth releases against live traffic during this step.
- The migration does not globally delete sessions. Existing original sessions are not automatically proven valid full Auth V2 sessions; force deliberate client reauthentication and validate the new pending/full/epoch boundary. Do not promise cookie-session compatibility.
- Existing custom OTP/grant cache structures remain, including otp_*, grant_*, cooldown and pending_email/pending_phone keys. Define a targeted pending-flow expiry/invalidation policy during cutover. Do not casually cache:clear shared catalog locks/throttles.
- password_reset_tokens is already unused by the custom OTP flow, not newly made obsolete by V2. Do not drop it, sessions, PAT, cache tables or unrelated indexes.
- Migrations are structurally mostly additive at final state, but **not credential-backward-compatible** and not fully data-reversible. MariaDB DDL is not a single rollbackable transaction.
- First migration is not a repair for arbitrary partially applied/unrecorded columns. Stop and reconcile if target metadata/history differs. Never fake migration records to bypass this check.

## 6. Readiness: blockers and non-blockers

Release gates:

1. Production preflight explicitly authorized and completed: exact deployed revision, DB engine/schema/history, effective config, one Admin's usable mailbox, runtime, storage and recoverable backups.
2. Original FCM topic and all unrelated working files/assets preserved during curated integration.
3. React/Flutter mandatory OTP and token/session contract changes ready for coordinated release.
4. Disposable MariaDB fresh-install and populated-upgrade rehearsals pass with the final email-OTP code, including irreversible revocation and rollback drill.
5. Production SPA enabled only with real SMTP, HTTPS exact origins, secure encrypted HttpOnly host-only cookie policy, compatible CORS/SameSite topology, database sessions and intended expiry/step-up policy. Review SESSION_ENCRYPT=false in original; do not reuse it for this rollout.
6. Maintenance/cutover plan prevents old Auth writers issuing credentials after revocation; pending jobs, schedulers and shared cache flows have an approved treatment.

Non-blocking audit/artifact issues:

- Saved example 09.04 is HTTP 200 although the negative scenario expects 401. It remains truthful and marked for recapture, not rewritten. Current default non-remember idle timeout is 30 minutes; template wait 65 seconds does not establish expiry. The historical capture's exact runtime configuration is unknown. An actual expiry test under the intended timeout is a release gate; this saved mismatch alone does not prove a backend vulnerability.
- The broken Postman chain is a Collection state issue: 07.11 is registered as chain start; 07.13's descriptive “start” wording does not make it a registered restart. Setting chain state to ok bypasses a Postman prerequisite, not backend authorization, and is not a general recovery recommendation. No backend patch follows from this observation.
- Historical G25/TOTP and browser reports are superseded or limited. Offline frontend mocks are not real browser/native integration proof; JSX/Dart samples were not compiled in the documented environment.
- Three duplicate-content saved entries remain intentionally preserved. Latest/safe Collection has 160 requests and 164 saved examples; no duplicate example-ID conflict was established. Private exports/backups and OTP-log tooling must not ship.

No new proven backend defect requiring a patch was established by this audit. This is not a claim of a production security certification; unexecuted release gates remain.

## 7. Database options

| Concern | A: preserve and migrate — recommended | B: fresh database / controlled reset — optional business decision |
| --- | --- | --- |
| Reason | Auth changes do not require business data loss | Only if owner explicitly wants a clean dataset |
| Execution | Back up; rehearse populated upgrade; maintenance; apply four migrations in order; verify retained data | Prefer a separately named new DB; migrate full history; provision approved Admin/default records; switch only after validation |
| Data impact | Products, suppliers, categories, references, settings and images remain | ALL old DB-backed modules disappear unless explicitly exported/restored: catalog, delivery areas, settings, notifications, contacts, Admin, queues, sessions and credentials |
| Storage | Retain existing uploads/catalogs and mappings | Decide archive/reuse/new storage namespace; DB reset does not delete files, and orphan cleanup could later delete them |
| Auth | One-time old token revocation; new OTP login; deliberate session/pending-flow policy | All DB tokens/sessions/challenges gone; new Admin provisioning; isolate old external cache grants/queues to prevent reuse against recycled user IDs |
| Backups | Consistent DB + storage + code/config snapshots | Same backups required even if owner says test data is expendable |
| Rollback | Prefer forward fix with additive schema retained; restore coordinated DB/storage only if necessary and approved | Retain old DB AND matching storage/config for controlled switchback; reconcile any new writes before rollback |
| Downtime | Measured rehearsal determines window; includes DDL locks and client cutover | Usually longer due to initialization, consistency checks and fresh Admin/client setup |
| Risk | DDL/revocation/cutover failure; manageable without data reset | Irreversible accidental data loss, orphan assets, stale URLs/IDs, external cache and old-job collisions |

Do not equate empty lab business tables with a desired production reset. Local original has real catalog structure even if classified as test data. Confirm explicit scope for products, suppliers, categories, uploaded images, catalogs, Admin, settings, notifications and queues before any reset.

Do not run migrate:fresh, db:wipe, seeders, or storage cleanup under this audit. Prefer a new database over an in-place reset if option B is later selected. Keep orphan purgers disabled until storage/DB reconciliation is approved.

## 8. Precise future integration and deployment order

All steps in this section are a proposal, not executed authorization.

1. Freeze and inventory both working trees again; preserve untracked and ignored private/runtime files. Back up Git objects/refs plus working-tree content (a Git bundle alone omits uncommitted/untracked work). Record hashes and permissions privately. Do not stash/reset/clean the owner's trees automatically.
2. Create an explicitly approved isolated integration checkout from the original's latest revision. Apply a curated Auth patch plus the 27 required new backend/migration files, not a mirror of the lab. Preserve all original-newer FCM changes. Include the listed Auth test changes and new tests.
3. Review config/env template hunks without copying .env credentials. Preserve unrelated AppServiceProvider bindings, route definitions, schedules, catalogs, storage, notification logic and original frontend handoff.
4. Keep all 40 old migrations immutable; add the four new files in their existing order. Do not “simplify” the temporary TOTP history. Review target migration history and actual columns before execution.
5. Integrate current Auth docs and safe Collection as developer artifacts; keep private exports, backups, log readers, lab runtime DB/storage and staging directories out of deployment. Some documentation/sharing verifiers depend on lab baselines/private exports and are not portable unchanged.
6. With separate approval, create a genuinely disposable test DB/storage/queue environment. Run fresh-install AND original-populated-upgrade tests with mail/HTTP/FCM faked and no production credentials. Validate populated schema/data/hash preservation and token revocation. Do not run database-refresh tests against original XAMPP.
7. Run full business regression and React/browser/Flutter integration checks. Verify exact origins/CSRF/cookie topology, OTP delivery failure paths, concurrency, multiple sessions, access/remember separation, refresh replay, epoch revocation, expiry and step-up.
8. Produce and restore-test coordinated backups: DB dump with schema/history/required objects, public/private uploads and catalogs, exact release, dependencies/lock files, .env/APP_KEY and webserver/cron/queue configuration. Encrypt secret backups and restrict access. Snapshot storage consistently with DB; test restore in isolation.
9. After explicit production approval, perform read-only target preflight and confirm maintenance window, Admin mailbox access, client release readiness, write freeze and operator recovery access.
10. Quiesce web Auth writers and relevant workers/schedules under the approved deployment runbook. Confirm no old login/refresh process remains. Deploy reviewed code/config and execute only the four pending migrations; no blanket seed/reset.
11. Run approved configuration gates, schema/history checks and safe smoke checks; controlled real OTP/login and mutating business checks require separate authorization. Verify FCM topic remains mr_ashraf_updates.
12. Resume workers/scheduler/traffic in planned order, monitor redacted failures/latency/mail queues, and require clients to reauthenticate. Do not log tokens/OTP/passwords. Record release revision and migration batch.

### Existing-module regression requirements

Verify category hierarchy and deletion restrictions; products/suppliers/contact relationships; governorate delivery coverage; image uploads/deletes/reference integrity; catalog generation, assets/fonts, content keys, cover handling, render locks and expiry; featured-product timing; platform notification isolation and correct FCM topic; public API CORS/cache/security headers; maintenance/orphan policy and Admin seed safeguards.

Relevant existing test suites include CategoryLifecycleTest, ProductLifecycleTest, ProductFeaturedReferenceTimeTest, PlatformNotificationTest, NotificationPushTest, SupplierCatalogApiTest, CatalogGenerationMariaDbTest, CatalogGenerationTest, OrphanFilesCleanupTest, OrphanImageCleanerTest, OrphanQuarantineTest, MaintenanceHygieneTest and ProductionHttpPolicyTest. Tests that render, upload, clean or push must use isolated/faked resources.

ProductFeaturedReferenceTimeTest and ScratchTest changes adapt bare actingAs to Sanctum access-ability authentication; they do not change business assertions. Preserve that compatibility adjustment. Preserve the original-newer NotificationPushTest.

### Rollback

Prefer a forward fix or a reviewed compatible release while retaining additive schema. Do not blindly migrate:rollback: the token deletion has no inverse, dropped TOTP data cannot be recreated, and batch boundaries differ. Rolling back old code reintroduces password-only token issuance and is an explicit security decision, not routine safe rollback.

If full DB/storage restore is necessary, restore a matching point-in-time set under maintenance and account for post-backup writes. A predeployment DB backup contains revoked credentials: do not silently restore them as valid credentials. Approve a revocation/reauthentication policy for any restore. Never rotate APP_KEY to “solve” rollback.

## 9. Checks and evidence

Completed in the preceding segment, not unnecessarily rerun on continuation:

| Command/check | Actual result / limitation |
| --- | --- |
| php -l individually for PHP under app, routes, config, database/migrations in both roots | Lab 295 passed; original 268 passed; no syntax errors |
| node postman/generator/frontend_safe.cjs --check | Passed; 160 requests / 164 responses, sharing output and logic preserved |
| node postman/generator/sandbox_sim.cjs postman/mr-ashraf-auth-v2-frontend-safe.postman_collection.json auth-v2 | 7 scenarios, 0 errors; 160 response scripts against four mock shapes plus cooldown matrix |
| php postman/generator/merge_examples_test.php | Passed pure fixture tests; no DB or live requests |
| Existing offline report/JSON review | Prior recorded 16 staging, 15 sharing and 8 documentation checks passed; historical evidence, not newly rerun |
| Direct local DB metadata/aggregate inspection | Read-only; 40 vs 44 migrations, 30 vs 31 tables; no secret values printed |
| Dependency/version comparison | Manifests/locks and 119 installed package mappings match; no new dependency requirement |

Continuation reverified the 656/574-file source inventory, all 162 differing paths, exact branches/HEADs, original ancestry, eight-file newer FCM commit, current migration definitions, and absence of an existing final pre-merge report.

Backend PHPUnit was deliberately NOT run: feature suites use database writes/refresh and some storage operations. phpunit.xml's in-memory SQLite defaults are not enough protection against process DB overrides or cached configuration. Future rehearsal must verify APP_ENV=testing, uncached configuration, no external credentials and an explicitly disposable DB. The MariaDB gate requires a separate scratch target, not the local original database on port 3306.

No production connection, server restart, actual mail/OTP, HTTP mutation, Composer install/update, formatter, source regeneration or Git mutation was performed. The existing frontend verifier writes an output artifact and was not rerun under this audit.

## 10. Explicit approvals needed

- Creating an integration checkout/branch, applying patches, changing config/source or Git state.
- Creating and writing a disposable DB/storage environment and running backend feature/migration tests.
- Any production access, including read-only schema/configuration verification.
- Maintenance, worker/scheduler changes, production migration and its intentional token deletion, session/pending-flow invalidation, client cutover, live smoke tests, deployment or rollback.
- Any database reset, new production DB, Admin provisioning, seed, credential change or storage reconciliation/deletion.

No approval is inferred from the owner's statement that server test data is unnecessary.

## Appendix A. Complete file-by-file differences

SHA-256 values are abbreviated to 12 hex digits for review; absent means the file does not exist in that inventory. “Modified” compares current bytes between projects, not merely Git status. Retain original means retain its latest content; add Auth hunks means reconcile against the common base without losing unrelated work.

| Path | Difference | Lab SHA | Original SHA | Proposed disposition |
| --- | --- | --- | --- | --- |
| .env.example | modified | 777774583b40 | 691847c0fe10 | Three-way review Auth additions; preserve original newer FCM work |
| CLAUDE.md | modified | c143a9cbde09 | f9ab30becb00 | Review developer documentation only; no automatic runtime/source replacement |
| LAB-README.md | lab-only | 8d6154e48cd3 | — | Review developer documentation only; no automatic runtime/source replacement |
| app/Console/Commands/CheckSessionConfig.php | lab-only | 55e3a9bd26e0 | — | Add required Auth V2 source/migration after approval |
| app/Console/Commands/PruneAdminSessions.php | lab-only | 35f292b680ca | — | Add required Auth V2 source/migration after approval |
| app/Console/Commands/RevokeAdminAccess.php | lab-only | 71d20cd1d450 | — | Add required Auth V2 source/migration after approval |
| app/Exceptions/AuthFlowException.php | lab-only | 56a0758477e7 | — | Add required Auth V2 source/migration after approval |
| app/Http/Controllers/AuthController.php | modified | 142548d39880 | b5bf2f8b6d93 | Integrate Auth V2 hunks; preserve unrelated original behavior |
| app/Http/Controllers/SessionAuthController.php | lab-only | d2dd6eefc566 | — | Add required Auth V2 source/migration after approval |
| app/Http/Middleware/AdminAccess.php | lab-only | 526648a88fa6 | — | Add required Auth V2 source/migration after approval |
| app/Http/Middleware/AdminSpa.php | lab-only | 98ba42bf319b | — | Add required Auth V2 source/migration after approval |
| app/Http/Middleware/BearerOnly.php | lab-only | 1fe1f7c100c0 | — | Add required Auth V2 source/migration after approval |
| app/Http/Middleware/EnsureAdminSpaRequestsAreStateful.php | lab-only | 463c8258cb00 | — | Add required Auth V2 source/migration after approval |
| app/Http/Middleware/HandleCors.php | lab-only | 28389e25ef31 | — | Add required Auth V2 source/migration after approval |
| app/Http/Middleware/SecurityHeaders.php | lab-only | 37acada20ab4 | — | Add required Auth V2 source/migration after approval |
| app/Http/Middleware/ValidateAdminCsrfToken.php | lab-only | 233996de81b9 | — | Add required Auth V2 source/migration after approval |
| app/Http/Requests/Auth/BearerOtpResendRequest.php | lab-only | 2b16f41683ea | — | Add required Auth V2 source/migration after approval |
| app/Http/Requests/Auth/BearerOtpVerifyRequest.php | lab-only | 9b40a2e61bb3 | — | Add required Auth V2 source/migration after approval |
| app/Http/Requests/Auth/OtpCodeRequest.php | lab-only | b6a8d9a1a1cd | — | Add required Auth V2 source/migration after approval |
| app/Http/Requests/Auth/SessionConfirmRequest.php | lab-only | 990d17d30f38 | — | Add required Auth V2 source/migration after approval |
| app/Http/Requests/Auth/SessionLoginRequest.php | lab-only | f1178eab1812 | — | Add required Auth V2 source/migration after approval |
| app/Jobs/SendPasswordResetOtp.php | modified | 901ab0cefc8c | 3dc563eeeabb | Integrate Auth V2 hunks; preserve unrelated original behavior |
| app/Mail/OtpMail.php | modified | a3baab008361 | 2a40002e3f6d | Integrate Auth V2 hunks; preserve unrelated original behavior |
| app/Models/AdminLoginChallenge.php | lab-only | ee043fc257d6 | — | Add required Auth V2 source/migration after approval |
| app/Models/User.php | modified | dc069a9c90ed | 47cea585cc1d | Integrate Auth V2 hunks; preserve unrelated original behavior |
| app/Providers/AppServiceProvider.php | modified | f3260cd750cd | 336746d5bb3e | Integrate Auth V2 hunks; preserve unrelated original behavior |
| app/Services/AuthService.php | modified | 1c4c24d23b89 | 22b95d70330a | Integrate Auth V2 hunks; preserve unrelated original behavior |
| app/Services/LoginOtpService.php | lab-only | a630cb20d814 | — | Add required Auth V2 source/migration after approval |
| app/Session/AdminStartSession.php | lab-only | 769fd925e9ef | — | Add required Auth V2 source/migration after approval |
| app/Support/Auth/AdminSession.php | lab-only | 76cfadb96bff | — | Add required Auth V2 source/migration after approval |
| app/Support/Auth/AdminSessionConfig.php | lab-only | bd404ad87dfa | — | Add required Auth V2 source/migration after approval |
| app/Support/Auth/ExactIdentifier.php | lab-only | b92ef7247b70 | — | Add required Auth V2 source/migration after approval |
| app/Support/AuthPolicy.php | modified | 425e2b7dfe66 | 1e9fbe9df9aa | Integrate Auth V2 hunks; preserve unrelated original behavior |
| boost.json | line-endings-only | ccbd129705fb | 563cfc0d3c04 | Keep original; no functional integration needed |
| bootstrap/app.php | modified | f558c5499a46 | 585b8416eb5c | Integrate Auth V2 hunks; preserve unrelated original behavior |
| catalog-templates/assets/images/category-cover.jpg | original-only | — | 425a72a0373c | Preserve original untracked file; do not delete or overwrite |
| catalog-templates/assets/images/cover.jpg | original-only | — | 425a72a0373c | Preserve original untracked file; do not delete or overwrite |
| catalog-templates/assets/images/feature-1.jpg | original-only | — | 6afc67c1aab9 | Preserve original untracked file; do not delete or overwrite |
| catalog-templates/assets/images/feature-2.jpg | original-only | — | cd1c670e46c7 | Preserve original untracked file; do not delete or overwrite |
| catalog-templates/assets/images/feature-3.jpg | original-only | — | bcc9b6ef9e54 | Preserve original untracked file; do not delete or overwrite |
| catalog-templates/assets/images/feature-4.jpg | original-only | — | 7e9ea6f3b130 | Preserve original untracked file; do not delete or overwrite |
| catalog-templates/assets/images/feature-5.jpg | original-only | — | 425a72a0373c | Preserve original untracked file; do not delete or overwrite |
| catalog-templates/assets/images/feature-6.jpg | original-only | — | 425a72a0373c | Preserve original untracked file; do not delete or overwrite |
| catalog-templates/assets/images/logo.svg | original-only | — | 0791ca30e69a | Preserve original untracked file; do not delete or overwrite |
| catalog-templates/assets/images/thumb-01.svg | original-only | — | ded9b72ae0d0 | Preserve original untracked file; do not delete or overwrite |
| catalog-templates/assets/images/thumb-02.svg | original-only | — | 44cce7da3eed | Preserve original untracked file; do not delete or overwrite |
| catalog-templates/assets/images/thumb-03.svg | original-only | — | 914f91c0e7c5 | Preserve original untracked file; do not delete or overwrite |
| catalog-templates/assets/images/thumb-04.svg | original-only | — | 5fcc62111588 | Preserve original untracked file; do not delete or overwrite |
| catalog-templates/assets/images/thumb-05.svg | original-only | — | 08ad88aa569f | Preserve original untracked file; do not delete or overwrite |
| config/mail.php | modified | 9b69a77411e9 | c43ff49a31c5 | Integrate Auth V2 hunks; preserve unrelated original behavior |
| config/mr_ashraf.php | modified | 457120ab7075 | 950dc976a57d | Three-way review Auth additions; preserve original newer FCM work |
| config/sanctum.php | modified | 958628918ac0 | f8ae35944312 | Integrate Auth V2 hunks; preserve unrelated original behavior |
| config/session.php | modified | be9fcc847fb8 | 64272cfbef6f | Integrate Auth V2 hunks; preserve unrelated original behavior |
| database/migrations/2026_10_26_000000_add_admin_session_and_mfa_columns_to_users.php | lab-only | f9f1826b057a | — | Add required Auth V2 source/migration after approval |
| database/migrations/2026_10_26_000001_revoke_pre_mfa_admin_tokens.php | lab-only | 7a3f97c454e8 | — | Add required Auth V2 source/migration after approval |
| database/migrations/2026_10_27_000000_create_admin_login_challenges_table.php | lab-only | 609d5e156efb | — | Add required Auth V2 source/migration after approval |
| database/migrations/2026_10_27_000001_drop_two_factor_columns_from_users.php | lab-only | 313fde529831 | — | Add required Auth V2 source/migration after approval |
| docs/auth-v2/API-CONTRACT.md | lab-only | 76208dfb8535 | — | Integrate current Auth documentation as developer reference |
| docs/auth-v2/G25-PHASE-B.md | lab-only | 1855b9be1c17 | — | Lab/history/manual tooling; superseded TOTP evidence is not current release proof |
| docs/auth-v2/G25-RESULTS.md | lab-only | 0d406ef59f46 | — | Lab/history/manual tooling; superseded TOTP evidence is not current release proof |
| docs/auth-v2/G25-SECURITY-REVIEW.md | lab-only | 0de097ef26cd | — | Lab/history/manual tooling; superseded TOTP evidence is not current release proof |
| docs/auth-v2/IMPLEMENTATION.md | lab-only | f14ed4bda209 | — | Integrate current Auth documentation as developer reference |
| docs/auth-v2/LOST-MAILBOX-RUNBOOK.md | lab-only | ab6347131757 | — | Integrate current Auth documentation as developer reference |
| docs/auth-v2/MOBILE.md | lab-only | dac3e15aa496 | — | Integrate current Auth documentation as developer reference |
| docs/auth-v2/PLAN.md | lab-only | 08a3311f7f90 | — | Integrate current Auth documentation as developer reference |
| docs/auth-v2/POSTMAN-AUTH-V2-COLLECTION.md | lab-only | 16cf7c77013f | — | Integrate current Auth documentation as developer reference |
| docs/auth-v2/POSTMAN.md | lab-only | a55d3fcdf9bf | — | Integrate current Auth documentation as developer reference |
| docs/auth-v2/REACT-INTEGRATION.md | lab-only | 8609820cf60c | — | Integrate current Auth documentation as developer reference |
| docs/auth-v2/TESTING.md | lab-only | fc0c9c633852 | — | Integrate current Auth documentation as developer reference |
| docs/auth-v2/smoke.sh | lab-only | 41e343bb726e | — | Integrate current Auth documentation as developer reference |
| docs/changes/notifications-and-fcm.md | modified | 740e8834ab95 | feda4e8af02e | Preserve original newer FCM content; do not copy stale lab |
| docs/deployment.md | modified | e5bc4075082a | 5daad20a57f6 | Preserve original newer FCM content; do not copy stale lab |
| docs/deployment/hostinger-production-runbook.md | modified | 9e86a8cde48a | eb1d28b68d81 | Three-way review Auth additions; preserve original newer FCM work |
| docs/frontend-api (2).zip | original-only | — | 2e2e51653d49 | Preserve original untracked file; do not delete or overwrite |
| docs/frontend-api.rar | original-only | — | f803b70a0982 | Preserve original untracked file; do not delete or overwrite |
| docs/frontend-api.zip | original-only | — | 9e596b8aad78 | Preserve original untracked file; do not delete or overwrite |
| docs/frontend-api/01-authentication.md | modified | 66579781cf18 | 75715a14d0b4 | Integrate current Auth contract; retain original unrelated frontend docs |
| docs/frontend-api/12-notifications.md | modified | 06a431ef4a70 | d156dc355943 | Preserve original newer FCM content; do not copy stale lab |
| docs/frontend-api/14-flutter-handoff.md | modified | 5ff2b9d3656e | 7cc08fb8451e | Preserve original newer FCM content; do not copy stale lab |
| how --format= --name-only b332cb7 | original-only | — | 528bc1224845 | Preserve original untracked file; do not delete or overwrite |
| phpunit.xml | modified | 59b6eb440c58 | f90447fb1941 | Integrate Auth coverage/config in disposable test workflow; no live DB execution |
| postman/AUTH-V2-MERGE-REPORT.md | lab-only | 6b68eb67afba | — | Review developer documentation only; no automatic runtime/source replacement |
| postman/COOLDOWN-RECOVERY.md | lab-only | 274dc2e4ffe9 | — | Review developer documentation only; no automatic runtime/source replacement |
| postman/MR Ashraf — Authentication V2 · build 2026.10.27-email-otp-cooldown+4281cd02-with-all-responses.postman_collection.json | lab-only | e9b5569a8ca8 | — | Keep private/lab provenance only; exclude deployment and sharing |
| postman/MR Ashraf — Authentication V2 · build 2026.10.27-email-otp-with-response.postman_collection.json | lab-only | 2be2b9a2cc47 | — | Keep private/lab provenance only; exclude deployment and sharing |
| postman/README.md | modified | 464f08bb94e6 | 2fe461c97d4c | Review developer documentation only; no automatic runtime/source replacement |
| postman/docs/auth-v2-frontend/01-AUTH-ARCHITECTURE.md | lab-only | e87e5848305e | — | Preserve current developer docs; lab baselines/audits are provenance, not runtime |
| postman/docs/auth-v2-frontend/02-ALL-REQUESTS.md | lab-only | 2bc46b00392f | — | Preserve current developer docs; lab baselines/audits are provenance, not runtime |
| postman/docs/auth-v2-frontend/03-ALL-RESPONSES.md | lab-only | 5e09027ab95e | — | Preserve current developer docs; lab baselines/audits are provenance, not runtime |
| postman/docs/auth-v2-frontend/04-REACT-SPA-GUIDE.md | lab-only | e279eadce016 | — | Preserve current developer docs; lab baselines/audits are provenance, not runtime |
| postman/docs/auth-v2-frontend/05-FLUTTER-BEARER-GUIDE.md | lab-only | 2e6b940e8bb2 | — | Preserve current developer docs; lab baselines/audits are provenance, not runtime |
| postman/docs/auth-v2-frontend/06-OTP-AND-PASSWORD-RESET.md | lab-only | fafd4959b96d | — | Preserve current developer docs; lab baselines/audits are provenance, not runtime |
| postman/docs/auth-v2-frontend/07-PROFILE-AND-SECURITY.md | lab-only | 0d4535966c99 | — | Preserve current developer docs; lab baselines/audits are provenance, not runtime |
| postman/docs/auth-v2-frontend/08-ERROR-HANDLING.md | lab-only | a914b28b8f67 | — | Preserve current developer docs; lab baselines/audits are provenance, not runtime |
| postman/docs/auth-v2-frontend/09-POSTMAN-USAGE.md | lab-only | eed2adb92c61 | — | Preserve current developer docs; lab baselines/audits are provenance, not runtime |
| postman/docs/auth-v2-frontend/10-END-TO-END-CHECKLIST.md | lab-only | 6404a892b333 | — | Preserve current developer docs; lab baselines/audits are provenance, not runtime |
| postman/docs/auth-v2-frontend/11-VERIFICATION-MATRIX.md | lab-only | bc5e0ce66136 | — | Preserve current developer docs; lab baselines/audits are provenance, not runtime |
| postman/docs/auth-v2-frontend/12-OFFLINE-REPORT.md | lab-only | 0a8cac6bdb4c | — | Preserve current developer docs; lab baselines/audits are provenance, not runtime |
| postman/docs/auth-v2-frontend/README.md | lab-only | e06f53fbda57 | — | Preserve current developer docs; lab baselines/audits are provenance, not runtime |
| postman/docs/auth-v2-frontend/documentation-manifest.json | lab-only | 4d9d572835af | — | Preserve current developer docs; lab baselines/audits are provenance, not runtime |
| postman/docs/auth-v2-frontend/example-merge-audit.json | lab-only | b69253beb3ca | — | Preserve current developer docs; lab baselines/audits are provenance, not runtime |
| postman/docs/auth-v2-frontend/offline-validation.json | lab-only | 2d83eff674d0 | — | Preserve current developer docs; lab baselines/audits are provenance, not runtime |
| postman/docs/auth-v2-frontend/samples/AuthProvider.jsx | lab-only | 14eaaf3f6284 | — | Preserve current developer docs; lab baselines/audits are provenance, not runtime |
| postman/docs/auth-v2-frontend/samples/bearer_client.dart | lab-only | 4147e834c485 | — | Preserve current developer docs; lab baselines/audits are provenance, not runtime |
| postman/docs/auth-v2-frontend/samples/spa-client.mjs | lab-only | bc7eea60557e | — | Preserve current developer docs; lab baselines/audits are provenance, not runtime |
| postman/docs/auth-v2-frontend/source-baseline.json | lab-only | 2bc44dbee99e | — | Preserve current developer docs; lab baselines/audits are provenance, not runtime |
| postman/environments/auth-v2-local.postman_environment.json | lab-only | 184635b89539 | — | Review empty template keys only; preserve existing private runtime values |
| postman/environments/hostinger-dev.postman_environment.json | modified | 000d2ad3e1e1 | 466c3ea035ca | Review empty template keys only; preserve existing private runtime values |
| postman/environments/local.postman_environment.json | modified | 7285e6f43aa8 | b32e301897a6 | Review empty template keys only; preserve existing private runtime values |
| postman/examples/auth-v2.merge-audit.json | lab-only | 9dea031dd041 | — | Preserve canonical examples privately; not runtime deployment content |
| postman/examples/auth-v2.saved-examples.json | lab-only | 39b3956699f1 | — | Preserve canonical examples privately; not runtime deployment content |
| postman/examples/auth-v2.saved-examples.json.before-merge-11859039714b94267a86b2480a5f773803e6e78f83f7dbc055d1167bda036244.bak | lab-only | 11859039714b | — | Keep private/lab provenance only; exclude deployment and sharing |
| postman/examples/auth-v2.saved-examples.json.before-merge-e00956454ffcee754b3bb21ca20c6c16ade13ad8bcaf8f0b7263cf72b3c912e2.bak | lab-only | e00956454ffc | — | Keep private/lab provenance only; exclude deployment and sharing |
| postman/generator/auth_v2_collection.php | lab-only | 8515df6268c4 | — | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/generator/build.php | modified | ca52c5ccbc51 | c156a28ecfb7 | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/generator/build_auth_v2.php | lab-only | efeabca0b69f | — | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/generator/build_frontend_docs.cjs | lab-only | de82f9d3c645 | — | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/generator/examples.php | lab-only | babc35e0549d | — | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/generator/folders_auth_v2.php | lab-only | 2f9a167a8455 | — | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/generator/folders_read.php | modified | 1650ebbded49 | d33c1b1e54d4 | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/generator/folders_write.php | modified | 16d5b5eed123 | 3feae5b5860e | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/generator/frontend_contracts.cjs | lab-only | ca3eb685b663 | — | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/generator/frontend_safe.cjs | lab-only | 5122f6fd55d1 | — | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/generator/import_captured.php | lab-only | 8a7dca003fc7 | — | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/generator/import_examples.php | lab-only | 3e56da57a88d | — | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/generator/lib.php | modified | 41d1f88381a8 | a18979867c6b | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/generator/merge_examples.php | lab-only | 4e0cea31f109 | — | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/generator/merge_examples_test.php | lab-only | 0f8ae8adacab | — | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/generator/sandbox_sim.cjs | lab-only | fc6691382e1d | — | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/generator/scripts.php | modified | c801d7ecb092 | 323ffa2b743f | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/generator/verify.php | modified | 66a23902f760 | ca67499fa73f | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/generator/verify_frontend.cjs | lab-only | 531d1f86d742 | — | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/generator/verify_merge.cjs | lab-only | 6c481fdb57a3 | — | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/generator/verify_safety.inc.php | modified | 1ce072c1e5c6 | caf0f836930a | Optional developer tooling; retain safety fixes; review lab-specific dependencies before porting |
| postman/mr-ashraf-api.postman_collection.json | modified | d6e4b9044b93 | 76b2ab37cf9d | Keep provenance; regenerate only after approval; not authoritative share artifact |
| postman/mr-ashraf-auth-v2-frontend-safe.postman_collection.json | lab-only | 88d4b5488bf6 | — | Current shareable developer artifact; preserve all 164 examples |
| postman/mr-ashraf-auth-v2-merged.postman_collection.json | lab-only | 9e9d36c7c90c | — | Keep provenance; regenerate only after approval; not authoritative share artifact |
| postman/mr-ashraf-auth-v2.postman_collection.json | lab-only | 686b816f6247 | — | Keep provenance; regenerate only after approval; not authoritative share artifact |
| postman/tools/auth-v2-merge-build/environments/auth-v2-local.postman_environment.json | lab-only | 184635b89539 | — | Keep private/lab provenance only; exclude deployment and sharing |
| postman/tools/auth-v2-merge-build/mr-ashraf-auth-v2.postman_collection.json | lab-only | 9e9d36c7c90c | — | Keep private/lab provenance only; exclude deployment and sharing |
| postman/tools/frontend-safe-build/environments/auth-v2-local.postman_environment.json | lab-only | 184635b89539 | — | Keep private/lab provenance only; exclude deployment and sharing |
| postman/tools/frontend-safe-build/mr-ashraf-auth-v2.postman_collection.json | lab-only | 4bd6f55c1cc5 | — | Keep private/lab provenance only; exclude deployment and sharing |
| postman/tools/read-lab-otp.sh | lab-only | 1ed3a50b68af | — | Keep private/lab provenance only; exclude deployment and sharing |
| routes/api.php | modified | f3d83efa9c35 | 1a43971da11e | Integrate Auth V2 hunks; preserve unrelated original behavior |
| routes/console.php | modified | 81e7061918fd | 085f96219fac | Integrate Auth V2 hunks; preserve unrelated original behavior |
| tests/Concerns/InteractsWithAdminOtp.php | lab-only | bbd7598d3960 | — | Integrate Auth coverage/config in disposable test workflow; no live DB execution |
| tests/Concerns/InteractsWithAdminSpa.php | lab-only | 59d65f27b1e3 | — | Integrate Auth coverage/config in disposable test workflow; no live DB execution |
| tests/Feature/AdminSeedCredentialsTest.php | modified | ff6321bd804b | 928afda65a5c | Integrate Auth coverage/config in disposable test workflow; no live DB execution |
| tests/Feature/AuthHardeningTest.php | modified | b690e4abb4be | aadcdc306292 | Integrate Auth coverage/config in disposable test workflow; no live DB execution |
| tests/Feature/AuthTest.php | modified | 71a4085784e0 | 285bac87d432 | Integrate Auth coverage/config in disposable test workflow; no live DB execution |
| tests/Feature/BearerOtpTest.php | lab-only | 565963af3952 | — | Integrate Auth coverage/config in disposable test workflow; no live DB execution |
| tests/Feature/ExactIdentifierTest.php | lab-only | 5755f43a9beb | — | Integrate Auth coverage/config in disposable test workflow; no live DB execution |
| tests/Feature/MaintenanceHygieneTest.php | modified | 09090c438351 | 193ffee15fb9 | Integrate Auth coverage/config in disposable test workflow; no live DB execution |
| tests/Feature/NotificationPushTest.php | modified | a5761c1ac2e8 | 3c8b428e6fe7 | Preserve original newer FCM content; do not copy stale lab |
| tests/Feature/PhoneNumberValidationTest.php | modified | 0219bd7cf465 | 23f677f87cab | Integrate Auth coverage/config in disposable test workflow; no live DB execution |
| tests/Feature/ProductFeaturedReferenceTimeTest.php | modified | fd57a91fe354 | 3d827bec4a86 | Integrate Auth coverage/config in disposable test workflow; no live DB execution |
| tests/Feature/ProductionHttpPolicyTest.php | modified | 6a131a303878 | a96bff49e656 | Integrate Auth coverage/config in disposable test workflow; no live DB execution |
| tests/Feature/ScratchTest.php | modified | 64213e1201f5 | a0dc4c9f8f75 | Integrate Auth coverage/config in disposable test workflow; no live DB execution |
| tests/Feature/SessionAuthLifecycleTest.php | lab-only | c009dfaffe96 | — | Integrate Auth coverage/config in disposable test workflow; no live DB execution |
| tests/Feature/SessionAuthLoginTest.php | lab-only | 84190f41ecd0 | — | Integrate Auth coverage/config in disposable test workflow; no live DB execution |
| tests/Feature/SessionAuthRemediationTest.php | lab-only | a69c621a1b5f | — | Integrate Auth coverage/config in disposable test workflow; no live DB execution |
| tests/Feature/SessionAuthSecurityTest.php | lab-only | 97d38807132e | — | Integrate Auth coverage/config in disposable test workflow; no live DB execution |

The report itself is excluded from the original 656-file lab snapshot. Source and Git preservation are checked again after report creation. This plan stops here; implementation requires approval.
