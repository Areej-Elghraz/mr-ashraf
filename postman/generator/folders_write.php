<?php

declare(strict_types=1);

/*
 * State-changing folders. Every request is tagged; the collection guard skips it unless the
 * matching opt-in flags are "true" in the active environment. All writes target records created
 * by folder 10 in the same run: their names start with the run's unique prefix (PM- + 10 random
 * characters) and the guard lets a fixture write through only after the server confirmed that
 * identity (fx_verified, folder-level) — and, for every DELETE, again right before it (own_<var>).
 * Negative cases on unknown ids use ids this run already force-deleted, or carry an invalid body
 * so they could never write.
 */

const F_JPG = '@file:fixtures/valid.jpg';
const F_PNG = '@file:fixtures/valid.png';
const F_WEBP = '@file:fixtures/valid.webp';
const F_GIF = '@file:fixtures/valid.gif';
const F_TEXT = '@file:fixtures/not-an-image.jpg';
const F_SVG = '@file:fixtures/vector.svg';
const F_SVG_PNG = '@file:fixtures/svg-disguised.png';
const F_BIG = '@file:fixtures/local-oversized.jpg';

function w(array $o): array
{
    return req($o + ['auth' => 'access']);
}

function confirm(): array
{
    return ['confirm' => true];
}

/** JS expression: the created record's id, only when the server echoes this run's unique prefix. */
function owned_id(string $field = 'name'): string
{
    return "(j && j.data && String(j.data.$field || '').indexOf(pm.collectionVariables.get('fx_prefix')) === 0 && String(pm.collectionVariables.get('fx_prefix') || '').length >= 13) ? j.data.id : undefined";
}

/** First request of folder 10: a fresh run identity; nothing kept from earlier runs can be written. */
function fixture_start(): array
{
    return w(['route' => 'GET auth/me', 'tag' => 'FIXTURE', 'method' => 'GET', 'path' => 'auth/me', 'query' => [['postman_fixture_run', 'start']], 'title' => 'start a fixture run (fresh unique prefix, stale ids cleared)', 'status' => 200,
        'pre' => [
            "const __old = pm.collectionVariables.get('fx_prefix');",
            "if (__old) { const h = String(pm.collectionVariables.get('fx_prefix_history') || '').split(',').filter(Boolean); h.push(__old); pm.collectionVariables.set('fx_prefix_history', h.slice(-10).join(',')); }",
            'Object.keys(pm.collectionVariables.toObject()).forEach((k) => { if (/^(fx_(?!prefix_history)|own_|chain_)/.test(k)) { pm.collectionVariables.unset(k); } });',
            // Fixture state lives only in collection variables: an environment / global copy left by
            // an older run would shadow it ({{fx_*}} resolves environment first) and point writes at
            // stale ids. Remove such copies so this run's ids are the ones sent.
            "['environment', 'globals'].forEach((s) => { Object.keys(pm[s].toObject()).forEach((k) => { if (/^(fx_|own_|chain_)/.test(k)) { pm[s].unset(k); console.warn('[FIXTURE] removed stale ' + s + ' variable ' + k + ' (fixture state lives in collection variables)'); } }); });",
            "let __t = ''; while (__t.length < 10) { __t += Math.random().toString(36).slice(2); }",
            "pm.collectionVariables.set('fx_prefix', 'PM-' + __t.slice(0, 10));",
            "pm.collectionVariables.set('fx_started_at', String(Date.now()));",
            "pm.collectionVariables.set('fx_verified', [pm.collectionVariables.get('fx_prefix'), pm.environment.get('base_url'), pm.environment.name, Date.now()].join('|'));",
        ],
        'tests' => [t_keys('j.data.user', ['id', 'email'], 'data.user'), t('fresh 13-character run prefix', "pm.expect(pm.collectionVariables.get('fx_prefix')).to.match(/^PM-[a-z0-9]{10}$/);")],
        'desc' => 'Every fixture id is cleared here (collection, plus any stale environment / global copy that would shadow it); ids are set again only from 201 responses whose name carries the new prefix. The previous prefix (if any) goes to `fx_prefix_history` for the leftover report in folder 90.']);
}

/** Read-only: the governorate the delivery-area writes of folder 11 use, picked on this database. */
function fixture_governorate(): array
{
    return adm(['route' => 'GET admin/governorates', 'path' => 'admin/governorates', 'title' => 'pick a governorate for this fixture run (delivery areas)', 'status' => 200,
        'tests' => [
            t('data is a non-empty array of {id, name}', "pm.expect(j.data).to.be.an('array').that.is.not.empty; j.data.forEach((g) => pm.expect(g).to.have.all.keys('id', 'name'));"),
            save('fx_governorate_id', 'j.data[0].id'),
        ],
        'desc' => 'Folder 10 runs on its own (Run Folder): the delivery-area writes in folder 11 need a governorate id from this database.']);
}

/** Folder-level server-side ownership check: enables fixture writes for this run / environment. */
function verify_fixtures(string $tag = 'FIXTURE'): array
{
    return w(['route' => 'GET admin/suppliers/{supplier}', 'tag' => $tag, 'method' => 'GET', 'path' => 'admin/suppliers/{{fx_supplier_id}}', 'query' => [['postman_check', 'fixtures']], 'kind' => 'verify',
        'title' => 'verify fixture ownership on the server (all fixtures)', 'status' => 200, 'tests' => verify_fixtures_tests(),
        'desc' => 'Clears `fx_verified` first, then re-reads every fixture and requires: the run’s unique prefix in the name (manager / question), `created_at` within this run (categories, supplier), Child → Parent A and products → the fixture supplier. Only then may this folder write; otherwise every fixture write is skipped (fail closed).']);
}

/** Fresh per-record ownership check right before a DELETE (sets own_<var>, valid 120 s). */
function verify_owner(string $kind, string $var, string $tag, array $imageVars = [], string $note = ''): array
{
    $paths = [
        'supplier' => ['GET admin/suppliers/{supplier}', 'admin/suppliers/{{'.$var.'}}', []],
        'parent' => ['GET admin/categories/{category}', 'admin/categories/{{'.$var.'}}', [['includes[]', 'parent']]],
        'child' => ['GET admin/categories/{category}', 'admin/categories/{{'.$var.'}}', [['includes[]', 'parent']]],
        'product' => ['GET admin/products/{product}', 'admin/products/{{'.$var.'}}', [['includes[]', 'supplier'], ['includes[]', 'images']]],
        'faq' => ['GET admin/platform/faqs/{faq}', 'admin/platform/faqs/{{'.$var.'}}', []],
    ][$kind];

    return w(['route' => $paths[0], 'tag' => $tag, 'method' => 'GET', 'path' => $paths[1], 'query' => [...$paths[2], ['postman_check', 'owner-'.strtolower($tag)]],
        'title' => "verify ownership of $var right before deleting it$note", 'status' => 200, 'tests' => verify_owner_tests($kind, $var, $imageVars)]);
}

function iso_pre(array $offsetsHours): array
{
    $l = [];
    foreach ($offsetsHours as $var => $h) {
        $l[] = "pm.variables.set('$var', new Date(Date.now() + ($h) * 3600 * 1000).toISOString());";
    }

    return $l;
}

/* ------------------------------------------------------------------ 10 fixture setup */

function folder_fixture_setup(): array
{
    return folder('10 Fixture setup', <<<'MD'
Creates the disposable records every later write uses. Names start with `{{fx_prefix}}`
(`PM-` + 10 random characters, new for every run), ids are kept in collection variables, and folder 90 force-deletes them.
Requires `allow_fixture_writes=true` and a **disposable local database** (see README). Nothing here
touches an existing record.
MD, [
        fixture_start(),
        fixture_governorate(),
        w(['route' => 'POST admin/categories', 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => 'admin/categories', 'title' => 'Parent A (image = TOC thumbnail and catalog cover page)', 'status' => 201,
            'form' => [['name', '{{fx_prefix}} أب'], ['image', F_JPG]],
            'tests' => [
                t('Parent: image_url, no catalog_cover_url, no parent', "pm.expect(j.data.image_url).to.be.a('string'); pm.expect(j.data).to.not.have.property('catalog_cover_url'); pm.expect(j.data.parent == null).to.be.true;"),
                t_no_fk(), save('fx_parent_id', owned_id()), save('fx_parent_image_url', 'j.data.image_url'),
            ]]),
        w(['route' => 'POST admin/categories', 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => 'admin/categories', 'title' => 'Parent B (empty, for hierarchy rules)', 'status' => 201,
            'form' => [['name', '{{fx_prefix}} أب2'], ['image', F_WEBP]],
            'tests' => [save('fx_parent_b_id', owned_id())]]),
        w(['route' => 'POST admin/categories', 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => 'admin/categories', 'title' => 'Child under A (no image: null)', 'status' => 201,
            'json' => ['name' => '{{fx_prefix}} ابن', 'parent_id' => '@raw:{{fx_parent_id}}'],
            'tests' => [
                t('Child: image_url null, no catalog_cover_url, parent = A', "pm.expect(j.data.image_url).to.eql(null); pm.expect(j.data).to.not.have.property('catalog_cover_url'); pm.expect(String(j.data.parent.id)).to.eql(pm.variables.get('fx_parent_id'));"),
                save('fx_child_id', owned_id()),
            ]]),
        w(['route' => 'POST admin/suppliers', 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => 'admin/suppliers', 'title' => 'supplier (logo, cover, catalog cover, placeholder phones)', 'status' => 201,
            'form' => [['name', '{{fx_prefix}} مورد'], ['manager', '{{fx_prefix}} مسؤول'], ['description', 'مورد اختبار مؤقت'],
                ['phone', '00000000001'], ['whatsapp', '00000000002'], ['logo', F_PNG], ['cover', F_JPG], ['catalog_cover', F_WEBP], ['is_verified', '0']],
            'tests' => [
                t('new supplier: visible, unverified, no products', "pm.expect(j.data.is_visible).to.eql(true); pm.expect(j.data.is_verified).to.eql(false); pm.expect(j.data.products_count).to.eql(0); pm.expect(j.data.catalog_cover).to.be.a('string');"),
                save('fx_supplier_id', owned_id()), save('fx_supplier_logo', 'j.data.logo'),
            ]]),
        w(['route' => 'POST admin/products', 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => 'admin/products', 'title' => 'product 1 on the Child, 2 images, hidden style_pattern', 'status' => 201,
            'form' => [['name', '{{fx_prefix}} منتج 1'], ['price', '1500'], ['supplier_id', '{{fx_supplier_id}}'], ['category_id', '{{fx_child_id}}'],
                ['description', 'وصف مؤقت'], ['color', 'بيج / بني'], ['style_pattern', 'مودرن'], ['style_pattern_visible', '0'],
                ['images[0][file]', F_JPG], ['images[0][is_primary]', '1'], ['images[1][file]', F_PNG], ['images[1][is_primary]', '0']],
            'tests' => [
                t('two images, exactly one primary', 'pm.expect(j.data.images).to.have.lengthOf(2); pm.expect(j.data.images.filter((i) => i.is_primary)).to.have.lengthOf(1);'),
                t('admin specs {value, visible}; style_pattern hidden', "pm.expect(j.data.specifications.style_pattern).to.eql({ value: 'مودرن', visible: false });"),
                t('supplier + category(+parent) relations', "pm.expect(String(j.data.supplier.id)).to.eql(pm.variables.get('fx_supplier_id')); pm.expect(String(j.data.category.parent.id)).to.eql(pm.variables.get('fx_parent_id'));"),
                t('new product: is_new, not Featured, visible', 'pm.expect(j.data.is_new).to.eql(true); pm.expect(j.data.is_featured).to.eql(false); pm.expect(j.data.is_visible).to.eql(true);'),
                t_no_fk(),
                save('fx_product_id', owned_id()), save('fx_product_price', 'j.data.price'),
                save('fx_image_primary_id', 'j.data.images.find((i) => i.is_primary).id'),
                save('fx_image_secondary_id', 'j.data.images.find((i) => !i.is_primary).id'),
            ]]),
        w(['route' => 'POST admin/products', 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => 'admin/products', 'title' => 'product 2 directly on Parent A, 1 image', 'status' => 201,
            'form' => [['name', '{{fx_prefix}} منتج 2'], ['price', '25000'], ['supplier_id', '{{fx_supplier_id}}'], ['category_id', '{{fx_parent_id}}'],
                ['images[0][file]', F_WEBP], ['images[0][is_primary]', '1']],
            'tests' => [save('fx_product2_id', owned_id()), save('fx_product2_image_id', 'j.data.images[0].id'), t('one primary image', 'pm.expect(j.data.images).to.have.lengthOf(1); pm.expect(j.data.images[0].is_primary).to.eql(true);')]]),
        w(['route' => 'POST admin/platform/faqs', 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => 'admin/platform/faqs', 'title' => 'hidden FAQ (never shown publicly)', 'status' => 201,
            'json' => ['question' => '{{fx_prefix}} سؤال؟', 'answer' => 'إجابة مؤقتة', 'is_visible' => false],
            'tests' => [t('{id, question, answer, is_visible:false}', "pm.expect(j.data).to.have.all.keys('id', 'question', 'answer', 'is_visible'); pm.expect(j.data.is_visible).to.eql(false);"), save('fx_faq_id', owned_id('question'))]]),
        pub(['route' => 'GET public/products', 'path' => 'public/products', 'title' => 'fixtures are publicly eligible', 'status' => 200, 'query' => [['search', '{{fx_prefix}}'], ['paginate', '0'], ['limit', '16']],
            'needs' => ['fx_product_id', 'fx_product2_id'], 'tests' => [t_ids_include('fx_product_id'), t_ids_include('fx_product2_id')]]),
    ]);
}

/* ------------------------------------------------------------------ 11 validation & updates */

