# MR Ashraf Backend — Project Instructions for Claude Code

This file is the authoritative, project-specific instruction file for the MR Ashraf backend.
Read it fully before making any change.

## 0. Instruction priority

1. Explicit instructions from the user for the current task.
2. Authoritative MR Ashraf requirements in this file (sections 4–13).
3. Established canonical architecture / source-of-truth logic (section 14).
4. `AGENTS.md` (Laravel Boost guidelines) and `.agents/skills/**`.
5. General Laravel conventions and best practices.

Existing code is NOT automatically a requirement. If the implementation conflicts with an
authoritative requirement here, treat it as a possible bug or incomplete implementation — never
redefine the requirement to match the code, and never silently change a requirement.

## 1. Laravel Boost / AGENTS.md

- Laravel Boost is already installed. Do NOT run `composer require laravel/boost`, `php artisan boost:install`, or `php artisan boost:update` unless the user explicitly asks.
- Follow `AGENTS.md` for Laravel/PHP/PHPUnit/Pint conventions. It is subordinate to this file.
- Boost skills live in `.agents/skills/` (e.g. `laravel-best-practices`, `testing-best-practices`, `infer-conventions`). Read the relevant `SKILL.md` when working in that area.
- If Boost MCP tools (`search-docs`, `database-schema`, `database-query`, …) are unavailable in this session, use `php artisan` commands and direct file reads instead.
- Keep Boost guidelines in `AGENTS.md`, not here. If a Boost command ever injects a `<laravel-boost-guidelines>` block into this file, tell the user rather than letting it replace these instructions.

## 2. Project identity and scope

- API-first Laravel backend for the MR Ashraf project, consumed by separate frontend/mobile clients.
- V1 has exactly ONE Admin account/entity (`User`). There are NO public user accounts and NO supplier accounts.
- Do not introduce roles/permissions, customer auth, supplier auth, merchant accounts, or other account types unless explicitly requested.
- The Admin manages platform content and marketplace/content data.
- V1 intentionally does NOT include: cart, checkout, orders, payments, subscriptions, internal messaging, delivery platform, reports/charts/activity logs, ERP, page-builder functionality, or admin control over rearranging/hiding/reordering homepage sections.
- Architecture may stay reasonably extensible, but do not overengineer future functionality.

## 3. Working rules (every task)

Before implementing:
1. Inspect the relevant existing code first.
2. Identify the canonical service/scope/helper (section 14) and reuse it.
3. Trace ALL affected endpoints and contexts (Public / Admin / Trashed; index / show / nested / includes).
4. Do not duplicate canonical business logic.
5. Do not make unrelated changes; do not silently expand scope.
6. Do not assume ambiguous business behavior. If a requirement is genuinely unknown and materially affects the implementation, report it and ask.
7. Preserve established API contracts unless the task explicitly changes them.
8. Prefer focused fixes over broad refactors.

Architecture rules:
- Controllers stay thin.
- Form Requests for validation; API Resources for serialization; services for domain writes and lifecycle behavior; model scopes/query builders for reusable reads, filtering, and counts.
- Resources are query-free. Never solve missing counts/relations by querying inside a Resource — prepare them in the query/context logic.
- Use transactions for multi-record writes.
- File lifecycle: store new file → DB transaction → remove the new file on rollback/failure → delete replaced/removed physical files only after a successful commit.
- Do not implement speculative "best practice" features that were not requested, and do not replace project business rules with generic Laravel assumptions.

### Scope discipline (critical)

DO NOT INVENT SCOPE. Implement the requested fix plus directly-related changes only.
Do not add new features, database abstractions, roles, statuses, tables, API fields, endpoints, or packages unless required by the task or an authoritative requirement.
Report possible improvements outside the request separately and wait for approval.

### Existing bugs and legacy code

- The repo may contain bugs, commented-out old implementations, temporary debug code, and partially migrated architecture.
- Do NOT treat a known bug as intended architecture.
- If the current task asks to fix behavior that conflicts with a requirement here, fix it — do not preserve the bug.
- Do NOT opportunistically fix unrelated bugs; report them separately.
- Commented-out code is NOT authoritative.
- `plan.md` (an old audit plan, kept as history) is NOT architectural guidance. The former root-level scratch/debug/fix scripts (`scratch*.php`, `test_*.php`, `fix_*.php`, `fix_*.py`) were removed from the repository (git history keeps them); never re-add or run such scripts (the `fix_*` ones rewrote source files).
- The existence of a canonical helper does not prove it is correct; verify its behavior against this file.

## 4. API response contract

Success envelope:
```json
{ "success": true, "message": "...", "data": ..., "meta": ..., "links": ... }
```
Error envelope:
```json
{ "success": false, "message": "...", "errors": ... }
```

