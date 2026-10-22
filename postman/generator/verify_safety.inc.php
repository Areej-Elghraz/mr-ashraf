<?php

declare(strict_types=1);

/*
 * Safety-model checks for verify.php (included at its end): the guard's request registry,
 * JS/PHP signature equivalence, fixture ownership placement, canary, catalog routes, chains,
 * default-run simulation and the deterministic rebuild.
 *
 * Expects from verify.php: $c, $json, $requests, $report, $root, $repo, $pre, $node.
 */

/* 9. Request registry: every request is classified by identity, consistent with its name */
$problems = [];
preg_match('/const REGISTRY = (\{.*?\});\n/', $pre, $m);
$registry = json_decode($m[1] ?? 'null', true);
preg_match('/const CHAINS = (\{.*?\});\n/', $pre, $m);
$chains = json_decode($m[1] ?? 'null', true);
if (! is_array($registry) || ! is_array($chains)) {
    $problems[] = 'REGISTRY / CHAINS not found in the collection guard';
    $registry = $chains = [];
}
$sigOf = function (array $req): ?string {
    if (! isset($req['url']['path'])) {
        return null; // full dynamic URL (links.next), not registered
    }
    $query = array_map(fn ($q) => [$q['key'], $q['value']], $req['url']['query'] ?? []);
    $body = '';
    if (($req['body']['mode'] ?? '') === 'raw') {
        $body = $req['body']['raw'];
    } elseif (($req['body']['mode'] ?? '') === 'formdata') {
        $body = implode('&', array_map(fn ($p) => $p['key'].'='.($p['type'] === 'file' ? '@'.$p['src'] : $p['value']), $req['body']['formdata']));
    }
    $auth = 'inherit';
    if (isset($req['auth'])) {
        $auth = $req['auth']['type'].($req['auth']['type'] === 'bearer' ? ':'.$req['auth']['bearer'][0]['value'] : '');
    }

    return request_signature($req['method'], $req['url']['path'], $query, $body, $auth);
};
$sigs = [];
foreach ($requests as $i => $r) {
    $req = $r['item']['request'];
    $sig = $sigOf($req);
    $sigs[$i] = $sig;
    $nameTag = preg_match('/^\[([A-Z-]+)\] /', $r['name'], $mm) ? $mm[1] : null;
    if ($sig === null) {
        if ($req['method'] !== 'GET' || $nameTag !== null) {
            $problems[] = "unregistered non-GET / tagged request: {$r['name']}";
        }

        continue;
    }
    $entry = $registry[$sig] ?? null;
    if ($entry === null) {
        $problems[] = "not in the guard registry: {$r['name']}";

        continue;
    }
    if ($entry[0] !== $nameTag) {
        $problems[] = "registry tag [{$entry[0]}] ≠ name tag [$nameTag]: {$r['name']}";
    }
    $raw = json_encode($req['url']).($req['body']['raw'] ?? '').json_encode($req['body']['formdata'] ?? []);
    $refsFx = (bool) preg_match('/\{\{fx_[a-z0-9_]+\}\}/', $raw);
    if ($req['method'] !== 'GET' && $refsFx && $entry[1] !== 1) {
        $problems[] = "fixture write without the ownership requirement: {$r['name']}";
    }
    if ($req['method'] === 'DELETE' && preg_match_all('/\{\{(fx_(?!gone_)[a-z0-9_]+)\}\}/', json_encode($req['url']), $mm)) {
        $missing = array_diff(array_unique($mm[1]), $entry[2]);
        if ($missing) {
            $problems[] = 'DELETE on live fixture without a fresh ownership requirement for '.implode(', ', $missing).": {$r['name']}";
        }
    }
}
$report('Guard registry (classification by request identity)', $problems, count($registry).' signatures, '.count($chains).' chained requests; every non-GET registered with its tag');