function category_cases(): array
{
    $p = 'admin/categories';
    $r = 'POST admin/categories';
    $u = 'PUT|PATCH admin/categories/{category}';

    return [
        w(['route' => $r, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $p, 'title' => 'Parent without image', 'status' => 422, 'form' => [['name', '{{fx_prefix}} x']], 'tests' => [t_errors(['image']), t_no_errors(['catalog_cover'])]]),
        w(['route' => $r, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $p, 'title' => 'missing name', 'status' => 422, 'json' => ['parent_id' => '@raw:{{fx_parent_id}}'], 'tests' => [t_errors(['name'])]]),
        w(['route' => $r, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $p, 'title' => 'name one over the limit (never truncated)', 'status' => 422, 'json' => ['name' => '{{str_category_name_over}}', 'parent_id' => '@raw:{{fx_parent_id}}'], 'tests' => [t_errors(['name'])]]),
        w(['route' => $r, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $p, 'title' => 'Child name exactly at the limit', 'status' => 201, 'json' => ['name' => '{{str_category_name_max}}', 'parent_id' => '@raw:{{fx_parent_id}}'],
            'tests' => [t('name stored unchanged', "pm.expect(j.data.name).to.eql(pm.variables.get('str_category_name_max'));"), save('fx_boundary_child_id', owned_id())]]),
        w(['route' => $r, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $p, 'title' => 'hidden Child (is_visible=0)', 'status' => 201, 'form' => [['name', '{{fx_prefix}} مخفي'], ['parent_id', '{{fx_parent_id}}'], ['is_visible', '0']],
            'tests' => [t('is_visible false', 'pm.expect(j.data.is_visible).to.eql(false);'), save('fx_hidden_child_id', owned_id())]]),
        w(['route' => $r, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $p, 'title' => 'a sent catalog_cover is ignored (only the missing name fails)', 'status' => 422, 'form' => [['parent_id', '{{fx_parent_id}}'], ['catalog_cover', F_PNG]], 'tests' => [t_errors(['name']), t_no_errors(['catalog_cover'])]]),
        w(['route' => $r, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $p, 'title' => 'parent_id is a Child (two levels only)', 'status' => 422, 'json' => ['name' => '{{fx_prefix}} x', 'parent_id' => '@raw:{{fx_child_id}}'], 'tests' => [t_errors(['parent_id'])]]),
        w(['route' => $r, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $p, 'title' => 'parent_id that does not exist', 'status' => 422, 'json' => ['name' => '{{fx_prefix}} x', 'parent_id' => '@raw:{{missing_id}}'], 'tests' => [t_errors(['parent_id'])]]),
        w(['route' => $r, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $p, 'title' => 'image is a text file named .jpg', 'status' => 422, 'form' => [['name', '{{fx_prefix}} x'], ['image', F_TEXT]], 'tests' => [t_errors(['image'])]]),
        w(['route' => $r, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $p, 'title' => 'SVG image', 'status' => 422, 'form' => [['name', '{{fx_prefix}} x'], ['image', F_SVG]], 'tests' => [t_errors(['image'])]]),
        w(['route' => $r, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $p, 'title' => 'SVG disguised as .png', 'status' => 422, 'form' => [['name', '{{fx_prefix}} x'], ['image', F_SVG_PNG]], 'tests' => [t_errors(['image'])]]),
        w(['route' => $r, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $p, 'title' => 'is_visible as the string "true"', 'status' => 422, 'form' => [['name', '{{fx_prefix}} x'], ['parent_id', '{{fx_parent_id}}'], ['is_visible', 'true']], 'tests' => [t_errors(['is_visible'])]]),
        req(['route' => $r, 'tag' => 'MANUAL-UPLOAD', 'method' => 'POST', 'auth' => 'access', 'path' => $p, 'title' => 'image over 2048 KB (generated locally)', 'status' => 422, 'form' => [['name', '{{fx_prefix}} x'], ['image', F_BIG]], 'tests' => [t_errors(['image'])],
            'desc' => 'Needs `fixtures/local-oversized.jpg` (not committed) — see README “Oversized upload”.']),

        adm(['route' => 'GET admin/categories/{category}', 'path' => 'admin/categories/{{fx_parent_id}}', 'title' => 'fixture Parent with children + products', 'status' => 200, 'query' => [['includes[]', 'children'], ['includes[]', 'products'], ['children_limit', '16']],
            'tests' => [t_ids_include('fx_child_id', true, 'j.data.children'), t('no catalog_cover_url (the image is the catalog cover)', "pm.expect(j.data).to.not.have.property('catalog_cover_url');"), t('admin counts include hidden children', 'pm.expect(j.data.children_count).to.be.at.least(3);')]]),
        adm(['route' => 'GET admin/categories/{category}/children', 'path' => 'admin/categories/{{fx_parent_id}}/children', 'title' => 'admin children include the hidden Child', 'status' => 200, 'query' => [['limit', '16']], 'tests' => [t_ids_include('fx_hidden_child_id')]]),
        adm(['route' => 'GET admin/categories/{category}/children', 'path' => 'admin/categories/{{fx_child_id}}/children', 'title' => 'a Child has no children (admin 404)', 'status' => 404, 'tests' => [t_msg(MSG_404)]]),
        adm(['route' => 'GET admin/categories/{id}/delete-impact', 'path' => 'admin/categories/{{fx_parent_id}}/delete-impact', 'title' => 'children and products affected by deleting A', 'status' => 200,
            'tests' => [t('categories_count ≥ 3 children, products_count ≥ 2', 'pm.expect(j.data.categories_count).to.be.at.least(3); pm.expect(j.data.products_count).to.be.at.least(2);')]]),
        pub(['route' => 'GET public/categories/{category}', 'path' => 'public/categories/{{fx_child_id}}', 'title' => 'fixture Child with an eligible product', 'status' => 200, 'tests' => [t('products_count ≥ 1', 'pm.expect(j.data.products_count).to.be.at.least(1);')]]),
        pub(['route' => 'GET public/categories/{category}', 'path' => 'public/categories/{{fx_hidden_child_id}}', 'title' => 'hidden Child', 'status' => 404, 'tests' => [t_msg(MSG_CATEGORY_UNAVAILABLE)]]),
        pub(['route' => 'GET public/categories/{category}', 'path' => 'public/categories/{{fx_parent_b_id}}', 'title' => 'empty Parent is never public', 'status' => 404, 'tests' => [t_msg(MSG_CATEGORY_UNAVAILABLE)]]),
        pub(['route' => 'GET public/categories/{category}/children', 'path' => 'public/categories/{{fx_parent_b_id}}/children', 'title' => 'children of an empty Parent', 'status' => 404, 'tests' => [t_msg(MSG_CATEGORY_UNAVAILABLE)]]),

        w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => 'admin/categories/{{fx_child_id}}', 'title' => 'rename Child to exactly the limit (stays a Child)', 'status' => 200, 'json' => ['name' => '{{str_category_name_max}}'],
            'tests' => [t('still a Child of A', "pm.expect(String(j.data.parent.id)).to.eql(pm.variables.get('fx_parent_id'));")]]),
        w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => 'admin/categories/{{fx_child_id}}', 'title' => 'name one over the limit', 'status' => 422, 'json' => ['name' => '{{str_category_name_over}}'], 'tests' => [t_errors(['name'])]]),
        w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => 'admin/categories/{{fx_parent_b_id}}', 'title' => 'Parent as its own parent', 'status' => 409, 'json' => ['parent_id' => '@raw:{{fx_parent_b_id}}'], 'tests' => [t_msg('لا يمكن للتصنيف أن يكون أباً لنفسه.')]]),
        w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => 'admin/categories/{{fx_parent_id}}', 'title' => 'Parent with children cannot become a Child', 'status' => 409, 'json' => ['parent_id' => '@raw:{{fx_parent_b_id}}'], 'tests' => [t_msg('لا يمكن جعل التصنيف فرعياً لأنه يحتوي على تصنيفات فرعية.')]]),
        w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => 'admin/categories/{{fx_child_id}}', 'title' => 'Child → Parent without image', 'status' => 422, 'raw_json' => "{\n    \"parent_id\": null\n}", 'tests' => [t_errors(['image']), t_no_errors(['catalog_cover'])]]),
        w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => 'admin/categories/{{fx_child_id}}', 'title' => 'multipart _method=PATCH: a catalog_cover on a Child is ignored', 'status' => 200, 'form' => [['_method', 'PATCH'], ['catalog_cover', F_PNG]], 'tests' => [t('no catalog_cover_url', "pm.expect(j.data).to.not.have.property('catalog_cover_url');")]]),
        w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => 'admin/categories/{{fx_parent_id}}', 'title' => 'multipart _method=PATCH: replace image (gif)', 'status' => 200, 'form' => [['_method', 'PATCH'], ['image', F_GIF]],
            'tests' => [t('image URL changed', "pm.expect(j.data.image_url).to.not.eql(pm.variables.get('fx_parent_image_url'));")]]),
        w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => 'admin/categories/{{missing_id}}', 'title' => 'unknown id (body is invalid anyway)', 'status' => 404, 'json' => ['name' => '{{str_category_name_over}}']]),
    ];
}

function supplier_cases(): array
{
    $p = 'admin/suppliers';
    $r = 'POST admin/suppliers';
    $u = 'PUT|PATCH admin/suppliers/{supplier}';
    $s = 'admin/suppliers/{{fx_supplier_id}}';
    $base = [['name', '{{fx_prefix}} x'], ['manager', 'm'], ['description', 'd'], ['phone', '00000000003'], ['whatsapp', '00000000004'], ['logo', F_PNG], ['cover', F_JPG], ['catalog_cover', F_JPG]];
    $with = fn (array $over) => array_values(array_merge(array_filter($base, fn ($f) => ! in_array($f[0], array_column($over, 0), true)), $over));

    return [
        w(['route' => $r, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $p, 'title' => 'empty body: every required field', 'status' => 422, 'json' => new stdClass,
            'tests' => [t_errors(['name', 'manager', 'description', 'logo', 'cover', 'phone', 'whatsapp']), t_no_errors(['catalog_cover'])]]),
        w(['route' => $r, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $p, 'title' => 'phone with spaces, WhatsApp with Arabic digits', 'status' => 422, 'form' => $with([['phone', '010 1234 5678'], ['whatsapp', '٠١٠١٢٣٤٥٦٧٨']]), 'tests' => [t_errors(['phone', 'whatsapp'])]]),
        w(['route' => $r, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $p, 'title' => 'description of spaces only', 'status' => 422, 'form' => $with([['description', '   ']]), 'tests' => [t_errors(['description'])]]),
        w(['route' => $r, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $p, 'title' => 'name and description one over the limit', 'status' => 422, 'form' => $with([['name', '{{str_supplier_name_over}}'], ['description', '{{str_supplier_description_over}}']]), 'tests' => [t_errors(['name', 'description'])]]),
        w(['route' => $r, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $p, 'title' => 'SVG logo, text cover', 'status' => 422, 'form' => $with([['logo', F_SVG], ['cover', F_TEXT]]), 'tests' => [t_errors(['logo', 'cover'])]]),
        w(['route' => $r, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $p, 'title' => 'is_verified as the string "true"', 'status' => 422, 'form' => $with([['is_verified', 'true']]), 'tests' => [t_errors(['is_verified'])]]),

        adm(['route' => 'GET admin/suppliers/{supplier}', 'path' => $s, 'title' => 'fixture supplier with derived categories', 'status' => 200, 'query' => [['includes[]', 'categories'], ['includes[]', 'products']],
            'tests' => [t('derived Parent category A (product on Child → its Parent)', "pm.expect(j.data.categories.map((c) => String(c.id))).to.include(pm.variables.get('fx_parent_id')); pm.expect(j.data.parent_categories_count).to.eql(1);"), t('catalog_cover exposed to Admin', "pm.expect(j.data).to.have.property('catalog_cover');")]]),
        adm(['route' => 'GET admin/suppliers/{id}/delete-impact', 'path' => 'admin/suppliers/{{fx_supplier_id}}/delete-impact', 'title' => 'products affected', 'status' => 200, 'tests' => [t('products_count = 2', 'pm.expect(j.data.products_count).to.eql(2);')]]),
        pub(['route' => 'GET public/suppliers/{supplier}', 'path' => 'public/suppliers/{{fx_supplier_id}}', 'title' => 'fixture supplier publicly', 'status' => 200, 'tests' => [t('2 eligible products, no catalog_cover', "pm.expect(j.data.products_count).to.eql(2); pm.expect(j.data).to.not.have.property('catalog_cover');")]]),
        pub(['route' => 'GET public/suppliers/{supplier}/products', 'path' => 'public/suppliers/{{fx_supplier_id}}/products', 'title' => 'fixture supplier products', 'status' => 200, 'query' => [['limit', '16']], 'tests' => [t('total_count 2, filterable_count 2 (both priced)', 'pm.expect(j.meta.total_count).to.eql(2); pm.expect(j.meta.filterable_count).to.eql(2);')]]),
        pub(['route' => 'GET public/suppliers/{supplier}/categories', 'path' => 'public/suppliers/{{fx_supplier_id}}/categories', 'title' => 'fixture supplier categories', 'status' => 200, 'tests' => [t_ids_include('fx_parent_id')]]),

        ...chain('supplier_updates', fn () => [
            w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => $s, 'title' => 'name + description exactly at the limits', 'status' => 200, 'json' => ['name' => '{{str_supplier_name_max}}', 'description' => '{{str_supplier_description_max}}'],
                'tests' => [t('stored unchanged', "pm.expect(j.data.name).to.eql(pm.variables.get('str_supplier_name_max'));")]]),
            w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => $s, 'title' => 'name + description one over', 'status' => 422, 'json' => ['name' => '{{str_supplier_name_over}}', 'description' => '{{str_supplier_description_over}}'], 'tests' => [t_errors(['name', 'description'])]]),
            w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => $s, 'title' => 'description cannot be cleared', 'status' => 422, 'json' => ['description' => '   '], 'tests' => [t_errors(['description'])]]),
            w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => $s, 'title' => 'phone cannot be emptied', 'status' => 422, 'json' => ['phone' => ''], 'tests' => [t_errors(['phone'])]]),
            w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => $s, 'title' => "phone exactly at the limit with a leading '+'", 'status' => 200, 'json' => ['phone' => '{{str_phone_max}}'], 'tests' => [t('stored as sent', "pm.expect(j.data.phone).to.eql(pm.variables.get('str_phone_max'));")]]),
            w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => $s, 'title' => 'phone one over; WhatsApp with a repeated +', 'status' => 422, 'json' => ['phone' => '{{str_phone_over}}', 'whatsapp' => '++2010'], 'tests' => [t_errors(['phone', 'whatsapp'])]]),
            w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => $s, 'title' => 'logo null means “no change”', 'status' => 200, 'raw_json' => "{\n    \"logo\": null\n}", 'tests' => [t('logo unchanged', "pm.expect(j.data.logo).to.eql(pm.variables.get('fx_supplier_logo'));")]]),
            w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'PUT', 'path' => $s, 'title' => 'PUT is partial too (manager only)', 'status' => 200, 'json' => ['manager' => '{{fx_prefix}} مسؤول جديد'],
                'tests' => [t('name kept', "pm.expect(j.data.name).to.eql(pm.variables.get('str_supplier_name_max'));")]]),
            w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $s, 'title' => 'multipart _method=PATCH: replace logo + catalog cover', 'status' => 200, 'form' => [['_method', 'PATCH'], ['logo', F_WEBP], ['catalog_cover', F_PNG]],
                'tests' => [t('logo URL changed', "pm.expect(j.data.logo).to.not.eql(pm.variables.get('fx_supplier_logo'));"), t('custom catalog cover set', "pm.expect(j.data.catalog_cover).to.be.a('string');")]]),
            w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $s, 'title' => 'remove_catalog_cover=1 together with a new catalog_cover', 'status' => 422, 'form' => [['_method', 'PATCH'], ['remove_catalog_cover', '1'], ['catalog_cover', F_PNG]],
                'tests' => [t_errors(['catalog_cover']), t('custom cover kept', "pm.expect(j.errors.catalog_cover[0]).to.be.a('string');")]]),
            w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => $s, 'title' => 'remove_catalog_cover=1 → back to the default cover', 'status' => 200, 'json' => ['remove_catalog_cover' => true],
                'tests' => [t('catalog_cover null (default cover used)', 'pm.expect(j.data.catalog_cover).to.eql(null);')]]),
        ]),
        w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => 'admin/suppliers/{{missing_id}}', 'title' => 'unknown id (body is invalid anyway)', 'status' => 404, 'json' => ['phone' => '']]),
    ];
}

