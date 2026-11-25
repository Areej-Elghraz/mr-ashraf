<?php

declare(strict_types=1);

/*
 * Small builder for the MR Ashraf Postman Collection v2.1 (see build.php).
 *
 * A request is described by an array:
 *   route   'GET public/products/{product}'  the Laravel route it covers (route:list form, no api/v1)
 *   title   scenario text                    -> name "[TAG] METHOD /path — title → status"
 *   tag     safety tag (see SAFETY_TAGS)     required for every non-GET request (fail closed)
 *   method, path                             path relative to {{base_url}}, may hold {{vars}}
 *   query   [[key, value], ...]
 *   json    array body (string values "@raw:{{var}}" are emitted unquoted)
 *   form    [[key, value] | [key, '@file:fixtures/x.png'], ...]
 *   auth    'public' | 'access' (inherit) | 'refresh' | 'none' | 'bad' | 'var:<name>'
 *   status  int | int[]
 *   tests   JS lines (body available as `j`)
 *   pre     JS lines (run after the dependency check)
 *   needs   extra runtime variables that must be non-empty
 *   desc    markdown description
 */

const SCHEMA_URL = 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json';

/** Safety tag => environment flags that must all be "true" (mirrored in the collection guard). */
const SAFETY_TAGS = [
    'SETUP' => [],
    'SAFE' => [],
    'FIXTURE' => ['allow_fixture_writes'],
    'CLEANUP' => ['allow_fixture_writes'],
    'DESTRUCTIVE' => ['allow_fixture_writes', 'allow_destructive'],
    'NOTIFY' => ['allow_fixture_writes', 'allow_notification_events'],
    'CATALOG-GEN' => ['allow_fixture_writes', 'allow_catalog_generation'],
    'MANUAL-UPLOAD' => ['allow_fixture_writes', 'allow_manual_uploads'],
    'PLATFORM' => ['allow_platform_writes'],
    'PLATFORM-IMAGE' => ['allow_platform_writes', 'allow_platform_image_writes'],
    'OTP' => ['allow_otp_flows'],
    'SESSION' => ['allow_session_rotation'],
    'RATE-LIMIT' => ['allow_rate_limit_tests'],
    // Never enabled: the flag exists in no environment. The canary proves the guard is enforced.
    'CANARY' => ['allow_guard_canary'],
];

/** Variables that are always resolvable (set by the collection guard or constant). */
const ALWAYS_SET = ['base_url', 'missing_id', 'crafted_cursor', 'run_id'];