/* 10. The guard's JS signature equals the PHP one (node; skipped otherwise) */
if ($node === '') {
    echo "skip  JS / PHP signature equivalence — node not found\n";
} else {
    preg_match('#// <signature>\n(.*?)\n\s*// </signature>#s', $pre, $m);
    $mocks = [];
    foreach ($requests as $i => $r) {
        if ($sigs[$i] !== null) {
            $mocks[] = ['expect' => $sigs[$i], 'name' => $r['name'], 'request' => $r['item']['request']];
        }
    }
    $tmp = tempnam(sys_get_temp_dir(), 'pmsig');
    file_put_contents($tmp, json_encode($mocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    // Minimal stand-ins for the postman-collection SDK objects the guard reads.
    $runner = $tmp.'.cjs';
    file_put_contents($runner, ($m[1] ?? 'throw new Error("signature block missing")')."\n".<<<'JS'
const list = (a) => ({ all: () => (a || []).map((x) => Object.assign({}, x)) });
const mocks = JSON.parse(require('fs').readFileSync(process.argv[2], 'utf8'));
let bad = 0;
for (const m of mocks) {
  const r = m.request;
  const req = {
    method: r.method,
    url: { path: r.url.path, query: r.url.query ? list(r.url.query) : undefined },
    body: r.body ? { mode: r.body.mode, raw: r.body.raw, formdata: list(r.body.formdata) } : undefined,
    auth: r.auth ? { type: r.auth.type, parameters: () => ({ get: (k) => ((r.auth.bearer || []).find((p) => p.key === k) || {}).value }) } : undefined,
  };
  const got = signature(req);
  if (got !== m.expect) { bad++; console.log('MISMATCH ' + m.name + ' js=' + got + ' php=' + m.expect); }
}
console.log('compared ' + mocks.length + ' bad ' + bad);
JS);
    $out = trim((string) shell_exec('node '.escapeshellarg($runner).' '.escapeshellarg($tmp).' 2>&1'));
    @unlink($runner);
    @unlink($tmp);
    $lines = array_filter(explode("\n", $out));
    $last = (string) array_pop($lines);
    $report('JS / PHP signature equivalence', str_contains($last, ' bad 0') ? $lines : [...$lines, $last], $last);
}

/* 11. Fixture ownership, canary, catalog routes, chains, flag source */
$problems = [];
$top = fn (array $r) => explode(' / ', ltrim($r['folder'], ' /'))[0];
$byFolder = [];
foreach ($requests as $i => $r) {
    $byFolder[$top($r)][] = $i;
}
foreach (['11 ', '12 ', '13 ', '14 ', '90 '] as $prefix) {
    $folder = array_values(array_filter(array_keys($byFolder), fn ($f) => str_starts_with($f, $prefix)))[0] ?? null;
    $first = $folder ? $requests[$byFolder[$folder][0]] : null;
    if (! $first || ! str_contains($first['name'], 'verify fixture ownership on the server')) {
        $problems[] = "folder $prefix… does not start with the fixture ownership check";
    }
}
$folder10 = array_values(array_filter(array_keys($byFolder), fn ($f) => str_starts_with($f, '10 ')))[0] ?? null;
if (! $folder10 || ! str_contains($requests[$byFolder[$folder10][0]]['name'], 'start a fixture run')) {
    $problems[] = 'folder 10 does not start with the fixture-run start (fresh prefix, stale ids cleared)';
}
$folder00 = $byFolder[array_values(array_filter(array_keys($byFolder), fn ($f) => str_starts_with($f, '00 ')))[0]];
if (! str_starts_with($requests[$folder00[0]]['name'], '[CANARY] ') || ! str_contains($requests[$folder00[1]]['name'], 'start a run')) {
    $problems[] = 'folder 00 must start with the canary, then the run reset';
}
foreach (['local', 'hostinger'] as $env) {
    if (in_array('allow_guard_canary', array_column($json[$env]['values'], 'key'), true)) {
        $problems[] = "$env declares allow_guard_canary";
    }
}
// Every DELETE on a live fixture is preceded (≤ 8 requests, same folder) by checks setting its markers.
foreach ($requests as $i => $r) {
    $sig = $sigs[$i];
    $own = $sig !== null ? ($registry[$sig][2] ?? []) : [];
    foreach ($own as $v) {
        $found = false;
        for ($k = $i - 1; $k >= max(0, $i - 8) && ! $found; $k--) {
            if ($top($requests[$k]) !== $top($r)) {
                break;
            }
            $tests = implode("\n", $requests[$k]['item']['event'][1]['script']['exec']);
            $found = str_contains($tests, "pm.collectionVariables.set('own_$v'") || (str_contains($tests, '"'.$v.'"') && str_contains($tests, "pm.collectionVariables.set('own_' + v"));
        }
        if (! $found) {
            $problems[] = "no ownership check for $v shortly before: {$r['name']}";
        }
    }
}
// Catalog generation routes only on the fixture supplier.
foreach ($requests as $r) {
    $req = $r['item']['request'];
    $path = implode('/', $req['url']['path'] ?? []);
    if (preg_match('#/catalog/download$#', $path) || ($req['method'] === 'POST' && preg_match('#/catalog$#', $path))) {
        if (! str_contains($path, '{{fx_supplier_id}}') || ! str_starts_with($r['name'], '[CATALOG-GEN] ')) {
            $problems[] = "catalog generation route outside [CATALOG-GEN] on the fixture supplier: {$r['name']}";
        }
    }
}
// Chains: exactly one start each.
$starts = [];
foreach ($chains as [$chain, $start]) {
    $starts[$chain] = ($starts[$chain] ?? 0) + $start;
}
foreach ($starts as $chain => $n) {
    if ($n !== 1) {
        $problems[] = "chain $chain has $n start requests";
    }
}
// Flags and base_url come from the active environment only.
if (! str_contains($pre, "const flag = (k) => String(env.get(k) || '')") || ! str_contains($pre, "const base = String(env.get('base_url') || '')") || str_contains($pre, 'pm.variables.get(k)')) {
    $problems[] = 'guard does not read flags / base_url exclusively from pm.environment';
}
foreach (['!env || !env.name', 'lacks pm.execution.skipRequest()', 'catalog generation route', 'dynamic URL', 'fixture ownership not verified', 'no fresh server-side ownership check'] as $needle) {
    if (! str_contains($pre, $needle)) {
        $problems[] = "guard lacks rule: $needle";
    }
}
// The guard's per-request server-side check knows every fixture variable a gated request uses.
preg_match('#// <ownership>(.*?)// </ownership>#s', $pre, $own);
preg_match('/const KIND = \{(.*?)\};/s', $own[1] ?? '', $km);
preg_match_all('/(fx_[a-z0-9_]+):/', $km[1] ?? '', $kinds);
$known = array_merge($kinds[1], ['fx_prefix', 'fx_governorate_id']);
if (! str_contains($own[1] ?? '', 'ownership-check-pending.invalid') && ! str_contains($pre, "PENDING_HOST = 'http://ownership-check-pending.invalid'")) {
    $problems[] = 'guard lacks the pending-host ownership gate';
}
foreach ($requests as $i => $r) {
    $sig = $sigs[$i];
    if ($sig === null || ($registry[$sig][1] ?? 0) !== 1) {
        continue;
    }
    $req = $r['item']['request'];
    $text = $req['url']['raw'].' '.($req['body']['raw'] ?? '').' '.implode(' ', array_map(fn ($p) => $p['value'] ?? '', $req['body']['formdata'] ?? []));
    preg_match_all('/\{\{(fx_[a-z0-9_]+)\}\}/', $text, $mm);
    foreach (array_diff(array_unique($mm[1]), $known) as $v) {
        $problems[] = "no server-side ownership rule for $v: {$r['name']}";
    }
}
$report('Fixture ownership, canary, catalog routes, chains, flag source', $problems, count($starts).' chains; folder checks in 11/12/13/14/90; every live-fixture DELETE preceded by a fresh check');

/* 12. Default run simulation (all flags false, local base_url, nothing set yet) */
$run = ['GET' => 0, 'other' => [], 'chainSkipped' => 0, 'blocked' => 0];
$chainState = [];
foreach ($requests as $i => $r) {
    $sig = $sigs[$i];
    $tag = $sig !== null ? ($registry[$sig][0] ?? null) : null;
    $chainEntry = $chains[fnv($r['name'])] ?? null;
    $blocked = $tag !== null && SAFETY_TAGS[$tag] !== [];
    if ($chainEntry) {
        if ($chainEntry[1]) {
            $chainState[$chainEntry[0]] = ! $blocked;
        } elseif (empty($chainState[$chainEntry[0]])) {
            $run['chainSkipped']++;

            continue;
        }
    }
    if ($blocked) {
        $run['blocked']++;

        continue;
    }
    $r['item']['request']['method'] === 'GET' ? $run['GET']++ : $run['other'][] = $r['name'];
}
echo 'ok    Default run simulation — '.$run['GET'].' GETs + '.count($run['other']).' non-GET may run (before runtime-variable skips); '.$run['blocked'].' blocked by flags, '.$run['chainSkipped']." skipped by chains\n";
foreach ($run['other'] as $n) {
    echo "        · $n\n";
}

/* 13. Assertion depth */
$statusOnly = 0;
foreach ($requests as $r) {
    $tests = array_map('trim', $r['item']['event'][1]['script']['exec']);
    $body = array_values(array_filter($tests, fn ($l) => ! str_starts_with($l, "if (pm.variables.get('__guard_blocked')") && ! str_starts_with($l, 'const j =') && ! str_starts_with($l, "pm.test('HTTP") && ! str_starts_with($l, 'if ([') && $l !== '}'));
    if (! $body && ! str_starts_with($r['name'], '[CANARY]')) {
        $statusOnly++;
    }
}
echo 'ok    Assertion depth — '.(count($requests) - $statusOnly).' of '.count($requests)." requests assert more than the status (all also get the envelope / leak checks)\n";

/* 14. Deterministic rebuild (--rebuild-check) */
if (in_array('--rebuild-check', $argv, true)) {
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mra-postman-rebuild-'.getmypid();
    @mkdir($dir, 0777, true);
    shell_exec('"'.PHP_BINARY.'" "'.__DIR__.'/build.php" --out='.escapeshellarg($dir).' 2>&1');
    $problems = [];
    foreach (['mr-ashraf-api.postman_collection.json', 'environments/local.postman_environment.json', 'environments/hostinger-dev.postman_environment.json'] as $file) {
        $a = @hash_file('sha256', "$root/$file");
        $b = @hash_file('sha256', "$dir/$file");
        if (! $a || $a !== $b) {
            $problems[] = "$file differs from a fresh build";
        }
        @unlink("$dir/$file");
    }
    @rmdir("$dir/environments");
    @rmdir($dir);
    $report('Deterministic rebuild', $problems, 'a fresh build is byte-identical to the committed files');
}