function product_cases(): array
{
    $p = 'admin/products';
    $r = 'POST admin/products';
    $u = 'PUT|PATCH admin/products/{product}';
    $pp = 'admin/products/{{fx_product_id}}';
    $base = [['name', '{{fx_prefix}} x'], ['price', '10'], ['supplier_id', '{{fx_supplier_id}}'], ['category_id', '{{fx_child_id}}'], ['images[0][file]', F_PNG], ['images[0][is_primary]', '1']];
    $with = function (array $over, array $drop = []) use ($base) {
        $keys = array_merge(array_column($over, 0), $drop);
        $kept = array_filter($base, fn ($f) => ! in_array($f[0], $keys, true));

        return array_values(array_merge($kept, $over));
    };
    $noImages = fn (array $over = []) => $with($over, ['images[0][file]', 'images[0][is_primary]']);
    $eight = [];
    for ($i = 0; $i < 8; $i++) {
        $eight[] = ["images[$i][file]", F_PNG];
        $eight[] = ["images[$i][is_primary]", $i === 0 ? '1' : '0'];
    }

    $create = fn (string $title, array $form, array $errors, string $desc = '') => w(['route' => $r, 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => $p, 'title' => $title, 'status' => 422, 'form' => $form, 'tests' => [t_errors($errors)], 'desc' => $desc]);
    $patch = fn (string $title, int $status, array|string $body, array $tests, array $pre = []) => w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => $pp, 'title' => $title, 'status' => $status,
        ...(is_string($body) ? ['raw_json' => $body] : ['json' => $body]), 'tests' => $tests, 'pre' => $pre]);

    return [
        $create('no images', $noImages(), ['images']),
        $create('zero primary images', $with([['images[0][is_primary]', '0']]), ['images']),
        $create('two primary images', $with([['images[1][file]', F_JPG], ['images[1][is_primary]', '1']]), ['images']),
        $create('8 images (max 7)', $with($eight, ['images[0][file]', 'images[0][is_primary]']), ['images'], 'Assumes the default `PRODUCT_MAX_IMAGES=7`.'),
        $create('price -1', $with([['price', '-1']]), ['price']),
        $create('price above the maximum', $with([['price', '100000000']]), ['price']),
        $create('price is not a number', $with([['price', 'abc']]), ['price']),
        $create('unknown supplier and category', $with([['supplier_id', '{{missing_id}}'], ['category_id', '{{missing_id}}']]), ['supplier_id', 'category_id']),
        $create('delivery on with only delivery_from_days', $with([['delivery_available', '1'], ['delivery_from_days', '3']]), ['delivery_to_days']),
        $create('delivery_to_days < delivery_from_days', $with([['delivery_available', '1'], ['delivery_from_days', '5'], ['delivery_to_days', '2']]), ['delivery_to_days']),
        $create('unknown delivery governorate', $with([['delivery_areas[]', '{{missing_id}}']]), ['delivery_areas.0']),
        $create('featured_from without a time zone', $with([['featured_from', '2026-10-16 10:00:00'], ['featured_until', '2026-10-17T10:00:00Z']]), ['featured_from']),
        $create('featured_from without featured_until', $with([['featured_from', '2026-10-16T10:00:00Z']]), ['featured_until']),
        $create('featured_until before featured_from', $with([['featured_from', '2026-10-17T10:00:00Z'], ['featured_until', '2026-10-16T10:00:00Z']]), ['featured_until']),
        $create('name, description and a spec value one over', $with([['name', '{{str_product_name_over}}'], ['description', '{{str_product_description_over}}'], ['color', '{{str_spec_over}}']]), ['name', 'description', 'color']),
        $create('image file is text / SVG', $with([['images[0][file]', F_TEXT], ['images[1][file]', F_SVG], ['images[1][is_primary]', '0']]), ['images.0.file', 'images.1.file']),
        $create('image entry without a file', $with([['images[1][is_primary]', '0']]), ['images.1.file']),
        req(['route' => $r, 'tag' => 'MANUAL-UPLOAD', 'method' => 'POST', 'auth' => 'access', 'path' => $p, 'title' => 'image over 2048 KB (generated locally)', 'status' => 422, 'form' => $with([['images[0][file]', F_BIG]]), 'tests' => [t_errors(['images.0.file'])]]),

        adm(['route' => 'GET admin/products/{product}', 'path' => $pp, 'title' => 'edit screen includes', 'status' => 200, 'query' => array_map(fn ($i) => ['includes[]', $i], ['images', 'mainImage', 'galleryImages', 'supplier', 'category', 'deliveryAreas']),
            'tests' => [t('images 2, mainImage primary, 1 gallery image', 'pm.expect(j.data.images).to.have.lengthOf(2); pm.expect(j.data.mainImage.is_primary).to.eql(true); pm.expect(j.data.galleryImages).to.have.lengthOf(1);'), t_no_fk()]]),
        adm(['route' => 'GET admin/products/{product}', 'path' => $pp, 'title' => 'unsupported include', 'status' => 422, 'query' => [['includes[]', 'reviews']], 'tests' => [t_errors(['includes.0'])]]),
        adm(['route' => 'GET admin/products/{id}/delete-impact', 'path' => 'admin/products/{{fx_product_id}}/delete-impact', 'title' => 'one product, two images', 'status' => 200, 'tests' => [t('products_count 1, product_images_count 2', 'pm.expect(j.data.products_count).to.eql(1); pm.expect(j.data.product_images_count).to.eql(2);')]]),
        pub(['route' => 'GET public/products/{product}', 'path' => 'public/products/{{fx_product_id}}', 'title' => 'fixture publicly: hidden spec omitted', 'status' => 200,
            'tests' => [t('color shown, style_pattern hidden', "pm.expect(j.data.specifications.color).to.eql('بيج / بني'); pm.expect(j.data.specifications).to.not.have.property('style_pattern');"), t_lacks('j.data', ['is_visible', 'featured_from'])]]),
        pub(['route' => 'GET public/products/{product}/supplier-other-products', 'path' => 'public/products/{{fx_product_id}}/supplier-other-products', 'title' => 'fixture product 2 is the supplier’s other-category product', 'status' => 200, 'query' => [['limit', '16']], 'tests' => [t_ids_include('fx_product2_id'), t_ids_include('fx_product_id', false)]]),
        pub(['route' => 'GET public/products/{product}/similar-products', 'path' => 'public/products/{{fx_product_id}}/similar-products', 'title' => 'fixture: product 2 is in another category', 'status' => 200, 'query' => [['limit', '16']], 'tests' => [t_ids_include('fx_product2_id', false), t_ids_include('fx_product_id', false)]]),
        pub(['route' => 'GET public/products', 'path' => 'public/products', 'title' => 'Parent filter expands to its Children (fixtures)', 'status' => 200, 'query' => [['search', '{{fx_prefix}}'], ['category_ids[]', '{{fx_parent_id}}'], ['paginate', '0'], ['limit', '16']], 'tests' => [t_ids_include('fx_product_id'), t_ids_include('fx_product2_id')]]),
        pub(['route' => 'GET public/products', 'path' => 'public/products', 'title' => 'Child filter is that Child only (fixtures)', 'status' => 200, 'query' => [['search', '{{fx_prefix}}'], ['category_ids[]', '{{fx_child_id}}'], ['paginate', '0'], ['limit', '16']], 'tests' => [t_ids_include('fx_product_id'), t_ids_include('fx_product2_id', false)]]),
        pub(['route' => 'GET public/products', 'path' => 'public/products', 'title' => 'exact price range (fixtures)', 'status' => 200, 'query' => [['search', '{{fx_prefix}}'], ['price_ranges[0][min]', '{{fx_product_price}}'], ['price_ranges[0][max]', '{{fx_product_price}}'], ['paginate', '0']], 'tests' => [t_ids_include('fx_product_id'), t_ids_include('fx_product2_id', false)]]),

        $patch('description null clears it; price 0 is accepted (Admin returns 0)', 200, "{\n    \"description\": null,\n    \"price\": 0\n}", [t('description null, Admin price 0', 'pm.expect(j.data.description).to.eql(null); pm.expect(j.data.price).to.eql(0);')]),
        $patch('price at the maximum 99999999.99', 200, ['price' => 99999999.99], [t('price kept', 'pm.expect(Number(j.data.price)).to.eql(99999999.99);')]),
        ...price_cases($patch, $pp),
        $patch('name null is rejected', 422, "{\n    \"name\": null\n}", [t_errors(['name'])]),
        $patch('name and spec value exactly at the limits', 200, ['name' => '{{str_product_name_max}}', 'color' => '{{str_spec_max}}', 'description' => '{{str_product_description_max}}'],
            [t('stored unchanged', "pm.expect(j.data.name).to.eql(pm.variables.get('str_product_name_max')); pm.expect(j.data.specifications.color.value).to.eql(pm.variables.get('str_spec_max'));")]),
        $patch('a changed spec value one over', 422, ['color' => '{{str_spec_over}}', 'size' => '{{str_spec_over}}'], [t_errors(['color', 'size'])]),
        $patch('spec null clears the value', 200, "{\n    \"size\": null\n}", [t('size.value null', 'pm.expect(j.data.specifications.size.value).to.eql(null);')]),
        $patch('delivery on with days and one governorate', 200, ['delivery_available' => true, 'delivery_from_days' => 2, 'delivery_to_days' => 5, 'delivery_areas' => ['@raw:{{fx_governorate_id}}']],
            [t('period + 1 area', 'pm.expect(j.data.delivery.period).to.eql({ from_days: 2, to_days: 5 }); pm.expect(j.data.delivery.areas).to.have.lengthOf(1); pm.expect(j.data.delivery.all_governorates).to.be.a("boolean");')]),
        $patch('delivery off clears period and areas', 200, ['delivery_available' => false], [t('period null, areas []', 'pm.expect(j.data.delivery.period).to.eql(null); pm.expect(j.data.delivery.areas).to.eql([]); pm.expect(j.data.delivery.all_governorates).to.eql(false);')]),
        ...delivery_days_cases($patch, $pp),
        $patch('only featured_from (pair required)', 422, ['featured_from' => '2030-01-01T00:00:00Z'], [t_errors(['featured'])]),
        $patch('featured dates without a time zone', 422, ['featured_from' => '2030-01-01 00:00:00', 'featured_until' => '2030-01-02'], [t_errors(['featured_from'])]),
        $patch('is_visible as "yes"', 422, ['is_visible' => 'yes'], [t_errors(['is_visible'])]),
        $patch('unknown supplier', 422, ['supplier_id' => '@raw:{{missing_id}}'], [t_errors(['supplier_id'])]),
        ...chain('product_move', fn () => [
            $patch('move to Parent B and back is allowed', 200, ['category_id' => '@raw:{{fx_parent_b_id}}'], [t('category is B', "pm.expect(String(j.data.category.id)).to.eql(pm.variables.get('fx_parent_b_id'));")]),
            $patch('back to the Child', 200, ['category_id' => '@raw:{{fx_child_id}}'], [t('category is the Child', "pm.expect(String(j.data.category.id)).to.eql(pm.variables.get('fx_child_id'));")]),
        ]),
        w(['route' => $u, 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => 'admin/products/{{missing_id}}', 'title' => 'unknown id with an invalid body: validation answers before the lookup', 'status' => 422, 'raw_json' => "{\n    \"name\": null\n}", 'tests' => [t_errors(['name'])], 'desc' => 'Validation order'.' — ProductController / ProductImageController / {Category,Supplier}Controller::forceDelete take a plain $id, so the Form Request validates before findOrFail: an invalid body answers 422 whatever the id. The 404 is covered with a valid body on an id this run force-deleted.']),
    ];
}

/**
 * Optional delivery days on fixture product 1, one ordered chain (a failed step skips the rest).
 * Contract: unspecified (omitted / null / 0..0) is stored NULL and served as {0, 0}; a specified
 * range is two integers with from <= to; PATCH validates the EFFECTIVE range (an omitted side keeps
 * the stored value); unavailable delivery serves period null; switching delivery on without days
 * never restores an old range. The chain starts from the state the previous request leaves
 * (delivery off) and ends there again, so later folders see the same product.
 */
function delivery_days_cases(callable $patch, string $pp): array
{
    $period = fn (string $label, string $js) => t("delivery available, period $label", "pm.expect(j.data.delivery.available).to.eql(true); pm.expect(j.data.delivery.period).to.eql($js);");
    $off = t('delivery unavailable: period null, areas []', 'pm.expect(j.data.delivery.available).to.eql(false); pm.expect(j.data.delivery.period).to.eql(null); pm.expect(j.data.delivery.areas).to.eql([]);');
    $zero = '{ from_days: 0, to_days: 0 }';
    $admin = fn (string $title, array $tests) => adm(['route' => 'GET admin/products/{product}', 'path' => $pp, 'title' => "delivery days: $title", 'status' => 200, 'tests' => $tests]);
    $public = fn (string $title, array $tests) => pub(['route' => 'GET public/products/{product}', 'path' => 'public/products/{{fx_product_id}}', 'title' => "delivery days: $title", 'status' => 200, 'tests' => $tests]);

    return chain('product_delivery_days', fn () => [
        $patch('delivery days: on with a specified range 3–7 (setup)', 200, ['delivery_available' => true, 'delivery_from_days' => 3, 'delivery_to_days' => 7], [$period('3–7', '{ from_days: 3, to_days: 7 }')]),
        $patch('delivery days: 3–7 to 0–0 is unspecified', 200, ['delivery_from_days' => 0, 'delivery_to_days' => 0], [$period('0–0 (unspecified)', $zero)]),
        $patch('delivery days: 0–0 to a specified 2–5', 200, ['delivery_from_days' => 2, 'delivery_to_days' => 5], [$period('2–5', '{ from_days: 2, to_days: 5 }')]),
        $patch('delivery days: both null is unspecified', 200, "{\n    \"delivery_from_days\": null,\n    \"delivery_to_days\": null\n}", [$period('0–0 (unspecified)', $zero)]),
        $patch('delivery days: specified 4–6 (setup for the omitted-fields check)', 200, ['delivery_from_days' => 4, 'delivery_to_days' => 6], [$period('4–6', '{ from_days: 4, to_days: 6 }')]),
        $patch('delivery days: day fields omitted keep 4–6', 200, ['description' => '{{fx_prefix}} توصيل'], [
            $period('still 4–6', '{ from_days: 4, to_days: 6 }'),
            t('the unrelated field changed', "pm.expect(j.data.description).to.eql(pm.variables.get('fx_prefix') + ' توصيل');"),
        ]),
        $admin('Admin shows 4–6', [$period('4–6', '{ from_days: 4, to_days: 6 }')]),
        $public('Public shows 4–6', [$period('4–6', '{ from_days: 4, to_days: 6 }')]),
        $patch('delivery days: only from_days null leaves a one-sided effective range', 422, "{\n    \"delivery_from_days\": null\n}", [t_errors(['delivery_from_days'])]),
        $patch('delivery days: only from_days 9 inverts the effective range (stored to 6)', 422, ['delivery_from_days' => 9], [t_errors(['delivery_to_days'])]),
        $patch('delivery days: inverted 7–3', 422, ['delivery_from_days' => 7, 'delivery_to_days' => 3], [t_errors(['delivery_to_days'])]),
        $admin('rejected updates left 4–6 unchanged', [$period('still 4–6', '{ from_days: 4, to_days: 6 }')]),
        $patch('delivery days: 0–3 is a specified range', 200, ['delivery_from_days' => 0, 'delivery_to_days' => 3], [$period('0–3', '{ from_days: 0, to_days: 3 }')]),
        $admin('Admin shows 0–3', [$period('0–3', '{ from_days: 0, to_days: 3 }')]),
        $public('Public shows 0–3', [$period('0–3', '{ from_days: 0, to_days: 3 }')]),
        $patch('delivery days: delivery off serves period null', 200, ['delivery_available' => false], [$off]),
        $public('Public shows unavailable delivery', [$off]),
        $patch('delivery days: back on without days is unspecified (0–3 not restored)', 200, ['delivery_available' => true], [$period('0–0 (unspecified)', $zero)]),
        $admin('Admin shows 0–0 after re-enabling', [$period('0–0 (unspecified)', $zero)]),
        $public('Public shows 0–0 after re-enabling', [$period('0–0 (unspecified)', $zero)]),
        $patch('delivery days: off again (state before this chain)', 200, ['delivery_available' => false], [$off]),
    ]);
}

/**
 * Optional price on fixture product 1, one ordered chain (a failed step skips the rest).
 * Contract: an omitted price keeps the stored one; null (or an empty value) clears it; NULL and 0
 * are "not announced": Public responses omit the `price` key, Admin responses always return the
 * stored value (null / 0 / price), `price_ranges` never matches it and the collection
 * `meta.filterable_count` excludes it while `meta.total_count` still counts it.
 * Fixture product 2 keeps its price (25000). The chain ends on 1500, the value product 1 was
 * created with, so later folders see the same product.
 */
function price_cases(callable $patch, string $pp): array
{
    $absent = t('Public: price key omitted', "pm.expect(j.data).to.not.have.property('price');");
    // Admin always returns the stored value: null, 0 or the price (the dashboard form needs it).
    $raw = fn (string $js, string $label) => t("Admin: price is $label (key present)", "pm.expect(j.data).to.have.property('price'); pm.expect(j.data.price).to.eql($js);");
    $adminNull = $raw('null', 'null');
    $adminZero = $raw('0', '0');
    $adminList = fn (string $js, string $label) => t("Admin list: product 1 price $label, product 2 25000 (keys present)", "const p1 = j.data.find((p) => String(p.id) === pm.variables.get('fx_product_id')); const p2 = j.data.find((p) => String(p.id) === pm.variables.get('fx_product2_id')); pm.expect(p1).to.have.property('price'); pm.expect(p1.price).to.eql($js); pm.expect(p2.price).to.eql(25000);");
    $shown = fn (int $price) => t("price $price", "pm.expect(Number(j.data.price)).to.eql($price);");
    $admin = fn (string $title, array $tests) => adm(['route' => 'GET admin/products/{product}', 'path' => $pp, 'title' => "optional price: $title", 'status' => 200, 'tests' => $tests]);
    $public = fn (string $title, array $tests) => pub(['route' => 'GET public/products/{product}', 'path' => 'public/products/{{fx_product_id}}', 'title' => "optional price: $title", 'status' => 200, 'tests' => $tests]);
    $list = fn (string $title, array $query, array $tests) => pub(['route' => 'GET public/products', 'path' => 'public/products', 'title' => "optional price: $title", 'status' => 200, 'query' => [['search', '{{fx_prefix}}'], ...$query], 'tests' => $tests]);
    $counts = fn (int $total, int $filterable, string $why = '') => t("total_count $total, filterable_count $filterable".($why === '' ? '' : " ($why)"), "pm.expect(j.meta.total_count).to.eql($total); pm.expect(j.meta.filterable_count).to.eql($filterable);");
    // Product 1 (Child category) has no announced price; product 2 (Parent A) keeps 25000.
    $mixed = t('product 1 has no price key, product 2 keeps 25000', "const p1 = j.data.find((p) => String(p.id) === pm.variables.get('fx_product_id')); const p2 = j.data.find((p) => String(p.id) === pm.variables.get('fx_product2_id')); pm.expect(p1, 'product 1 listed').to.be.an('object'); pm.expect(p1).to.not.have.property('price'); pm.expect(Number(p2.price)).to.eql(25000);");
    $p1Only = t('only product 1, without a price key', "pm.expect(j.data).to.have.lengthOf(1); pm.expect(String(j.data[0].id)).to.eql(pm.variables.get('fx_product_id')); pm.expect(j.data[0]).to.not.have.property('price');");

    return chain('product_optional_price', fn () => [
        // State "0": a stored 0 is not announced publicly (and is never rewritten to NULL).
        $patch('optional price: 0 is accepted (Admin returns 0)', 200, ['price' => 0], [$adminZero]),
        $admin('price 0: Admin show returns 0', [$adminZero]),
        $public('price 0: Public omits the price', [$absent]),
        $list('price 0: product 1 counted in total_count only', [['paginate', '0'], ['limit', '16']], [$mixed, $counts(2, 1, 'a 0 price is not filterable')]),
        adm(['route' => 'GET admin/products', 'path' => 'admin/products', 'title' => 'optional price: price 0 in the Admin list', 'status' => 200, 'query' => [['search', '{{fx_prefix}}'], ['paginate', '0'], ['limit', '16']], 'tests' => [$adminList('0', '0'), $counts(2, 1)]]),
        // State "NULL".
        $patch('optional price: null clears it (Admin returns null)', 200, "{\n    \"price\": null\n}", [$adminNull]),
        $admin('NULL: Admin show returns null', [$adminNull]),
        $public('NULL: Public omits the price', [$absent]),
        $list('NULL: product 1 without price, product 2 with', [['paginate', '0'], ['limit', '16']], [$mixed, $counts(2, 1)]),
        $list('cursor page 1 (limit 1): counts are for the whole set', [['limit', '1']], [
            $counts(2, 1, 'not the page'), t('one item, a next cursor', 'pm.expect(j.meta.count).to.eql(1); pm.expect(j.meta.next_cursor).to.be.a(\'string\');'),
            save('price_cursor', 'j.meta.next_cursor'), save('price_frt', 'j.meta.featured_reference_time'), save('price_first_id', 'j.data[0].id'),
        ]),
        $list('cursor page 2: the same counts, the other product', [['limit', '1'], ['cursor', '{{price_cursor}}'], ['featured_reference_time', '{{price_frt}}']], [
            $counts(2, 1, 'unchanged across pages'), t('the other product, no repeat', "pm.expect(j.meta.count).to.eql(1); pm.expect(String(j.data[0].id)).to.not.eql(pm.variables.get('price_first_id')); pm.expect(j.meta.next_cursor).to.eql(null);"),
        ]),
        $list('limit 16: the same counts (page size has no effect)', [['limit', '16']], [$counts(2, 1), t('both items on one page', 'pm.expect(j.meta.count).to.eql(2);')]),
        $list('Child category filter: product 1 only', [['category_ids[]', '{{fx_child_id}}'], ['paginate', '0'], ['limit', '16']], [$p1Only, $counts(1, 0)]),
        $list('Parent filter (expands to the Child): both', [['category_ids[]', '{{fx_parent_id}}'], ['paginate', '0'], ['limit', '16']], [$mixed, $counts(2, 1)]),
        $list('supplier filter: both', [['supplier_ids[]', '{{fx_supplier_id}}'], ['limit', '16']], [$mixed, $counts(2, 1)]),
        $list('a price filter never returns an unannounced price (min 0)', [['price_ranges[0][min]', '0'], ['paginate', '0'], ['limit', '16']], [
            t_ids_include('fx_product_id', false), t_ids_include('fx_product2_id'), $counts(1, 1, 'both describe the filtered result'),
        ]),
        $list('a price filter below product 2: nothing', [['price_ranges[0][max]', '1000'], ['paginate', '0'], ['limit', '16']], [t('no item', 'pm.expect(j.data).to.eql([]);'), $counts(0, 0)]),
        pub(['route' => 'GET public/suppliers/{supplier}/products', 'path' => 'public/suppliers/{{fx_supplier_id}}/products', 'title' => 'optional price: supplier products', 'status' => 200, 'query' => [['limit', '16']], 'tests' => [$mixed, $counts(2, 1)]]),
        pub(['route' => 'GET public/products/{product}/supplier-other-products', 'path' => 'public/products/{{fx_product2_id}}/supplier-other-products', 'title' => 'optional price: supplier-other products of product 2', 'status' => 200, 'query' => [['limit', '16']], 'tests' => [$p1Only, $counts(1, 0)]]),
        adm(['route' => 'GET admin/products', 'path' => 'admin/products', 'title' => 'optional price: NULL in the Admin list', 'status' => 200, 'query' => [['search', '{{fx_prefix}}'], ['paginate', '0'], ['limit', '16']], 'tests' => [$adminList('null', 'null'), $counts(2, 1)]]),
        $patch('optional price: an omitted price stays null', 200, ['description' => '{{fx_prefix}} بدون سعر'], [$adminNull]),
        $patch('optional price: a negative price is still rejected', 422, ['price' => -1], [t_errors(['price'])]),
        $patch('optional price: add a price back (1500)', 200, ['price' => 1500], [$shown(1500)]),
        $admin('Admin shows 1500 again', [$shown(1500)]),
        $public('Public shows 1500 again', [$shown(1500)]),
        $list('both priced again', [['paginate', '0'], ['limit', '16']], [$counts(2, 2), t('both prices shown', 'j.data.forEach((p) => pm.expect(p.price).to.be.above(0));')]),
    ]);
}