function uuid(string $seed): string
{
    $h = md5('mr-ashraf-postman:'.$seed);

    return sprintf('%s-%s-4%s-a%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 13, 3), substr($h, 17, 3), substr($h, 20, 12));
}

function js(mixed $s): string
{
    return json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function folder(string $name, string $desc, array $items, ?array $auth = null): array
{
    $f = ['name' => $name, 'description' => $desc, 'item' => $items];
    if ($auth !== null) {
        $f['auth'] = $auth;
    }

    return $f;
}

/* ---------------------------------------------------------------- test helpers */

function t_status(int|array $s): string
{
    if (is_int($s)) {
        return "pm.test('HTTP $s', () => pm.response.to.have.status($s));";
    }
    $list = implode(', ', $s);

    return "pm.test('HTTP one of [$list]', () => pm.expect([$list]).to.include(pm.response.code));";
}

function t_errors(array $keys): string
{
    $label = implode(', ', $keys);
    $arr = js($keys);

    return "pm.test('errors has key(s): ".addslashes($label)."', () => { pm.expect(j && j.errors, 'errors').to.be.an('object'); $arr.forEach((k) => pm.expect(j.errors, k).to.have.property(k)); });";
}

function t_no_errors(array $keys): string
{
    $arr = js($keys);

    return "pm.test('errors has none of: ".addslashes(implode(', ', $keys))."', () => { $arr.forEach((k) => pm.expect(j.errors || {}, k).to.not.have.property(k)); });";
}

function t_invalid_cursor(): string
{
    return "pm.test('errors.code = INVALID_CURSOR with errors.cursor', () => { pm.expect(j.errors.code).to.eql('INVALID_CURSOR'); pm.expect(j.errors.cursor).to.be.an('array').that.is.not.empty; });";
}

function t_msg(string $m): string
{
    return 'pm.test('.js('message = '.$m).', () => pm.expect(j.message).to.eql('.js($m).'));';
}

/**
 * Collection envelope: data array, meta.count = data.length, meta.total_count number.
 * $cursor true => cursor meta + links; false => paginate=0 shape (no links, no cursor keys).
 * $frt true/false => meta.featured_reference_time present/absent; null => not checked.
 */
/**
 * Product collections only (Public index / Supplier products / similar / supplier-other, Admin
 * index / trashed): meta.filterable_count is an integer in [0, total_count] and at least the number
 * of items on this page with a price > 0. Public items: `price` omitted unless > 0. Admin items:
 * `price` ALWAYS present with the stored value (null, 0 or a positive number).
 * Any other collection must not carry filterable_count. Decided by the request path at run time.
 */
function t_filterable_count(): string
{
    return <<<'JS'
pm.test('meta.filterable_count: product lists only (0 ≤ filterable ≤ total); price: Admin raw, Public omitted unless > 0', () => { const __path = pm.request.url.getPath(); const __admin = /\/admin\/products(\/trashed)?$/.test(__path); const __product = __admin || /\/(public\/products(\/[^\/]+\/(similar-products|supplier-other-products))?|public\/suppliers\/[^\/]+\/products)$/.test(__path); if (!__product) { pm.expect(j.meta).to.not.have.property('filterable_count'); return; } pm.expect(Number.isInteger(j.meta.filterable_count), 'filterable_count is an integer').to.be.true; pm.expect(j.meta.filterable_count).to.be.within(0, j.meta.total_count); pm.expect(j.data.filter((p) => typeof p.price === 'number' && p.price > 0).length).to.be.at.most(j.meta.filterable_count); j.data.forEach((p) => { if (__admin) { pm.expect(p, 'admin product ' + p.id).to.have.property('price'); pm.expect(p.price === null || (typeof p.price === 'number' && p.price >= 0), 'admin price null / 0 / positive: ' + p.price).to.be.true; } else if ('price' in p) { pm.expect(p.price, 'public product ' + p.id).to.be.above(0); } }); });
JS;
}

/** meta.total_count and meta.filterable_count equal the values saved by an earlier request (same filters). */
function t_same_counts(string $totalVar, string $filterableVar, string $label): string
{
    return "pm.test('$label: total_count and filterable_count unchanged', () => { pm.expect(String(j.meta.total_count)).to.eql(pm.variables.get('$totalVar')); pm.expect(String(j.meta.filterable_count)).to.eql(pm.variables.get('$filterableVar')); });";
}

function t_collection(?bool $cursor = true, ?bool $frt = null, ?int $maxCount = null): array
{
    $l = [
        "pm.test('data is an array', () => pm.expect(j.data).to.be.an('array'));",
        "pm.test('meta.count = data.length, meta.total_count is a number', () => { pm.expect(j.meta.count).to.eql(j.data.length); pm.expect(j.meta.total_count).to.be.a('number'); pm.expect(j.meta.total_count).to.be.at.least(j.meta.count); });",
        t_filterable_count(),
    ];
    if ($cursor === true) {
        $l[] = "pm.test('cursor meta + top-level links', () => { pm.expect(j.meta).to.include.keys('next_cursor', 'prev_cursor', 'per_page'); pm.expect(j.links).to.be.an('object').that.includes.keys('next', 'prev'); });";
    } elseif ($cursor === false) {
        $l[] = "pm.test('paginate=0 shape: no links, no cursor keys', () => { pm.expect(j).to.not.have.property('links'); pm.expect(j.meta).to.not.have.any.keys('next_cursor', 'prev_cursor'); });";
    }
    if ($frt === true) {
        $l[] = "pm.test('meta.featured_reference_time is an integer', () => pm.expect(Number.isInteger(j.meta.featured_reference_time)).to.be.true);";
    } elseif ($frt === false) {
        $l[] = "pm.test('no meta.featured_reference_time', () => pm.expect(j.meta).to.not.have.property('featured_reference_time'));";
    }
    if ($maxCount !== null) {
        $l[] = "pm.test('at most $maxCount item(s)', () => pm.expect(j.data.length).to.be.at.most($maxCount));";
    }

    return $l;
}

function t_no_fk(): string
{
    return "pm.test('no raw FK fields (supplier_id / category_id / parent_id)', () => { const walk = (v) => { if (Array.isArray(v)) { v.forEach(walk); return; } if (v && typeof v === 'object') { ['supplier_id', 'category_id', 'parent_id'].forEach((k) => pm.expect(v, k).to.not.have.property(k)); Object.values(v).forEach(walk); } }; walk(j.data); });";
}

function t_keys(string $expr, array $keys, string $label = 'data'): string
{
    return "pm.test('$label has keys: ".implode(', ', $keys)."', () => pm.expect($expr).to.include.all.keys(".implode(', ', array_map('js', $keys)).'));';
}

function t_lacks(string $expr, array $keys, string $label = 'data'): string
{
    return "pm.test('$label has none of: ".implode(', ', $keys)."', () => pm.expect($expr).to.not.have.any.keys(".implode(', ', array_map('js', $keys)).'));';
}

function t(string $label, string $assertion): string
{
    return 'pm.test('.js($label).', () => { '.$assertion.' });';
}

function t_header(string $header, string $contains): string
{
    return 'pm.test('.js("header $header contains \"$contains\"").', () => pm.expect(String(pm.response.headers.get('.js($header).') || \'\')).to.include('.js($contains).'));';
}

function t_has_header(string $header): string
{
    return 'pm.test('.js("header $header present").', () => pm.expect(pm.response.headers.has('.js($header).')).to.be.true);';
}

function t_no_header(string $header): string
{
    return 'pm.test('.js("no $header header").', () => pm.expect(pm.response.headers.has('.js($header).')).to.be.false);';
}

function save(string $var, string $expr): string
{
    return "(function () { let v; try { v = $expr; } catch (e) { v = undefined; } if (v !== undefined && v !== null && v !== '') { pm.collectionVariables.set('$var', String(v)); } else { pm.collectionVariables.unset('$var'); } })();";
}

function save_env(string $var, string $expr): string
{
    return "(function () { let v; try { v = $expr; } catch (e) { v = undefined; } if (v) { pm.environment.set('$var', String(v)); } })();";
}

function t_ids_include(string $var, bool $include = true, string $arrExpr = 'j.data'): string
{
    $not = $include ? '' : '.not';
    $word = $include ? 'contains' : 'does not contain';

    return "pm.test('data $word id {{".$var."}}', () => pm.expect(($arrExpr).map((x) => String(x.id)))$not.to.include(String(pm.variables.get('$var'))));";
}

/* ---------------------------------------------------------------- request builder */

const MSG_401 = 'يجب تسجيل الدخول أولاً.';
const MSG_403 = 'ليس لديك صلاحية لتنفيذ هذا الإجراء.';
const MSG_404 = 'غير موجود.';
const MSG_405 = 'طريقة الطلب غير مسموح بها لهذا المسار.';
const MSG_422 = 'البيانات المدخلة غير صحيحة.';
const MSG_CATEGORY_UNAVAILABLE = 'القسم غير متاح.';
const MSG_SUPPLIER_UNAVAILABLE = 'المورد غير متاح.';
const MSG_OTP_INVALID = 'رمز التحقق غير صحيح أو منتهي الصلاحية.';

/** Seconds an ownership marker (own_<var>) stays valid for the destructive request after it. */
const OWNER_TTL_SECONDS = 120;

/** Minutes the folder-level fixture verification (fx_verified) stays valid. */
const FIXTURE_TTL_MINUTES = 30;

final class Collector
{
    /** @var array<int, array{route: string, name: string, tag: ?string}> */
    public static array $index = [];

    /** @var array<string, array{0: ?string, 1: int, 2: array<int, string>, 3: string}> signature => [tag, fx, own vars, kind] */
    public static array $registry = [];

    /** @var array<string, array{0: string, 1: int}> fnv(name) => [chain, start] */
    public static array $chains = [];

    /** @var array<string, true> runtime variable names written by generated scripts with a dynamic name */
    public static array $dynamicVars = [];

    public static ?string $currentChain = null;

    public static bool $chainStarted = false;
}

/** FNV-1a 32-bit over the UTF-8 bytes — identical to fnv() in the collection guard. */
function fnv(string $s): string
{
    $h = 0x811C9DC5;
    $len = strlen($s);
    for ($i = 0; $i < $len; $i++) {
        $h ^= ord($s[$i]);
        $h = ($h * 0x01000193) & 0xFFFFFFFF;
    }

    return sprintf('%08x', $h);
}

/**
 * Request identity used by the guard: method, path segments, query, body and auth exactly as
 * they appear in the collection (variables unresolved). Renaming a request does not change it;
 * editing its method, URL, body or auth does (the guard then treats it as unknown).
 */
function request_signature(string $method, array $pathSegments, array $query, string $body, string $auth): string
{
    $q = implode('&', array_map(fn ($p) => $p[0].'='.$p[1], $query));

    return fnv($method.' '.implode('/', $pathSegments).'?'.$q.'|'.$body.'|'.$auth);
}

function req(array $o): array
{
    $method = strtoupper($o['method']);
    $tag = $o['tag'] ?? null;
    if ($tag !== null && ! array_key_exists($tag, SAFETY_TAGS)) {
        throw new RuntimeException("Unknown tag $tag");
    }
    if ($tag === null && $method !== 'GET') {
        throw new RuntimeException("Untagged $method request: {$o['title']}");
    }
    $status = $o['status'];
    $statusLabel = $o['status_label'] ?? (is_array($status) ? implode('/', $status) : (string) $status);
    $path = ltrim($o['path'], '/');
    $displayPath = '/'.$path;
    $name = ($tag ? "[$tag] " : '')."$method $displayPath — {$o['title']} → $statusLabel";
    $chain = $o['chain'] ?? Collector::$currentChain;
    $chainStart = $chain !== null && Collector::$currentChain === $chain && ! Collector::$chainStarted;
    if ($chainStart) {
        Collector::$chainStarted = true;
    }

    // URL
    $query = [];
    $rawQuery = [];
    $queryPairs = [];
    foreach ($o['query'] ?? [] as [$k, $v]) {
        $query[] = ['key' => $k, 'value' => (string) $v];
        $rawQuery[] = $k.'='.$v;
        $queryPairs[] = [$k, (string) $v];
    }
    $isFullUrl = ($o['full_url'] ?? false) === true;
    if ($isFullUrl) {
        $url = ['raw' => $path];
        $segments = null;
    } else {
        $segments = explode('/', explode('?', $path)[0]);
        $url = [
            'raw' => '{{base_url}}/'.$path.($rawQuery ? '?'.implode('&', $rawQuery) : ''),
            'host' => ['{{base_url}}'],
            'path' => $segments,
        ];
        if ($query) {
            $url['query'] = $query;
        }
    }

    $headers = [['key' => 'Accept', 'value' => 'application/json']];
    $request = ['method' => $method, 'header' => &$headers, 'url' => $url];

    $bodyText = '';
    $signatureBody = '';
    if (isset($o['json'])) {
        $raw = json_encode($o['json'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $raw = preg_replace('/"@raw:(\{\{[a-z0-9_]+\}\})"/', '$1', $raw);
        $headers[] = ['key' => 'Content-Type', 'value' => 'application/json'];
        $request['body'] = ['mode' => 'raw', 'raw' => $raw, 'options' => ['raw' => ['language' => 'json']]];
        $bodyText = $signatureBody = $raw;
    } elseif (isset($o['raw_json'])) {
        $headers[] = ['key' => 'Content-Type', 'value' => 'application/json'];
        $request['body'] = ['mode' => 'raw', 'raw' => $o['raw_json'], 'options' => ['raw' => ['language' => 'json']]];
        $bodyText = $signatureBody = $o['raw_json'];
    } elseif (isset($o['form'])) {
        $fd = [];
        $parts = [];
        foreach ($o['form'] as [$k, $v]) {
            if (is_string($v) && str_starts_with($v, '@file:')) {
                $fd[] = ['key' => $k, 'type' => 'file', 'src' => substr($v, 6)];
                $parts[] = $k.'=@'.substr($v, 6);
            } else {
                $fd[] = ['key' => $k, 'value' => (string) $v, 'type' => 'text'];
                $parts[] = $k.'='.$v;
                $bodyText .= ' '.$v;
            }
        }
        $request['body'] = ['mode' => 'formdata', 'formdata' => $fd];
        $signatureBody = implode('&', $parts);
    }

    // Auth
    $auth = $o['auth'] ?? 'access';
    $bearer = fn (string $token) => ['type' => 'bearer', 'bearer' => [['key' => 'token', 'value' => $token, 'type' => 'string']]];
    $needsAccess = false;
    switch (true) {
        case $auth === 'public' || $auth === 'none':
            $request['auth'] = ['type' => 'noauth'];
            $signatureAuth = 'noauth';
            break;
        case $auth === 'access':
            $needsAccess = true; // inherits the collection bearer {{access_token}}
            $signatureAuth = 'inherit';
            break;
        case $auth === 'refresh':
            $request['auth'] = $bearer('{{refresh_token}}');
            $signatureAuth = 'bearer:{{refresh_token}}';
            break;
        case $auth === 'bad':
            $request['auth'] = $bearer('0|not-a-real-token-postman-placeholder');
            $signatureAuth = 'bearer:0|not-a-real-token-postman-placeholder';
            break;
        case str_starts_with($auth, 'var:'):
            $request['auth'] = $bearer('{{'.substr($auth, 4).'}}');
            $signatureAuth = 'bearer:{{'.substr($auth, 4).'}}';
            break;
        default:
            throw new RuntimeException("Unknown auth $auth");
    }
    unset($headers);

    // Runtime dependencies: every {{var}} in the URL / body except the always-set ones and the
    // per-request strings, plus the token this request authenticates with.
    preg_match_all('/\{\{([a-zA-Z0-9_]+)\}\}/', json_encode($url).$bodyText, $m);
    $vars = array_values(array_unique($m[1]));
    $deps = array_values(array_filter($vars, fn ($v) => ! in_array($v, ALWAYS_SET, true)
        && ! str_starts_with($v, 'str_') && ! str_starts_with($v, 'dyn_') && ! str_starts_with($v, 'allow_')));
    if ($needsAccess) {
        $deps[] = 'access_token';
    }
    if ($auth === 'refresh') {
        $deps[] = 'refresh_token';
    }
    if (str_starts_with($auth, 'var:')) {
        $deps[] = substr($auth, 4);
    }
    $deps = array_values(array_unique(array_merge($deps, $o['needs'] ?? [])));

    // Safety classification by request identity (see the guard in scripts.php).
    $fxVars = array_values(array_filter($vars, fn ($v) => str_starts_with($v, 'fx_')));
    $fx = ($method !== 'GET' && $fxVars) || (($o['kind'] ?? '') === 'catalog-get' && $fxVars) ? 1 : 0;
    // DELETE on a live fixture needs a fresh server-side ownership check right before it.
    $own = $method === 'DELETE' ? array_values(array_filter($fxVars, fn ($v) => ! str_starts_with($v, 'fx_gone_') && $v !== 'fx_prefix')) : [];
    foreach ($own as $v) {
        Collector::$dynamicVars["own_$v"] = true;
    }
    $kind = ($o['kind'] ?? '') === 'verify' ? 'v' : '';
    if (! $isFullUrl) {
        $sig = request_signature($method, $segments, $queryPairs, $signatureBody, $signatureAuth);
        $entry = [$tag, $fx, $own, $kind];
        if (isset(Collector::$registry[$sig]) && Collector::$registry[$sig] !== $entry) {
            throw new RuntimeException("Signature $sig is shared by requests with different safety classes: $name");
        }
        Collector::$registry[$sig] = $entry;
    }
    if ($chain !== null) {
        $key = fnv($name);
        $entry = [$chain, $chainStart ? 1 : 0];
        if (isset(Collector::$chains[$key]) && Collector::$chains[$key] !== $entry) {
            throw new RuntimeException("Request name used in two chains: $name");
        }
        Collector::$chains[$key] = $entry;
        Collector::$dynamicVars["chain_$chain"] = true;
    }
    $breakChain = $chain !== null ? " pm.collectionVariables.set('chain_$chain', 'broken');" : '';

    $pre = [
        "const __skip = (why) => { pm.variables.set('__guard_blocked', '1'); pm.variables.set('__guard_reason', why);$breakChain console.warn('[SKIPPED] ' + pm.info.requestName + ' :: ' + why); pm.execution.skipRequest(); };",
    ];
    if ($deps) {
        $pre[] = "if (pm.variables.get('__guard_blocked') !== '1') { const __missing = ".js($deps).".filter((v) => !pm.variables.get(v)); if (__missing.length) { __skip('missing runtime variable(s): ' + __missing.join(', ') + ' — run the folder that sets them first'); } }";
    }
    if ($isFullUrl) {
        // A URL that is only a variable resolves to an empty URL in Newman: set it explicitly
        // (the guard has already checked that it starts with base_url).
        $pre[] = "if (pm.variables.get('__guard_blocked') !== '1') { pm.request.url.update(pm.variables.replaceIn(".js($path).')); }';
    }
    if (! empty($o['pre'])) {
        $pre[] = "if (pm.variables.get('__guard_blocked') !== '1') {";
        foreach ($o['pre'] as $line) {
            $pre[] = '  '.$line;
        }
        $pre[] = '}';
    }

    // Stable envelope messages from bootstrap/app.php, asserted unless the request asserts its own.
    $userTests = $o['tests'] ?? [];
    $hasMessage = (bool) array_filter($userTests, fn ($l) => str_contains($l, "'message = ") || str_contains($l, '"message = '));
    if (! $hasMessage && is_int($status)) {
        $auto = match (true) {
            $status === 401 => MSG_401,
            $status === 403 => MSG_403,
            $status === 405 => MSG_405,
            $status === 422 => MSG_422,
            $status === 404 && str_starts_with($path, 'admin/') => MSG_404,
            default => null,
        };
        if ($auto !== null) {
            $userTests[] = t_msg($auto);
        }
    }

    $expected = is_array($status) ? $status : [$status];
    $tests = [
        "if (pm.variables.get('__guard_blocked') === '1') { pm.test('SKIPPED by safety guard: ' + pm.variables.get('__guard_reason'), function () {}); } else {",
        '  const j = (() => { try { return pm.response.json(); } catch (e) { return null; } })();',
        '  '.t_status($status),
    ];
    if ($chain !== null) {
        $tests[] = '  if ('.js($expected).".indexOf(pm.response.code) === -1) { pm.collectionVariables.set('chain_$chain', 'broken'); }";
    }
    foreach ($userTests as $line) {
        $tests[] = '  '.$line;
    }
    $tests[] = '}';

    $flags = $tag ? SAFETY_TAGS[$tag] : [];
    $route = $o['route'];
    $descParts = ['**Route:** `'.preg_replace('/^(\S+) /', '$1 /api/v1/', $route).'`'];
    $descParts[] = '**Safety:** '.($tag ? "`[$tag]`".($flags ? ' — runs only when '.implode(' and ', array_map(fn ($f) => "`$f=true`", $flags)).' in the active environment' : ' — always allowed on a local base_url') : 'read-only GET — always allowed (public paths also on remote hosts)');
    if ($fx) {
        $descParts[] = '**Fixture ownership:** runs only after this run’s fixtures were verified on the server (`fx_verified`, '.FIXTURE_TTL_MINUTES.' min).';
    }
    if ($own) {
        $descParts[] = '**Fresh ownership check:** needs '.implode(', ', array_map(fn ($v) => "`own_$v`", $own)).' from the verification request just before it ('.OWNER_TTL_SECONDS.' s).';
    }
    if ($chain !== null) {
        $descParts[] = "**Chain:** `$chain` — skipped when an earlier step of the chain failed or was skipped.";
    }
    if ($deps) {
        $descParts[] = '**Needs:** '.implode(', ', array_map(fn ($d) => "`$d`", $deps)).' (skipped when empty)';
    }
    if (! empty($o['desc'])) {
        $descParts[] = $o['desc'];
    }
    $request['description'] = implode("\n\n", $descParts);

    Collector::$index[] = ['route' => $route, 'name' => $name, 'tag' => $tag];

    return [
        'name' => $name,
        'event' => [
            ['listen' => 'prerequest', 'script' => ['type' => 'text/javascript', 'exec' => $pre]],
            ['listen' => 'test', 'script' => ['type' => 'text/javascript', 'exec' => $tests]],
        ],
        'request' => $request,
        'response' => [],
    ];
}

/**
 * Builds the requests returned by $build as one dependency chain: the first request starts it,
 * every later one is skipped once a step failed or was skipped (no cascading false failures).
 */
function chain(string $name, callable $build): array
{
    Collector::$currentChain = $name;
    Collector::$chainStarted = false;
    try {
        return $build();
    } finally {
        Collector::$currentChain = null;
    }
}