Product, Supplier, and Category COLLECTION endpoints:
```json
{ "success": true, "message": "...", "data": [], "meta": {}, "links": {} }
```
- `data` MUST be a JSON array — for `paginate=true` AND `paginate=false/0`. Empty collections are `[]`.
- Never produce object-shaped collection data such as `{"0": {...}, "1": {...}, "meta": {...}}`.
- No module wrappers (`data.products`, `data.suppliers`, `data.categories`).
- `meta` and `links` are top-level, never inside `data`. Preserve the established top-level collection envelope consistently across Product/Supplier/Category collections.
- For `paginate=false/0`: do not invent fake cursor-pagination values. Where the shared response formatter defines the empty `links`/`meta` representation, reuse it rather than creating endpoint-specific variants.
- Cursor guard (`PaginatesCollections`, every cursor-paginated collection, Public and Admin): a decodable `cursor` must carry exactly the query's actual ORDER BY columns, each with a scalar value; otherwise 422 with `errors.cursor` and `errors.code = "INVALID_CURSOR"` (`App\Exceptions\InvalidCursorException`; the client restarts from the first page). This covers cursors from a former ordering, search toggled on/off between pages, and missing/extra/non-scalar keys. Unchanged: valid cursors, undecodable cursors (first page, 200), `paginate=0` (cursor ignored). Not detected: a cursor reused with other filter/search values but the same sort columns. Live data may shift between pages (no snapshot); only a row whose sort value changes mid-traversal (e.g. a count) can repeat or be skipped. Do not add custom cursor encoding or snapshots.
- `meta.count` = number of top-level resources in the current response/page.
- `meta.total_count` = total DISTINCT top-level resources matching the full current query/filters, before cursor/limit, computed efficiently in SQL (never by fetching all rows).
- Product collections only (Public index / Supplier products / similar / supplier-other, Admin index / trashed): `meta.filterable_count` = the products of that SAME filtered set (search and every filter, `price_ranges` included, before cursor/limit) whose price is announced (`price > 0`), via `Product::filterableCount` (one extra aggregate query). `total_count` is unchanged and still counts every product.
- Trash collections: `meta.total_trashed` = total distinct currently soft-deleted records of that module, before optional narrowing filters.
- Aggregate admin trash counts: `GET /api/v1/admin/trashed-counts`.

### Request bounds and rate limits

- Index request bounds (`App\Support\LimitPolicy`, `config('mr_ashraf.index_filters')`): `search` max 100 characters (`LimitPolicy::searchRules()`) and `supplier_ids[]` / `category_ids[]` / `price_ranges[]` max 50 items (`LimitPolicy::filterArrayRules()`) in `ProductIndexRequest`, `SupplierIndexRequest` and `CategoryIndexRequest` — shared by the Public, Admin and nested collections. Reuse these helpers for any new index filter; never hardcode the numbers. Exceeding them is a standard 422 on the param key. `SupplierIndexRequest` checks `category_ids.*` existence with ONE query for the whole array (same key and message as `exists:categories,id`).
- Public read API: the 20 non-catalog `public/*` routes share the named limiter `public-api` (per client IP, `config('mr_ashraf.public_api.rate_limit_per_minute')`, env `PUBLIC_API_RATE_LIMIT_PER_MINUTE`, default 120; `AppServiceProvider`). The 4 catalog routes keep only their own limiters (`catalog-*`) and must never be added to `public-api`. Auth throttles (login 5, forgot-password 3, verify-otp 5, reset-password 5 per minute) are independent per-IP named limiters `auth-<endpoint>` (`AppServiceProvider::AUTH_RATE_LIMITS`, used in `routes/api.php`): each endpoint has its own counter, never a shared `throttle:N,1` key; Admin routes are not throttled. A 429 uses the standard envelope with `errors.retry_after_seconds` (a `Retry-After` header only on catalog routes). Limits key on the connection IP; trusted proxies are not configured (changing that needs a separate review).

### Foreign-key response rule

Requests and filters may accept FK IDs. Responses must NOT expose raw relationship FK fields (`supplier_id`, `category_id`, `parent_id`). Each resource's own `id` stays. Represent relationships via Resources/relationship objects.

## 5. Authentication

- One Admin `User`. Login with email + password OR phone + password.
- Sanctum bearer tokens:
  - access token: ability `access`, lifetime 2 hours
  - remember/refresh token: ability `refresh`, lifetime 14 days
- One active Admin session in V1: successful login revokes previous tokens. Refresh rotates/replaces the token pair.
- Protected admin routes require the Sanctum `access` ability.
- Password reset: OTP sent by EMAIL, valid 5 minutes; successful verification yields a one-time reset grant valid 10 minutes.
- Email change: requires current password; OTP sent to the NEW email; successful verification changes the email.
- Phone change: requires current password; OTP sent to the CURRENT email; successful verification changes the phone. `new_phone` follows the shared phone rule (section 15.1), stays unique and confirmed.
- Login / forgot-password / verify-otp / reset-password `identifier` is NOT format-validated: exact match on `users.phone` (or email), no normalization.
- Password/email/phone security changes revoke active tokens per the established implementation.
- Do not add SMS/WhatsApp OTP unless explicitly requested.

## 6. Category domain

- Exactly two levels: Parent → Child. No deeper nesting.
- Products store ONLY `category_id` (never add `subcategory_id`). A product may reference a Parent or a Child.
- Parent image: required. Child image: optional/nullable; if absent the API returns null as established by the Resource — no placeholder.
- No Category catalog cover: the Parent `image` is both its catalog TOC thumbnail and its catalog cover page (`CatalogSnapshotLoader` → `CategorySection::image`). There is no `categories.catalog_cover` column, request field or `catalog_cover_url` (removed before production; a `catalog_cover` sent to the Category endpoints is ignored). Migration `2026_10_24_000000_drop_legacy_catalog_cover_from_categories` drops the obsolete column from databases migrated earlier (no-op on a fresh database). `suppliers.catalog_cover` is a separate, current feature.
- `name` max 20 characters for Parent AND Child on Create and Update (`config('mr_ashraf.content_limits.category_name')`, env `CATEGORY_NAME_MAX_LENGTH`); never truncated. Legacy compatibility: on Update a name identical to the stored one passes even when longer (`App\Rules\MaxLengthUnlessUnchanged`); any new or changed name must fit. See section 15.1.
- If Child → Parent conversion is supported, the resulting Parent must satisfy the required-image invariant. Parent → Child may keep its existing image unless explicitly removed under allowed validation.
- Category Index must NOT implicitly force Parent categories:
  - `parent_only=1` → Parent categories only.
  - `parent_only` absent → no implicit Parent-only filter.
  - `parent_only=0` (if supported) behaves as false.