function folder_fixture_writes(): array
{
    return folder('11 Fixture validation & updates', 'Validation boundaries and updates on the run’s fixtures only. Every create that is expected to fail still uses the fixture prefix.', [
        verify_fixtures(),
        folder('Categories', '', category_cases()),
        folder('Suppliers', '', supplier_cases()),
        folder('Products', '', product_cases()),
        folder('FAQs', '', [
            w(['route' => 'POST admin/platform/faqs', 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => 'admin/platform/faqs', 'title' => 'missing question and answer', 'status' => 422, 'json' => new stdClass, 'tests' => [t_errors(['question', 'answer'])]]),
            w(['route' => 'POST admin/platform/faqs', 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => 'admin/platform/faqs', 'title' => 'question of 256 characters', 'status' => 422, 'json' => ['question' => str_repeat('س', 256), 'answer' => 'x', 'is_visible' => false], 'tests' => [t_errors(['question'])]]),
            adm(['route' => 'GET admin/platform/faqs/{faq}', 'path' => 'admin/platform/faqs/{{fx_faq_id}}', 'title' => 'fixture FAQ', 'status' => 200, 'tests' => [t('hidden', 'pm.expect(j.data.is_visible).to.eql(false);')]]),
            pub(['route' => 'GET public/platform/faqs', 'path' => 'public/platform/faqs', 'title' => 'hidden FAQ is not public', 'status' => 200, 'tests' => [t_ids_include('fx_faq_id', false)]]),
            w(['route' => 'PUT|PATCH admin/platform/faqs/{faq}', 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => 'admin/platform/faqs/{{fx_faq_id}}', 'title' => 'partial update (answer only)', 'status' => 200, 'json' => ['answer' => 'إجابة معدلة'],
                'tests' => [t('question kept, answer changed, still hidden', "pm.expect(j.data.answer).to.eql('إجابة معدلة'); pm.expect(j.data.is_visible).to.eql(false);")]]),
            w(['route' => 'PUT|PATCH admin/platform/faqs/{faq}', 'tag' => 'FIXTURE', 'method' => 'PUT', 'path' => 'admin/platform/faqs/{{fx_faq_id}}', 'title' => 'question null', 'status' => 422, 'raw_json' => "{\n    \"question\": null\n}", 'tests' => [t_errors(['question'])]]),
            w(['route' => 'PUT|PATCH admin/platform/faqs/{faq}', 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => 'admin/platform/faqs/{{missing_id}}', 'title' => 'unknown FAQ (body is invalid anyway)', 'status' => 404, 'raw_json' => "{\n    \"question\": null\n}"]),
        ]),
    ]);
}

/* ------------------------------------------------------------------ 12 images */

function folder_images(): array
{
    $add = fn (string $title, string $file, int $status, array $tests) => w(['route' => 'POST admin/products/{id}/images', 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => 'admin/products/{{fx_product_id}}/images', 'title' => $title, 'status' => $status, 'form' => [['image', $file]], 'tests' => $tests]);
    $count = fn (int $n) => t("product now has $n images, one primary", "pm.expect(j.data.images).to.have.lengthOf($n); pm.expect(j.data.images.filter((i) => i.is_primary)).to.have.lengthOf(1);");

    return folder('12 Product images', 'Image lifecycle on fixture product 1 (starts with 2 images) and product 2 (1 image). 1–7 images, exactly one primary, no reordering. Deletes run only after a fresh ownership check of the product and image.', [
        verify_fixtures(),
        ...chain('images', fn () => [
            $add('add a GIF (not primary)', F_GIF, 201, [$count(3), t('new image is not primary', 'pm.expect(j.data.images.find((i) => !i.is_primary && ![pm.variables.get("fx_image_primary_id"), pm.variables.get("fx_image_secondary_id")].includes(String(i.id)))).to.be.an("object");'),
                save('fx_image_extra_id', 'j.data.images.find((i) => ![pm.variables.get("fx_image_primary_id"), pm.variables.get("fx_image_secondary_id")].includes(String(i.id))).id')]),
            $add('text file named .jpg', F_TEXT, 422, [t_errors(['image'])]),
            $add('SVG', F_SVG, 422, [t_errors(['image'])]),
            w(['route' => 'POST admin/products/{id}/images', 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => 'admin/products/{{fx_product_id}}/images', 'title' => 'no file', 'status' => 422, 'form' => [['note', 'no image field']], 'tests' => [t_errors(['image'])]]),
            $add('fill up: image 4', F_JPG, 201, [$count(4)]),
            $add('fill up: image 5', F_PNG, 201, [$count(5)]),
            $add('fill up: image 6', F_WEBP, 201, [$count(6)]),
            $add('fill up: image 7 (maximum)', F_JPG, 201, [$count(7)]),
            $add('8th image', F_PNG, 422, [t_errors(['image'])]),
            w(['route' => 'POST admin/products/{id}/images', 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => 'admin/products/{{missing_id}}/images', 'title' => 'unknown product with an invalid file: validation answers before the lookup', 'status' => 422, 'form' => [['image', F_TEXT]], 'tests' => [t_errors(['image'])], 'desc' => 'Validation order'.' — ProductController / ProductImageController / {Category,Supplier}Controller::forceDelete take a plain $id, so the Form Request validates before findOrFail: an invalid body answers 422 whatever the id. The 404 is covered with a valid body on an id this run force-deleted.']),

            w(['route' => 'PATCH admin/products/{product}/images/{image}/set-primary', 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => 'admin/products/{{fx_product_id}}/images/{{fx_image_secondary_id}}/set-primary', 'title' => 'make the second image primary', 'status' => 200,
                'tests' => [t('exactly one primary: the chosen one', "const p = j.data.images.filter((i) => i.is_primary); pm.expect(p).to.have.lengthOf(1); pm.expect(String(p[0].id)).to.eql(pm.variables.get('fx_image_secondary_id'));")]]),
            w(['route' => 'PATCH admin/products/{product}/images/{image}/set-primary', 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => 'admin/products/{{fx_product_id}}/images/{{fx_image_secondary_id}}/set-primary', 'title' => 'already primary (idempotent)', 'status' => 200,
                'tests' => [t_msg('الصورة هي الصورة الرئيسية بالفعل.'), save('fx_primary_url', 'j.data.images.find((i) => i.is_primary).url')]]),
            w(['route' => 'PATCH admin/products/{product}/images/{image}/set-primary', 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => 'admin/products/{{fx_product_id}}/images/{{fx_product2_image_id}}/set-primary', 'title' => 'image of another product', 'status' => 404]),
            w(['route' => 'POST admin/products/{product}/images/change-primary', 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => 'admin/products/{{fx_product_id}}/images/change-primary', 'title' => 'replace the primary file (count unchanged)', 'status' => 200, 'form' => [['image', F_WEBP]],
                'tests' => [$count(7), t('primary file URL changed', "pm.expect(j.data.images.find((i) => i.is_primary).url).to.not.eql(pm.variables.get('fx_primary_url'));"), t('primary keeps its id', "pm.expect(String(j.data.images.find((i) => i.is_primary).id)).to.eql(pm.variables.get('fx_image_secondary_id'));")]]),
            w(['route' => 'POST admin/products/{product}/images/change-primary', 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => 'admin/products/{{fx_product_id}}/images/change-primary', 'title' => 'invalid file', 'status' => 422, 'form' => [['image', F_SVG_PNG]], 'tests' => [t_errors(['image'])]]),
            w(['route' => 'POST admin/products/{product}/images/change-primary', 'tag' => 'FIXTURE', 'method' => 'POST', 'path' => 'admin/products/{{missing_id}}/images/change-primary', 'title' => 'unknown product with an invalid file: validation answers before the lookup', 'status' => 422, 'form' => [['image', F_TEXT]], 'tests' => [t_errors(['image'])], 'desc' => 'Validation order'.' — ProductController / ProductImageController / {Category,Supplier}Controller::forceDelete take a plain $id, so the Form Request validates before findOrFail: an invalid body answers 422 whatever the id. The 404 is covered with a valid body on an id this run force-deleted.']),

            verify_owner('product', 'fx_product_id', 'DESTRUCTIVE', ['fx_image_secondary_id', 'fx_image_primary_id'], ' (image deletes)'),
            verify_owner('product', 'fx_product2_id', 'DESTRUCTIVE', ['fx_product2_image_id'], ' (image deletes)'),
            w(['route' => 'DELETE admin/products/{id}/images/{image}', 'tag' => 'DESTRUCTIVE', 'method' => 'DELETE', 'path' => 'admin/products/{{fx_product_id}}/images/{{fx_image_secondary_id}}', 'title' => 'primary image cannot be deleted', 'status' => 422, 'tests' => [t_errors(['image'])]]),
            w(['route' => 'DELETE admin/products/{id}/images/{image}', 'tag' => 'DESTRUCTIVE', 'method' => 'DELETE', 'path' => 'admin/products/{{fx_product2_id}}/images/{{fx_product2_image_id}}', 'title' => 'the only image cannot be deleted', 'status' => 422, 'tests' => [t_errors(['image'])]]),
            w(['route' => 'DELETE admin/products/{id}/images/{image}', 'tag' => 'DESTRUCTIVE', 'method' => 'DELETE', 'path' => 'admin/products/{{fx_product_id}}/images/{{fx_product2_image_id}}', 'title' => 'image of another product', 'status' => 404]),
            w(['route' => 'DELETE admin/products/{id}/images/{image}', 'tag' => 'DESTRUCTIVE', 'method' => 'DELETE', 'path' => 'admin/products/{{fx_product_id}}/images/{{fx_image_primary_id}}', 'title' => 'delete a gallery image', 'status' => 200, 'tests' => [$count(6), t_ids_include('fx_image_primary_id', false, 'j.data.images')]]),
            w(['route' => 'DELETE admin/products/{id}/images/{image}', 'tag' => 'DESTRUCTIVE', 'method' => 'DELETE', 'path' => 'admin/products/{{fx_product_id}}/images/{{fx_image_primary_id}}', 'title' => 'same image again', 'status' => 404]),
        ]),
        req(['route' => 'POST admin/products/{id}/images', 'tag' => 'MANUAL-UPLOAD', 'method' => 'POST', 'auth' => 'access', 'path' => 'admin/products/{{fx_product_id}}/images', 'title' => 'over 2048 KB (generated locally; outside the chain, own flag)', 'status' => 422, 'form' => [['image', F_BIG]], 'tests' => [t_errors(['image'])]]),
    ]);
}

/* ------------------------------------------------------------------ 13 lifecycle */

