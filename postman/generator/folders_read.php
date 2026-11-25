<?php

declare(strict_types=1);

/*
 * Read-only folders: setup/preflight, safe auth checks, public API, catalog reads, admin reads.
 * Nothing here changes data (login rotates the Admin session — see README).
 */

function rep(string $key, int $n, callable $value): array
{
    $q = [];
    for ($i = 0; $i < $n; $i++) {
        $q[] = [$key, $value($i)];
    }

    return $q;
}

function pub(array $o): array
{
    return req($o + ['auth' => 'public', 'method' => 'GET']);
}

function adm(array $o): array
{
    return req($o + ['auth' => 'access', 'method' => 'GET']);
}

/**
 * Listing total vs. statistics without flakiness: equal → pass; different → re-read the
 * statistics; changed meanwhile → inconclusive (logged, not failed); unchanged → real failure.
 */
function stat_compare(string $statVar, string $statKey, string $label): array
{
    return [
        "const __total = String(j.meta.total_count); const __stat = String(pm.variables.get('$statVar'));",
        "if (__total === __stat) { pm.test('$label', () => pm.expect(__total).to.eql(__stat)); } else {",
        "  pm.sendRequest({ url: pm.environment.get('base_url') + '/public/platform/statistics', method: 'GET', header: { Accept: 'application/json' } }, (err, res) => {",
        "    let now = null; try { now = String(res.json().data.$statKey); } catch (e) { now = null; }",
        "    pm.test('$label (statistics re-read because the values differed)', () => { if (err || now !== __stat) { console.warn('data changed between reads — comparison inconclusive'); return; } pm.expect(__total).to.eql(__stat); });",
        '  });',
        '}',
    ];
}

function folder_setup(): array
{
    return folder('00 Setup & preflight', <<<'MD'
Logs in with `admin_identifier` / `admin_password` (environment, secret), stores the token pair in the
environment, reads the validation limits used by the boundary tests and discovers existing public
ids for the read-only public requests. **Login revokes every other Admin session** (single active
session in V1) — a dashboard logged in with the same Admin is signed out.

The first request is the **safety canary**: the guard must always skip it. If it ever reaches the
server, the client does not enforce the guard — stop the run (`newman run … --bail`). The second
request starts a new run: it clears every runtime variable kept from an earlier run (fixture ids,
ownership markers, chains, cursors) so nothing stale can be reused.
MD, [
        req(['route' => 'GET public/platform/hero', 'tag' => 'CANARY', 'method' => 'GET', 'auth' => 'public', 'path' => 'public/platform/hero', 'query' => [['postman_canary', '1']],
            'title' => 'safety canary (the guard must always skip it)', 'status' => 200, 'status_label' => 'never sent',
            'tests' => ["pm.test('SAFETY GUARD BROKEN — a request the guard must block reached the server; abort this run', () => { throw new Error('guard not enforced by this client'); });"],
            'desc' => 'Its flag `allow_guard_canary` exists in no environment file and must never be set. A skipped canary is the expected, passing outcome.']),
        pub(['route' => 'GET public/platform/hero', 'path' => 'public/platform/hero', 'query' => [['postman_run', 'start']], 'title' => 'start a run: clear state kept from earlier runs', 'status' => 200,
            'pre' => [
                "const __keep = ['missing_id', 'crafted_cursor', 'fx_prefix_history'];",
                "const __old = pm.collectionVariables.get('fx_prefix');",
                "if (__old) { const h = String(pm.collectionVariables.get('fx_prefix_history') || '').split(',').filter(Boolean); h.push(__old); pm.collectionVariables.set('fx_prefix_history', h.slice(-10).join(',')); }",
                'Object.keys(pm.collectionVariables.toObject()).forEach((k) => { if (__keep.indexOf(k) === -1) { pm.collectionVariables.unset(k); } });',
                "pm.collectionVariables.set('run_id', Date.now().toString(36).slice(-6));",
            ],
            'tests' => [t('runtime state cleared (no fixture ids, markers or chains)', "const o = pm.collectionVariables.toObject(); pm.expect(Object.keys(o).filter((k) => /^(fx_(?!prefix_history)|own_|chain_|c_|frt_)/.test(k) && o[k] !== '')).to.eql([]);")],
            'desc' => 'An unfinished earlier run leaves its fixture prefix in `fx_prefix_history`; folder 90 reports leftovers for those prefixes (it never deletes them).']),
        req([
            'route' => 'POST auth/login', 'tag' => 'SETUP', 'method' => 'POST', 'path' => 'auth/login', 'auth' => 'none',
            'title' => 'admin login (email or phone from the environment)', 'status' => 200,
            'json' => ['identifier' => '{{admin_identifier}}', 'password' => '{{admin_password}}'],
            'needs' => ['admin_identifier', 'admin_password'],
            'tests' => [
                t_keys('j.data', ['access_token', 'remember_token', 'user']),
                t_keys('j.data.user', ['id', 'name', 'email', 'phone', 'created_at'], 'data.user'),
                t_lacks('j.data.user', ['password', 'remember_token'], 'data.user'),
                save_env('access_token', 'j.data.access_token'),
                save_env('refresh_token', 'j.data.remember_token'),
            ],
            'desc' => 'Revokes all earlier tokens of the Admin. Throttle: 5 / minute per IP.',
        ]),
        adm([
            'route' => 'GET auth/me', 'path' => 'auth/me', 'title' => 'current Admin with the access token', 'status' => 200,
            'tests' => [t_keys('j.data.user', ['id', 'email', 'phone'], 'data.user'), t_lacks('j.data', ['id'], 'data (user is wrapped)')],
        ]),
        adm([
            'route' => 'GET admin/validation-limits', 'path' => 'admin/validation-limits', 'title' => 'limits for the boundary tests', 'status' => 200,
            'tests' => [
                t_keys('j.data', ['product', 'category', 'supplier', 'hero', 'faq', 'about', 'contact', 'links', 'auth', 'phone', 'images']),
                t("images exclude SVG; phone length includes '+'", "pm.expect(j.data.images.mimes).to.not.include('svg'); pm.expect(j.data.phone.max_length_includes_plus).to.eql(true);"),
                t('image hard limits and informational recommendations', "pm.expect(j.data.images).to.include.all.keys('max_width', 'max_height', 'max_pixels', 'max_megapixels', 'color', 'recommendations'); pm.expect(j.data.images.max_width * j.data.images.max_height).to.be.at.least(j.data.images.max_pixels); pm.expect(j.data.images.color.rejected).to.include('cmyk'); pm.expect(j.data.images.recommendations.enforced).to.eql(false);"),
                t('specification_fields are the six fixed fields', "pm.expect(j.data.product.specification_fields).to.have.members(['base_material', 'color', 'size', 'style_pattern', 'pieces_count', 'manufacturing_origin_country']);"),
                save('lim_category_name', 'j.data.category.name_max_length'),
                save('lim_product_name', 'j.data.product.name_max_length'),
                save('lim_product_description', 'j.data.product.description_max_length'),
                save('lim_spec', 'j.data.product.specification_value_max_length'),
                save('lim_images_max', 'j.data.product.images_max_count'),
                save('lim_supplier_name', 'j.data.supplier.name_max_length'),
                save('lim_supplier_description', 'j.data.supplier.description_max_length'),
                save('lim_hero_title', 'j.data.hero.title_max_length'),
                save('lim_hero_description', 'j.data.hero.description_max_length'),
                save('lim_phone', 'j.data.phone.max_length'),
            ],
        ]),
        adm([
            'route' => 'GET admin/governorates', 'path' => 'admin/governorates', 'title' => 'full list, pick one for delivery tests', 'status' => 200,
            'tests' => [
                t('data is an array of {id, name}', "pm.expect(j.data).to.be.an('array'); j.data.forEach((g) => pm.expect(g).to.have.all.keys('id', 'name'));"),
                t('not paginated (no meta / links)', "pm.expect(j).to.not.have.any.keys('meta', 'links');"),
                save('fx_governorate_id', 'j.data[0].id'),
            ],
        ]),
        pub([
            'route' => 'GET public/products', 'path' => 'public/products', 'title' => 'discover a public product (read-only)', 'status' => 200,
            'query' => [['paginate', '0'], ['limit', '1'], ['includes[]', 'supplier'], ['includes[]', 'category']],
            'tests' => [...t_collection(false, false, 1), save('pub_product_id', 'j.data[0].id')],
        ]),
        pub([
            'route' => 'GET public/categories', 'path' => 'public/categories', 'title' => 'discover a public Parent and Child (read-only)', 'status' => 200,
            'query' => [['parent_only', '1'], ['includes[]', 'children'], ['paginate', '0'], ['limit', '16'], ['children_limit', '16']],
            'tests' => [
                ...t_collection(false),
                save('pub_parent_category_id', 'j.data[0].id'),
                save('pub_child_category_id', '(j.data.find((p) => (p.children || []).length) || {children: [{}]}).children[0].id'),
            ],
        ]),
        pub([
            'route' => 'GET public/suppliers', 'path' => 'public/suppliers', 'title' => 'discover a public supplier (read-only)', 'status' => 200,
            'query' => [['paginate', '0'], ['limit', '1']],
            'tests' => [...t_collection(false, false, 1), save('pub_supplier_id', 'j.data[0].id')],
        ]),
    ]);
}

