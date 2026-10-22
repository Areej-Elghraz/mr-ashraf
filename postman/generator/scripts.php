<?php

declare(strict_types=1);

/*
 * Collection-level scripts. The pre-request guard runs before EVERY request — single sends in
 * the Postman app, the collection runner and Newman. It classifies a request by its identity
 * (method, path, query, body, auth — see request_signature() in lib.php), never by its name:
 * a renamed request keeps its classification, an edited or hand-made non-GET request is refused.
 */

function collection_prerequest(): array
{
    $requires = json_encode(SAFETY_TAGS, JSON_UNESCAPED_SLASHES);
    ksort(Collector::$registry);
    ksort(Collector::$chains);
    $registry = json_encode(Collector::$registry, JSON_UNESCAPED_SLASHES);
    $chains = json_encode(Collector::$chains, JSON_UNESCAPED_SLASHES);
    $ownTtl = OWNER_TTL_SECONDS * 1000;
    $fxTtl = FIXTURE_TTL_MINUTES * 60 * 1000;

    $js = <<<JS
// MR Ashraf safety guard — runs before every request in this collection.
(function () {
  pm.variables.set('__guard_blocked', '0');
  pm.variables.set('__guard_reason', '');
  const REQUIRES = {$requires};
  // signature => [tag, needs verified fixtures (0/1), vars needing a fresh ownership marker, kind]
  const REGISTRY = {$registry};
  // fnv(request name) => [chain, starts the chain (0/1)]
  const CHAINS = {$chains};
  const OWN_TTL_MS = {$ownTtl};
  const FX_TTL_MS = {$fxTtl};

  // <signature>
  const fnv = (s) => {
    const b = unescape(encodeURIComponent(s));
    let h = 0x811c9dc5;
    for (let i = 0; i < b.length; i++) { h ^= b.charCodeAt(i); h = Math.imul(h, 0x01000193) >>> 0; }
    return ('0000000' + h.toString(16)).slice(-8);
  };
  const signature = (r) => {
    const path = (r.url.path || []).join('/');
    const query = r.url.query ? r.url.query.all().map((q) => q.key + '=' + (q.value == null ? '' : q.value)).join('&') : '';
    const b = r.body;
    let body = '';
    if (b && b.mode === 'raw') { body = b.raw || ''; }
    else if (b && b.mode === 'formdata') { body = b.formdata.all().map((p) => p.key + '=' + (p.type === 'file' ? '@' + p.src : (p.value == null ? '' : p.value))).join('&'); }
    let auth = 'inherit';
    if (r.auth && r.auth.type) {
      auth = r.auth.type;
      if (r.auth.type === 'bearer') { let t = '?'; try { t = String(r.auth.parameters().get('token')); } catch (e) { t = '?'; } auth += ':' + t; }
    }
    return fnv(String(r.method).toUpperCase() + ' ' + path + '?' + query + '|' + body + '|' + auth);
  };
  // </signature>

  const env = pm.environment;
  const name = pm.info.requestName || '';
  const method = String(pm.request.method || 'GET').toUpperCase();
  const rawUrl = pm.request.url.toString();
  const path = (pm.request.url.path || []).join('/');
  const flag = (k) => String(env.get(k) || '').trim().toLowerCase() === 'true';
  const canSkip = !!(pm.execution && typeof pm.execution.skipRequest === 'function');

  let sig = null;
  try { sig = signature(pm.request); } catch (e) { sig = null; }
  const reg = sig && Object.prototype.hasOwnProperty.call(REGISTRY, sig) ? REGISTRY[sig] : null;
  const chainEntry = CHAINS[fnv(name)] || null;
  const chain = chainEntry ? chainEntry[0] : null;
  if (reg && reg[3] === 'v') { pm.collectionVariables.unset('fx_verified'); }
  if (chainEntry && chainEntry[1]) { pm.collectionVariables.set('chain_' + chain, 'ok'); }

  const PENDING_HOST = 'http://ownership-check-pending.invalid';
  const block = (why) => {
    pm.variables.set('base_url', PENDING_HOST);
    pm.variables.set('__guard_blocked', '1');
    pm.variables.set('__guard_reason', why);
    if (chain) { pm.collectionVariables.set('chain_' + chain, 'broken'); }
    console.warn('[SAFETY GUARD] skipped "' + name + '" :: ' + why);
    if (canSkip) {
      pm.execution.skipRequest();
      return;
    }
    // Unsupported client: neutralise the request, then abort the script (fail closed).
    try { pm.request.url.update('http://blocked-by-safety-guard.invalid/'); pm.request.headers.remove('Authorization'); } catch (e) { /* abort below */ }
    throw new Error('[SAFETY GUARD] ' + why);
  };

  const base = String(env.get('base_url') || '');
  const nameTag = (name.match(/^\[([A-Z-]+)\]\s/) || [])[1] || null;
  const tag = reg ? reg[0] : nameTag;
  const fxValid = () => {
    const m = String(pm.collectionVariables.get('fx_verified') || '').split('|');
    const prefix = pm.collectionVariables.get('fx_prefix') || '';
    return m.length === 4 && prefix.length >= 13 && m[0] === prefix && m[1] === base && m[2] === env.name && Date.now() - Number(m[3]) <= FX_TTL_MS;
  };
  const ownValid = (v) => {
    const m = String(pm.collectionVariables.get('own_' + v) || '').split('|');
    return m.length === 5 && m[0] !== '' && m[0] === String(pm.variables.get(v) || '') && m[1] === (pm.collectionVariables.get('fx_prefix') || '')
      && m[2] === base && m[3] === env.name && Date.now() - Number(m[4]) <= OWN_TTL_MS;
  };

  let reason = null;
  if (!canSkip) {
    reason = 'this client lacks pm.execution.skipRequest() — every request is refused (fail closed); use a supported Postman / Newman version';
  } else if (!env || !env.name) {
    reason = 'no active environment — select the MR Ashraf environment (flags and base_url are read from it only)';
  } else if (!/^https?:\/\/[^\s\/]+/i.test(base)) {
    reason = 'base_url is not set in the active environment';
  } else if (!reg && method !== 'GET') {
    reason = method + ' request not generated by build.php (edited or hand-made) — fail closed';
  } else if (!reg && nameTag) {
    reason = 'tagged request was edited after generation (unknown signature) — fail closed';
  } else if (reg && nameTag !== reg[0]) {
    reason = 'name tag [' + nameTag + '] does not match the generated classification [' + reg[0] + ']';
  } else if (tag && !Object.prototype.hasOwnProperty.call(REQUIRES, tag)) {
    reason = 'unknown safety tag [' + tag + ']';
  } else if (tag) {
    const missing = REQUIRES[tag].filter((f) => !flag(f));
    if (missing.length) { reason = 'opt-in required in the active environment: ' + missing.map((f) => f + '=true').join(' and '); }
  }

  // Route rules that apply whatever the name or tag: catalog generation is opt-in, fixtures only.
  if (!reason && (/\/catalog\/download$/.test(path) || (method === 'POST' && /\/catalog$/.test(path)))) {
    if (!flag('allow_fixture_writes') || !flag('allow_catalog_generation')) {
      reason = 'catalog generation route: needs allow_fixture_writes=true and allow_catalog_generation=true';
    } else if (path.indexOf('{{fx_supplier_id}}') === -1) {
      reason = 'catalog generation is allowed only on the fixture supplier ({{fx_supplier_id}})';
    } else if (!fxValid()) {
      reason = 'fixture ownership not verified for this run / environment';
    }
  }
  if (!reason && /\{\{fx_[a-z0-9_]+\}\}/.test(rawUrl) && method !== 'GET' && !(reg && reg[1])) {
    reason = 'fixture write without a generated ownership classification — fail closed';
  }
  if (!reason && reg && reg[1] && !fxValid()) {
    reason = 'fixture ownership not verified for this run / environment — run the folder\'s "verify fixture ownership" request first';
  }
  if (!reason && reg && reg[2].length) {
    const stale = reg[2].filter((v) => !ownValid(v));
    if (stale.length) { reason = 'no fresh server-side ownership check for ' + stale.join(', ') + ' (run the verification request right before this one)'; }
  }
  if (!reason && chain && !(chainEntry && chainEntry[1]) && pm.collectionVariables.get('chain_' + chain) !== 'ok') {
    reason = 'an earlier step of chain "' + chain + '" failed or was skipped';
  }
  if (!reason) {
    // A URL taken from a response (links.next) must stay on the configured API.
    if (/^\{\{[a-z0-9_]+\}\}/.test(rawUrl) && rawUrl.indexOf('{{base_url}}') !== 0) {
      const resolved = pm.variables.replaceIn(rawUrl);
      if (resolved.indexOf(base + '/') !== 0) { reason = 'dynamic URL "' + resolved + '" is outside base_url'; }
    }
  }
  if (!reason) {
    const host = ((base.match(/^https?:\/\/(\[[^\]]+\]|[^\/:?#]+)/i) || [])[1] || '').toLowerCase();
    const isLocal = ['127.0.0.1', 'localhost', '[::1]'].indexOf(host) !== -1;
    const isPublicRead = path.indexOf('public/') === 0 && (!tag || tag === 'SAFE');
    if (!isLocal && !isPublicRead && !flag('allow_remote_admin')) {
      reason = 'remote host "' + host + '": only public read-only requests may run (allow_remote_admin is not authorized)';
    }
  }
  if (reason) {
    block(reason);
    return;
  }
  // Requests resolve {{base_url}} through this local value; the ownership check below may hold it
  // on an unresolvable host until the server confirmed every fixture the write touches.
  pm.variables.set('base_url', base);

  // <ownership>
  // Every fixture write (and catalog download) re-reads, right before it is sent, each fixture id
  // it references and requires this run's identity on the server: unique prefix, creation during
  // this run, expected relations; force-deleted ids must be absent (active AND trashed). Stale ids,
  // another database behind the same base_url or a hand-picked folder can therefore never write.
  if (reg && reg[1]) {
    const KIND = {
      fx_supplier_id: ['supplier'], fx_parent_id: ['parent'], fx_parent_b_id: ['parent'],
      fx_child_id: ['child'], fx_hidden_child_id: ['child'], fx_boundary_child_id: ['child'],
      fx_product_id: ['product'], fx_product2_id: ['product'], fx_faq_id: ['faq'],
      fx_image_primary_id: ['image', 'fx_product_id'], fx_image_secondary_id: ['image', 'fx_product_id'],
      fx_image_extra_id: ['image', 'fx_product_id'], fx_product2_image_id: ['image', 'fx_product2_id'],
      fx_gone_product_id: ['gone', 'admin/products/'], fx_gone_supplier_id: ['gone', 'admin/suppliers/'],
      fx_gone_category_id: ['gone', 'admin/categories/'], fx_gone_faq_id: ['gone-faq'],
    };
    const NOT_FIXTURES = ['fx_prefix', 'fx_governorate_id'];
    const ANCHORS = ['fx_parent_id', 'fx_supplier_id', 'fx_parent_b_id', 'fx_faq_id'];
    const b = pm.request.body;
    let bodyText = '';
    if (b && b.mode === 'raw') { bodyText = b.raw || ''; }
    else if (b && b.mode === 'formdata') { bodyText = b.formdata.all().map((p) => p.key + '=' + (p.type === 'file' ? '' : (p.value == null ? '' : p.value))).join('&'); }
    let vars = ((rawUrl + ' ' + bodyText).match(/\{\{fx_[a-z0-9_]+\}\}/g) || []).map((m) => m.slice(2, -2)).filter((v, i, a) => a.indexOf(v) === i && NOT_FIXTURES.indexOf(v) === -1);
    const unknown = vars.filter((v) => !KIND[v]);
    if (unknown.length) { block('no ownership rule for ' + unknown.join(', ') + ' — fail closed'); return; }
    if (!vars.some((v) => KIND[v][0] !== 'gone' && KIND[v][0] !== 'gone-faq')) {
      const anchor = ANCHORS.filter((v) => pm.collectionVariables.get(v))[0];
      if (anchor) { vars = vars.concat([anchor]); }
    }
    const P = pm.collectionVariables.get('fx_prefix') || '';
    const T0 = Number(pm.collectionVariables.get('fx_started_at')) || 0;
    if (!/^PM-[a-z0-9]{10}$/.test(P) || !T0) { block('no fixture run identity (start folder 10 in this run) — fail closed'); return; }
    const mine = (s) => typeof s === 'string' && s.indexOf(P) === 0;
    const recent = (iso) => !!iso && Date.parse(iso) >= T0 - 600000 && Date.parse(iso) <= Date.now() + 600000;
    const idOf = (v) => String(pm.collectionVariables.get(v) || '');
    const C = {
      supplier: (d) => mine(d.name) && mine(d.manager) && recent(d.created_at),
      parent: (d) => mine(d.name) && recent(d.created_at) && !d.parent,
      child: (d, nestedUnder) => mine(d.name) && recent(d.created_at) && (nestedUnder ? nestedUnder === idOf('fx_parent_id') : (!!d.parent && String(d.parent.id) === idOf('fx_parent_id'))),
      // Trashed products may come back without their (also trashed) supplier: then the unique prefix decides.
      product: (d) => mine(d.name) && (!d.supplier || (String(d.supplier.id) === idOf('fx_supplier_id') && mine(d.supplier.name))),
      faq: (d) => mine(d.question) && d.is_visible === false,
    };
    const H = { Accept: 'application/json', Authorization: 'Bearer ' + String(env.get('access_token') || '') };
    const get = (path, cb) => pm.sendRequest({ url: base + '/' + path, method: 'GET', header: H }, (err, res) => {
      let j = null;
      try { j = res.json(); } catch (e) { j = null; }
      cb(err || !res ? 0 : res.code, j);
    });
    const inTrash = (list, id, extra, cb) => get(list + '?search=' + encodeURIComponent(P) + '&paginate=0&limit=16' + extra, (code, j) => {
      let hit = null;
      (code === 200 && j && Array.isArray(j.data) ? j.data : []).forEach((x) => {
        if (String(x.id) === id) { hit = { d: x, under: null }; }
        (x.children || []).forEach((c) => { if (!hit && String(c.id) === id) { hit = { d: c, under: String(x.id) }; } });
      });
      cb(hit);
    });
    const check = (v, done) => {
      const id = idOf(v);
      const k = KIND[v];
      if (!id) { done(false); return; }
      if (k[0] === 'gone') { get(k[1] + id + '/delete-impact', (code) => done(code === 404)); return; }
      if (k[0] === 'gone-faq') { get('admin/platform/faqs/' + id, (code) => done(code === 404)); return; }
      if (k[0] === 'supplier') {
        get('admin/suppliers/' + id, (code, j) => code === 200 ? done(C.supplier(j.data)) : code === 404 ? inTrash('admin/suppliers/trashed', id, '', (h) => done(!!h && C.supplier(h.d))) : done(false));
        return;
      }
      if (k[0] === 'parent' || k[0] === 'child') {
        get('admin/categories/' + id + '?includes[]=parent', (code, j) => code === 200 ? done(C[k[0]](j.data)) : code === 404
          ? inTrash('admin/categories/trashed', id, '', (h) => done(!!h && (k[0] === 'parent' ? (h.under === null && mine(h.d.name) && recent(h.d.created_at)) : C.child(h.d, h.under))))
          : done(false));
        return;
      }
      if (k[0] === 'product') {
        get('admin/products/' + id + '?includes[]=supplier', (code, j) => code === 200 ? done(C.product(j.data)) : code === 404 ? inTrash('admin/products/trashed', id, '&includes[]=supplier', (h) => done(!!h && C.product(h.d))) : done(false));
        return;
      }
      if (k[0] === 'faq') { get('admin/platform/faqs/' + id, (code, j) => done(code === 200 && C.faq(j.data))); return; }
      if (k[0] === 'image') {
        const owner = idOf(k[1]);
        get('admin/products/' + owner + '?includes[]=supplier&includes[]=images', (code, j) => done(code === 200 && C.product(j.data) && (j.data.images || []).some((i) => String(i.id) === id)));
        return;
      }
      done(false);
    };
    pm.variables.set('base_url', PENDING_HOST);
    pm.variables.set('__guard_blocked', '1');
    pm.variables.set('__guard_reason', 'server-side fixture ownership check did not complete');
    const failed = [];
    const step = (i) => {
      if (i < vars.length) { check(vars[i], (ok) => { if (!ok) { failed.push(vars[i]); } step(i + 1); }); return; }
      if (failed.length === 0) {
        pm.variables.set('base_url', base);
        pm.variables.set('__guard_blocked', '0');
        pm.variables.set('__guard_reason', '');
        return;
      }
      const why = 'server-side ownership not confirmed for ' + failed.join(', ') + ' — not this run\'s fixture on this database (fail closed)';
      pm.variables.set('__guard_reason', why);
      if (chain) { pm.collectionVariables.set('chain_' + chain, 'broken'); }
      console.warn('[SAFETY GUARD] skipped "' + name + '" :: ' + why);
      try { pm.execution.skipRequest(); } catch (e) { /* the request stays on the .invalid host */ }
    };
    step(0);
  }
  // </ownership>

  if (!pm.collectionVariables.get('run_id')) {
    pm.collectionVariables.set('run_id', Date.now().toString(36).slice(-6));
  }

  // Boundary strings from GET /admin/validation-limits (config defaults until it ran).
  const prefix = pm.collectionVariables.get('fx_prefix') || 'PM';
  const lim = (k, d) => { const n = parseInt(pm.collectionVariables.get('lim_' + k), 10); return n > 0 ? n : d; };
  const fill = (n, ch) => { const s = (prefix + ' ').slice(0, n); return s + ch.repeat(Math.max(0, n - s.length)); };
  [['category_name', 20], ['product_name', 50], ['supplier_name', 50], ['product_description', 180],
   ['supplier_description', 180], ['spec', 40], ['hero_title', 30], ['hero_description', 70]].forEach(([k, d]) => {
    const n = lim(k, d);
    pm.variables.set('str_' + k + '_max', fill(n, 'ب'));
    pm.variables.set('str_' + k + '_over', fill(n + 1, 'ب'));
  });
  const phoneMax = lim('phone', 20);
  pm.variables.set('str_phone_max', '+' + '1'.repeat(phoneMax - 1));
  pm.variables.set('str_phone_over', '+' + '1'.repeat(phoneMax));
  pm.variables.set('str_search_max', 'ب'.repeat(100));
  pm.variables.set('str_search_over', 'ب'.repeat(101));

  // Public read budget (120/min per IP): pace public requests; catalog routes have their own limits.
  const delay = parseInt(env.get('public_delay_ms'), 10) || 0;
  if (delay > 0 && path.indexOf('public/') === 0 && path.indexOf('/catalog') === -1) {
    setTimeout(function () {}, delay);
  }
})();
JS;

    return explode("\n", $js);
}

function collection_test(): array
{
    $js = <<<'JS'
// Generic contract checks for every executed request (skipped requests have no response).
if (pm.variables.get('__guard_blocked') !== '1') {
  const ct = String(pm.response.headers.get('Content-Type') || '');
  pm.test('[security] no 5xx response', () => pm.expect(pm.response.code).to.be.below(500));
  pm.test('[security] no stack trace / SQL / path leak', () => {
    pm.expect(pm.response.text()).to.not.match(/Stack trace|SQLSTATE|vendor[\\\/]laravel|#\d+ [A-Z]:\\|\/vendor\//);
  });
  if (ct.indexOf('application/json') !== -1) {
    let body = null;
    try { body = pm.response.json(); } catch (e) { body = null; }
    pm.test('[envelope] JSON object body', () => pm.expect(body).to.be.an('object'));
    if (body) {
      const isCatalogState = /\/catalog(\/download)?(\?|$)/.test(pm.request.url.getPath()) && body.data && typeof body.data === 'object' && 'state' in body.data;
      if (isCatalogState) {
        // Catalog contract (SupplierCatalogController::stateResponse): the state is always a success envelope, also on 202 / 409.
        pm.test('[envelope] catalog state: success true with a known state', () => { pm.expect(body.success).to.eql(true); pm.expect(['ready', 'queued', 'generating', 'delayed', 'failed', 'unavailable', 'not_requested']).to.include(body.data.state); });
      } else {
        pm.test('[envelope] success matches HTTP status', () => pm.expect(body.success).to.eql(pm.response.code < 400));
      }
      pm.test('[envelope] message is a string', () => pm.expect(body.message).to.be.a('string'));
      if (body.success === false) {
        pm.test('[envelope] errors present (object or empty list)', () => pm.expect(body.errors !== undefined && body.errors !== null && typeof body.errors === 'object').to.be.true);
      } else {
        pm.test('[envelope] data present', () => pm.expect(body).to.have.property('data'));
      }
    }
  } else if (pm.response.code !== 200 || ct.indexOf('application/pdf') === -1) {
    pm.test('[envelope] JSON content type (only a 200 catalog download is a PDF)', () => pm.expect(ct).to.include('application/json'));
  }
}
JS;

    return explode("\n", $js);
}

/* ---------------------------------------------------------------- ownership verification */

/**
 * JS shared by the ownership checks. A fixture is "ours" only when the SERVER returns it with
 * the run's unique prefix (PM- + 10 random characters, generated when folder 10 starts), created
 * during this run (categories / suppliers: created_at), and attached to the run's other verified
 * fixtures (Child → Parent A, products → the fixture supplier). Anything else fails closed.
 */
function ownership_js(): string
{
    return <<<'JS'
const __P = pm.collectionVariables.get('fx_prefix') || '';
const __T0 = Number(pm.collectionVariables.get('fx_started_at')) || 0;
const __mine = (s) => typeof s === 'string' && __P.length >= 13 && s.indexOf(__P) === 0;
const __recent = (iso) => !!iso && __T0 > 0 && Date.parse(iso) >= __T0 - 600000 && Date.parse(iso) <= Date.now() + 600000;
const __id = (v) => String(pm.collectionVariables.get(v) || '');
const __checks = {
  supplier: (d) => __mine(d.name) && __mine(d.manager) && __recent(d.created_at),
  parent: (d) => __mine(d.name) && __recent(d.created_at) && !d.parent,
  child: (d) => __mine(d.name) && __recent(d.created_at) && !!d.parent && String(d.parent.id) === __id('fx_parent_id'),
  product: (d) => __mine(d.name) && !!d.supplier && String(d.supplier.id) === __id('fx_supplier_id') && __mine(d.supplier.name),
  faq: (d) => __mine(d.question) && d.is_visible === false,
};
const __marker = (v) => [__id(v), __P, pm.environment.get('base_url'), pm.environment.name, Date.now()].join('|');
JS;
}

/** Folder-level verification: the supplier (this request) plus every other live fixture. */
function verify_fixtures_tests(): array
{
    $js = ownership_js().<<<'JS'

const __others = [
  ['fx_parent_id', 'parent', 'admin/categories/', '?includes[]=parent'],
  ['fx_parent_b_id', 'parent', 'admin/categories/', '?includes[]=parent'],
  ['fx_child_id', 'child', 'admin/categories/', '?includes[]=parent'],
  ['fx_hidden_child_id', 'child', 'admin/categories/', '?includes[]=parent'],
  ['fx_boundary_child_id', 'child', 'admin/categories/', '?includes[]=parent'],
  ['fx_product_id', 'product', 'admin/products/', '?includes[]=supplier'],
  ['fx_product2_id', 'product', 'admin/products/', '?includes[]=supplier'],
  ['fx_faq_id', 'faq', 'admin/platform/faqs/', ''],
].filter((c) => __id(c[0]) !== '');
let __failed = (j && j.data && __checks.supplier(j.data)) ? 0 : 1;
pm.test('fixture supplier identity verified on the server', () => pm.expect(__failed).to.eql(0));
const __next = (i) => {
  if (i >= __others.length) {
    if (__failed === 0) {
      pm.collectionVariables.set('fx_verified', [__P, pm.environment.get('base_url'), pm.environment.name, Date.now()].join('|'));
    }
    pm.test('every fixture verified → fixture writes enabled for ' + Math.round(__FX_TTL / 60000) + ' min', () => pm.expect(__failed).to.eql(0));
    return;
  }
  const [v, kind, prefixPath, query] = __others[i];
  pm.sendRequest({ url: pm.environment.get('base_url') + '/' + prefixPath + __id(v) + query, method: 'GET',
    header: { Accept: 'application/json', Authorization: 'Bearer ' + pm.environment.get('access_token') } }, (err, res) => {
    let d = null;
    try { d = res.json().data; } catch (e) { d = null; }
    const good = !err && res.code === 200 && !!d && __checks[kind](d);
    if (!good) { __failed++; }
    pm.test('fixture ' + v + ' identity verified on the server', () => pm.expect(good).to.be.true);
    __next(i + 1);
  });
};
__next(0);
JS;
    $js = str_replace('__FX_TTL', (string) (FIXTURE_TTL_MINUTES * 60 * 1000), $js);

    return explode("\n", $js);
}

/** Per-record check right before a destructive request: sets own_<var> (and own_<image var>). */
function verify_owner_tests(string $kind, string $var, array $imageVars = []): array
{
    $images = json_encode($imageVars);
    $js = ownership_js().<<<JS

const __good = !!(j && j.data) && __checks['$kind'](j.data);
pm.test('server identity of $var matches this run (unique prefix, creation, relations)', () => pm.expect(__good).to.be.true);
pm.collectionVariables.unset('own_$var');
$images.forEach((v) => pm.collectionVariables.unset('own_' + v));
if (__good) {
  pm.collectionVariables.set('own_$var', __marker('$var'));
  $images.forEach((v) => {
    const owned = (j.data.images || []).some((i) => String(i.id) === __id(v));
    pm.test('image ' + v + ' belongs to this fixture product', () => pm.expect(owned).to.be.true);
    if (owned) { pm.collectionVariables.set('own_' + v, __marker(v)); }
  });
}
JS;

    return explode("\n", $js);
}