function folder_lifecycle(): array
{
    $prod = 'admin/products/{{fx_product_id}}';
    $sup = 'admin/suppliers/{{fx_supplier_id}}';
    $post = fn (string $route, string $tag, string $path, string $title, int $status, array $tests = [], ?array $json = null) => w(['route' => $route, 'tag' => $tag, 'method' => 'POST', 'path' => $path, 'title' => $title, 'status' => $status, 'tests' => $tests] + ($json !== null ? ['json' => $json] : []));
    $del = fn (string $route, string $path, string $title, int $status, ?array $json, array $tests = []) => w(['route' => $route, 'tag' => 'DESTRUCTIVE', 'method' => 'DELETE', 'path' => $path, 'title' => $title, 'status' => $status, 'tests' => $tests] + ($json !== null ? ['json' => $json] : ['json' => new stdClass]));
    $visible = fn (bool $v) => t('is_visible '.($v ? 'true' : 'false'), 'pm.expect(j.data.is_visible).to.eql('.($v ? 'true' : 'false').');');
    $deleted = fn (bool $d) => t('deleted_at '.($d ? 'set' : 'null'), $d ? "pm.expect(j.data.deleted_at).to.be.a('string');" : 'pm.expect(j.data.deleted_at).to.eql(null);');
    $blocking = fn (string $dep) => t("409 blocking_dependencies contains $dep", "pm.expect(j.errors.blocking_dependencies).to.include('$dep');");
    $feedHas = fn (string $type, string $var, bool $has) => pub(['route' => 'GET public/notifications', 'path' => 'public/notifications', 'title' => ($has ? 'feed shows ' : 'feed no longer shows ')."the $type notification", 'status' => 200,
        'query' => [['paginate', '0'], ['limit', '16']], 'needs' => [$var],
        'tests' => [t("$type for {{".$var.'}} '.($has ? 'present' : 'absent'), "pm.expect(j.data.some((n) => n.type === '$type' && String(n.subject.id) === pm.variables.get('$var'))).to.eql(".($has ? 'true' : 'false').');')]]);

    return folder('13 Lifecycle, Featured, verification & notifications', <<<'MD'
Hide / Show / Soft delete / Restore / Force delete with overlapping provenance, Featured and
verification transitions and their feed effect — on fixtures only, in this exact order.
`[NOTIFY]` requests create immutable notification rows (they stay as history after cleanup) and,
when `FCM_ENABLED=true` and `notifications:push` runs, a push to the configured topic: keep
`FCM_ENABLED=false` on the test database. Each subfolder is one dependency chain: after a failed or
skipped step the rest of that subfolder is skipped instead of failing.
MD, [
        verify_fixtures(),
        folder('Visibility (hide / show / blocking dependencies)', '', chain('visibility', fn () => [
            $post('POST admin/products/{id}/hide', 'FIXTURE', "$prod/hide", 'hide product 1', 200, [$visible(false)]),
            pub(['route' => 'GET public/products/{product}', 'path' => 'public/products/{{fx_product_id}}', 'title' => 'hidden product is not public', 'status' => 404, 'tests' => [t_msg(MSG_404)]]),
            $post('POST admin/products/{id}/show', 'FIXTURE', "$prod/show", 'show product 1', 200, [$visible(true)]),
            w(['route' => 'PUT|PATCH admin/products/{product}', 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => $prod, 'title' => 'PATCH is_visible false (same as hide)', 'status' => 200, 'json' => ['is_visible' => false], 'tests' => [$visible(false)]]),
            w(['route' => 'PUT|PATCH admin/products/{product}', 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => $prod, 'title' => 'PATCH is_visible true', 'status' => 200, 'json' => ['is_visible' => true], 'tests' => [$visible(true)]]),
            $post('POST admin/suppliers/{supplier}/hide', 'FIXTURE', "$sup/hide", 'hide the supplier (cascades to its products)', 200, [$visible(false)]),
            adm(['route' => 'GET admin/products/{product}', 'path' => $prod, 'title' => 'product inherits the supplier’s hidden state', 'status' => 200, 'tests' => [$visible(false)]]),
            $post('POST admin/products/{id}/show', 'FIXTURE', "$prod/show", 'show product while its supplier is hidden', 409, [$blocking('supplier')]),
            w(['route' => 'PUT|PATCH admin/products/{product}', 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => $prod, 'title' => 'PATCH is_visible true answers 200 but stays hidden', 'status' => 200, 'json' => ['is_visible' => true], 'tests' => [$visible(false)]]),
            pub(['route' => 'GET public/suppliers/{supplier}', 'path' => 'public/suppliers/{{fx_supplier_id}}', 'title' => 'hidden supplier', 'status' => 404, 'tests' => [t_msg(MSG_SUPPLIER_UNAVAILABLE)]]),
            pub(['route' => 'GET public/suppliers/{supplier}/products', 'path' => 'public/suppliers/{{fx_supplier_id}}/products', 'title' => 'hidden supplier (generic 404)', 'status' => 404, 'tests' => [t_msg(MSG_404)]]),
            pub(['route' => 'GET public/suppliers/{supplier}/catalog/eligibility', 'path' => 'public/suppliers/{{fx_supplier_id}}/catalog/eligibility', 'title' => 'hidden supplier', 'status' => 404, 'tests' => [t_msg(MSG_SUPPLIER_UNAVAILABLE)]]),
            $post('POST admin/suppliers/{supplier}/show', 'FIXTURE', "$sup/show", 'show the supplier', 200, [$visible(true)]),
            adm(['route' => 'GET admin/products/{product}', 'path' => $prod, 'title' => 'product visible again (supplier-source cause removed)', 'status' => 200, 'tests' => [$visible(true)]]),
            $post('POST admin/categories/{category}/hide', 'FIXTURE', 'admin/categories/{{fx_parent_id}}/hide', 'hide Parent A', 200, [$visible(false)]),
            $post('POST admin/categories/{category}/show', 'FIXTURE', 'admin/categories/{{fx_child_id}}/show', 'show the Child while A is hidden', 409, [$blocking('parent_category')]),
            w(['route' => 'PUT|PATCH admin/categories/{category}', 'tag' => 'FIXTURE', 'method' => 'PATCH', 'path' => 'admin/categories/{{fx_child_id}}', 'title' => 'PATCH Child is_visible true stays hidden', 'status' => 200, 'json' => ['is_visible' => true], 'tests' => [$visible(false)]]),
            pub(['route' => 'GET public/categories/{category}', 'path' => 'public/categories/{{fx_parent_id}}', 'title' => 'hidden Parent', 'status' => 404, 'tests' => [t_msg(MSG_CATEGORY_UNAVAILABLE)]]),
            $post('POST admin/categories/{category}/show', 'FIXTURE', 'admin/categories/{{fx_parent_id}}/show', 'show Parent A', 200, [$visible(true)]),
            adm(['route' => 'GET admin/categories/{category}', 'path' => 'admin/categories/{{fx_child_id}}', 'title' => 'Child visible again', 'status' => 200, 'tests' => [$visible(true)]]),
        ])),
        folder('Featured & verification → notifications', '', chain('featured', fn () => [
            pub(['route' => 'GET public/notifications/new-count', 'path' => 'public/notifications/new-count', 'title' => 'marker before the events', 'status' => 200, 'tests' => [save('notif_marker', 'j.data.latest_id')]]),
            w(['route' => 'PUT|PATCH admin/products/{product}', 'tag' => 'NOTIFY', 'method' => 'PATCH', 'path' => $prod, 'title' => 'Featured window containing now', 'status' => 200,
                'json' => ['featured_from' => '{{dyn_from}}', 'featured_until' => '{{dyn_until}}'], 'pre' => iso_pre(['dyn_from' => -1, 'dyn_until' => 48]),
                'tests' => [t('is_featured true, not cancelled', 'pm.expect(j.data.is_featured).to.eql(true); pm.expect(j.data.featured_cancelled_at).to.eql(null);')]]),
            $feedHas('product_featured', 'fx_product_id', true),
            pub(['route' => 'GET public/notifications/new-count', 'path' => 'public/notifications/new-count', 'title' => 'new_count after the marker ≥ 1', 'status' => 200, 'query' => [['after_id', '{{notif_marker}}']], 'tests' => [t('≥ 1 new', 'pm.expect(j.data.new_count).to.be.at.least(1);')]]),
            pub(['route' => 'GET public/products', 'path' => 'public/products', 'title' => 'featured=1 finds the fixture', 'status' => 200, 'query' => [['search', '{{fx_prefix}}'], ['featured', '1'], ['paginate', '0']], 'tests' => [t_ids_include('fx_product_id'), t_ids_include('fx_product2_id', false)]]),
            $post('POST admin/products/{id}/cancel-featured', 'NOTIFY', "$prod/cancel-featured", 'cancel early', 200, [t('cancelled, no longer Featured', "pm.expect(j.data.is_featured).to.eql(false); pm.expect(j.data.featured_cancelled_at).to.be.a('string');")]),
            $post('POST admin/products/{id}/cancel-featured', 'NOTIFY', "$prod/cancel-featured", 'cancel again (idempotent)', 200, [t_msg('المنتج ملغى تمييزه مسبقاً.')]),
            $feedHas('product_featured', 'fx_product_id', false),
            $post('POST admin/products/{id}/cancel-featured', 'NOTIFY', 'admin/products/{{fx_product2_id}}/cancel-featured', 'product without a Featured window', 422, [t_errors(['featured'])]),
            w(['route' => 'PUT|PATCH admin/products/{product}', 'tag' => 'NOTIFY', 'method' => 'PATCH', 'path' => 'admin/products/{{fx_product2_id}}', 'title' => 'past Featured window', 'status' => 200,
                'json' => ['featured_from' => '{{dyn_from}}', 'featured_until' => '{{dyn_until}}'], 'pre' => iso_pre(['dyn_from' => -72, 'dyn_until' => -48]), 'tests' => [t('not Featured', 'pm.expect(j.data.is_featured).to.eql(false);')]]),
            $post('POST admin/products/{id}/cancel-featured', 'NOTIFY', 'admin/products/{{fx_product2_id}}/cancel-featured', 'cannot cancel an ended window', 422, [t_errors(['featured'])]),
            w(['route' => 'PUT|PATCH admin/products/{product}', 'tag' => 'NOTIFY', 'method' => 'PATCH', 'path' => 'admin/products/{{fx_product2_id}}', 'title' => 'future window (published by the scheduler at its start)', 'status' => 200,
                'json' => ['featured_from' => '{{dyn_from}}', 'featured_until' => '{{dyn_until}}'], 'pre' => iso_pre(['dyn_from' => 24 * 30, 'dyn_until' => 24 * 31]), 'tests' => [t('not Featured yet', 'pm.expect(j.data.is_featured).to.eql(false);')]]),
            w(['route' => 'PUT|PATCH admin/products/{product}', 'tag' => 'NOTIFY', 'method' => 'PATCH', 'path' => 'admin/products/{{fx_product2_id}}', 'title' => 'both null clears the schedule', 'status' => 200,
                'raw_json' => "{\n    \"featured_from\": null,\n    \"featured_until\": null\n}", 'tests' => [t('schedule cleared', 'pm.expect(j.data.featured_from).to.eql(null); pm.expect(j.data.featured_until).to.eql(null);')]]),
            $post('POST admin/suppliers/{supplier}/verify', 'NOTIFY', "$sup/verify", 'verify the supplier', 200, [t('is_verified true', 'pm.expect(j.data.is_verified).to.eql(true);')]),
            $feedHas('supplier_verified', 'fx_supplier_id', true),
            pub(['route' => 'GET public/suppliers', 'path' => 'public/suppliers', 'title' => 'verified=1 finds the fixture', 'status' => 200, 'query' => [['verified', '1'], ['search', '{{fx_prefix}}'], ['paginate', '0']], 'tests' => [t_ids_include('fx_supplier_id')]]),
            $post('POST admin/suppliers/{supplier}/unverify', 'NOTIFY', "$sup/unverify", 'unverify the supplier', 200, [t('is_verified false', 'pm.expect(j.data.is_verified).to.eql(false);')]),
            $feedHas('supplier_verified', 'fx_supplier_id', false),
        ])),
        folder('Soft delete, restore & force delete (overlapping provenance)', '', chain('deletion', fn () => [
            verify_owner('product', 'fx_product2_id', 'DESTRUCTIVE'),
            $del('DELETE admin/products/{product}', 'admin/products/{{fx_product2_id}}', 'without confirm', 422, null, [t_errors(['confirm'])]),
            $del('DELETE admin/products/{product}', 'admin/products/{{fx_product2_id}}', 'confirm=false', 422, ['confirm' => false], [t_errors(['confirm'])]),
            $del('DELETE admin/products/{product}', 'admin/products/{{fx_product2_id}}', 'soft delete product 2', 200, confirm(), [$deleted(true)]),
            adm(['route' => 'GET admin/products/{product}', 'path' => 'admin/products/{{fx_product2_id}}', 'title' => 'trashed product is not in the active admin show', 'status' => 404]),
            adm(['route' => 'GET admin/products/trashed', 'path' => 'admin/products/trashed', 'title' => 'trash contains product 2', 'status' => 200, 'query' => [['search', '{{fx_prefix}}'], ['paginate', '0']], 'tests' => [t_ids_include('fx_product2_id'), t('total_trashed ≥ 1', 'pm.expect(j.meta.total_trashed).to.be.at.least(1);'),
                t('trash counts: product 2 (25000) is priced, so filterable_count ≥ 1 and ≤ total_count', 'pm.expect(j.meta.filterable_count).to.be.within(1, j.meta.total_count); const p2 = j.data.find((p) => String(p.id) === pm.variables.get(\'fx_product2_id\')); pm.expect(Number(p2.price)).to.eql(25000);')]]),
            adm(['route' => 'GET admin/trashed-counts', 'path' => 'admin/trashed-counts', 'title' => 'products badge ≥ 1', 'status' => 200, 'tests' => [t('products ≥ 1', 'pm.expect(j.data.products).to.be.at.least(1);')]]),
            $post('POST admin/products/{id}/restore', 'DESTRUCTIVE', 'admin/products/{{fx_product2_id}}/restore', 'restore product 2', 200, [$deleted(false)]),
            $post('POST admin/products/{id}/restore', 'DESTRUCTIVE', 'admin/products/{{fx_product2_id}}/restore', 'restore again (not in trash)', 404),

            verify_owner('child', 'fx_child_id', 'DESTRUCTIVE', [], ' (Case B)'),
            $del('DELETE admin/categories/{category}', 'admin/categories/{{fx_child_id}}', 'Case B: soft delete the Child alone', 200, confirm(), [$deleted(true)]),
            adm(['route' => 'GET admin/categories/trashed', 'path' => 'admin/categories/trashed', 'title' => 'Case B: Child top-level with its active parent', 'status' => 200, 'query' => [['search', '{{fx_prefix}}'], ['paginate', '0'], ['limit', '16']],
                'tests' => [t_ids_include('fx_child_id'), t('parent object present', "const c = j.data.find((x) => String(x.id) === pm.variables.get('fx_child_id')); pm.expect(String(c.parent.id)).to.eql(pm.variables.get('fx_parent_id'));")]]),
            $post('POST admin/categories/{id}/restore', 'DESTRUCTIVE', 'admin/categories/{{fx_child_id}}/restore', 'restore the Child', 200, [$deleted(false)]),
            verify_owner('parent', 'fx_parent_id', 'DESTRUCTIVE', [], ' (Case A)'),
            $del('DELETE admin/categories/{category}', 'admin/categories/{{fx_parent_id}}', 'Case A: delete Parent A (cascades Children + products)', 200, confirm(), [$deleted(true)]),
            adm(['route' => 'GET admin/products/{product}', 'path' => $prod, 'title' => 'product on the Child is cascaded', 'status' => 404]),
            adm(['route' => 'GET admin/categories/trashed', 'path' => 'admin/categories/trashed', 'title' => 'Case A: Child nested under the deleted Parent', 'status' => 200, 'query' => [['search', '{{fx_prefix}}'], ['paginate', '0'], ['limit', '16']],
                'tests' => [t('Child appears inside A.children', "const a = j.data.find((x) => String(x.id) === pm.variables.get('fx_parent_id')); pm.expect(a.children.map((c) => String(c.id))).to.include(pm.variables.get('fx_child_id'));")]]),
            $post('POST admin/categories/{id}/restore', 'DESTRUCTIVE', 'admin/categories/{{fx_child_id}}/restore', 'restore the Child while A is deleted', 409, [t_msg('لا يمكن استعادة التصنيف الفرعي لأن التصنيف الرئيسي ما زال محذوفًا.')]),
            $post('POST admin/products/{id}/restore', 'DESTRUCTIVE', 'admin/products/{{fx_product2_id}}/restore', 'restore product 2 while its category is deleted', 409, [t('lists the deleted dependency', "pm.expect(j.message).to.include('التصنيف');")]),
            $post('POST admin/categories/{id}/restore', 'DESTRUCTIVE', 'admin/categories/{{fx_parent_id}}/restore', 'restore Parent A', 200, [$deleted(false)]),
            adm(['route' => 'GET admin/categories/{category}', 'path' => 'admin/categories/{{fx_child_id}}', 'title' => 'Child restored with A (parent-source cause only)', 'status' => 200, 'tests' => [$deleted(false), $visible(true)]]),
            adm(['route' => 'GET admin/products/{product}', 'path' => $prod, 'title' => 'product restored with A', 'status' => 200, 'tests' => [$deleted(false), $visible(true)]]),

            verify_owner('child', 'fx_child_id', 'DESTRUCTIVE', [], ' (Case C)'),
            verify_owner('parent', 'fx_parent_id', 'DESTRUCTIVE', [], ' (Case C)'),
            $del('DELETE admin/categories/{category}', 'admin/categories/{{fx_child_id}}', 'Case C step 1: delete the Child itself', 200, confirm(), [$deleted(true)]),
            $del('DELETE admin/categories/{category}', 'admin/categories/{{fx_parent_id}}', 'Case C step 2: delete Parent A too', 200, confirm(), [$deleted(true)]),
            $post('POST admin/categories/{id}/restore', 'DESTRUCTIVE', 'admin/categories/{{fx_parent_id}}/restore', 'Case C: restore A', 200, [$deleted(false)]),
            adm(['route' => 'GET admin/categories/{category}', 'path' => 'admin/categories/{{fx_child_id}}', 'title' => 'Case C: Child still deleted by its own cause', 'status' => 404]),
            $post('POST admin/categories/{id}/restore', 'DESTRUCTIVE', 'admin/categories/{{fx_child_id}}/restore', 'Case C: restore the Child independently', 200, [$deleted(false)]),

            verify_owner('supplier', 'fx_supplier_id', 'DESTRUCTIVE'),
            $del('DELETE admin/suppliers/{supplier}', $sup, 'delete the supplier (cascades its products)', 200, confirm(), [$deleted(true)]),
            adm(['route' => 'GET admin/suppliers/trashed', 'path' => 'admin/suppliers/trashed', 'title' => 'trash contains the supplier', 'status' => 200, 'query' => [['search', '{{fx_prefix}}'], ['paginate', '0']], 'tests' => [t_ids_include('fx_supplier_id')]]),
            $post('POST admin/products/{id}/restore', 'DESTRUCTIVE', 'admin/products/{{fx_product_id}}/restore', 'restore product while its supplier is deleted', 409, [t('lists the supplier', "pm.expect(j.message).to.include('المورد');")]),
            $post('POST admin/suppliers/{id}/restore', 'DESTRUCTIVE', 'admin/suppliers/{{fx_supplier_id}}/restore', 'restore the supplier', 200, [$deleted(false)]),
            adm(['route' => 'GET admin/products/{product}', 'path' => $prod, 'title' => 'supplier-source deletion removed: product 1 back', 'status' => 200, 'tests' => [$deleted(false), t('still owned by the fixture supplier', "pm.expect(String(j.data.supplier ? j.data.supplier.id : pm.variables.get('fx_supplier_id'))).to.eql(pm.variables.get('fx_supplier_id'));")]]),
            $post('POST admin/suppliers/{id}/restore', 'DESTRUCTIVE', 'admin/suppliers/{{fx_supplier_id}}/restore', 'restore an active supplier (not in trash)', 404),

            verify_owner('product', 'fx_product2_id', 'DESTRUCTIVE', [], ' (force delete)'),
            $del('DELETE admin/products/{id}/force', 'admin/products/{{fx_product2_id}}/force', 'force delete without confirm', 422, null, [t_errors(['confirm'])]),
            w(['route' => 'DELETE admin/products/{id}/force', 'tag' => 'DESTRUCTIVE', 'method' => 'DELETE', 'path' => 'admin/products/{{fx_product2_id}}/force', 'title' => 'force delete an ACTIVE product (allowed)', 'status' => 200, 'json' => confirm(),
                'tests' => [t('data is {}', 'pm.expect(j.data).to.eql({});'), save('fx_gone_product_id', 'pm.variables.get("fx_product2_id")'), 'pm.collectionVariables.unset(\'fx_product2_id\');']]),
            adm(['route' => 'GET admin/products/{product}', 'path' => 'admin/products/{{fx_gone_product_id}}', 'title' => 'gone for good', 'status' => 404]),
            adm(['route' => 'GET admin/products/{id}/delete-impact', 'path' => 'admin/products/{{fx_gone_product_id}}/delete-impact', 'title' => 'gone for good', 'status' => 404]),
            $del('DELETE admin/products/{id}/force', 'admin/products/{{fx_gone_product_id}}/force', 'force delete twice', 404, confirm()),
            $post('POST admin/products/{id}/restore', 'DESTRUCTIVE', 'admin/products/{{fx_gone_product_id}}/restore', 'restore a force-deleted product', 404),
            $post('POST admin/products/{id}/hide', 'DESTRUCTIVE', 'admin/products/{{fx_gone_product_id}}/hide', 'hide a force-deleted product', 404),
            $post('POST admin/products/{id}/show', 'DESTRUCTIVE', 'admin/products/{{fx_gone_product_id}}/show', 'show a force-deleted product', 404),
            $post('POST admin/products/{id}/cancel-featured', 'DESTRUCTIVE', 'admin/products/{{fx_gone_product_id}}/cancel-featured', 'cancel-featured on a force-deleted product', 404),
            $del('DELETE admin/products/{product}', 'admin/products/{{fx_gone_product_id}}', 'soft delete a force-deleted product', 404, confirm()),
            w(['route' => 'PUT|PATCH admin/products/{product}', 'tag' => 'DESTRUCTIVE', 'method' => 'PATCH', 'path' => 'admin/products/{{fx_gone_product_id}}', 'title' => 'valid update of a force-deleted product', 'status' => 404, 'json' => ['price' => 1]]),
            w(['route' => 'POST admin/products/{id}/images', 'tag' => 'DESTRUCTIVE', 'method' => 'POST', 'path' => 'admin/products/{{fx_gone_product_id}}/images', 'title' => 'valid image for a force-deleted product', 'status' => 404, 'form' => [['image', F_PNG]]]),
            w(['route' => 'POST admin/products/{product}/images/change-primary', 'tag' => 'DESTRUCTIVE', 'method' => 'POST', 'path' => 'admin/products/{{fx_gone_product_id}}/images/change-primary', 'title' => 'valid primary replacement for a force-deleted product', 'status' => 404, 'form' => [['image', F_PNG]]]),
            $del('DELETE admin/categories/{category}', 'admin/categories/{{missing_id}}', 'soft delete an unknown category', 404, ['confirm' => 'not-a-boolean']),
            $del('DELETE admin/categories/{id}/force', 'admin/categories/{{missing_id}}/force', 'unknown category with an invalid confirm: validation answers first', 422, ['confirm' => 'not-a-boolean'], [t_errors(['confirm'])]),
            $del('DELETE admin/suppliers/{supplier}', 'admin/suppliers/{{missing_id}}', 'soft delete an unknown supplier', 404, ['confirm' => 'not-a-boolean']),
            $del('DELETE admin/suppliers/{id}/force', 'admin/suppliers/{{missing_id}}/force', 'unknown supplier with an invalid confirm: validation answers first', 422, ['confirm' => 'not-a-boolean'], [t_errors(['confirm'])]),
        ])),
    ]);
}