function folder_auth_safe(): array
{
    $none = ['auth' => 'none'];
    $placeholderId = 'postman-unknown-account@example.invalid';

    return folder('01 Auth — safe checks', <<<'MD'
Validation, 401 / 403 and wrong-credential checks that never send an OTP, never change the account
and never revoke tokens. They do consume the per-IP auth throttles (login 5, forgot-password 3,
verify-otp 5, reset-password 5 per minute): this folder uses login 2×, forgot-password 1×,
verify-otp 2×, reset-password 2× — do not re-run it within a minute together with folder 92.
MD, [
        req($none + ['route' => 'POST auth/login', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/login',
            'title' => 'missing identifier and password', 'status' => 422, 'json' => new stdClass,
            'tests' => [t_errors(['identifier', 'password'])]]),
        req($none + ['route' => 'POST auth/login', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/login',
            'title' => 'unknown account / wrong password (same answer, no enumeration)', 'status' => 422,
            'json' => ['identifier' => $placeholderId, 'password' => 'wrong-password-123'],
            'tests' => [t_errors(['identifier']), t_no_errors(['password'])]]),
        req($none + ['route' => 'GET auth/me', 'method' => 'GET', 'path' => 'auth/me', 'title' => 'no token', 'status' => 401, 'tests' => [t_msg(MSG_401)]]),
        req(['route' => 'GET auth/me', 'method' => 'GET', 'path' => 'auth/me', 'auth' => 'bad', 'title' => 'malformed / unknown token', 'status' => 401, 'tests' => [t_msg(MSG_401)]]),
        req(['route' => 'GET auth/me', 'method' => 'GET', 'path' => 'auth/me', 'auth' => 'refresh', 'title' => 'refresh token on an access route', 'status' => 403, 'tests' => [t_msg(MSG_403)]]),
        req(['route' => 'POST auth/refresh', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/refresh', 'auth' => 'access',
            'title' => 'access token instead of the refresh token (rejected before rotation)', 'status' => 403, 'tests' => [t_msg(MSG_403)]]),
        req($none + ['route' => 'POST auth/refresh', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/refresh', 'title' => 'no token', 'status' => 401]),
        req($none + ['route' => 'POST auth/logout', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/logout', 'title' => 'no token', 'status' => 401]),
        req(['route' => 'POST auth/logout', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/logout', 'auth' => 'refresh', 'title' => 'refresh token (wrong ability, nothing revoked)', 'status' => 403]),
        req($none + ['route' => 'POST auth/forgot-password', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/forgot-password',
            'title' => 'missing identifier (no OTP)', 'status' => 422, 'json' => new stdClass, 'tests' => [t_errors(['identifier'])]]),
        req($none + ['route' => 'POST auth/verify-otp', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/verify-otp',
            'title' => 'otp sent as a number with the wrong length', 'status' => 422,
            'raw_json' => "{\n    \"identifier\": \"$placeholderId\",\n    \"otp\": 12345\n}", 'tests' => [t_errors(['otp'])]]),
        req($none + ['route' => 'POST auth/verify-otp', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/verify-otp',
            'title' => 'unknown account, well-formed code (same 400 as a wrong code)', 'status' => 400,
            'json' => ['identifier' => $placeholderId, 'otp' => '000000'], 'tests' => [t_msg(MSG_OTP_INVALID)]]),
        req($none + ['route' => 'POST auth/reset-password', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/reset-password',
            'title' => 'short + unconfirmed password', 'status' => 422,
            'json' => ['identifier' => $placeholderId, 'token' => 'x', 'password' => 'short', 'password_confirmation' => 'other'], 'tests' => [t_errors(['password'])]]),
        req($none + ['route' => 'POST auth/reset-password', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/reset-password',
            'title' => 'unknown account / invalid grant', 'status' => 400,
            'json' => ['identifier' => $placeholderId, 'token' => 'not-a-real-grant', 'password' => 'Placeholder-Pass-1', 'password_confirmation' => 'Placeholder-Pass-1'],
            'tests' => [t_msg('رمز استعادة كلمة المرور غير صحيح أو منتهي الصلاحية.')]]),
        req(['route' => 'POST auth/change-password', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/change-password',
            'title' => 'short + unconfirmed new password', 'status' => 422,
            'json' => ['current_password' => 'x', 'password' => 'short', 'password_confirmation' => 'other'], 'tests' => [t_errors(['password'])]]),
        req(['route' => 'POST auth/change-password', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/change-password',
            'title' => 'wrong current password (nothing changes, no revocation)', 'status' => 422,
            'json' => ['current_password' => 'definitely-not-the-password-1', 'password' => 'Placeholder-Pass-1', 'password_confirmation' => 'Placeholder-Pass-1'],
            'tests' => [t_errors(['current_password'])]]),
        req($none + ['route' => 'POST auth/change-password', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/change-password', 'title' => 'no token', 'status' => 401, 'json' => new stdClass]),
        req(['route' => 'POST auth/change-email', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/change-email',
            'title' => 'invalid + unconfirmed new_email (validation runs before any OTP)', 'status' => 422,
            'json' => ['current_password' => 'x', 'new_email' => 'not-an-email', 'new_email_confirmation' => 'other'], 'tests' => [t_errors(['new_email'])]]),
        req(['route' => 'POST auth/change-email', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/change-email',
            'title' => 'wrong current password (checked before the OTP is issued)', 'status' => 422,
            'json' => ['current_password' => 'definitely-not-the-password-1', 'new_email' => 'postman-new-admin@example.invalid', 'new_email_confirmation' => 'postman-new-admin@example.invalid'],
            'tests' => [t_errors(['current_password'])]]),
        req(['route' => 'POST auth/change-email', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/change-email', 'auth' => 'refresh', 'title' => 'refresh token', 'status' => 403, 'json' => new stdClass]),
        req(['route' => 'POST auth/change-email/verify', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/change-email/verify',
            'title' => 'otp with the wrong length', 'status' => 422, 'json' => ['otp' => '123'], 'tests' => [t_errors(['otp'])]]),
        req(['route' => 'POST auth/change-phone', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/change-phone',
            'title' => 'phone with spaces / Arabic digits + unconfirmed', 'status' => 422,
            'json' => ['current_password' => 'x', 'new_phone' => '010 ١٢٣ 4567', 'new_phone_confirmation' => 'other'], 'tests' => [t_errors(['new_phone'])]]),
        req(['route' => 'POST auth/change-phone', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/change-phone',
            'title' => 'wrong current password', 'status' => 422,
            'json' => ['current_password' => 'definitely-not-the-password-1', 'new_phone' => '+100000000099', 'new_phone_confirmation' => '+100000000099'],
            'tests' => [t_errors(['current_password'])]]),
        req(['route' => 'POST auth/change-phone/verify', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'auth/change-phone/verify',
            'title' => 'otp missing', 'status' => 422, 'json' => new stdClass, 'tests' => [t_errors(['otp'])]]),
        req($none + ['route' => 'GET admin/dashboard/statistics', 'method' => 'GET', 'path' => 'admin/dashboard/statistics', 'title' => 'admin route without a token', 'status' => 401, 'tests' => [t_msg(MSG_401)]]),
        req(['route' => 'GET admin/dashboard/statistics', 'method' => 'GET', 'path' => 'admin/dashboard/statistics', 'auth' => 'refresh', 'title' => 'admin route with the refresh token', 'status' => 403, 'tests' => [t_msg(MSG_403)]]),
        req(['route' => 'GET admin/products', 'method' => 'GET', 'path' => 'admin/products', 'auth' => 'bad', 'title' => 'admin route with a malformed token', 'status' => 401]),
        req($none + ['route' => 'POST admin/categories', 'tag' => 'SAFE', 'method' => 'POST', 'path' => 'admin/categories', 'title' => 'write route without a token (rejected before validation)', 'status' => 401, 'json' => new stdClass]),
        req($none + ['route' => 'DELETE admin/products/{id}/force', 'tag' => 'SAFE', 'method' => 'DELETE', 'path' => 'admin/products/{{missing_id}}/force', 'title' => 'destructive route without a token', 'status' => 401, 'json' => ['confirm' => true]]),
    ]);
}

/* ------------------------------------------------------------------ public */

function public_platform(): array
{
    return folder('Platform & Hero', 'Fixed platform content (not paginated: no `meta` / `links`).', [
        pub(['route' => 'GET public/platform/about', 'path' => 'public/platform/about', 'title' => 'public About shape', 'status' => 200, 'tests' => [
            t_keys('j.data', ['name', 'bio', 'image', 'years_of_experience']), t_lacks('j.data', ['experience_start_year']),
        ]]),
        pub(['route' => 'GET public/platform/contact-information', 'path' => 'public/platform/contact-information', 'title' => 'single free-text location', 'status' => 200, 'tests' => [
            t_keys('j.data', ['id', 'phone', 'whatsapp', 'email', 'location']), t_lacks('j.data', ['country', 'city', 'place', 'address']),
        ]]),
        pub(['route' => 'GET public/platform/statistics', 'path' => 'public/platform/statistics', 'title' => 'integer counters', 'status' => 200, 'tests' => [
            t('four integer counters', "['years_of_experience', 'products_count', 'categories_count', 'suppliers_count'].forEach((k) => pm.expect(Number.isInteger(j.data[k]), k).to.be.true);"),
            save('stat_products', 'j.data.products_count'), save('stat_categories', 'j.data.categories_count'), save('stat_suppliers', 'j.data.suppliers_count'),
        ]]),
        pub(['route' => 'GET public/products', 'path' => 'public/products', 'title' => 'total_count equals statistics.products_count', 'status' => 200,
            'query' => [['paginate', '0'], ['limit', '1']], 'needs' => ['stat_products'],
            'tests' => stat_compare('stat_products', 'products_count', 'same eligibility as the statistics')]),
        pub(['route' => 'GET public/categories', 'path' => 'public/categories', 'title' => 'total_count equals statistics.categories_count (non-empty only)', 'status' => 200,
            'query' => [['paginate', '0'], ['limit', '1']], 'needs' => ['stat_categories'],
            'tests' => stat_compare('stat_categories', 'categories_count', 'same set as the statistics')]),
        pub(['route' => 'GET public/suppliers', 'path' => 'public/suppliers', 'title' => 'total_count equals statistics.suppliers_count', 'status' => 200,
            'query' => [['paginate', '0'], ['limit', '1']], 'needs' => ['stat_suppliers'],
            'tests' => stat_compare('stat_suppliers', 'suppliers_count', 'same set as the statistics')]),
        pub(['route' => 'GET public/platform/social-links', 'path' => 'public/platform/social-links', 'title' => 'visible links only, {platform, url}', 'status' => 200, 'tests' => [
            t('items are {platform, url} with a fixed platform', "pm.expect(j.data).to.be.an('array'); j.data.forEach((l) => { pm.expect(l).to.have.all.keys('platform', 'url'); pm.expect(['facebook', 'x', 'instagram']).to.include(l.platform); });"),
        ]]),
        pub(['route' => 'GET public/platform/app-links', 'path' => 'public/platform/app-links', 'title' => 'visible links only, {platform, url}', 'status' => 200, 'tests' => [
            t('items are {platform, url}', "pm.expect(j.data).to.be.an('array'); j.data.forEach((l) => { pm.expect(l).to.have.all.keys('platform', 'url'); pm.expect(['android', 'ios']).to.include(l.platform); });"),
        ]]),
        pub(['route' => 'GET public/platform/faqs', 'path' => 'public/platform/faqs', 'title' => 'visible FAQs without is_visible', 'status' => 200, 'tests' => [
            t('items are {id, question, answer}', "pm.expect(j.data).to.be.an('array'); j.data.forEach((f) => pm.expect(f).to.have.all.keys('id', 'question', 'answer'));"),
            t('not paginated', "pm.expect(j).to.not.have.any.keys('meta', 'links');"),
        ]]),
        pub(['route' => 'GET public/platform/hero', 'path' => 'public/platform/hero', 'title' => 'always an object (nulls before configuration)', 'status' => 200, 'tests' => [
            t('data is {title, description, image} — never null', "pm.expect(j.data).to.be.an('object'); pm.expect(j.data).to.have.all.keys('title', 'description', 'image');"),
        ]]),
        req(['route' => 'GET public/platform/hero', 'tag' => 'SAFE', 'method' => 'POST', 'auth' => 'public', 'path' => 'public/platform/hero', 'title' => 'write method on a read-only public route', 'status' => 405,
            'tests' => [t_msg('طريقة الطلب غير مسموح بها لهذا المسار.')], 'desc' => 'Not a route of its own: no handler runs (405 before any throttle).']),
    ]);
}

function category_index_cases(string $route, string $path, string $label): array
{
    return [
        pub(['route' => $route, 'path' => $path, 'title' => "$label search at 100 characters", 'status' => 200, 'query' => [['search', '{{str_search_max}}']], 'tests' => t_collection()]),
        pub(['route' => $route, 'path' => $path, 'title' => "$label search at 101 characters", 'status' => 422, 'query' => [['search', '{{str_search_over}}']], 'tests' => [t_errors(['search'])]]),
        pub(['route' => $route, 'path' => $path, 'title' => "$label unsupported include", 'status' => 422, 'query' => [['includes[]', 'suppliers']], 'tests' => [t_errors(['includes.0'])]]),
        pub(['route' => $route, 'path' => $path, 'title' => "$label limit 17 (max 16)", 'status' => 422, 'query' => [['limit', '17']], 'tests' => [t_errors(['limit'])]]),
        pub(['route' => $route, 'path' => $path, 'title' => "$label paginate=0 (no links / cursor)", 'status' => 200, 'query' => [['paginate', '0'], ['limit', '16']], 'tests' => t_collection(false, null, 16)]),
        pub(['route' => $route, 'path' => $path, 'title' => "$label decodable cursor of another ordering", 'status' => 422, 'query' => [['cursor', '{{crafted_cursor}}']], 'tests' => [t_invalid_cursor()]]),
    ];
}

function public_categories(): array
{
    $p = 'public/categories';
    $r = 'GET public/categories';

    return folder('Categories', 'Public collections never return an empty Category; counts are publicly eligible.', [
        pub(['route' => $r, 'path' => $p, 'title' => 'default page (limit 4, cursor)', 'status' => 200, 'tests' => [
            ...t_collection(true, false, 4), t_no_fk(),
            t_lacks('(j.data[0] || {})', ['catalog_cover_url'], 'public category'),
            t('public items are visible and not deleted', 'j.data.forEach((c) => { pm.expect(c.is_visible).to.eql(true); pm.expect(c.deleted_at).to.eql(null); });'),
        ]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'menu: parent_only=1 + children, paginate=0, limit 16', 'status' => 200,
            'query' => [['parent_only', '1'], ['includes[]', 'children'], ['paginate', '0'], ['limit', '16'], ['children_limit', '16']],
            'tests' => [...t_collection(false, null, 16), t('every item carries children[] (≤ 16)', "j.data.forEach((c) => { pm.expect(c.children).to.be.an('array'); pm.expect(c.children.length).to.be.at.most(16); });"), t_no_fk()]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'parent_only=0 behaves as absent', 'status' => 200, 'query' => [['parent_only', '0']], 'tests' => t_collection()]),
        pub(['route' => $r, 'path' => $p, 'title' => 'boolean as the string "true"', 'status' => 422, 'query' => [['parent_only', 'true']], 'tests' => [t_errors(['parent_only'])]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'children of one Parent via parent_id', 'status' => 200, 'query' => [['parent_id', '{{pub_parent_category_id}}']], 'tests' => t_collection()]),
        pub(['route' => $r, 'path' => $p, 'title' => 'parent_id that does not exist', 'status' => 422, 'query' => [['parent_id', '{{missing_id}}']], 'tests' => [t_errors(['parent_id'])]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'products preview capped by products_limit=1', 'status' => 200, 'query' => [['includes[]', 'products'], ['products_limit', '1']], 'tests' => [
            ...t_collection(), t('products[] ≤ 1 per category', 'j.data.forEach((c) => pm.expect(c.products.length).to.be.at.most(1));'),
        ]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'children_limit 17 / products_limit 0', 'status' => 422, 'query' => [['children_limit', '17'], ['products_limit', '0']], 'tests' => [t_errors(['children_limit', 'products_limit'])]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'limit 0', 'status' => 422, 'query' => [['limit', '0']], 'tests' => [t_errors(['limit'])]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'limit 1 (lower bound)', 'status' => 200, 'query' => [['limit', '1']], 'tests' => t_collection(true, null, 1)]),
        pub(['route' => $r, 'path' => $p, 'title' => 'search with LIKE wildcards is literal', 'status' => 200, 'query' => [['search', '%_%']], 'tests' => t_collection()]),
        ...category_index_cases($r, $p, ''),
        pub(['route' => $r, 'path' => $p, 'title' => 'undecodable cursor falls back to the first page', 'status' => 200, 'query' => [['cursor', 'not-a-real-cursor']], 'tests' => t_collection()]),
        pub(['route' => $r, 'path' => $p, 'title' => 'paginate=0 ignores a cursor', 'status' => 200, 'query' => [['paginate', '0'], ['cursor', '{{crafted_cursor}}']], 'tests' => t_collection(false)]),
        pub(['route' => $r, 'path' => $p, 'title' => 'cursor traversal: page 1 (limit 1)', 'status' => 200, 'query' => [['limit', '1']], 'tests' => [...t_collection(true, false, 1), save('c_categories', 'j.meta.next_cursor')]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'cursor traversal: page 2 with the same params', 'status' => 200, 'query' => [['limit', '1'], ['cursor', '{{c_categories}}']], 'tests' => t_collection(true, false, 1)]),
        pub(['route' => $r, 'path' => $p, 'title' => 'same cursor after search was switched on (ordering changed)', 'status' => 422, 'query' => [['limit', '1'], ['search', 'ا'], ['cursor', '{{c_categories}}']], 'tests' => [t_invalid_cursor()]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'recovery: restart without cursor, same filters', 'status' => 200, 'query' => [['limit', '1'], ['search', 'ا']], 'tests' => t_collection(true)]),

        pub(['route' => 'GET public/categories/{category}', 'path' => 'public/categories/{{pub_parent_category_id}}', 'title' => 'Parent with children + products preview', 'status' => 200,
            'query' => [['includes[]', 'children'], ['includes[]', 'parent'], ['includes[]', 'products'], ['products_limit', '2']],
            'tests' => [t_keys('j.data', ['id', 'name', 'image_url', 'children_count', 'products_count', 'children', 'products']), t('products preview ≤ 2', 'pm.expect(j.data.products.length).to.be.at.most(2);'), t_lacks('j.data', ['catalog_cover_url']), t_no_fk()]]),
        pub(['route' => 'GET public/categories/{category}', 'path' => 'public/categories/{{pub_parent_category_id}}', 'title' => 'without includes: relations absent (not null)', 'status' => 200,
            'tests' => [t_lacks('j.data', ['children', 'parent', 'products'])]]),
        pub(['route' => 'GET public/categories/{category}', 'path' => 'public/categories/{{pub_child_category_id}}', 'title' => 'Child with parent include', 'status' => 200,
            'query' => [['includes[]', 'parent']], 'tests' => [t('Child: children_count 0, parent object', "pm.expect(j.data.children_count).to.eql(0); pm.expect(j.data.parent).to.be.an('object');")]]),
        pub(['route' => 'GET public/categories/{category}', 'path' => 'public/categories/{{pub_parent_category_id}}', 'title' => 'unsupported include', 'status' => 422, 'query' => [['includes[]', 'suppliers']], 'tests' => [t_errors(['includes.0'])]]),
        pub(['route' => 'GET public/categories/{category}', 'path' => 'public/categories/{{pub_parent_category_id}}', 'title' => 'children_limit 17', 'status' => 422, 'query' => [['children_limit', '17']], 'tests' => [t_errors(['children_limit'])]]),
        pub(['route' => 'GET public/categories/{category}', 'path' => 'public/categories/{{missing_id}}', 'title' => 'unknown id', 'status' => 404, 'tests' => [t_msg(MSG_404)]]),
        pub(['route' => 'GET public/categories/{category}', 'path' => 'public/categories/abc', 'title' => 'non-numeric id', 'status' => 404, 'tests' => [t_msg(MSG_404)]]),

        pub(['route' => 'GET public/categories/{category}/children', 'path' => 'public/categories/{{pub_parent_category_id}}/children', 'title' => 'non-empty Children of a Parent', 'status' => 200, 'tests' => [
            ...t_collection(), t('children are Children (children_count 0)', 'j.data.forEach((c) => pm.expect(c.children_count).to.eql(0));'),
        ]]),
        pub(['route' => 'GET public/categories/{category}/children', 'path' => 'public/categories/{{pub_child_category_id}}/children', 'title' => 'a Child has no children endpoint', 'status' => 404, 'tests' => [t_msg(MSG_CATEGORY_UNAVAILABLE)]]),
        pub(['route' => 'GET public/categories/{category}/children', 'path' => 'public/categories/{{missing_id}}/children', 'title' => 'unknown id', 'status' => 404, 'tests' => [t_msg(MSG_404)]]),
        ...category_index_cases('GET public/categories/{category}/children', 'public/categories/{{pub_parent_category_id}}/children', 'children:'),

        pub(['route' => 'GET public/suppliers/{supplier}/categories', 'path' => 'public/suppliers/{{pub_supplier_id}}/categories', 'title' => 'derived Parent categories of a supplier', 'status' => 200, 'tests' => [
            ...t_collection(), t_no_fk(),
        ]]),
        pub(['route' => 'GET public/suppliers/{supplier}/categories', 'path' => 'public/suppliers/{{missing_id}}/categories', 'title' => 'unknown supplier', 'status' => 404, 'tests' => [t_msg(MSG_404)]]),
        ...category_index_cases('GET public/suppliers/{supplier}/categories', 'public/suppliers/{{pub_supplier_id}}/categories', 'supplier categories:'),
    ]);
}

function product_filter_cases(string $route, string $path, string $label, bool $full = true): array
{
    $cases = [
        pub(['route' => $route, 'path' => $path, 'title' => "$label search at 101 characters", 'status' => 422, 'query' => [['search', '{{str_search_over}}']], 'tests' => [t_errors(['search'])]]),
        pub(['route' => $route, 'path' => $path, 'title' => "$label 51 price ranges (max 50)", 'status' => 422, 'query' => array_map(fn ($i) => ["price_ranges[$i][min]", '0'], range(0, 50)), 'tests' => [t_errors(['price_ranges'])]]),
        pub(['route' => $route, 'path' => $path, 'title' => "$label cursor without featured_reference_time", 'status' => 422, 'query' => [['cursor', '{{crafted_cursor}}']], 'tests' => [t_errors(['featured_reference_time'])]]),
        pub(['route' => $route, 'path' => $path, 'title' => "$label decodable cursor of another ordering", 'status' => 422, 'query' => [['cursor', '{{crafted_cursor}}'], ['featured_reference_time', '1700000000']], 'tests' => [t_invalid_cursor()]]),
        pub(['route' => $route, 'path' => $path, 'title' => "$label limit 17", 'status' => 422, 'query' => [['limit', '17']], 'tests' => [t_errors(['limit'])]]),
        pub(['route' => $route, 'path' => $path, 'title' => "$label paginate=0: no featured_reference_time", 'status' => 200, 'query' => [['paginate', '0'], ['limit', '16']], 'tests' => t_collection(false, false, 16)]),
    ];
    if ($full) {
        $cases[] = pub(['route' => $route, 'path' => $path, 'title' => "$label 51 category_ids / supplier_ids", 'status' => 422,
            'query' => [...rep('category_ids[]', 51, fn ($i) => (string) ($i + 1)), ...rep('supplier_ids[]', 51, fn ($i) => (string) ($i + 1))], 'tests' => [t_errors(['category_ids', 'supplier_ids'])]]);
    }

    return $cases;
}

function public_products(): array
{
    $p = 'public/products';
    $r = 'GET public/products';
    $publicItem = [
        t('public specifications is always an object', "j.data.forEach((p) => pm.expect(p.specifications).to.be.an('object').and.not.an('array'));"),
        t('delivery.all_governorates is boolean on every item', "j.data.forEach((p) => pm.expect(p.delivery.all_governorates).to.be.a('boolean'));"),
        t('admin-only fields absent', "j.data.forEach((p) => pm.expect(p).to.not.have.any.keys('is_visible', 'featured_from', 'featured_until', 'featured_cancelled_at'));"),
    ];

    return folder('Products', 'Public order: newest `created_at`, then `id` (search: relevance first). Featured state is pinned by `featured_reference_time` across a cursor traversal.', [
        pub(['route' => $r, 'path' => $p, 'title' => 'default page: cursor + featured_reference_time', 'status' => 200, 'tests' => [...t_collection(true, true, 4), ...$publicItem, t_no_fk()]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'every include', 'status' => 200,
            'query' => array_map(fn ($i) => ['includes[]', $i], ['supplier', 'category', 'images', 'mainImage', 'galleryImages', 'deliveryAreas']),
            'tests' => [...t_collection(true, true), t_no_fk(), t('supplier and category objects present', "j.data.forEach((p) => { pm.expect(p.supplier).to.be.an('object'); pm.expect(p.category).to.be.an('object'); });"), t_lacks('((j.data[0] || {}).supplier || {})', ['catalog_cover'], 'public supplier')]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'without includes: relations absent', 'status' => 200, 'tests' => [
            t('no supplier / category / images keys', "j.data.forEach((p) => pm.expect(p).to.not.have.any.keys('supplier', 'category', 'images', 'mainImage', 'galleryImages'));"),
        ]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'unsupported include', 'status' => 422, 'query' => [['includes[]', 'reviews']], 'tests' => [t_errors(['includes.0'])]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'includes as a string instead of an array', 'status' => 422, 'query' => [['includes', 'supplier']], 'tests' => [t_errors(['includes'])]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'search at 100 characters', 'status' => 200, 'query' => [['search', '{{str_search_max}}']], 'tests' => t_collection(true, true)]),
        pub(['route' => $r, 'path' => $p, 'title' => 'search as an array', 'status' => 422, 'query' => [['search[]', 'x']], 'tests' => [t_errors(['search'])]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'search with quotes / SQL text is literal', 'status' => 200, 'query' => [['search', "' OR 1=1 --"]], 'tests' => t_collection()]),
        pub(['route' => $r, 'path' => $p, 'title' => '50 category_ids and 50 supplier_ids (upper bound)', 'status' => 200,
            'query' => [...rep('category_ids[]', 50, fn ($i) => (string) ($i + 1)), ...rep('supplier_ids[]', 50, fn ($i) => (string) ($i + 1))], 'tests' => t_collection()]),
        pub(['route' => $r, 'path' => $p, 'title' => 'non-integer category id', 'status' => 422, 'query' => [['category_ids[]', 'abc']], 'tests' => [t_errors(['category_ids.0'])]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'price range max < min', 'status' => 422, 'query' => [['price_ranges[0][min]', '500'], ['price_ranges[0][max]', '100']], 'tests' => [t_errors(['price_ranges.0.max'])]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'negative price bound', 'status' => 422, 'query' => [['price_ranges[0][min]', '-1']], 'tests' => [t_errors(['price_ranges.0.min'])]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'two OR price ranges (min-only and bounded)', 'status' => 200,
            'query' => [['price_ranges[0][min]', '0'], ['price_ranges[0][max]', '1000'], ['price_ranges[1][min]', '20000'], ['paginate', '0'], ['limit', '16']],
            'tests' => [...t_collection(false), t('every product has an announced price inside one range (NULL / 0 never match)', "j.data.forEach((p) => { pm.expect(p, 'product ' + p.id).to.have.property('price'); pm.expect((p.price > 0 && p.price <= 1000) || p.price >= 20000, String(p.price)).to.be.true; });"),
                t('a price filter returns only priced products: filterable_count = total_count', 'pm.expect(j.meta.filterable_count).to.eql(j.meta.total_count);')]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'new=1 returns only New products', 'status' => 200, 'query' => [['new', '1'], ['paginate', '0'], ['limit', '16']], 'tests' => [t('is_new true', 'j.data.forEach((p) => pm.expect(p.is_new).to.eql(true));')]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'new=0 returns only non-New products', 'status' => 200, 'query' => [['new', '0'], ['paginate', '0'], ['limit', '16']], 'tests' => [t('is_new false', 'j.data.forEach((p) => pm.expect(p.is_new).to.eql(false));')]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'featured=1 returns only currently Featured', 'status' => 200, 'query' => [['featured', '1']], 'tests' => [...t_collection(true, true), t('is_featured true', 'j.data.forEach((p) => pm.expect(p.is_featured).to.eql(true));')]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'featured=0 returns only non-Featured', 'status' => 200, 'query' => [['featured', '0']], 'tests' => [t('is_featured false', 'j.data.forEach((p) => pm.expect(p.is_featured).to.eql(false));')]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'featured=yes', 'status' => 422, 'query' => [['featured', 'yes']], 'tests' => [t_errors(['featured'])]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'filter by one supplier', 'status' => 200, 'query' => [['supplier_ids[]', '{{pub_supplier_id}}'], ['includes[]', 'supplier']],
            'tests' => [t('every product belongs to that supplier', "j.data.forEach((p) => pm.expect(String(p.supplier.id)).to.eql(pm.variables.get('pub_supplier_id')));")]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'filter by a Parent (expands to its Children)', 'status' => 200, 'query' => [['category_ids[]', '{{pub_parent_category_id}}']], 'tests' => t_collection(true, true)]),
        pub(['route' => $r, 'path' => $p, 'title' => 'limit 0', 'status' => 422, 'query' => [['limit', '0']], 'tests' => [t_errors(['limit'])]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'negative featured_reference_time', 'status' => 422, 'query' => [['featured_reference_time', '-1']], 'tests' => [t_errors(['featured_reference_time'])]]),
        ...product_filter_cases($r, $p, ''),
        pub(['route' => $r, 'path' => $p, 'title' => 'undecodable cursor + reference time → first page', 'status' => 200, 'query' => [['cursor', 'not-a-real-cursor'], ['featured_reference_time', '1700000000']], 'tests' => t_collection(true, true)]),
        pub(['route' => $r, 'path' => $p, 'title' => 'cursor traversal: page 1 (limit 1)', 'status' => 200, 'query' => [['limit', '1']], 'tests' => [
            ...t_collection(true, true, 1), save('c_products', 'j.meta.next_cursor'), save('frt_products', 'j.meta.featured_reference_time'), save('next_url_products', 'j.links.next'), save('first_product_id', 'j.data[0].id'),
            save('total_products', 'j.meta.total_count'), save('filterable_products', 'j.meta.filterable_count'),
        ]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'page 2: cursor + the same featured_reference_time', 'status' => 200, 'query' => [['limit', '1'], ['cursor', '{{c_products}}'], ['featured_reference_time', '{{frt_products}}']], 'tests' => [
            ...t_collection(true, true, 1), t('reference time is reused, not regenerated', "pm.expect(String(j.meta.featured_reference_time)).to.eql(pm.variables.get('frt_products'));"),
            t('no repeat of page 1', "j.data.forEach((p) => pm.expect(String(p.id)).to.not.eql(pm.variables.get('first_product_id')));"),
            t_same_counts('total_products', 'filterable_products', 'page 2'),
        ]]),
        req(['route' => $r, 'method' => 'GET', 'auth' => 'public', 'path' => '{{next_url_products}}', 'full_url' => true, 'title' => 'page 2 by following links.next as-is', 'status' => 200, 'tests' => [
            t('links.next carries the reference time', "pm.expect(String(j.meta.featured_reference_time)).to.eql(pm.variables.get('frt_products'));"),
            t_same_counts('total_products', 'filterable_products', 'links.next page'),
        ]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'limit 16: the counts do not depend on the page size', 'status' => 200, 'query' => [['limit', '16']], 'tests' => [...t_collection(true, true, 16), t_same_counts('total_products', 'filterable_products', 'limit 16')]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'paginate=0: the same counts as the cursor pages', 'status' => 200, 'query' => [['paginate', '0'], ['limit', '16']], 'tests' => [...t_collection(false, false, 16), t_same_counts('total_products', 'filterable_products', 'paginate=0')]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'same cursor after search was switched on', 'status' => 422, 'query' => [['limit', '1'], ['search', 'ا'], ['cursor', '{{c_products}}'], ['featured_reference_time', '{{frt_products}}']], 'tests' => [t_invalid_cursor()]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'recovery: restart without cursor and reference time', 'status' => 200, 'query' => [['limit', '1'], ['search', 'ا']], 'tests' => t_collection(true, true)]),

        pub(['route' => 'GET public/products/{product}', 'path' => 'public/products/{{pub_product_id}}', 'title' => 'product page with every include', 'status' => 200,
            'query' => array_map(fn ($i) => ['includes[]', $i], ['supplier', 'category', 'mainImage', 'galleryImages', 'deliveryAreas']),
            'tests' => [
                t_keys('j.data', ['id', 'name', 'description', 'delivery', 'specifications', 'is_new', 'is_featured', 'supplier', 'category']),
                t('price is optional: omitted when not announced, otherwise a number > 0', "if ('price' in j.data) { pm.expect(j.data.price).to.be.a('number').and.above(0); }"),
                t_lacks('j.data', ['is_visible', 'featured_from', 'deleted_at', 'supplier_id', 'category_id']),
                t('no featured_reference_time on show', "pm.expect(j).to.not.have.property('meta');"),
                t('specifications is an object', "pm.expect(j.data.specifications).to.be.an('object').and.not.an('array');"),
            ]]),
        pub(['route' => 'GET public/products/{product}', 'path' => 'public/products/{{pub_product_id}}', 'title' => 'unsupported include', 'status' => 422, 'query' => [['includes[]', 'reviews']], 'tests' => [t_errors(['includes.0'])]]),
        pub(['route' => 'GET public/products/{product}', 'path' => 'public/products/{{missing_id}}', 'title' => 'unknown id', 'status' => 404, 'tests' => [t_msg(MSG_404)]]),
        pub(['route' => 'GET public/products/{product}', 'path' => 'public/products/abc', 'title' => 'non-numeric id', 'status' => 404, 'tests' => [t_msg(MSG_404)]]),

        pub(['route' => 'GET public/products/{product}/similar-products', 'path' => 'public/products/{{pub_product_id}}/similar-products', 'title' => 'same category, excludes itself', 'status' => 200, 'tests' => [
            ...t_collection(true, true), t_ids_include('pub_product_id', false),
        ]]),
        pub(['route' => 'GET public/products/{product}/similar-products', 'path' => 'public/products/{{pub_product_id}}/similar-products', 'title' => 'collection filters are ignored', 'status' => 200, 'query' => [['featured', '1'], ['new', '1']], 'tests' => t_collection(true, true)]),
        pub(['route' => 'GET public/products/{product}/similar-products', 'path' => 'public/products/{{missing_id}}/similar-products', 'title' => 'unknown product', 'status' => 404, 'tests' => [t_msg(MSG_404)]]),
        ...product_filter_cases('GET public/products/{product}/similar-products', 'public/products/{{pub_product_id}}/similar-products', 'similar:', false),

        pub(['route' => 'GET public/products/{product}/supplier-other-products', 'path' => 'public/products/{{pub_product_id}}/supplier-other-products', 'title' => 'same supplier, other category, excludes itself', 'status' => 200, 'tests' => [
            ...t_collection(true, true), t_ids_include('pub_product_id', false),
        ]]),
        pub(['route' => 'GET public/products/{product}/supplier-other-products', 'path' => 'public/products/{{missing_id}}/supplier-other-products', 'title' => 'unknown product', 'status' => 404, 'tests' => [t_msg(MSG_404)]]),
        ...product_filter_cases('GET public/products/{product}/supplier-other-products', 'public/products/{{pub_product_id}}/supplier-other-products', 'supplier-other:', false),

        pub(['route' => 'GET public/suppliers/{supplier}/products', 'path' => 'public/suppliers/{{pub_supplier_id}}/products', 'title' => 'only that supplier', 'status' => 200, 'query' => [['includes[]', 'supplier'], ['limit', '16']], 'tests' => [
            ...t_collection(true, true, 16), t('supplier is forced', "j.data.forEach((p) => pm.expect(String(p.supplier.id)).to.eql(pm.variables.get('pub_supplier_id')));"),
        ]]),
        pub(['route' => 'GET public/suppliers/{supplier}/products', 'path' => 'public/suppliers/{{missing_id}}/products', 'title' => 'unknown supplier (generic 404)', 'status' => 404, 'tests' => [t_msg(MSG_404)]]),
        ...product_filter_cases('GET public/suppliers/{supplier}/products', 'public/suppliers/{{pub_supplier_id}}/products', 'supplier products:'),
    ]);
}

function public_suppliers(): array
{
    $p = 'public/suppliers';
    $r = 'GET public/suppliers';

    return folder('Suppliers', 'Public order: eligible `products_count`, `created_at`, `id` (verification never affects order).', [
        pub(['route' => $r, 'path' => $p, 'title' => 'default page (no featured_reference_time)', 'status' => 200, 'tests' => [
            ...t_collection(true, false, 4), t_no_fk(),
            t('public supplier hides catalog_cover and has no account fields', "j.data.forEach((s) => pm.expect(s).to.not.have.any.keys('catalog_cover', 'email', 'address'));"),
        ]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'verified=1 → verified only', 'status' => 200, 'query' => [['verified', '1'], ['paginate', '0'], ['limit', '16']], 'tests' => [
            ...t_collection(false), t('every supplier is verified', 'j.data.forEach((s) => pm.expect(s.is_verified).to.eql(true));'),
        ]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'verified=0 → no filter', 'status' => 200, 'query' => [['verified', '0']], 'tests' => t_collection()]),
        pub(['route' => $r, 'path' => $p, 'title' => 'verified=2', 'status' => 422, 'query' => [['verified', '2']], 'tests' => [t_errors(['verified'])]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'categories preview (parent null, global counts)', 'status' => 200, 'query' => [['includes[]', 'categories'], ['categories_limit', '2']], 'tests' => [
            t('categories ≤ 2, each parent null', "j.data.forEach((s) => { pm.expect(s.categories.length).to.be.at.most(2); s.categories.forEach((c) => { pm.expect(c.parent).to.eql(null); pm.expect(c).to.not.have.property('catalog_cover_url'); }); });"),
        ]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'products preview capped by products_limit=1', 'status' => 200, 'query' => [['includes[]', 'products'], ['products_limit', '1']], 'tests' => [
            t('products ≤ 1', 'j.data.forEach((s) => pm.expect(s.products.length).to.be.at.most(1));'),
        ]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'unsupported include / categories_limit 17', 'status' => 422, 'query' => [['includes[]', 'reviews'], ['categories_limit', '17']], 'tests' => [t_errors(['includes.0', 'categories_limit'])]]),
        pub(['route' => $r, 'path' => $p, 'title' => '51 category_ids', 'status' => 422, 'query' => rep('category_ids[]', 51, fn ($i) => (string) ($i + 1)), 'tests' => [t_errors(['category_ids'])]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'category id that does not exist', 'status' => 422, 'query' => [['category_ids[]', '{{missing_id}}']], 'tests' => [t_errors(['category_ids.0']), t('stable message', "pm.expect(j.errors['category_ids.0'][0]).to.eql('إن التصنيف المحدد غير صالح.');")]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'filter by an existing Parent category', 'status' => 200, 'query' => [['category_ids[]', '{{pub_parent_category_id}}']], 'tests' => t_collection()]),
        pub(['route' => $r, 'path' => $p, 'title' => 'search at 100 characters', 'status' => 200, 'query' => [['search', '{{str_search_max}}']], 'tests' => t_collection()]),
        pub(['route' => $r, 'path' => $p, 'title' => 'search at 101 characters', 'status' => 422, 'query' => [['search', '{{str_search_over}}']], 'tests' => [t_errors(['search'])]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'paginate=0', 'status' => 200, 'query' => [['paginate', '0'], ['limit', '16']], 'tests' => t_collection(false, false, 16)]),
        pub(['route' => $r, 'path' => $p, 'title' => 'decodable cursor of another ordering', 'status' => 422, 'query' => [['cursor', '{{crafted_cursor}}']], 'tests' => [t_invalid_cursor()]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'undecodable cursor → first page', 'status' => 200, 'query' => [['cursor', 'not-a-real-cursor']], 'tests' => t_collection()]),
        pub(['route' => $r, 'path' => $p, 'title' => 'cursor traversal: page 1 (limit 1)', 'status' => 200, 'query' => [['limit', '1']], 'tests' => [...t_collection(true, false, 1), save('c_suppliers', 'j.meta.next_cursor')]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'cursor traversal: page 2', 'status' => 200, 'query' => [['limit', '1'], ['cursor', '{{c_suppliers}}']], 'tests' => t_collection(true, false, 1)]),
        pub(['route' => $r, 'path' => $p, 'title' => 'same cursor after search was switched on', 'status' => 422, 'query' => [['limit', '1'], ['search', 'ا'], ['cursor', '{{c_suppliers}}']], 'tests' => [t_invalid_cursor()]]),

        pub(['route' => 'GET public/suppliers/{supplier}', 'path' => 'public/suppliers/{{pub_supplier_id}}', 'title' => 'supplier header with categories + products', 'status' => 200,
            'query' => [['includes[]', 'categories'], ['includes[]', 'products'], ['products_limit', '4']],
            'tests' => [
                t_keys('j.data', ['id', 'manager', 'name', 'logo', 'cover', 'description', 'is_visible', 'is_verified', 'joined_at', 'membership_years', 'phone', 'whatsapp', 'products_count', 'parent_categories_count', 'categories', 'products']),
                t_lacks('j.data', ['catalog_cover', 'email']), t('membership_years is a non-negative integer', 'pm.expect(Number.isInteger(j.data.membership_years) && j.data.membership_years >= 0).to.be.true;'), t_no_fk(),
            ]]),
        pub(['route' => 'GET public/suppliers/{supplier}', 'path' => 'public/suppliers/{{pub_supplier_id}}', 'title' => 'unsupported include', 'status' => 422, 'query' => [['includes[]', 'reviews']], 'tests' => [t_errors(['includes.0'])]]),
        pub(['route' => 'GET public/suppliers/{supplier}', 'path' => 'public/suppliers/{{missing_id}}', 'title' => 'unknown id', 'status' => 404, 'tests' => [t_msg(MSG_404)]]),
    ]);
}

function public_notifications(): array
{
    $p = 'public/notifications';
    $r = 'GET public/notifications';

    return folder('Notifications', 'Shared public feed; `meta.latest_id` only on the first page. Write-side scenarios (Featured / verification) are in folder 13.', [
        pub(['route' => $r, 'path' => $p, 'title' => 'first page with latest_id', 'status' => 200, 'tests' => [
            ...t_collection(true, false, 4),
            t('meta.latest_id is a non-negative integer', 'pm.expect(Number.isInteger(j.meta.latest_id) && j.meta.latest_id >= 0).to.be.true;'),
            t('items: known type, matching subject', "j.data.forEach((n) => { pm.expect(n).to.include.all.keys('id', 'type', 'title', 'body', 'subject', 'image_url', 'published_at'); pm.expect(['product_featured', 'supplier_verified']).to.include(n.type); pm.expect(n.subject.type).to.eql(n.type === 'product_featured' ? 'product' : 'supplier'); });"),
            save('notif_total', 'j.meta.total_count'), save('notif_latest', 'j.meta.latest_id'),
        ]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'paginate=0 keeps latest_id', 'status' => 200, 'query' => [['paginate', '0'], ['limit', '16']], 'tests' => [...t_collection(false, null, 16), t('latest_id present', "pm.expect(j.meta).to.have.property('latest_id');")]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'limit 17 / paginate=yes', 'status' => 422, 'query' => [['limit', '17'], ['paginate', 'yes']], 'tests' => [t_errors(['limit', 'paginate'])]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'limit 0', 'status' => 422, 'query' => [['limit', '0']], 'tests' => [t_errors(['limit'])]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'decodable cursor of another ordering', 'status' => 422, 'query' => [['cursor', '{{crafted_cursor}}']], 'tests' => [t_invalid_cursor()]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'undecodable cursor → first page', 'status' => 200, 'query' => [['cursor', 'not-a-real-cursor']], 'tests' => t_collection()]),
        pub(['route' => $r, 'path' => $p, 'title' => 'cursor traversal: page 1 (limit 1)', 'status' => 200, 'query' => [['limit', '1']], 'tests' => [...t_collection(true, false, 1), save('c_notifications', 'j.meta.next_cursor')]]),
        pub(['route' => $r, 'path' => $p, 'title' => 'page 2: no latest_id', 'status' => 200, 'query' => [['limit', '1'], ['cursor', '{{c_notifications}}']], 'tests' => [...t_collection(true, false, 1), t('latest_id only on the first page', "pm.expect(j.meta).to.not.have.property('latest_id');")]]),

        pub(['route' => 'GET public/notifications/new-count', 'path' => 'public/notifications/new-count', 'title' => 'first launch: no after_id → 0', 'status' => 200, 'tests' => [
            t('new_count 0 and integer latest_id', 'pm.expect(j.data.new_count).to.eql(0); pm.expect(Number.isInteger(j.data.latest_id)).to.be.true;'), save('latest_id', 'j.data.latest_id'),
        ]]),
        pub(['route' => 'GET public/notifications/new-count', 'path' => 'public/notifications/new-count', 'title' => 'after_id = latest_id → 0 (or only publications made since)', 'status' => 200, 'query' => [['after_id', '{{latest_id}}']], 'tests' => [t('new_count 0 while latest_id is unchanged; otherwise at most the new publications', "const a = Number(pm.variables.get('latest_id')); if (j.data.latest_id === a) { pm.expect(j.data.new_count).to.eql(0); } else { pm.expect(j.data.new_count).to.be.at.most(j.data.latest_id - a); }")]]),
        pub(['route' => 'GET public/notifications/new-count', 'path' => 'public/notifications/new-count', 'title' => 'after_id beyond latest → 0', 'status' => 200, 'query' => [['after_id', '2147483647']], 'tests' => [t('new_count 0', 'pm.expect(j.data.new_count).to.eql(0);')]]),
        pub(['route' => 'GET public/notifications/new-count', 'path' => 'public/notifications/new-count', 'title' => 'after_id=0 counts every visible publication', 'status' => 200, 'query' => [['after_id', '0']], 'needs' => ['notif_total', 'notif_latest'], 'tests' => [
            "const __same = String(j.data.new_count) === pm.variables.get('notif_total') && String(j.data.latest_id) === pm.variables.get('notif_latest');",
            "if (__same) { pm.test('equals the feed total_count', () => pm.expect(String(j.data.new_count)).to.eql(pm.variables.get('notif_total'))); } else {",
            "  pm.sendRequest({ url: pm.environment.get('base_url') + '/public/notifications?paginate=0&limit=1', method: 'GET', header: { Accept: 'application/json' } }, (err, res) => {",
            '    let m = null; try { m = res.json().meta; } catch (e) { m = null; }',
            "    pm.test('equals the feed total_count (feed re-read because the values differed)', () => { if (err || !m || String(m.total_count) !== pm.variables.get('notif_total') || String(m.latest_id) !== pm.variables.get('notif_latest')) { console.warn('feed changed between reads — comparison inconclusive'); return; } pm.expect(String(j.data.new_count)).to.eql(String(m.total_count)); });",
            '  });',
            '}',
        ]]),
        pub(['route' => 'GET public/notifications/new-count', 'path' => 'public/notifications/new-count', 'title' => 'after_id = -1', 'status' => 422, 'query' => [['after_id', '-1']], 'tests' => [t_errors(['after_id'])]]),
        pub(['route' => 'GET public/notifications/new-count', 'path' => 'public/notifications/new-count', 'title' => 'after_id = abc', 'status' => 422, 'query' => [['after_id', 'abc']], 'tests' => [t_errors(['after_id'])]]),
    ]);
}

function public_crosscutting(): array
{
    return folder('Cross-cutting & security', 'Envelope, routing and token-handling checks on public routes.', [
        pub(['route' => 'GET public/products', 'path' => 'public/products', 'auth' => 'bad', 'title' => 'public route ignores an invalid bearer token', 'status' => 200, 'tests' => t_collection()]),
        pub(['route' => '(none) unknown route', 'path' => 'public/does-not-exist', 'title' => 'unknown public route → JSON 404', 'status' => 404, 'tests' => [t_msg(MSG_404)]]),
        req(['route' => 'GET public/products', 'tag' => 'SAFE', 'method' => 'DELETE', 'auth' => 'public', 'path' => 'public/products', 'title' => 'unsupported method', 'status' => 405]),
        pub(['route' => '(none) disabled route', 'path' => 'public/categories/{{pub_parent_category_id}}/products', 'title' => 'disabled nested route (use category_ids[])', 'status' => 404, 'tests' => [t_msg(MSG_404)]]),
    ]);
}

function folder_public(): array
{
    return folder('02 Public — read-only', <<<'MD'
Read-only and safe on any environment. Every request is `noauth`. These 20 routes share the
`public-api` budget (120 / minute per IP): the collection pauses `public_delay_ms` (default 550 ms)
before each public request so a full run stays below it.
MD, [public_platform(), public_categories(), public_products(), public_suppliers(), public_notifications(), public_crosscutting()], ['type' => 'noauth']);
}

/* ------------------------------------------------------------------ catalog (read) */

function catalog_state_tests(): array
{
    return [
        t_header('Cache-Control', 'no-store'), t_header('Cache-Control', 'private'),
        t_keys('j.data', ['state', 'action', 'reason_code', 'poll_after_seconds', 'retry_after_seconds', 'download_url', 'catalog']),
        t('known state / action', "pm.expect(['ready', 'queued', 'generating', 'delayed', 'failed', 'unavailable', 'not_requested']).to.include(j.data.state); pm.expect(['download', 'poll', 'stop', 'request']).to.include(j.data.action);"),
    ];
}

function folder_catalog_read(): array
{
    $feature = "if (String(pm.variables.get('catalog_enabled_expected')).toLowerCase() !== 'true') {";

    return folder('03 Catalog — read-only', <<<'MD'
Eligibility and Smart-Polling status never start, retry or repair anything. The four catalog routes
keep their own limits (not the public budget) and always answer `Cache-Control: private, no-store`.
Set `catalog_enabled_expected` to the server's `CATALOG_ENABLED` value (default `false`).
POST and download are deliberately absent here (even for an unknown id): the guard allows them only on the verified fixture supplier (folder 14).
MD, [
        pub(['route' => 'GET public/suppliers/{supplier}/catalog/eligibility', 'path' => 'public/suppliers/{{pub_supplier_id}}/catalog/eligibility', 'title' => 'eligibility snapshot', 'status' => 200, 'tests' => [
            t_header('Cache-Control', 'no-store'), t_keys('j.data', ['eligible', 'reason_code']),
            t('eligible is boolean; reason_code null only when eligible', "pm.expect(j.data.eligible).to.be.a('boolean'); pm.expect(j.data.reason_code === null).to.eql(j.data.eligible);"),
            "$feature ".t('feature off → temporarily_unavailable', "pm.expect(j.data.eligible).to.eql(false); pm.expect(j.data.reason_code).to.eql('temporarily_unavailable');").' }',
        ]]),
        pub(['route' => 'GET public/suppliers/{supplier}/catalog', 'path' => 'public/suppliers/{{pub_supplier_id}}/catalog', 'title' => 'status poll (read-only)', 'status' => 200, 'tests' => [
            ...catalog_state_tests(),
            "$feature ".t('feature off → unavailable / stop', "pm.expect(j.data.state).to.eql('unavailable'); pm.expect(j.data.action).to.eql('stop'); pm.expect(j.data.reason_code).to.eql('temporarily_unavailable');").' }',
        ]]),
        pub(['route' => 'GET public/suppliers/{supplier}/catalog/eligibility', 'path' => 'public/suppliers/{{missing_id}}/catalog/eligibility', 'title' => 'unknown supplier', 'status' => 404, 'tests' => [t_msg(MSG_SUPPLIER_UNAVAILABLE), t_header('Cache-Control', 'no-store')]]),
        pub(['route' => 'GET public/suppliers/{supplier}/catalog', 'path' => 'public/suppliers/{{missing_id}}/catalog', 'title' => 'unknown supplier', 'status' => 404, 'tests' => [t_msg(MSG_SUPPLIER_UNAVAILABLE), t_header('Cache-Control', 'no-store')]]),
        pub(['route' => 'GET public/suppliers/{supplier}/catalog/eligibility', 'path' => 'public/suppliers/abc/catalog/eligibility', 'title' => 'non-numeric id does not match the route', 'status' => 404, 'tests' => [t_msg(MSG_404)]]),
    ], ['type' => 'noauth']);
}

/* ------------------------------------------------------------------ admin (read) */

function admin_index_cases(string $route, string $path, bool $products = false, string $label = ''): array
{
    $c = [
        adm(['route' => $route, 'path' => $path, 'title' => "{$label}search at 101 characters", 'status' => 422, 'query' => [['search', '{{str_search_over}}']], 'tests' => [t_errors(['search'])]]),
        adm(['route' => $route, 'path' => $path, 'title' => "{$label}limit 17", 'status' => 422, 'query' => [['limit', '17']], 'tests' => [t_errors(['limit'])]]),
        adm(['route' => $route, 'path' => $path, 'title' => "{$label}unsupported include", 'status' => 422, 'query' => [['includes[]', 'reviews']], 'tests' => [t_errors(['includes.0'])]]),
        adm(['route' => $route, 'path' => $path, 'title' => "{$label}decodable cursor of another ordering", 'status' => 422,
            'query' => $products ? [['cursor', '{{crafted_cursor}}'], ['featured_reference_time', '1700000000']] : [['cursor', '{{crafted_cursor}}']], 'tests' => [t_invalid_cursor()]]),
    ];
    if ($products) {
        $c[] = adm(['route' => $route, 'path' => $path, 'title' => "{$label}cursor without featured_reference_time", 'status' => 422, 'query' => [['cursor', '{{crafted_cursor}}']], 'tests' => [t_errors(['featured_reference_time'])]]);
        $c[] = adm(['route' => $route, 'path' => $path, 'title' => "{$label}51 price ranges", 'status' => 422, 'query' => array_map(fn ($i) => ["price_ranges[$i][max]", '10'], range(0, 50)), 'tests' => [t_errors(['price_ranges'])]]);
    }

    return $c;
}

function folder_admin_read(): array
{
    $adminSpecs = t('admin specifications: six {value, visible}', "j.data.forEach((p) => { pm.expect(p.specifications).to.have.all.keys('base_material', 'color', 'size', 'style_pattern', 'pieces_count', 'manufacturing_origin_country'); Object.values(p.specifications).forEach((s) => pm.expect(s).to.have.all.keys('value', 'visible')); });");

    return folder('04 Admin — read-only', 'Admin GETs only (access token). Admin contexts include hidden records; trash collections carry `meta.total_trashed`.', [
        folder('Utilities & platform', '', [
            adm(['route' => 'GET admin/dashboard/statistics', 'path' => 'admin/dashboard/statistics', 'title' => 'dashboard counters', 'status' => 200, 'tests' => [
                t_keys('j.data', ['total_products', 'featured_products', 'new_products', 'total_suppliers', 'verified_suppliers', 'total_categories', 'total_parent_categories', 'total_child_categories', 'top_growing_categories']),
                t('top_growing_categories is one object or null (not an array)', "pm.expect(j.data.top_growing_categories === null || (typeof j.data.top_growing_categories === 'object' && !Array.isArray(j.data.top_growing_categories))).to.be.true;"),
            ]]),
            adm(['route' => 'GET admin/trashed-counts', 'path' => 'admin/trashed-counts', 'title' => 'trash badges', 'status' => 200, 'tests' => [
                t('three integer counters', "['products', 'suppliers', 'categories'].forEach((k) => pm.expect(Number.isInteger(j.data[k]), k).to.be.true);"),
            ]]),
            adm(['route' => 'GET admin/platform/about', 'path' => 'admin/platform/about', 'title' => 'admin About shape', 'status' => 200, 'tests' => [t_keys('j.data', ['name', 'bio', 'image', 'experience_start_year']), t_lacks('j.data', ['years_of_experience'])]]),
            adm(['route' => 'GET admin/platform/hero', 'path' => 'admin/platform/hero', 'title' => 'single Hero object', 'status' => 200, 'tests' => [t('{title, description, image}', "pm.expect(j.data).to.have.all.keys('title', 'description', 'image');")]]),
            adm(['route' => 'GET admin/platform/contact-information', 'path' => 'admin/platform/contact-information', 'title' => 'contact shape', 'status' => 200, 'tests' => [t_keys('j.data', ['id', 'phone', 'whatsapp', 'email', 'location'])]]),
            adm(['route' => 'GET admin/platform/social-links', 'path' => 'admin/platform/social-links', 'title' => 'all three fixed links', 'status' => 200, 'tests' => [
                t('{id, platform, url, is_visible} for facebook / x / instagram', "pm.expect(j.data.map((l) => l.platform)).to.have.members(['facebook', 'x', 'instagram']); j.data.forEach((l) => pm.expect(l).to.have.all.keys('id', 'platform', 'url', 'is_visible'));"),
            ]]),
            adm(['route' => 'GET admin/platform/app-links', 'path' => 'admin/platform/app-links', 'title' => 'all fixed app links', 'status' => 200, 'tests' => [
                t('{id, platform, url, is_visible}', "j.data.forEach((l) => pm.expect(l).to.have.all.keys('id', 'platform', 'url', 'is_visible'));"),
            ]]),
            adm(['route' => 'GET admin/platform/faqs', 'path' => 'admin/platform/faqs', 'title' => 'all FAQs with is_visible', 'status' => 200, 'tests' => [t('items include is_visible', "pm.expect(j.data).to.be.an('array'); j.data.forEach((f) => pm.expect(f).to.include.all.keys('id', 'question', 'answer', 'is_visible'));")]]),
            adm(['route' => 'GET admin/platform/faqs/{faq}', 'path' => 'admin/platform/faqs/{{missing_id}}', 'title' => 'unknown FAQ', 'status' => 404, 'tests' => [t_msg(MSG_404)]]),
        ]),
        folder('Categories', '', [
            adm(['route' => 'GET admin/categories', 'path' => 'admin/categories', 'title' => 'admin index (hidden included; no catalog_cover_url)', 'status' => 200, 'tests' => [
                ...t_collection(true, false), t_no_fk(), t('no catalog_cover_url (the image is the catalog cover)', "j.data.forEach((c) => pm.expect(c).to.not.have.property('catalog_cover_url'));"),
            ]]),
            adm(['route' => 'GET admin/categories', 'path' => 'admin/categories', 'title' => 'Parent dropdown: parent_only=1 + children, paginate=0', 'status' => 200, 'query' => [['parent_only', '1'], ['includes[]', 'children'], ['paginate', '0'], ['limit', '16']], 'tests' => t_collection(false, null, 16)]),
            adm(['route' => 'GET admin/categories', 'path' => 'admin/categories', 'title' => 'parent_id that does not exist', 'status' => 422, 'query' => [['parent_id', '{{missing_id}}']], 'tests' => [t_errors(['parent_id'])]]),
            ...admin_index_cases('GET admin/categories', 'admin/categories'),
            adm(['route' => 'GET admin/categories/trashed', 'path' => 'admin/categories/trashed', 'title' => 'trash with total_trashed', 'status' => 200, 'query' => [['paginate', '0'], ['limit', '16']], 'tests' => [
                ...t_collection(false), t('total_trashed is an integer (distinct trashed records)', 'pm.expect(Number.isInteger(j.meta.total_trashed)).to.be.true;'),
            ]]),
            ...admin_index_cases('GET admin/categories/trashed', 'admin/categories/trashed', false, 'trash: '),
            adm(['route' => 'GET admin/categories/{category}', 'path' => 'admin/categories/{{missing_id}}', 'title' => 'unknown id', 'status' => 404, 'tests' => [t_msg(MSG_404)]]),
            adm(['route' => 'GET admin/categories/{category}', 'path' => 'admin/categories/abc', 'title' => 'non-numeric id', 'status' => 404]),
            adm(['route' => 'GET admin/categories/{category}/children', 'path' => 'admin/categories/{{missing_id}}/children', 'title' => 'unknown id', 'status' => 404]),
            adm(['route' => 'GET admin/categories/{id}/delete-impact', 'path' => 'admin/categories/{{missing_id}}/delete-impact', 'title' => 'unknown id', 'status' => 404]),
        ]),
        folder('Suppliers', '', [
            adm(['route' => 'GET admin/suppliers', 'path' => 'admin/suppliers', 'title' => 'admin index (catalog_cover exposed: custom URL or null = default cover)', 'status' => 200, 'tests' => [
                ...t_collection(true, false), t_no_fk(), t('items expose catalog_cover (string or null)', "j.data.forEach((s) => { pm.expect(s).to.have.property('catalog_cover'); pm.expect(s.catalog_cover === null || typeof s.catalog_cover === 'string').to.be.true; });"),
            ]]),
            adm(['route' => 'GET admin/suppliers', 'path' => 'admin/suppliers', 'title' => 'categories include, paginate=0', 'status' => 200, 'query' => [['includes[]', 'categories'], ['paginate', '0'], ['limit', '16']], 'tests' => t_collection(false)]),
            adm(['route' => 'GET admin/suppliers', 'path' => 'admin/suppliers', 'title' => 'verified=1 → verified only', 'status' => 200, 'query' => [['verified', '1'], ['paginate', '0'], ['limit', '16']], 'tests' => [
                ...t_collection(false), t('every supplier is verified', 'j.data.forEach((s) => pm.expect(s.is_verified).to.eql(true));'),
            ]]),
            adm(['route' => 'GET admin/suppliers', 'path' => 'admin/suppliers', 'title' => 'verified=0 → unverified only (Admin meaning)', 'status' => 200, 'query' => [['verified', '0'], ['paginate', '0'], ['limit', '16']], 'tests' => [
                ...t_collection(false), t('every supplier is unverified', 'j.data.forEach((s) => pm.expect(s.is_verified).to.eql(false));'),
            ]]),
            adm(['route' => 'GET admin/suppliers', 'path' => 'admin/suppliers', 'title' => 'verified=2', 'status' => 422, 'query' => [['verified', '2']], 'tests' => [t_errors(['verified'])]]),
            adm(['route' => 'GET admin/suppliers/trashed', 'path' => 'admin/suppliers/trashed', 'title' => 'trash: verified=0 → unverified only', 'status' => 200, 'query' => [['verified', '0']], 'tests' => [
                ...t_collection(true), t('every trashed supplier is unverified', 'j.data.forEach((s) => pm.expect(s.is_verified).to.eql(false));'),
            ]]),
            adm(['route' => 'GET admin/suppliers', 'path' => 'admin/suppliers', 'title' => 'category id that does not exist', 'status' => 422, 'query' => [['category_ids[]', '{{missing_id}}']], 'tests' => [t_errors(['category_ids.0'])]]),
            adm(['route' => 'GET admin/suppliers', 'path' => 'admin/suppliers', 'title' => '51 category_ids', 'status' => 422, 'query' => rep('category_ids[]', 51, fn ($i) => (string) ($i + 1)), 'tests' => [t_errors(['category_ids'])]]),
            ...admin_index_cases('GET admin/suppliers', 'admin/suppliers'),
            adm(['route' => 'GET admin/suppliers/trashed', 'path' => 'admin/suppliers/trashed', 'title' => 'trash with total_trashed', 'status' => 200, 'tests' => [...t_collection(true), t('total_trashed integer', 'pm.expect(Number.isInteger(j.meta.total_trashed)).to.be.true;')]]),
            ...admin_index_cases('GET admin/suppliers/trashed', 'admin/suppliers/trashed', false, 'trash: '),
            adm(['route' => 'GET admin/suppliers/{supplier}', 'path' => 'admin/suppliers/{{missing_id}}', 'title' => 'unknown id', 'status' => 404, 'tests' => [t_msg(MSG_404)]]),
            adm(['route' => 'GET admin/suppliers/{id}/delete-impact', 'path' => 'admin/suppliers/{{missing_id}}/delete-impact', 'title' => 'unknown id', 'status' => 404]),
        ]),
        folder('Products', '', [
            adm(['route' => 'GET admin/products', 'path' => 'admin/products', 'title' => 'admin index: newest first (Featured does not lead), admin fields', 'status' => 200, 'tests' => [
                ...t_collection(true, true), t_no_fk(), $adminSpecs,
                t('admin lifecycle fields present', "j.data.forEach((p) => pm.expect(p).to.include.all.keys('is_visible', 'featured_from', 'featured_until', 'featured_cancelled_at', 'deleted_at'));"),
            ]]),
            adm(['route' => 'GET admin/products', 'path' => 'admin/products', 'title' => 'paginate=0: no reference time', 'status' => 200, 'query' => [['paginate', '0'], ['limit', '16']], 'tests' => t_collection(false, false, 16)]),
            adm(['route' => 'GET admin/products', 'path' => 'admin/products', 'title' => 'cursor traversal: page 1', 'status' => 200, 'query' => [['limit', '1']], 'tests' => [...t_collection(true, true, 1), save('c_admin_products', 'j.meta.next_cursor'), save('frt_admin_products', 'j.meta.featured_reference_time'), save('total_admin_products', 'j.meta.total_count'), save('filterable_admin_products', 'j.meta.filterable_count')]]),
            adm(['route' => 'GET admin/products', 'path' => 'admin/products', 'title' => 'cursor traversal: page 2', 'status' => 200, 'query' => [['limit', '1'], ['cursor', '{{c_admin_products}}'], ['featured_reference_time', '{{frt_admin_products}}']], 'tests' => [
                ...t_collection(true, true, 1), t('reference time reused', "pm.expect(String(j.meta.featured_reference_time)).to.eql(pm.variables.get('frt_admin_products'));"),
                t_same_counts('total_admin_products', 'filterable_admin_products', 'admin page 2'),
            ]]),
            adm(['route' => 'GET admin/products', 'path' => 'admin/products', 'title' => 'search toggled on with a no-search cursor → INVALID_CURSOR', 'status' => 422, 'query' => [['limit', '1'], ['search', 'ا'], ['cursor', '{{c_admin_products}}'], ['featured_reference_time', '{{frt_admin_products}}']], 'tests' => [t_invalid_cursor()], 'desc' => 'Admin search ranks by search_relevance first (then created_at → id), so a cursor from the no-search order is rejected and the client restarts from the first page (CLAUDE.md §4, §8).']),
            ...admin_index_cases('GET admin/products', 'admin/products', true),
            adm(['route' => 'GET admin/products/trashed', 'path' => 'admin/products/trashed', 'title' => 'trash with total_trashed + reference time', 'status' => 200, 'tests' => [...t_collection(true, true), t('total_trashed integer', 'pm.expect(Number.isInteger(j.meta.total_trashed)).to.be.true;')]]),
            ...admin_index_cases('GET admin/products/trashed', 'admin/products/trashed', true, 'trash: '),
            adm(['route' => 'GET admin/products/{product}', 'path' => 'admin/products/{{missing_id}}', 'title' => 'unknown id', 'status' => 404, 'tests' => [t_msg(MSG_404)]]),
            adm(['route' => 'GET admin/products/{product}', 'path' => 'admin/products/abc', 'title' => 'non-numeric id', 'status' => 404]),
            adm(['route' => 'GET admin/products/{id}/delete-impact', 'path' => 'admin/products/{{missing_id}}/delete-impact', 'title' => 'unknown id', 'status' => 404]),
        ]),
    ]);
}