- Product filtering by category (`category_ids[]`):
  - Selecting a Parent expands to that Parent + its direct Children applicable to the context:
    - Public: eligible direct Children.
    - Admin: active (non-soft-deleted) direct Children, including hidden Children.
  - Selecting a Child → that Child only.
  - Arbitrary OR combinations are supported (children of one parent, children across parents, multiple parents, mixed parent+child). Deduplicate expanded IDs.
- Admin Category ordering (index, `/children`, the `children` include): newest first, `created_at` DESC → `id` DESC; Trash: `deleted_at` DESC → `id` DESC; with an active `search` both put the Public `search_relevance` tiers first (below).
- Public Category ordering: greatest EFFECTIVE applicable product count, then stable `id` tie-break.
  - With an active public `search` (all public Category collections): `search_relevance` first — exact name > name prefix > name contains > the remaining matches (Parent / Child name) — then effective count DESC, `id` DESC. Membership is unchanged.
- Public Category COLLECTIONS and TREES never return an empty Category (`Category::scopeWithPublicProducts`):
  - Child: returned only with ≥1 publicly eligible Product assigned directly to it.
  - Parent: returned only with ≥1 publicly eligible Product on itself OR on one of its direct Children.
  - Applies to the public Category index, `/categories/{id}/children`, Supplier categories, the public `children` include, category search matches, the public Parent `children_count` and the public statistics `categories_count`.
  - Public single-Category show and `/categories/{id}/children` return 404 (`القسم غير متاح.`) when the requested Category itself is empty; an eligible non-empty Parent whose Children are all empty returns 200 with `data: []` from `/children`.
  - It does NOT apply to single relationships (a Product's `category` / `parent`), to Product eligibility or Product category filtering, or to Admin/Trashed contexts.
- CategoryResource aggregates (per context — see section 10.1):
  - Parent: `children_count` = direct applicable Children; `products_count` = applicable direct Parent Products + applicable Products of direct applicable Children.
  - Child: `children_count` = 0; `products_count` = applicable Products directly assigned to that Child.
- Counts are prepared by query/context logic, never queried from CategoryResource.

## 7. Supplier domain

- `name` = showroom/business name; `manager` = responsible person.
- `name` max 50 characters on Create and Update (`config('mr_ashraf.content_limits.supplier_name')`, env `SUPPLIER_NAME_MAX_LENGTH`); never truncated. On Update an unchanged legacy name longer than the limit passes (`MaxLengthUnlessUnchanged`). See section 15.1.
- Has: description, logo, cover, `catalog_cover`, `is_verified`, `is_visible`, exactly one phone, exactly one WhatsApp.
- `catalog_cover` (catalog-only cover, separate from `cover`): OPTIONAL on Create and Update. None ⇒ the approved default cover asset (`catalog-templates/assets/images/default-supplier-cover.webp`, embedded by `CatalogAssets::defaultSupplierCoverDataUri()`, a required and fingerprinted design file — never deleted, never exposed by an endpoint). Update: omitted/null keeps it; a new file replaces it (old file deleted after commit); `remove_catalog_cover=1` sets it to null (default cover again; old file deleted after commit) and cannot be combined with a new `catalog_cover` (422). Exposed only in Admin/Trashed responses as `catalog_cover` (custom URL, or null = default cover); directory `suppliers/catalog_covers`. Never a readiness blocker.
- `description` max 180 characters on Create and Update (`config('mr_ashraf.content_limits.supplier_description')`, env `SUPPLIER_DESCRIPTION_MAX_LENGTH`); never truncated. On Update an unchanged legacy description longer than the limit passes (`MaxLengthUnlessUnchanged`); it still cannot be cleared.
- Does NOT have: account/login, email, address, social links, trust score.
- Create requires phone and WhatsApp. PATCH may omit them (existing values preserved); if supplied they update; an update must never leave a required contact missing/empty. Both follow the shared phone rule (section 15.1); on Update an unchanged stored legacy number passes.
- Membership duration = completed, non-negative full years since created/joined time.
- Verification is NOT part of public eligibility.
- Ordering — Public: `products_count DESC` (publicly eligible Products, the same prepared count the Resource returns), then `created_at DESC`, then `id DESC`; verification does not affect the order (`Supplier::scopeApplyIndexSort` wraps the query with `fromSub` so cursor pagination runs on real columns). Admin: `created_at DESC, id DESC`; Trash: `deleted_at DESC, id DESC`; with an active `search` both put the same `search_relevance` tiers first.
  - With an active public `search`: `search_relevance` first — exact name > name prefix > name contains > manager contains > the remaining matches (Category / Parent Category names through Products) — then the public order above. Membership is unchanged.
- Public index filter `verified` (`App\Http\Requests\Supplier\PublicSupplierIndexRequest`, public only — the shared `SupplierIndexRequest` is unchanged): `1` ⇒ verified Suppliers only (applied before `total_count` and pagination); `0` or omitted ⇒ no filter; invalid ⇒ 422. Public has no unverified-only filter.
- Admin filter `verified` (`App\Http\Requests\Supplier\AdminSupplierIndexRequest`, on `admin/suppliers` AND `admin/suppliers/trashed`): `1` ⇒ verified only, `0` ⇒ unverified only, omitted/empty ⇒ all; invalid ⇒ 422; applied before `total_count` and pagination (`total_trashed` stays the whole trash). The Public meaning of `0` (no filter) is unchanged.
- A decodable public Supplier cursor not matching the current ordering (e.g. from the former verified-first order, or search toggled) is rejected by the shared cursor guard (section 4: 422, `INVALID_CURSOR`) so the client restarts from the first page; undecodable cursors keep the paginator default (first page). Live data may shift between page requests (accepted for V1).
- Supplier categories are DERIVED THROUGH PRODUCTS (no Supplier–Category pivot):
  - Product on a Parent → that Parent; Product on a Child → the Child's Parent.
  - Return DISTINCT Parent Categories.
  - `SupplierService::loadDerivedCategories` is canonical — do not bypass it with competing logic.
- `parent_categories_count` uses the same conceptual distinct mapped Parent set.
- Public derived categories/counts use canonical publicly eligible Products. Admin active derived categories/counts use non-soft-deleted Products, including hidden ones. Trashed derivation follows section 10.1.
- Category Resources serialized inside Supplier categories carry GLOBAL Category counts for the current context (Public/Admin/Trashed) — never counts restricted to that Supplier.

### 7.1 Supplier catalog PDF

- Public, account-free API (contract: `docs/catalog-api.md`): `GET /public/suppliers/{supplier}/catalog/eligibility`, `POST` / `GET /public/suppliers/{supplier}/catalog` (request / Smart Polling status) and `GET …/catalog/download`. `{supplier}` is a numeric id (no model binding). Every response is `Cache-Control: private, no-store`; each route has two limits (per IP + Supplier and per IP; `config('mr_ashraf.catalog.public')`).
- Readiness (`App\Support\Catalog\CatalogReadiness`, evaluated on one consistent snapshot): feature enabled, a public Supplier with at least `catalog.min_products` (8) publicly eligible Products, a Supplier logo, an image on every Parent Category in its catalog (TOC thumbnail and cover page), a custom Supplier `catalog_cover` file only when one is set (none ⇒ default cover), and every mandatory image present with a valid path (see the class for the full list). A missing required design file (stylesheet, font, logo, default cover) fails closed: no content key, the public endpoints answer `temporarily_unavailable` (logged as `catalog.assets_unavailable`).
- Generation is on demand only (never on Admin edits): the request records it in `supplier_catalogs`; the direct-cron worker `catalogs:generate` (`App\Services\CatalogGenerationService`) makes at most one attempt per run under a global cache lock and fenced row leases, renders through Cloudflare Browser Run, and stores the PDF on the private `catalogs` disk. `catalogs:clean` removes superseded PDFs and image-cache entries. Delivery (`App\Services\CatalogDeliveryService`) recomputes the content key before serving a download. The whole feature is off unless `CATALOG_ENABLED=true`. No queue worker, WebSocket or long-running process.

## 8. Product domain

- Public immediately after creation unless lifecycle visibility blocks hide it. No draft/active workflow in V1.
- Fields: name, required price, supplier, description, one `category_id`, fixed specification fields, country of origin, delivery information.
- `name` max 50 characters (`config('mr_ashraf.content_limits.product_name')`, env `PRODUCT_NAME_MAX_LENGTH`) and the optional `description` max 180 characters (`config('mr_ashraf.content_limits.product_description')`, env `PRODUCT_DESCRIPTION_MAX_LENGTH`; it also keeps the `MaxUtf8Bytes` TEXT byte bound) on Create and Update; never truncated. On Update an unchanged legacy value longer than the limit passes (`MaxLengthUnlessUnchanged`); `description: null` still clears it. See section 15.1.
- Price is an OPTIONAL "from" price (`products.price` DECIMAL(10,2) NULL). NULL and 0 both mean "no announced price" (`App\Support\ProductPrice`, `Product::scopeWithAnnouncedPrice`): PUBLIC Product responses omit the `price` key (never null / 0) while ADMIN Product responses (`/admin/*`, incl. trash, write responses and Admin includes) always return the stored value (null, 0 or the price) for the dashboard form; the catalog hides that product's price line, and `price_ranges` never matches it. Stored values are never rewritten (a stored 0 stays 0); 0 remains a valid input. Create: omitted / null / empty ⇒ NULL. Update: omitted keeps it, null / empty clears it. No `price_to` or discounts unless explicitly requested.
- Images: minimum 1, maximum 7, exactly one primary. No image reordering (established behavior is delete/re-add).
- Colors: ONE database string field holding free-form multi-value text (e.g. `"beige / brown"`). Do NOT convert it to JSON, array storage, a colors table, or a color relation unless explicitly requested.
- Specifications are fixed fields/columns — do not convert to dynamic JSON specs unless explicitly requested.
- Each of the six specification VALUES (`Product::SPECIFICATION_FIELDS`: `base_material`, `color`, `size`, `style_pattern`, `pieces_count`, `manufacturing_origin_country`) is max 40 characters on Create and Update (`config('mr_ashraf.content_limits.product_specification_value')`, env `PRODUCT_SPECIFICATION_VALUE_MAX_LENGTH`). Not applied to the Product name or description (they have their own limits) or to specification labels; column types/lengths unchanged; never truncated. On Update an unchanged legacy value longer than the limit passes (`MaxLengthUnlessUnchanged`); omitted ⇒ untouched, `null` ⇒ cleared. See section 15.1.
- "New": computed automatically, 3 days (72 hours) from `created_at`. Admin does not control it. No `new_until` field.
- Featured: Admin sets start/end date-times; can be cancelled early. Currently Featured = schedule contains the evaluation time AND not cancelled.
- Collection ordering:
  - PUBLIC (every public Product collection: index and filters, Supplier Products, Category filter, Similar, Supplier Other, Supplier and Category `products` previews): `created_at` DESC → `id` DESC. Featured Products do NOT lead (an approved change of the former Featured-first rule); Featured filters, `is_featured` and `featured_reference_time` are unchanged. `new=1` keeps its eligibility (`new_started_at`) and still sorts by `created_at`.
  - ADMIN: `created_at` DESC → `id` DESC (also for `new=1` and the Admin `products` previews); Featured does NOT lead (approved change). TRASHED: `deleted_at` DESC → `id` DESC. `is_featured`, the Featured filter and `featured_reference_time` are unchanged.
  - The PDF catalog keeps its own order (`CatalogSnapshotLoader`), unaffected.
- Search is a BACKEND responsibility (frontend sends raw input; no frontend tokenization). Matches:
  Product name, Supplier name, Supplier manager, assigned Category name, and Parent Category name when assigned to a Child.
  Do NOT search Product description unless the requirement changes.
  - Public relevance (non-empty `search`): `search_relevance` DESC — exact name > name prefix > name contains > assigned Category name > Parent Category name > Supplier name > Supplier manager — then `created_at` DESC → `id` DESC. Ranking only orders the matched rows (membership, LIKE escaping and collation unchanged); `App\Support\SearchRelevance` builds it inside the wrapped query so the cursor uses a real column.
  - Admin and Trashed search use the same relevance tiers (Products, Categories, Suppliers), then the context order above (`created_at` DESC or, in trash, `deleted_at` DESC) → `id` DESC. Ranking never adds rows: Admin still includes hidden records, Trashed only soft-deleted ones.
- Filters compose together: `category_ids[]`, `supplier_ids[]`, `price_ranges[]`, `search`, `featured`, `new`.

## 9. Public eligibility

`Product::publiclyEligible()` is the single source of truth. Never duplicate an approximate version in controllers/services.

A publicly eligible Product requires:
- Product visible and not soft-deleted;
- Supplier visible and not soft-deleted;
- Category visible and not soft-deleted;
- if the Category is a Child, its Parent visible and not soft-deleted.

Supplier verification is NOT part of eligibility.

Reuse it for public Product lists, Product-dependent public counts, public Supplier category derivation, public nested Product-dependent relationships, and any public query whose meaning depends on eligible Products.

## 10. Lifecycle and provenance

`LifecycleService` is canonical for Hide, Show, Soft Delete, Restore, provenance, and lifecycle recalculation/cleanup. Do not manipulate `is_visible` / `deleted_at` in domain flows in a way that bypasses it.

- Category, Supplier, and Product each support Hide, Show, Soft Delete, Restore, Force Delete.
- Hide ≠ Delete. Show ≠ Restore. Restore must preserve independent/manual hidden state.
- `visibility_blocks` and `deletion_blocks` record overlapping causes. Schema columns: `blockable_type`, `blockable_id`, `source_type`, `source_id`. Never use obsolete `target_type`/`target_id`.
- Morph aliases are enforced: `category`, `supplier`, `product`, `user`. In raw polymorphic queries use `getMorphClass()`; never assume FQCN values.
- Multiple causes coexist. If a target is already hidden/deleted and another valid cascade source applies, that additional cause must still be recorded.
- Visibility: ≥1 visibility block ⇒ hidden; 0 ⇒ visible.
- Deletion: ≥1 deletion block ⇒ soft-deleted; removing one source must NOT restore while another deletion source remains.
- Direct/manual action uses self as source.
- Cascade sources: Parent Category action → source stays that Parent for affected descendants/products; Child Category action → the Child; Supplier action → the Supplier; direct Product action → the Product.
- Force delete (Category, Supplier, Product) follows the established domain force-delete flow and must: (1) perform required domain cascade/related-row cleanup, (2) clean provenance by exact polymorphic identity (type + id — never id alone), (3) commit DB work, (4) delete physical files after a successful commit.
  - Do NOT add a new "must be soft-deleted first" restriction. Whether an endpoint permits force-deleting an active record is preserved from the established API behavior unless the user explicitly changes it.

### 10.1 Context semantics for counts and relationships

PUBLIC
- Product-dependent counts use canonical publicly eligible Products.
- Public Category/Supplier eligibility and relationships respect the public eligibility rules.

ADMIN (active)
- Count active (non-soft-deleted) applicable records. Hidden records DO count unless a specific endpoint requirement explicitly says otherwise.
- Category:
  - Parent `children_count` = direct non-soft-deleted Children, including hidden.
  - Parent `products_count` = non-soft-deleted Products assigned directly to the Parent + non-soft-deleted Products assigned to its direct non-soft-deleted Children, including hidden.
  - Child `products_count` = non-soft-deleted Products assigned directly to that Child, including hidden.
- Supplier: counts use non-soft-deleted Products, including hidden.

TRASHED
- Trashed relationships/counts use the provenance-aware Trashed context.
- Soft-deleted dependencies must not disappear merely because the related row is soft-deleted; use context-specific `withTrashed` behavior where required.
- Do NOT replace provenance-aware Trash semantics with generic "count every `withTrashed` row" logic.
- Category Trash hierarchy follows Cases A/B/C (section 10.3).
- Supplier Trash Product/category derivation must preserve Supplier-source deletion provenance and overlapping deletion causes.
- If a particular Trashed count is not fully defined by these rules and the lifecycle rules, do not invent semantics — ask before changing it.

### 10.2 Create/Update visibility

- `is_visible` is accepted where established on Create and Update.
- Create: omitted ⇒ visible; `false` ⇒ create the appropriate self visibility provenance. Product creation must also inherit valid visibility provenance from hidden dependencies.
- Update `false` / Hide ⇒ record a visibility cause with this entity as source (on itself and on its lifecycle targets, per the cascade rules).
- Update `true` / Show (Category, Supplier, Product):
  - remove visibility provenance whose SOURCE is this entity — including the blocks this entity previously cascaded to its own lifecycle targets;
  - do NOT remove blocks created by other independent sources;
  - recalculate physical visibility from the remaining blocks.
  - Example: showing a Parent Category removes that Parent's cause from itself, its affected descendants, and affected Products, but not Supplier/Product/other-Category causes.
  - This is NOT "remove only the row where blockable = self".
- `is_visible=true` must never bypass another active visibility cause.

### 10.3 Trash / Restore semantics

Overlapping deletion causes are intentional. Category trash hierarchy:
- Case A — Child deleted only because its Parent was deleted: show it nested under the deleted Parent, not as an independent top-level deletion.
- Case B — Child self-deleted while Parent is active: appears independently; restorable subject to lifecycle guards.
- Case C — Child has both Parent-source and self-source deletion blocks: may appear nested under the Parent AND independently as directly deleted.

Restore guards:
- Restoring a Child Category independently while its Parent is still deleted is REJECTED with HTTP 409. Do not accept it by silently removing only the Child's self cause; the Child must not become active while its Parent remains deleted.
- Restoring a Parent removes only the Parent-source deletion cause. A Child that still has its own self deletion cause remains deleted and may then be restored independently.
- A Product cannot be restored while a required Supplier / Category / Parent Category dependency remains deleted (same principle — rejected with a conflict).

`total_trashed` counts DISTINCT records once, even when a Category appears in more than one visual position.

## 11. Featured reference time

Time-derived Featured state must stay stable across one cursor traversal.

For cursor-paginated Product collections whose filtering, serialization (`is_featured`) or ordering depends on Featured state (no ordering does any more; the Featured filter and `is_featured` still do):
- First request: if `featured_reference_time` is absent, the backend generates one timestamp.
- The SAME resolved timestamp is used for Featured filtering AND Featured sorting.
- Response returns `meta.featured_reference_time`.
- Next cursor request: client sends the cursor AND the same `featured_reference_time`; backend validates and reuses it (no new time for the same traversal). A fresh traversal may generate a new one.

Rules:
- `featured_reference_time` is not a database field.
- Do not expose it merely because a Supplier/Category query internally uses Products.
- Single Product Show does not expose it.
- `paginate=false/0` is a one-shot query: it may internally evaluate one consistent "now" but MUST NOT expose `featured_reference_time` metadata.

## 12. Nested and large relationships

- Potentially large collections use dedicated, paginated, filterable nested endpoints built on canonical query logic:
  Supplier → Products, Category → Products, Category → Suppliers, Product → Similar Products, Product → Supplier Other Products.
- Do not embed arbitrarily large Product collections in parent Resources. Safe lightweight includes may exist where already established.
- Unsupported includes return a validation error — never silently build arbitrary or recursive relationships. Avoid recursive include chains.
- Similar Products: same Category, publicly eligible.
- Supplier Other Products: same Supplier, different Category, publicly eligible.

## 13. Platform content

All platform content is Admin-managed. Do not turn any of it into a page builder.

- Contact information: fixed, platform-owned (NOT Supplier data). Fields: phone and WhatsApp (nullable; shared phone rule, section 15.1, an unchanged stored legacy number passes), email, and `location` — ONE nullable free-form text string (max 500 characters, e.g. `"مصر، دمياط، السنانية"`) that replaced the former structured `country` / `city` / `place` address. There is no `address` object; do NOT reintroduce structured address fields, coordinates, or a governorate link unless explicitly requested. Values may appear in several places across the platform.
- Social links: fixed Facebook, X (Twitter), Instagram. Each has an editable nullable URL and show/hide. No add/remove/reorder.
- App links: fixed platform app-download links; editable; URLs nullable. Do not add platforms or dynamic behavior unless requested.
- FAQs: dynamic Admin CRUD. No sort order / reordering has been approved — do NOT add `sort_order` or drag/reorder unless explicitly requested.
- About: managed content per the existing approved implementation.
- Homepage Hero: exactly ONE Hero (model `Hero`, table `heroes`, single row id 1 enforced by the database). The row exists from setup (created by migration, idempotently, never overwriting content) with `title`, `description` and `image` all null until configured. Fields: `image`, `title` (max 30 characters), `description` (max 70 characters; use "description", never "bio"); both limits come from `config('mr_ashraf.content_limits')` (env `HERO_TITLE_MAX_LENGTH` / `HERO_DESCRIPTION_MAX_LENGTH`, defaults 30 / 70). Admin can only view and update it: `GET`/`PATCH /api/v1/admin/platform/hero` (multipart via `POST` + `_method=PATCH`). While unconfigured, a PATCH must supply all three fields; afterwards any subset may be sent, omitted fields (including the image) keep their values, and explicit null/blank/invalid values are rejected. Public `GET /api/v1/public/platform/hero` always returns an object (`{title, description, image}`, all null before configuration; never `data: null`). No create/delete/list/slider/ordering/show-hide/activation. Images use `ImagePolicy::rule()`, the `heroes` directory, and the standard after-commit replacement; the active image is registered in `files:clean-orphans`.
- Terms of Service: managed platform content (required). Inspect the current implementation before working on it; do not invent its structure — ask if it is undefined.
- Platform statistics (public): counts follow the public listing eligibility — `products_count` = publicly eligible Products (`Product::publiclyEligible()`); `categories_count` = publicly eligible NON-EMPTY Categories, Parents AND Children (`Category::publiclyEligible()->withPublicProducts()`, a Child requires an eligible Parent; same set as the public Category listings); `suppliers_count` = ALL public Suppliers (`Supplier::public()`), including Suppliers with zero Products (verification is not a condition). Hidden / soft-deleted / ineligible records are never counted. Years of experience derive from the About start information as established.

### 13.1 Notification feed

- Public feed `GET /public/notifications` (cursor collection, newest publication first) and `GET /public/notifications/new-count` (`after_id` → `new_count`, `latest_id`); contract in `docs/frontend-api/12-notifications.md`. Types: `product_featured` (subject `product_id`) and `supplier_verified` (subject `supplier_id`).
- `App\Services\NotificationService` is the ONLY writer: it records one immutable row per activation (`products.featured_activation_seq` / `suppliers.verification_seq`) inside the subject's write transaction, and publishes it (`published_seq`, allocated under the `platform_notification_locks` row) when the subject is publicly visible and the activation is still current. Write-time recording happens in `ProductService` / `SupplierService`; `notifications:sync` (scheduler, every minute) publishes future Featured starts and subjects shown later — without the scheduler those are not published.
- Type / subject consistency: the database CHECK restricts only `type` (MariaDB refuses a CHECK on the `nullOnDelete()` foreign-key columns); the `PlatformNotification` saving guard requires a known type, only that type's subject column on create, and forbids changing `type` / `product_id` / `supplier_id` later. Bulk updates (publication, push bookkeeping) never touch those columns.
- Force delete: the foreign key nulls the subject; the row stays as history (type kept), never reappears in the feed or `new_count`, is never published or recorded again, and an open push expires as `subject_deleted`. A reused id is a new subject.
- FCM push (`notifications:push`, `App\Services\NotificationPushService`, `App\Support\Fcm`) sends each published, visible notification at most once to a topic; off unless `FCM_ENABLED=true`.

## 14. Canonical code map (verify names at task time)

These are the intended sources of truth. Inspect them before changing related behavior; extend them rather than creating parallel logic.

| Concern | Canonical location |
|---|---|
| Hide / Show / Soft Delete / Restore / provenance / force-delete provenance cleanup / product visibility inheritance | `App\Services\LifecycleService` |
| Category writes, lifecycle targets, hierarchy and restore guards, category ID expansion | `App\Services\CategoryService` |
| Supplier writes, contacts, lifecycle, derived categories | `App\Services\SupplierService` (`loadDerivedCategories`) |
| Product writes, lifecycle, restore guards, force delete (reused by Category/Supplier force delete) | `App\Services\ProductService` (`forceDeleteProducts`) |
| Public Product eligibility | `Product::scopePubliclyEligible` |
| Featured scope / reference time | `Product::scopeFeatured`, `Product::resolveFeaturedReferenceTime` |
| Per-context counts & eager loads (`public` / `admin` / `trashed`) | `Category::scopePrepareResourceContext`, `Supplier::scopePrepareResourceContext`, `Product::scopeWithResourceRelations` |
| Index filtering / sorting / pagination | `applyIndexFilters`, `applyIndexSort`, `paginateOrLimit` scopes on `Category`, `Supplier`, `Product` |
| Cursor compatibility guard (422 `INVALID_CURSOR`) | `App\Traits\PaginatesCollections`, `App\Exceptions\InvalidCursorException` |
| Expired database-cache pruning (never `cache:clear`), Sanctum token pruning, maintenance-mode guards for the direct-cron catalog commands and destructive orphan runs | `App\Console\Commands\PruneExpiredCache` (`maintenance:prune-cache`), `routes/console.php`, `GenerateCatalogs` / `CleanCatalogs`; schedule and production log settings in `docs/deployment.md` |
| Orphan public-image cleanup (quarantine, purge, restore; off by default; hard stops, ratio checks, first-run approval, APP_KEY-keyed owner hash; no-clobber restore) | `App\Services\OrphanImageCleaner`, `App\Support\Storage\OrphanQuarantine`, `ImageStorage::referenceColumns()` (every image column; add new ones here), `files:clean-orphans`, `files:restore-quarantine`; procedure in `docs/deployment.md` |
| Public search relevance / literal LIKE matching | `App\Support\SearchRelevance`, `App\Support\LikeSearch` |
| Index request bounds (search length, filter-array size, collection / preview limits) | `App\Support\LimitPolicy`; `config('mr_ashraf.index_filters')` (search and filter-array bounds), `config('mr_ashraf.collection_limit')` / `config('mr_ashraf.relationship_preview_limit')` (collection and preview limits) |
| Public read rate limiter (`public-api`) and catalog limiters | `App\Providers\AppServiceProvider`, `routes/api.php` |
| Notification recording / publication (only writer), feed model and guard | `App\Services\NotificationService`, `App\Models\PlatformNotification`, `notifications:sync` |
| FCM push delivery | `App\Services\NotificationPushService`, `App\Support\Fcm`, `notifications:push` |
| Catalog PDF readiness, generation worker, delivery and status | `App\Support\Catalog\CatalogReadiness`, `App\Services\CatalogGenerationService` (`catalogs:generate`, `catalogs:clean`), `App\Services\CatalogDeliveryService`, `App\Support\CatalogDelivery`; procedure in `docs/deployment.md` |
| Response envelope & collection formatting | `App\Traits\ApiResponseTrait` (`successResponse`, `errorResponse`, `formatCollectionResponse`), `ProductResource::formatCollectionData` |
| API error mapping | `bootstrap/app.php` (`withExceptions`) |
| Morph map, resource wrapping | `App\Providers\AppServiceProvider` |
| Project config (OTP expiry/cooldown, "new" duration, content limits) | `config/mr_ashraf.php` |
| Update-time length limit that keeps unchanged legacy values editable | `App\Rules\MaxLengthUnlessUnchanged` |

## 15. Established conventions (inspect before relying on details)

- Routes: `routes/api.php` under `/api/v1`, grouped into `auth/*`, `public/*` (including `public/platform/*`), and `admin/*` (`auth:sanctum` + `abilities:access`).
- Controllers are split into `App\Http\Controllers\Admin\…` and `App\Http\Controllers\Public\…`; Form Requests are grouped by module under `App\Http\Requests\{Auth,Category,Product,Supplier,PlatformContent}`.
- Common collection query params: `includes[]`, `paginate`, `limit`, cursor pagination (`cursorPaginate`).
- User-facing API messages are written in Arabic (`APP_LOCALE=ar`); match surrounding messages.
- Files are stored on the `public` disk and exposed through `storage/` URLs.

### 15.1 Content length limits

- Admin-editable length limits live in `config('mr_ashraf.content_limits')` (env-driven, each clamped to `[1, column capacity]`): `supplier_description` (180), `hero_title` (30), `hero_description` (70), `product_specification_value` (40, each of the six specification values), `category_name` (20, Parent and Child), `product_name` (50), `supplier_name` (50), `product_description` (180; clamped to 16,383 like `supplier_description`), `phone` (20). Form Requests read them through config — never hardcode the numbers.
- Limits count Unicode code points (`max:` and `MaxLengthUnlessUnchanged` both use `mb_strlen`), not bytes and not visible characters (grapheme clusters): each Arabic combining mark counts separately (`مُحَمَّد` = 8) and many emoji are several code points (`👍🏽` = 2, `👨‍👩‍👧` = 5). The frontend equivalent is `[...value].length`, not `value.length` / HTML `maxlength` (UTF-16 units) or `Intl.Segmenter` (graphemes). Stored values are never truncated, deleted or rewritten to fit.
- Accepted low-priority observations (deliberately unchanged): the legacy exception is an exact match after the global `TrimStrings` middleware, so a stored value with surrounding whitespace or a different Unicode normalization counts as changed; a malformed/empty env limit is clamped to 1 like the other `content_limits`; the stored value is read at validation time (no lock), acceptable with the single V1 Admin session.
- Legacy compatibility (specification values, Category name, Product name and description, Supplier name and description; not the Hero limits): Store enforces the limit. Update uses `App\Rules\MaxLengthUnlessUnchanged` — a value identical to that record's stored value passes even when over the limit (so a full update payload or an unrelated edit never fails on it); every new or changed value must fit, including a value copied from another field or record.
- Phone / WhatsApp numbers (Admin `new_phone`, Supplier `phone`/`whatsapp`, platform contact `phone`/`whatsapp`): ASCII digits `0-9` with one optional leading `+`, at most 20 characters including the `+` (`config('mr_ashraf.content_limits.phone')`, env `PHONE_MAX_LENGTH`; `App\Rules\PhoneNumber`). Spaces, hyphens, parentheses, letters, Arabic-Indic digits and a misplaced or repeated `+` are rejected; nothing is normalized, converted or truncated; leading zeros are kept; no minimum length; not restricted to Egypt. It checks the format only, not that a number exists. Required/nullable/unique/confirmed semantics are per field as before.
- Stable input rules that are NOT env settings live in `config('mr_ashraf.validation')` and are shared by the Form Requests and the endpoint below: FAQ `question` 255 / `answer` 2000, About `name` 255 / `bio` 5000 / `experience_start_year` 1900..current year, Supplier `manager` 255, contact `email` 255 / `location` 500, social / app link `url` 255, Product `price` 0..99,999,999.99 (`DECIMAL(10,2)`), `images` min 1 (domain invariant), change / reset `password` min 8 (login keeps `min:6` for legacy passwords). OTP length is `OtpService::OTP_LENGTH` (6; generation and `size:` validation). FAQ `answer` and About `bio` updates use `MaxLengthUnlessUnchanged` (unchanged legacy values stay editable). Never hardcode these numbers in a Form Request.
- Image uploads (every image field, through `ImagePolicy::rule()`): ≤ `images.max_kb` (2048 KB), formats jpeg/jpg/png/gif/webp (no SVG), and `App\Rules\CatalogSafeImage`: width ≤ 6000, height ≤ 6000, width × height ≤ 16,000,000 (`config('mr_ashraf.images')`, not env; stricter than the catalog preparer's 8000 / 16M so every accepted image works in the catalog), no CMYK JPEG, no embedded ICC profile over 128 KB. Checked from metadata only (never decoded); RGB, grayscale and transparency are accepted. No minimum dimensions; no server-side resize (bytes stored unchanged). `images.recommended_max_side` (2560) and the per-type catalog sizes are informational only.
- `GET /api/v1/admin/validation-limits` (Admin `access` token) returns these limits plus the image limits and the index query limits (`collections`: `limit`, preview `<relation>_limit`, `search` length, filter-array size, `price_ranges` minimum) from the same config, for the dashboard (keys are only ever added).
- `php artisan content:audit-limits` is a read-only report of stored specification values, Category names, Product names and descriptions and Supplier names (trashed included) that exceed the configured limits, and of stored phone / WhatsApp values breaking the phone rule; it fails with a clear message when the database is unreachable.

## 16. Testing

- PHPUnit Feature tests in `tests/Feature`, using `RefreshDatabase` and in-memory SQLite (`phpunit.xml`); use `Storage::fake('public')` for file behavior.
- Run the narrowest relevant tests: `php artisan test --compact <path or --filter=...>`.
- Run `vendor/bin/pint --dirty --format agent` after modifying PHP files.
- For implementation tasks:
  - add/update focused tests for changed behavior and preserve relevant existing tests;
  - cover success and failure cases;
  - cover Public / Admin / Trashed differences when affected;
  - cover `paginate=false` when collection formatting is affected;
  - cover overlapping provenance when lifecycle behavior is affected.
- Tests using `actingAs()` bypass Sanctum ability checks; use real tokens when token abilities are what's being tested.
- Optional MariaDB verification (never against a real database): `CatalogGenerationMariaDbTest` runs only with `MARIADB_VERIFY=1` and passes `Tests\Support\MariaDbGate` (expected port / database / user / datadir / version, an isolated `127.0.0.1` scratch database, only its grants) before `migrate:fresh`. Other suites run against MariaDB only with the same verified environment and without the tests that run DDL (MariaDB commits DDL implicitly); see `docs/deployment.md` → Platform requirements. Write SQL assertions and `DB::listen` hooks so they work with both SQLite `"x"` and MariaDB `` `x` `` quoting, and never hardcode auto-increment ids.
- Never weaken tests just to make them pass. Never treat `.phpunit.result.cache` as current test status.

## 17. Completion report

When finishing a task, state:
- files changed;
- behavior implemented/fixed;
- tests run and the exact pass/fail result;
- anything not tested;
- unrelated issues noticed (reported, not fixed).