/* ------------------------------------------------------------------ 14 catalog (fixtures) */

function folder_catalog_generation(): array
{
    $products = [];
    for ($i = 3; $i <= 9; $i++) {
        $category = $i % 2 ? 'fx_parent_id' : 'fx_child_id';
        $products[] = w(['route' => 'POST admin/products', 'tag' => 'CATALOG-GEN', 'method' => 'POST', 'path' => 'admin/products', 'title' => "catalog fixture product $i", 'status' => 201,
            'form' => [['name', "{{fx_prefix}} كتالوج $i"], ['price', (string) (1000 * $i)], ['supplier_id', '{{fx_supplier_id}}'], ['category_id', '{{'.$category.'}}'], ['images[0][file]', $i % 2 ? F_JPG : F_PNG], ['images[0][is_primary]', '1']],
            'tests' => [t('on the fixture supplier and category, one primary image', "pm.expect(String(j.data.supplier.id)).to.eql(pm.variables.get('fx_supplier_id')); pm.expect(String(j.data.category.id)).to.eql(pm.variables.get('$category')); pm.expect(j.data.images).to.have.lengthOf(1); pm.expect(j.data.images[0].is_primary).to.eql(true);")]]);
    }
    $enabled = "String(pm.variables.get('catalog_enabled_expected')).toLowerCase() === 'true'";

    return folder('14 Catalog — fixtures & opt-in generation', <<<'MD'
Catalog states on the fixture supplier only. The read-only part (eligibility / status) always runs
once fixtures exist. `[CATALOG-GEN]` requests (adding 7 products to reach the 8-product minimum,
POST, download) need `allow_catalog_generation=true`: with `CATALOG_ENABLED=true` and a configured
Cloudflare renderer they **spend render budget** once the local worker runs
`php artisan catalogs:generate`. Polling until `ready` is a manual loop: re-send the status request.
The guard also enforces this by route: catalog POST and download run only with both flags, only on
`{{fx_supplier_id}}` and only after the fixture ownership check — whatever the request is named.
MD, [
        verify_fixtures(),
        ...chain('catalog', fn () => [
            pub(['route' => 'GET public/suppliers/{supplier}/catalog/eligibility', 'path' => 'public/suppliers/{{fx_supplier_id}}/catalog/eligibility', 'title' => 'fixture supplier below 8 products', 'status' => 200,
                'tests' => [t_header('Cache-Control', 'no-store'), t('not eligible (feature off or not enough products)', "pm.expect(j.data.eligible).to.eql(false); pm.expect(['temporarily_unavailable', 'not_enough_products']).to.include(j.data.reason_code);")]]),
            pub(['route' => 'GET public/suppliers/{supplier}/catalog', 'path' => 'public/suppliers/{{fx_supplier_id}}/catalog', 'title' => 'status: unavailable', 'status' => 200, 'tests' => [...catalog_state_tests(), t('unavailable / stop', "pm.expect(j.data.state).to.eql('unavailable'); pm.expect(j.data.action).to.eql('stop');")]]),
            req(['route' => 'POST public/suppliers/{supplier}/catalog', 'tag' => 'CATALOG-GEN', 'method' => 'POST', 'auth' => 'public', 'path' => 'public/suppliers/{{fx_supplier_id}}/catalog', 'title' => 'request while not eligible (no render)', 'status' => 200,
                'tests' => [...catalog_state_tests(), t('unavailable', "pm.expect(j.data.state).to.eql('unavailable');")]]),
            req(['route' => 'GET public/suppliers/{supplier}/catalog/download', 'tag' => 'CATALOG-GEN', 'method' => 'GET', 'auth' => 'public', 'path' => 'public/suppliers/{{fx_supplier_id}}/catalog/download', 'title' => 'download while not eligible', 'status' => 409, 'kind' => 'catalog-get',
                'tests' => [...catalog_state_tests(), t('never 200 JSON on a download URL', "pm.expect(j.data.state).to.eql('unavailable');")]]),
            ...$products,
            pub(['route' => 'GET public/suppliers/{supplier}/catalog/eligibility', 'path' => 'public/suppliers/{{fx_supplier_id}}/catalog/eligibility', 'title' => 'with ≥ 8 products: eligible iff the feature is enabled', 'status' => 200,
                'tests' => [t('eligible matches catalog_enabled_expected', "pm.expect(j.data.eligible).to.eql($enabled);")]]),
            req(['route' => 'POST public/suppliers/{supplier}/catalog', 'tag' => 'CATALOG-GEN', 'method' => 'POST', 'auth' => 'public', 'path' => 'public/suppliers/{{fx_supplier_id}}/catalog', 'title' => 'request the catalog (queued when enabled)', 'status' => [200, 202],
                'tests' => [...catalog_state_tests(), t('202 ⇔ pending state', "pm.expect(pm.response.code === 202).to.eql(['queued', 'generating', 'delayed'].includes(j.data.state));"),
                    "if (pm.response.code === 202 && j.data.action === 'poll') { ".t_has_header('Retry-After').' }']]),
            req(['route' => 'POST public/suppliers/{supplier}/catalog', 'tag' => 'CATALOG-GEN', 'method' => 'POST', 'auth' => 'public', 'path' => 'public/suppliers/{{fx_supplier_id}}/catalog', 'title' => 'repeated click is coalesced (same state)', 'status' => [200, 202], 'tests' => catalog_state_tests()]),
            pub(['route' => 'GET public/suppliers/{supplier}/catalog', 'path' => 'public/suppliers/{{fx_supplier_id}}/catalog', 'title' => 'Smart Polling status (re-send after catalogs:generate)', 'status' => 200,
                'tests' => [...catalog_state_tests(), t('poll ⇒ poll_after_seconds 5..30', "if (j.data.action === 'poll') { pm.expect(j.data.poll_after_seconds).to.be.within(5, 30); }"), t('ready ⇒ download_url + catalog metadata', "if (j.data.state === 'ready') { pm.expect(j.data.download_url).to.be.a('string'); pm.expect(j.data.catalog).to.include.all.keys('pages', 'bytes', 'published_at', 'file_name'); }")]]),
            req(['route' => 'GET public/suppliers/{supplier}/catalog/download', 'tag' => 'CATALOG-GEN', 'method' => 'GET', 'auth' => 'public', 'path' => 'public/suppliers/{{fx_supplier_id}}/catalog/download', 'title' => 'download: PDF when ready, else 202 / 409 JSON', 'status' => [200, 202, 409], 'kind' => 'catalog-get',
                'tests' => [
                    t_header('Cache-Control', 'no-store'),
                    'if (pm.response.code === 200) { '.t_header('Content-Type', 'application/pdf').' '.t_header('Content-Disposition', 'attachment').' '.t_header('Accept-Ranges', 'none').' }',
                    "if (pm.response.code !== 200) { pm.test('JSON state on 202 / 409', () => pm.expect(['queued', 'generating', 'delayed', 'unavailable', 'failed']).to.include(j.data.state)); }",
                ]]),
            w(['route' => 'PUT|PATCH admin/products/{product}', 'tag' => 'CATALOG-GEN', 'method' => 'PATCH', 'path' => 'admin/products/{{fx_product_id}}', 'title' => 'change content after the PDF (price)', 'status' => 200, 'json' => ['price' => 1234], 'tests' => [t('price updated', 'pm.expect(Number(j.data.price)).to.eql(1234);')]]),
            req(['route' => 'GET public/suppliers/{supplier}/catalog/download', 'tag' => 'CATALOG-GEN', 'method' => 'GET', 'auth' => 'public', 'path' => 'public/suppliers/{{fx_supplier_id}}/catalog/download', 'title' => 'content changed: never a stale PDF', 'status' => [202, 409], 'kind' => 'catalog-get',
                'tests' => [t('pending regeneration or unavailable (feature off)', "pm.expect(['queued', 'generating', 'delayed', 'unavailable', 'failed']).to.include(j.data.state);")]]),
        ]),
    ]);
}

/* ------------------------------------------------------------------ 20 OTP & account (manual) */

function folder_otp(): array
{
    $none = ['auth' => 'none'];
    $o = fn (array $x) => req($x + ['tag' => 'OTP', 'method' => 'POST']);
    $relogin = fn (string $title, string $identifierVar) => $o($none + ['route' => 'POST auth/login', 'path' => 'auth/login', 'query' => [['postman_step', 'otp-relogin']], 'title' => $title, 'status' => 200,
        'json' => ['identifier' => '{{'.$identifierVar.'}}', 'password' => '{{admin_password}}'], 'tests' => [t_keys('j.data', ['access_token', 'remember_token', 'user']), save_env('access_token', 'j.data.access_token'), save_env('refresh_token', 'j.data.remember_token')]]);

    return folder('20 MANUAL — OTP & account security', <<<'MD'
**Manual, opt-in (`allow_otp_flows=true`).** Sends real OTP e-mails (use `MAIL_MAILER=log` and read the
code from `storage/logs`), changes the Admin password / e-mail / phone and revokes every token.
Run request by request: paste each code into the environment variable `otp` before the matching
verify request, and wait out the 120 s OTP cooldown between two codes of the same purpose.
Every change is reverted by the following steps (same password; e-mail and phone changed back).
Three chains (reset / e-mail / phone): after a failed or skipped step the rest of that chain is skipped.
MD, [
        ...chain('otp_reset', fn () => [
            $o($none + ['route' => 'POST auth/forgot-password', 'path' => 'auth/forgot-password', 'title' => 'unknown identifier: same 200 as a real account', 'status' => 200,
                'json' => ['identifier' => 'postman-unknown-{{run_id}}@example.invalid'], 'tests' => [t('{expires_in, resend_after_seconds}', "pm.expect(j.data).to.have.all.keys('expires_in', 'resend_after_seconds');")]]),
            $o($none + ['route' => 'POST auth/forgot-password', 'path' => 'auth/forgot-password', 'title' => 'same identifier again: OTP cooldown', 'status' => 429,
                'json' => ['identifier' => 'postman-unknown-{{run_id}}@example.invalid'], 'tests' => [t_msg('يرجى الانتظار قبل طلب رمز تحقق جديد.'), t('retry_after_seconds > 0', 'pm.expect(j.errors.retry_after_seconds).to.be.above(0);'), t_no_header('Retry-After')]]),
            $o($none + ['route' => 'POST auth/forgot-password', 'path' => 'auth/forgot-password', 'title' => 'real account: OTP e-mailed (read it from the mail log)', 'status' => 200, 'json' => ['identifier' => '{{admin_identifier}}'], 'tests' => [t('{expires_in, resend_after_seconds}', "pm.expect(j.data).to.have.all.keys('expires_in', 'resend_after_seconds');")]]),
            $o($none + ['route' => 'POST auth/verify-otp', 'path' => 'auth/verify-otp', 'title' => 'wrong code (uses one of 5 attempts)', 'status' => 400, 'json' => ['identifier' => '{{admin_identifier}}', 'otp' => '000000'], 'tests' => [t_msg(MSG_OTP_INVALID)]]),
            $o($none + ['route' => 'POST auth/verify-otp', 'path' => 'auth/verify-otp', 'title' => 'MANUAL: code from the mail in {{otp}}', 'status' => 200, 'json' => ['identifier' => '{{admin_identifier}}', 'otp' => '{{otp}}'],
                'tests' => [t('reset grant', "pm.expect(j.data.token).to.be.a('string'); pm.expect(j.data.reset_grant_expires_in_seconds).to.be.above(0);"), save('reset_token', 'j.data.token'), "pm.environment.set('otp', '');"]]),
            $o($none + ['route' => 'POST auth/reset-password', 'path' => 'auth/reset-password', 'title' => 'unconfirmed password with the real grant (grant kept)', 'status' => 422,
                'json' => ['identifier' => '{{admin_identifier}}', 'token' => '{{reset_token}}', 'password' => '{{admin_password}}', 'password_confirmation' => 'something-else-1'], 'tests' => [t_errors(['password'])]]),
            $o($none + ['route' => 'POST auth/reset-password', 'path' => 'auth/reset-password', 'title' => 'reset to the SAME password (revokes every token)', 'status' => 200,
                'json' => ['identifier' => '{{admin_identifier}}', 'token' => '{{reset_token}}', 'password' => '{{admin_password}}', 'password_confirmation' => '{{admin_password}}'], 'tests' => [t('data {}', 'pm.expect(j.data).to.eql({});')]]),
            $o($none + ['route' => 'POST auth/reset-password', 'path' => 'auth/reset-password', 'title' => 'grant is single-use', 'status' => 400,
                'json' => ['identifier' => '{{admin_identifier}}', 'token' => '{{reset_token}}', 'password' => '{{admin_password}}', 'password_confirmation' => '{{admin_password}}'], 'tests' => [t_msg('رمز استعادة كلمة المرور غير صحيح أو منتهي الصلاحية.')]]),
            req(['route' => 'GET auth/me', 'method' => 'GET', 'path' => 'auth/me', 'query' => [['postman_step', 'after-reset']], 'title' => 'old access token revoked by the reset', 'status' => 401]),
            $relogin('log in again after the reset', 'admin_identifier'),
        ]),
        ...chain('otp_email', fn () => [
            $o(['route' => 'POST auth/change-email/verify', 'path' => 'auth/change-email/verify', 'title' => 'verify without a pending change', 'status' => 400, 'json' => ['otp' => '000000'],
                'tests' => [t_msg('لم يتم العثور على طلب تغيير البريد الإلكتروني أو أنه قد انتهت صلاحيته.')]]),
            $o(['route' => 'POST auth/change-email', 'path' => 'auth/change-email', 'title' => 'new e-mail equal to the current one', 'status' => 422,
                'json' => ['current_password' => '{{admin_password}}', 'new_email' => '{{admin_email}}', 'new_email_confirmation' => '{{admin_email}}'], 'tests' => [t_errors(['new_email'])]]),
            $o(['route' => 'POST auth/change-email', 'path' => 'auth/change-email', 'title' => 'start: OTP to the NEW e-mail', 'status' => 200,
                'json' => ['current_password' => '{{admin_password}}', 'new_email' => '{{new_email}}', 'new_email_confirmation' => '{{new_email}}'],
                'tests' => [t('verification payload', "pm.expect(j.data).to.have.all.keys('verification_required', 'expires_in', 'otp_expires_in_seconds', 'resend_after_seconds'); pm.expect(j.data.verification_required).to.eql(true); pm.expect(j.data.otp_expires_in_seconds).to.be.above(0); pm.expect(j.data.otp_expires_in_seconds).to.be.at.most(j.data.expires_in);")]]),
            $o(['route' => 'POST auth/change-email', 'path' => 'auth/change-email', 'title' => 'resend inside the cooldown', 'status' => 429,
                'json' => ['current_password' => '{{admin_password}}', 'new_email' => '{{new_email}}', 'new_email_confirmation' => '{{new_email}}'], 'tests' => [t('retry_after_seconds', "pm.expect(j.errors).to.have.property('retry_after_seconds');")]]),
            $o(['route' => 'POST auth/change-email/verify', 'path' => 'auth/change-email/verify', 'title' => 'wrong code', 'status' => 400, 'json' => ['otp' => '000000'], 'tests' => [t_msg(MSG_OTP_INVALID)]]),
            $o(['route' => 'POST auth/change-email/verify', 'path' => 'auth/change-email/verify', 'title' => 'MANUAL: code from the new mailbox in {{otp}}', 'status' => 200, 'json' => ['otp' => '{{otp}}'],
                'tests' => [t('reauthentication_required', 'pm.expect(j.data.reauthentication_required).to.eql(true);'), "pm.environment.set('otp', '');"]]),
            $relogin('log in with the NEW e-mail', 'new_email'),
            $o(['route' => 'POST auth/change-email', 'path' => 'auth/change-email', 'title' => 'REVERT (after the 120 s cooldown): back to the original e-mail', 'status' => 200,
                'json' => ['current_password' => '{{admin_password}}', 'new_email' => '{{admin_email}}', 'new_email_confirmation' => '{{admin_email}}'], 'tests' => [t('verification_required', 'pm.expect(j.data.verification_required).to.eql(true);')]]),
            $o(['route' => 'POST auth/change-email/verify', 'path' => 'auth/change-email/verify', 'title' => 'REVERT MANUAL: code in {{otp}}', 'status' => 200, 'json' => ['otp' => '{{otp}}'], 'tests' => [t('reauthentication_required', 'pm.expect(j.data.reauthentication_required).to.eql(true);'), "pm.environment.set('otp', '');"]]),
            $relogin('log in again (original identifier)', 'admin_identifier'),
        ]),
        ...chain('otp_phone', fn () => [
            $o(['route' => 'POST auth/change-phone/verify', 'path' => 'auth/change-phone/verify', 'title' => 'verify without a pending change', 'status' => 400, 'json' => ['otp' => '000000'],
                'tests' => [t_msg('لم يتم العثور على طلب تغيير رقم الهاتف أو أنه قد انتهت صلاحيته.')]]),
            $o(['route' => 'POST auth/change-phone', 'path' => 'auth/change-phone', 'title' => 'new phone equal to the current one', 'status' => 422,
                'json' => ['current_password' => '{{admin_password}}', 'new_phone' => '{{admin_phone}}', 'new_phone_confirmation' => '{{admin_phone}}'], 'tests' => [t_errors(['new_phone'])]]),
            $o(['route' => 'POST auth/change-phone', 'path' => 'auth/change-phone', 'title' => 'start: OTP to the CURRENT e-mail', 'status' => 200,
                'json' => ['current_password' => '{{admin_password}}', 'new_phone' => '{{new_phone}}', 'new_phone_confirmation' => '{{new_phone}}'], 'tests' => [t('verification_required', 'pm.expect(j.data.verification_required).to.eql(true);')]]),
            $o(['route' => 'POST auth/change-phone/verify', 'path' => 'auth/change-phone/verify', 'title' => 'MANUAL: code in {{otp}}', 'status' => 200, 'json' => ['otp' => '{{otp}}'],
                'tests' => [t('reauthentication_required', 'pm.expect(j.data.reauthentication_required).to.eql(true);'), "pm.environment.set('otp', '');"]]),
            $relogin('log in after the phone change (identifier unchanged if it is the e-mail)', 'admin_email'),
            $o(['route' => 'POST auth/change-phone', 'path' => 'auth/change-phone', 'title' => 'REVERT (after the 120 s cooldown): back to the original phone', 'status' => 200,
                'json' => ['current_password' => '{{admin_password}}', 'new_phone' => '{{admin_phone}}', 'new_phone_confirmation' => '{{admin_phone}}'], 'tests' => [t('verification_required', 'pm.expect(j.data.verification_required).to.eql(true);')]]),
            $o(['route' => 'POST auth/change-phone/verify', 'path' => 'auth/change-phone/verify', 'title' => 'REVERT MANUAL: code in {{otp}}', 'status' => 200, 'json' => ['otp' => '{{otp}}'], 'tests' => [t('reauthentication_required', 'pm.expect(j.data.reauthentication_required).to.eql(true);'), "pm.environment.set('otp', '');"]]),
            $relogin('final login', 'admin_identifier'),
        ]),
    ]);
}

/* ------------------------------------------------------------------ 21 platform (opt-in) */

function folder_platform(): array
{
    $pl = fn (array $x) => req($x + ['tag' => 'PLATFORM', 'auth' => 'access']);
    $restore = 'Restores the value captured by the snapshot request before it.';

    return folder('21 OPT-IN — Platform content', <<<'MD'
Singleton platform content has no fixture: these requests overwrite the real About / Hero /
contact / link records. `[PLATFORM]` (`allow_platform_writes=true`) only sends invalid payloads
(422, nothing written) or re-saves the captured snapshot. `[PLATFORM-IMAGE]`
(`allow_platform_image_writes=true` too) **replaces images irreversibly** — the old file is deleted
after the commit; use only on the disposable database.
MD, [
        adm(['route' => 'GET admin/platform/about', 'path' => 'admin/platform/about', 'title' => 'snapshot About', 'status' => 200, 'tests' => [save('snap_about', 'JSON.stringify(j.data)')]]),
        $pl(['route' => 'PATCH admin/platform/about', 'method' => 'PATCH', 'path' => 'admin/platform/about', 'title' => 'experience_start_year 1899', 'status' => 422, 'json' => ['experience_start_year' => 1899], 'tests' => [t_errors(['experience_start_year'])]]),
        $pl(['route' => 'PATCH admin/platform/about', 'method' => 'PATCH', 'path' => 'admin/platform/about', 'title' => 'experience_start_year next year', 'status' => 422, 'json' => ['experience_start_year' => '@raw:{{dyn_next_year}}'],
            'pre' => ["pm.variables.set('dyn_next_year', String(new Date().getUTCFullYear() + 1));"], 'tests' => [t_errors(['experience_start_year'])]]),
        $pl(['route' => 'PATCH admin/platform/about', 'method' => 'PATCH', 'path' => 'admin/platform/about', 'title' => 're-save the snapshot (200, or 422 image when never configured)', 'status' => [200, 422],
            'raw_json' => '{{dyn_about_body}}', 'needs' => ['snap_about'], 'desc' => $restore,
            'pre' => ["const s = JSON.parse(pm.variables.get('snap_about')); pm.variables.set('dyn_about_body', JSON.stringify({ name: s.name, bio: s.bio, experience_start_year: s.experience_start_year }));"],
            'tests' => ['if (pm.response.code === 422) { '.t_errors(['image']).' }']]),
        req(['route' => 'PATCH admin/platform/about', 'tag' => 'PLATFORM-IMAGE', 'method' => 'POST', 'auth' => 'access', 'path' => 'admin/platform/about', 'title' => 'multipart _method=PATCH: replace the About image', 'status' => 200,
            'form' => [['_method', 'PATCH'], ['image', F_PNG]], 'tests' => [t('image URL', "pm.expect(j.data.image).to.be.a('string');")]]),

        adm(['route' => 'GET admin/platform/hero', 'path' => 'admin/platform/hero', 'title' => 'snapshot Hero', 'status' => 200, 'tests' => [save('snap_hero', 'JSON.stringify(j.data)')]]),
        $pl(['route' => 'PATCH admin/platform/hero', 'method' => 'PATCH', 'path' => 'admin/platform/hero', 'title' => 'title one over / description one over', 'status' => 422, 'json' => ['title' => '{{str_hero_title_over}}', 'description' => '{{str_hero_description_over}}'], 'tests' => [t_errors(['title', 'description'])]]),
        $pl(['route' => 'PATCH admin/platform/hero', 'method' => 'PATCH', 'path' => 'admin/platform/hero', 'title' => 'explicit null is always rejected', 'status' => 422, 'raw_json' => "{\n    \"title\": null\n}", 'tests' => [t_errors(['title'])]]),
        $pl(['route' => 'PATCH admin/platform/hero', 'method' => 'PATCH', 'path' => 'admin/platform/hero', 'title' => 're-save the snapshot title (422 needs all three when unconfigured)', 'status' => [200, 422],
            'raw_json' => '{{dyn_hero_body}}', 'needs' => ['snap_hero'], 'desc' => $restore,
            'pre' => ["const s = JSON.parse(pm.variables.get('snap_hero')); pm.variables.set('dyn_hero_body', JSON.stringify(s.title === null ? {} : { title: s.title }));"],
            'tests' => ['if (pm.response.code === 422) { '.t_errors(['title', 'description', 'image']).' }']]),
        req(['route' => 'PATCH admin/platform/hero', 'tag' => 'PLATFORM-IMAGE', 'method' => 'POST', 'auth' => 'access', 'path' => 'admin/platform/hero', 'title' => 'multipart _method=PATCH: full Hero with title/description at the limits', 'status' => 200,
            'form' => [['_method', 'PATCH'], ['title', '{{str_hero_title_max}}'], ['description', '{{str_hero_description_max}}'], ['image', F_WEBP]],
            'tests' => [t('configured', "pm.expect(j.data.image).to.be.a('string'); pm.expect(j.data.title).to.eql(pm.variables.get('str_hero_title_max'));")]]),
        req(['route' => 'PATCH admin/platform/hero', 'tag' => 'PLATFORM-IMAGE', 'method' => 'POST', 'auth' => 'access', 'path' => 'admin/platform/hero', 'title' => 'SVG image', 'status' => 422, 'form' => [['_method', 'PATCH'], ['image', F_SVG]], 'tests' => [t_errors(['image'])]]),

        adm(['route' => 'GET admin/platform/contact-information', 'path' => 'admin/platform/contact-information', 'title' => 'snapshot contact', 'status' => 200, 'tests' => [save('snap_contact', 'JSON.stringify(j.data)')]]),
        $pl(['route' => 'PUT admin/platform/contact-information', 'method' => 'PUT', 'path' => 'admin/platform/contact-information', 'title' => 'invalid e-mail, phone with spaces, location 501', 'status' => 422,
            'json' => ['email' => 'not-an-email', 'phone' => '010 1234', 'whatsapp' => '{{str_phone_over}}', 'location' => str_repeat('م', 501)], 'tests' => [t_errors(['email', 'phone', 'whatsapp', 'location'])]]),
        $pl(['route' => 'PUT admin/platform/contact-information', 'method' => 'PUT', 'path' => 'admin/platform/contact-information', 'title' => 're-save the snapshot', 'status' => 200,
            'raw_json' => '{{dyn_contact_body}}', 'needs' => ['snap_contact'], 'desc' => $restore,
            'pre' => ["const s = JSON.parse(pm.variables.get('snap_contact')); pm.variables.set('dyn_contact_body', JSON.stringify({ phone: s.phone, whatsapp: s.whatsapp, email: s.email, location: s.location }));"],
            'tests' => [t('unchanged values', "const s = JSON.parse(pm.variables.get('snap_contact')); pm.expect(j.data.location).to.eql(s.location); pm.expect(j.data.phone).to.eql(s.phone);")]]),

        adm(['route' => 'GET admin/platform/social-links', 'path' => 'admin/platform/social-links', 'title' => 'snapshot the first social link', 'status' => 200, 'tests' => [save('snap_social', 'JSON.stringify(j.data[0])'), save('snap_social_id', 'j.data[0].id')]]),
        $pl(['route' => 'PUT admin/platform/social-links/{social_link}', 'method' => 'PUT', 'path' => 'admin/platform/social-links/{{snap_social_id}}', 'title' => 'invalid URL, missing is_visible', 'status' => 422, 'json' => ['url' => 'not a url'], 'tests' => [t_errors(['url', 'is_visible'])]]),
        $pl(['route' => 'PUT admin/platform/social-links/{social_link}', 'method' => 'PUT', 'path' => 'admin/platform/social-links/{{snap_social_id}}', 'title' => 're-save the snapshot', 'status' => 200,
            'raw_json' => '{{dyn_social_body}}', 'needs' => ['snap_social'], 'desc' => $restore,
            'pre' => ["const s = JSON.parse(pm.variables.get('snap_social')); pm.variables.set('dyn_social_body', JSON.stringify({ url: s.url, is_visible: s.is_visible }));"],
            'tests' => [t('{id, platform, url, is_visible}', "pm.expect(j.data).to.have.all.keys('id', 'platform', 'url', 'is_visible');")]]),
        $pl(['route' => 'PUT admin/platform/social-links/{social_link}', 'method' => 'PUT', 'path' => 'admin/platform/social-links/{{missing_id}}', 'title' => 'unknown link (body invalid anyway)', 'status' => 404, 'json' => ['url' => 'not a url']]),

        adm(['route' => 'GET admin/platform/app-links', 'path' => 'admin/platform/app-links', 'title' => 'snapshot the first app link', 'status' => 200, 'tests' => [save('snap_app', 'JSON.stringify(j.data[0])'), save('snap_app_id', 'j.data[0].id')]]),
        $pl(['route' => 'PUT admin/platform/app-links/{app_link}', 'method' => 'PUT', 'path' => 'admin/platform/app-links/{{snap_app_id}}', 'title' => 'URL over 255, is_visible "yes"', 'status' => 422, 'json' => ['url' => 'https://example.invalid/'.str_repeat('a', 250), 'is_visible' => 'yes'], 'tests' => [t_errors(['url', 'is_visible'])]]),
        $pl(['route' => 'PUT admin/platform/app-links/{app_link}', 'method' => 'PUT', 'path' => 'admin/platform/app-links/{{snap_app_id}}', 'title' => 're-save the snapshot', 'status' => 200,
            'raw_json' => '{{dyn_app_body}}', 'needs' => ['snap_app'], 'desc' => $restore,
            'pre' => ["const s = JSON.parse(pm.variables.get('snap_app')); pm.variables.set('dyn_app_body', JSON.stringify({ url: s.url, is_visible: s.is_visible }));"],
            'tests' => [t('snapshot values kept', "const s = JSON.parse(pm.variables.get('snap_app')); pm.expect(j.data).to.have.all.keys('id', 'platform', 'url', 'is_visible'); pm.expect(j.data.url).to.eql(s.url); pm.expect(j.data.is_visible).to.eql(s.is_visible);")]]),
        $pl(['route' => 'PUT admin/platform/app-links/{app_link}', 'method' => 'PUT', 'path' => 'admin/platform/app-links/{{missing_id}}', 'title' => 'unknown link (body invalid anyway)', 'status' => 404, 'json' => ['is_visible' => 'yes']]),
    ]);
}

/* ------------------------------------------------------------------ 90 cleanup */

function folder_cleanup(): array
{
    $force = fn (string $route, string $path, string $title, array $unset) => w(['route' => $route, 'tag' => 'CLEANUP', 'method' => 'DELETE', 'path' => $path, 'title' => $title, 'status' => 200, 'json' => confirm(),
        'tests' => [t('data {}', 'pm.expect(j.data).to.eql({});'), ...array_map(fn ($v) => "pm.collectionVariables.unset('$v');", $unset)]]);
    $gone = fn (string $route, string $method, string $path, string $title, array $extra = []) => w(['route' => $route, 'tag' => 'CLEANUP', 'method' => $method, 'path' => $path, 'title' => $title, 'status' => 404] + $extra);
    $leftover = fn (string $route, string $path, string $what) => adm(['route' => $route, 'path' => $path, 'query' => [['search', '{{fx_prefix}}'], ['paginate', '0'], ['limit', '16']],
        'title' => "no $what of this run left", 'status' => 200, 'tests' => [t("0 $what with this run's prefix", 'pm.expect(j.meta.total_count).to.eql(0);')]]);
    $history = <<<'JS'
const __hist = String(pm.collectionVariables.get('fx_prefix_history') || '').split(',').filter((p) => /^PM-[a-z0-9]{10}$/.test(p));
const __paths = ['admin/categories', 'admin/suppliers', 'admin/products', 'admin/categories/trashed', 'admin/suppliers/trashed', 'admin/products/trashed'];
const __jobs = []; __hist.forEach((p) => __paths.forEach((path) => __jobs.push([p, path])));
const __found = [];
const __run = (i) => {
  if (i >= __jobs.length) {
    pm.test('leftovers of earlier unfinished runs (report only, never deleted): ' + (__found.length ? __found.join('; ') : 'none'), () => {});
    if (__found.length) { console.warn('[LEFTOVER FIXTURES] ' + __found.join('; ') + ' — verify and remove them by hand on the disposable database'); }
    ['fx_prefix', 'fx_started_at', 'fx_verified'].forEach((k) => pm.collectionVariables.unset(k));
    return;
  }
  const [p, path] = __jobs[i];
  pm.sendRequest({ url: pm.environment.get('base_url') + '/' + path + '?paginate=0&limit=1&search=' + encodeURIComponent(p), method: 'GET',
    header: { Accept: 'application/json', Authorization: 'Bearer ' + pm.environment.get('access_token') } }, (err, res) => {
    let n = 0; try { n = res.json().meta.total_count || 0; } catch (e) { n = 0; }
    if (n > 0) { __found.push(p + ' ' + path + ' ×' + n); }
    __run(i + 1);
  });
};
__run(0);
JS;

    return folder('90 Fixture cleanup', <<<'MD'
Force-deletes this run’s fixtures (cascading their products, children and files). Runs with
`allow_fixture_writes=true`, only after the server-side ownership check of the whole fixture set
and, right before each delete, a fresh check of that record (unique run prefix, created during
this run, expected relations). **An unverified record is never deleted**: the delete is skipped.
One chain per fixture, so one failure does not stop the others. The 404 checks write only to ids
this run has just force-deleted (auto-increment ids are never reused). The leftover checks
report records still carrying this run's prefix — and those of earlier unfinished runs
(`fx_prefix_history`) — without deleting them.
MD, [
        verify_fixtures(),
        ...chain('cleanup_supplier', fn () => [
            verify_owner('supplier', 'fx_supplier_id', 'CLEANUP'),
            $force('DELETE admin/suppliers/{id}/force', 'admin/suppliers/{{fx_supplier_id}}/force', 'force delete the fixture supplier (+ its products)', ['fx_product_id', 'fx_product2_id']),
            adm(['route' => 'GET admin/suppliers/{supplier}', 'path' => 'admin/suppliers/{{fx_supplier_id}}', 'title' => 'force-deleted supplier is gone', 'status' => 404,
                'tests' => [save('fx_gone_supplier_id', 'pm.variables.get("fx_supplier_id")'), "pm.collectionVariables.unset('fx_supplier_id'); pm.collectionVariables.unset('own_fx_supplier_id');"]]),
            $gone('POST admin/suppliers/{supplier}/hide', 'POST', 'admin/suppliers/{{fx_gone_supplier_id}}/hide', 'hide a force-deleted supplier'),
            $gone('POST admin/suppliers/{supplier}/show', 'POST', 'admin/suppliers/{{fx_gone_supplier_id}}/show', 'show a force-deleted supplier'),
            $gone('POST admin/suppliers/{supplier}/verify', 'POST', 'admin/suppliers/{{fx_gone_supplier_id}}/verify', 'verify a force-deleted supplier'),
            $gone('POST admin/suppliers/{supplier}/unverify', 'POST', 'admin/suppliers/{{fx_gone_supplier_id}}/unverify', 'unverify a force-deleted supplier'),
            $gone('POST admin/suppliers/{id}/restore', 'POST', 'admin/suppliers/{{fx_gone_supplier_id}}/restore', 'restore a force-deleted supplier'),
            $gone('DELETE admin/suppliers/{id}/force', 'DELETE', 'admin/suppliers/{{fx_gone_supplier_id}}/force', 'force delete it twice', ['json' => confirm()]),
        ]),
        ...chain('cleanup_parent', fn () => [
            verify_owner('parent', 'fx_parent_id', 'CLEANUP'),
            $force('DELETE admin/categories/{id}/force', 'admin/categories/{{fx_parent_id}}/force', 'force delete Parent A (+ Children)', ['fx_child_id', 'fx_hidden_child_id', 'fx_boundary_child_id']),
            adm(['route' => 'GET admin/categories/{category}', 'path' => 'admin/categories/{{fx_parent_id}}', 'title' => 'force-deleted Parent is gone', 'status' => 404,
                'tests' => [save('fx_gone_category_id', 'pm.variables.get("fx_parent_id")'), "pm.collectionVariables.unset('fx_parent_id'); pm.collectionVariables.unset('own_fx_parent_id');"]]),
            $gone('POST admin/categories/{category}/hide', 'POST', 'admin/categories/{{fx_gone_category_id}}/hide', 'hide a force-deleted category'),
            $gone('POST admin/categories/{category}/show', 'POST', 'admin/categories/{{fx_gone_category_id}}/show', 'show a force-deleted category'),
            $gone('POST admin/categories/{id}/restore', 'POST', 'admin/categories/{{fx_gone_category_id}}/restore', 'restore a force-deleted category'),
            $gone('DELETE admin/categories/{id}/force', 'DELETE', 'admin/categories/{{fx_gone_category_id}}/force', 'force delete it twice', ['json' => confirm()]),
            $gone('GET admin/categories/{id}/delete-impact', 'GET', 'admin/categories/{{fx_gone_category_id}}/delete-impact', 'delete-impact of a force-deleted category'),
        ]),
        ...chain('cleanup_parent_b', fn () => [
            verify_owner('parent', 'fx_parent_b_id', 'CLEANUP'),
            $force('DELETE admin/categories/{id}/force', 'admin/categories/{{fx_parent_b_id}}/force', 'force delete Parent B', ['fx_parent_b_id', 'own_fx_parent_b_id']),
        ]),
        ...chain('cleanup_faq', fn () => [
            verify_owner('faq', 'fx_faq_id', 'CLEANUP'),
            w(['route' => 'DELETE admin/platform/faqs/{faq}', 'tag' => 'CLEANUP', 'method' => 'DELETE', 'path' => 'admin/platform/faqs/{{fx_faq_id}}', 'title' => 'hard delete the fixture FAQ (no trash, no confirm)', 'status' => 200,
                'tests' => [t('data {}', 'pm.expect(j.data).to.eql({});'), save('fx_gone_faq_id', 'pm.variables.get("fx_faq_id")'), "pm.collectionVariables.unset('fx_faq_id'); pm.collectionVariables.unset('own_fx_faq_id');"]]),
            w(['route' => 'DELETE admin/platform/faqs/{faq}', 'tag' => 'CLEANUP', 'method' => 'DELETE', 'path' => 'admin/platform/faqs/{{fx_gone_faq_id}}', 'title' => 'delete it again', 'status' => 404]),
        ]),
        $leftover('GET admin/categories', 'admin/categories', 'categories'),
        $leftover('GET admin/categories/trashed', 'admin/categories/trashed', 'trashed categories'),
        $leftover('GET admin/suppliers', 'admin/suppliers', 'suppliers'),
        $leftover('GET admin/suppliers/trashed', 'admin/suppliers/trashed', 'trashed suppliers'),
        $leftover('GET admin/products', 'admin/products', 'products'),
        $leftover('GET admin/products/trashed', 'admin/products/trashed', 'trashed products'),
        adm(['route' => 'GET admin/platform/faqs', 'path' => 'admin/platform/faqs', 'query' => [['postman_check', 'leftovers']], 'title' => 'no FAQ of this run left; report earlier runs', 'status' => 200, 'needs' => ['fx_prefix'],
            'tests' => [t("no FAQ question with this run's prefix", "pm.expect(j.data.filter((f) => String(f.question).indexOf(pm.collectionVariables.get('fx_prefix')) === 0)).to.eql([]);"), ...explode("\n", $history)],
            'desc' => 'Ends the fixture run: clears `fx_prefix`, `fx_started_at` and `fx_verified` after the report.']),
    ]);
}

/* ------------------------------------------------------------------ 91 session */

function folder_session(): array
{
    $s = fn (array $x) => req($x + ['tag' => 'SESSION', 'method' => 'POST']);
    $keep = "pm.collectionVariables.set('old_access_token', pm.environment.get('access_token') || ''); pm.collectionVariables.set('old_refresh_token', pm.environment.get('refresh_token') || '');";
    $login = fn (string $title, array $pre = []) => $s(['route' => 'POST auth/login', 'path' => 'auth/login', 'query' => [['postman_step', 'session-login']], 'auth' => 'none', 'title' => $title, 'status' => 200, 'pre' => $pre,
        'json' => ['identifier' => '{{admin_identifier}}', 'password' => '{{admin_password}}'],
        'tests' => [t_keys('j.data', ['access_token', 'remember_token', 'user']), save_env('access_token', 'j.data.access_token'), save_env('refresh_token', 'j.data.remember_token')]]);

    return folder('91 Session rotation & logout', 'Token rotation, single-use refresh, single active session and logout (`allow_session_rotation=true`). Runs last because it revokes the tokens other folders use; it logs in again where needed and ends logged out. One chain: after a failed or skipped step the rest is skipped.', chain('session', fn () => [
        $s(['route' => 'POST auth/refresh', 'path' => 'auth/refresh', 'auth' => 'refresh', 'title' => 'rotate the pair', 'status' => 200, 'pre' => [$keep],
            'tests' => [t_keys('j.data', ['access_token', 'remember_token', 'user']), t('a NEW pair', "pm.expect(j.data.access_token).to.not.eql(pm.collectionVariables.get('old_access_token')); pm.expect(j.data.remember_token).to.not.eql(pm.collectionVariables.get('old_refresh_token'));"), save_env('access_token', 'j.data.access_token'), save_env('refresh_token', 'j.data.remember_token')]]),
        req(['route' => 'GET auth/me', 'method' => 'GET', 'path' => 'auth/me', 'auth' => 'var:old_access_token', 'title' => 'old access token is revoked', 'status' => 401]),
        $s(['route' => 'POST auth/refresh', 'path' => 'auth/refresh', 'auth' => 'var:old_refresh_token', 'title' => 'replay of the used refresh token', 'status' => 401]),
        req(['route' => 'GET auth/me', 'method' => 'GET', 'path' => 'auth/me', 'title' => 'new access token works', 'status' => 200, 'tests' => [t_keys('j.data.user', ['id', 'email', 'phone'], 'data.user')]]),
        $s(['route' => 'POST auth/change-password', 'path' => 'auth/change-password', 'title' => 'change to the SAME password (revokes every token)', 'status' => 200,
            'json' => ['current_password' => '{{admin_password}}', 'password' => '{{admin_password}}', 'password_confirmation' => '{{admin_password}}'], 'pre' => [$keep], 'tests' => [t('data {}', 'pm.expect(j.data).to.eql({});'), t_msg('تم تغيير كلمة المرور بنجاح.')]]),
        req(['route' => 'GET auth/me', 'method' => 'GET', 'path' => 'auth/me', 'auth' => 'var:old_access_token', 'title' => 'token revoked by the password change', 'status' => 401]),
        $login('log in again'),
        $login('a second login revokes the first session', [$keep]),
        req(['route' => 'GET auth/me', 'method' => 'GET', 'path' => 'auth/me', 'auth' => 'var:old_access_token', 'title' => 'first session revoked', 'status' => 401]),
        $s(['route' => 'POST auth/logout', 'path' => 'auth/logout', 'title' => 'logout', 'status' => 200, 'pre' => [$keep], 'tests' => [t('data {}', 'pm.expect(j.data).to.eql({});'), t_msg('تم تسجيل الخروج بنجاح.')]]),
        req(['route' => 'GET auth/me', 'method' => 'GET', 'path' => 'auth/me', 'auth' => 'var:old_access_token', 'title' => 'access token revoked by logout', 'status' => 401]),
        $s(['route' => 'POST auth/refresh', 'path' => 'auth/refresh', 'auth' => 'var:old_refresh_token', 'title' => 'refresh token revoked by logout', 'status' => 401,
            'tests' => ["pm.environment.set('access_token', ''); pm.environment.set('refresh_token', ''); pm.collectionVariables.unset('old_access_token'); pm.collectionVariables.unset('old_refresh_token');"]]),
    ]));
}

/* ------------------------------------------------------------------ 92 rate limits */

function burst(string $method, string $path, int|string $count, ?string $jsonBodyExpr = null): array
{
    $body = $jsonBodyExpr ? ", header: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: { mode: 'raw', raw: $jsonBodyExpr }" : ", header: { Accept: 'application/json' }";

    return [
        // Independent of the guard: the burst itself refuses to run without the opt-in.
        "if (String(pm.environment.get('allow_rate_limit_tests') || '').trim().toLowerCase() !== 'true') { throw new Error('burst refused: allow_rate_limit_tests is not true in the active environment'); }",
        "const total = parseInt($count, 10); let sent = 0;",
        "const next = () => { if (sent >= total) { return; } const i = sent++; pm.sendRequest({ url: pm.environment.get('base_url') + pm.variables.replaceIn('/$path'), method: '$method'$body }, () => next()); };",
        'next();',
    ];
}

function folder_rate_limits(): array
{
    $r = fn (array $x) => req($x + ['tag' => 'RATE-LIMIT']);
    $throttled = [t('errors.retry_after_seconds ≥ 0', 'pm.expect(j.errors.retry_after_seconds).to.be.at.least(0);'), t_msg('تم إرسال عدد كبير من الطلبات. يرجى المحاولة مرة أخرى لاحقًا.')];
    $burstQuery = [['postman_burst', '1']];

    return folder('92 MANUAL — Rate limits', <<<'MD'
**Opt-in (`allow_rate_limit_tests=true`), run one request at a time, last.** Each request first
sends a burst with `pm.sendRequest`, then expects 429. A burst blocks that limiter for this IP for
about a minute: the public burst stops every public read, the auth bursts **lock the Admin login**.
A runner delay never helps against these (they are per-IP counters, not pacing). Admin routes are
not throttled (nothing to test). The burst code checks the flag itself as well, so a renamed or
copied request cannot fire it.
MD, [
        $r(['route' => 'GET public/platform/faqs', 'method' => 'GET', 'auth' => 'public', 'path' => 'public/platform/faqs', 'query' => $burstQuery, 'title' => 'public budget exhausted (shared by all 20 public routes)', 'status' => 429,
            'pre' => burst('GET', 'public/platform/faqs', "pm.environment.get('public_rate_limit_per_minute') || 120"), 'tests' => [...$throttled, t_no_header('Retry-After')]]),
        $r(['route' => 'GET public/suppliers/{supplier}/catalog/eligibility', 'method' => 'GET', 'auth' => 'public', 'path' => 'public/suppliers/{{pub_supplier_id}}/catalog/eligibility', 'query' => $burstQuery, 'title' => 'catalog eligibility: 30 / min per IP + supplier', 'status' => 429,
            'pre' => burst('GET', 'public/suppliers/{{pub_supplier_id}}/catalog/eligibility', 30), 'tests' => [...$throttled, t_has_header('Retry-After'), t_header('Cache-Control', 'no-store')]]),
        $r(['route' => 'GET public/suppliers/{supplier}/catalog', 'method' => 'GET', 'auth' => 'public', 'path' => 'public/suppliers/{{pub_supplier_id}}/catalog', 'query' => $burstQuery, 'title' => 'catalog status: 120 / min per IP + supplier', 'status' => 429,
            'pre' => burst('GET', 'public/suppliers/{{pub_supplier_id}}/catalog', 120), 'tests' => [...$throttled, t_has_header('Retry-After')]]),
        $r(['route' => 'POST auth/login', 'method' => 'POST', 'auth' => 'none', 'path' => 'auth/login', 'title' => 'login: 5 / min per IP (locks the Admin login ~60 s)', 'status' => 429,
            'json' => ['identifier' => 'postman-burst-login@example.invalid', 'password' => 'wrong-password-123'],
            'pre' => burst('POST', 'auth/login', 5, "JSON.stringify({ identifier: 'postman-burst-login@example.invalid', password: 'wrong-password-123' })"), 'tests' => [...$throttled, t_no_header('Retry-After')]]),
        $r(['route' => 'POST auth/forgot-password', 'method' => 'POST', 'auth' => 'none', 'path' => 'auth/forgot-password', 'title' => 'forgot-password: 3 / min per IP (route throttle, not the cooldown)', 'status' => 429,
            'json' => ['identifier' => 'postman-burst-x-{{run_id}}@example.invalid'],
            'pre' => burst('POST', 'auth/forgot-password', 3, "JSON.stringify({ identifier: 'postman-burst-' + i + '-' + pm.variables.get('run_id') + '@example.invalid' })"), 'tests' => $throttled,
            'desc' => 'Distinct unknown identifiers, so the per-identifier OTP cooldown is not what answers.']),
        $r(['route' => 'POST auth/verify-otp', 'method' => 'POST', 'auth' => 'none', 'path' => 'auth/verify-otp', 'title' => 'verify-otp: 5 / min per IP', 'status' => 429,
            'json' => ['identifier' => 'postman-burst-otp@example.invalid', 'otp' => '000000'],
            'pre' => burst('POST', 'auth/verify-otp', 5, "JSON.stringify({ identifier: 'postman-burst-otp@example.invalid', otp: '000000' })"), 'tests' => $throttled]),
        $r(['route' => 'POST auth/reset-password', 'method' => 'POST', 'auth' => 'none', 'path' => 'auth/reset-password', 'title' => 'reset-password: 5 / min per IP', 'status' => 429,
            'json' => ['identifier' => 'postman-burst-reset@example.invalid', 'token' => 'x', 'password' => 'Placeholder-Pass-1', 'password_confirmation' => 'Placeholder-Pass-1'],
            'pre' => burst('POST', 'auth/reset-password', 5, "JSON.stringify({ identifier: 'postman-burst-reset@example.invalid', token: 'x', password: 'Placeholder-Pass-1', password_confirmation: 'Placeholder-Pass-1' })"), 'tests' => $throttled]),
    ]);
}
