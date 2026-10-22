<?php

declare(strict_types=1);

/*
 * Static checks for the committed Postman artifacts — no HTTP request, no database.
 *
 * Usage (from the repository root):  php postman/generator/verify.php
 *   --routes=<file>   route:list JSON to compare with (default: runs `php artisan route:list --json`)
 *   --rebuild-check   also rebuild into a temp folder and require byte-identical output
 * Exit code 0 = every check passed.
 */

require __DIR__.'/lib.php';

$root = dirname(__DIR__);
$repo = dirname($root);
$fail = 0;
$report = function (string $check, array $problems, string $ok) use (&$fail) {
    if ($problems) {
        $fail++;
        echo "FAIL  $check\n";
        foreach (array_slice($problems, 0, 40) as $p) {
            echo "      - $p\n";
        }
        if (count($problems) > 40) {
            echo '      … '.(count($problems) - 40)." more\n";
        }
    } else {
        echo "ok    $check — $ok\n";
    }
};

/* 1. JSON syntax */
$files = [
    'collection' => "$root/mr-ashraf-api.postman_collection.json",
    'local' => "$root/environments/local.postman_environment.json",
    'hostinger' => "$root/environments/hostinger-dev.postman_environment.json",
];
$json = [];
$problems = [];
foreach ($files as $k => $f) {
    $json[$k] = json_decode((string) @file_get_contents($f), true);
    if (! is_array($json[$k])) {
        $problems[] = basename($f).': '.json_last_error_msg();
    }
}
$report('JSON syntax', $problems, '3 files parse');
if ($problems) {
    exit(1);
}
$c = $json['collection'];

/* 2. Postman Collection v2.1 structure (the schema's required members and enums) */
$problems = [];
$methods = ['GET', 'PUT', 'POST', 'PATCH', 'DELETE', 'COPY', 'HEAD', 'OPTIONS', 'LINK', 'UNLINK', 'PURGE', 'LOCK', 'UNLOCK', 'PROPFIND', 'VIEW'];
$authTypes = ['apikey', 'awsv4', 'basic', 'bearer', 'digest', 'edgegrid', 'hawk', 'noauth', 'oauth1', 'oauth2', 'ntlm'];
$checkAuth = function (?array $a, string $where) use (&$problems, $authTypes) {
    if ($a === null) {
        return;
    }
    if (! in_array($a['type'] ?? null, $authTypes, true)) {
        $problems[] = "$where: auth.type invalid";
    }
    if (($a['type'] ?? '') === 'bearer' && ! is_array($a['bearer'] ?? null)) {
        $problems[] = "$where: bearer auth needs a bearer[] list";
    }
};
$checkEvents = function (array $events, string $where) use (&$problems) {
    foreach ($events as $e) {
        if (! in_array($e['listen'] ?? null, ['prerequest', 'test'], true)) {
            $problems[] = "$where: event.listen invalid";
        }
        foreach ($e['script']['exec'] ?? [null] as $line) {
            if (! is_string($line)) {
                $problems[] = "$where: script.exec must be a list of strings";
                break;
            }
        }
    }
};
if (($c['info']['schema'] ?? '') !== SCHEMA_URL) {
    $problems[] = 'info.schema is not the v2.1.0 schema URL';
}
if (! is_string($c['info']['name'] ?? null) || ! preg_match('/^[0-9a-f-]{36}$/', $c['info']['_postman_id'] ?? '')) {
    $problems[] = 'info.name / info._postman_id';
}
$checkAuth($c['auth'] ?? null, 'collection');
$checkEvents($c['event'] ?? [], 'collection');
foreach ($c['variable'] ?? [] as $v) {
    if (! is_string($v['key'] ?? null) || ! in_array($v['type'] ?? 'string', ['string', 'boolean', 'any', 'number'], true)) {
        $problems[] = 'variable '.json_encode($v['key'] ?? null);
    }
}
$requests = [];
$walk = function (array $items, string $path, ?array $inheritedAuth) use (&$walk, &$problems, &$requests, $methods, $checkAuth, $checkEvents) {
    foreach ($items as $it) {
        $where = $path.' / '.($it['name'] ?? '?');
        if (! is_string($it['name'] ?? null)) {
            $problems[] = "$where: item without name";
        }
        if (isset($it['item'])) {
            if (isset($it['request'])) {
                $problems[] = "$where: folder with a request";
            }
            $checkAuth($it['auth'] ?? null, $where);
            $walk($it['item'], $where, $it['auth'] ?? $inheritedAuth);

            continue;
        }
        $r = $it['request'] ?? null;
        if (! is_array($r) || ! in_array($r['method'] ?? null, $methods, true) || ! isset($r['url'])) {
            $problems[] = "$where: request needs method + url";

            continue;
        }
        if (is_array($r['url']) && ! is_string($r['url']['raw'] ?? null)) {
            $problems[] = "$where: url.raw";
        }
        foreach ($r['header'] ?? [] as $h) {
            if (! isset($h['key'], $h['value'])) {
                $problems[] = "$where: header needs key + value";
            }
        }
        if (isset($r['body'])) {
            $mode = $r['body']['mode'] ?? null;
            if (! in_array($mode, ['raw', 'urlencoded', 'formdata', 'file', 'graphql'], true)) {
                $problems[] = "$where: body.mode invalid";
            }
            foreach ($mode === 'formdata' ? $r['body']['formdata'] : [] as $fd) {
                if (! is_string($fd['key'] ?? null) || ! in_array($fd['type'] ?? null, ['text', 'file'], true) || ($fd['type'] === 'file' && ! is_string($fd['src'] ?? null))) {
                    $problems[] = "$where: formdata entry invalid";
                }
            }
        }
        $checkAuth($r['auth'] ?? null, $where);
        $checkEvents($it['event'] ?? [], $where);
        if (! is_array($it['response'] ?? null)) {
            $problems[] = "$where: response must be a list";
        }
        $requests[] = ['folder' => $path, 'name' => $it['name'], 'item' => $it, 'auth' => $r['auth'] ?? $inheritedAuth ?? ['type' => 'inherit-collection']];
    }
};
$walk($c['item'] ?? [], '', null);
$names = array_count_values(array_map(fn ($r) => $r['folder'].' / '.$r['name'], $requests));
foreach ($names as $n => $count) {
    if ($count > 1) {
        $problems[] = "duplicate request name ({$count}×): $n";
    }
}
$report('Postman Collection v2.1 structure', $problems, count($requests).' requests, schema '.SCHEMA_URL);

/* 3. Route coverage */
$problems = [];
$routesOpt = getopt('', ['routes::'])['routes'] ?? null;
$routeJson = $routesOpt ? file_get_contents($routesOpt) : shell_exec('"'.PHP_BINARY.'" "'.$repo.'/artisan" route:list --json --path=api 2>&1');
$routes = json_decode((string) $routeJson, true);
$expected = [];
foreach (is_array($routes) ? $routes : [] as $rt) {
    $method = str_replace('GET|HEAD', 'GET', $rt['method']);
    $expected[] = $method.' '.preg_replace('#^api/v1/#', '', $rt['uri']);
}
$covered = [];
foreach ($requests as $r) {
    if (preg_match('/\*\*Route:\*\* `(\S+) \/api\/v1\/([^`]+)`/', $r['item']['request']['description'] ?? '', $m)) {
        $covered[$m[1].' '.$m[2]][] = $r['name'];
    }
}
if (count($expected) !== 96) {
    $problems[] = 'route:list returned '.count($expected).' routes (expected 96): '.substr((string) $routeJson, 0, 200);
}
foreach ($expected as $e) {
    if (! isset($covered[$e])) {
        $problems[] = "not covered: $e";
    }
}
foreach (array_keys($covered) as $k) {
    if (! str_starts_with($k, '(none)') && ! in_array($k, $expected, true)) {
        $problems[] = "request names a route that does not exist: $k";
    }
}
$perRoute = array_map('count', array_intersect_key($covered, array_flip($expected)));
$report('Route coverage', $problems, count($perRoute).'/96 routes, '.min($perRoute ?: [0]).'–'.max($perRoute ?: [0]).' requests per route');

/* 4. Variables are declared */
$problems = [];
$encoded = json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
preg_match_all('/\{\{([A-Za-z0-9_]+)\}\}/', $encoded, $m);
$used = array_unique($m[1]);
$declared = array_column($c['variable'], 'key');
$envKeys = array_column($json['local']['values'], 'key');
preg_match_all("/pm\\.(?:variables|environment|collectionVariables)\\.set\\(\\s*'([A-Za-z0-9_]+)'/", $encoded, $m);
$scriptSet = array_unique($m[1]);
preg_match_all("/pm\\.variables\\.set\\('str_' \\+ k \\+ '_(?:max|over)'/", $encoded, $dyn);
foreach ($used as $v) {
    if (in_array($v, $declared, true) || in_array($v, $envKeys, true) || in_array($v, $scriptSet, true)) {
        continue;
    }
    if (preg_match('/^str_(category_name|product_name|supplier_name|product_description|supplier_description|spec|hero_title|hero_description)_(max|over)$/', $v) && $dyn[0]) {
        continue; // generated by the collection guard for every request
    }
    $problems[] = "{{{$v}}} is used but neither declared nor set by a script";
}
if (array_column($json['local']['values'], 'key') !== array_column($json['hostinger']['values'], 'key')) {
    $problems[] = 'local and hostinger-dev environments declare different variables';
}
$report('Variables declared', $problems, count($used).' used: '.count($declared).' collection, '.count($envKeys).' environment, rest script-set');

/* 5. Fixture files */
$problems = [];
$srcs = [];
foreach ($requests as $r) {
    foreach ($r['item']['request']['body']['formdata'] ?? [] as $fd) {
        if (($fd['type'] ?? '') === 'file') {
            $srcs[$fd['src']][] = $r['name'];
        }
    }
}
$finfo = new finfo(FILEINFO_MIME_TYPE);
$expectMime = ['fixtures/valid.jpg' => 'image/jpeg', 'fixtures/valid.png' => 'image/png', 'fixtures/valid.webp' => 'image/webp', 'fixtures/valid.gif' => 'image/gif',
    'fixtures/not-an-image.jpg' => 'text/plain', 'fixtures/vector.svg' => 'image/svg+xml', 'fixtures/svg-disguised.png' => 'image/svg+xml'];
foreach ($srcs as $src => $users) {
    $path = "$root/$src";
    if ($src === 'fixtures/local-oversized.jpg') {
        foreach ($users as $u) {
            if (! str_starts_with($u, '[MANUAL-UPLOAD]')) {
                $problems[] = "oversized fixture used by a non-manual request: $u";
            }
        }

        continue;
    }
    if (! is_file($path)) {
        $problems[] = "missing $src (".count($users).' requests)';
    } elseif (isset($expectMime[$src]) && $finfo->file($path) !== $expectMime[$src]) {
        $problems[] = "$src content is ".$finfo->file($path).', expected '.$expectMime[$src];
    } elseif (filesize($path) > 64 * 1024) {
        $problems[] = "$src is larger than 64 KB";
    }
}
$report('Fixture files', $problems, count($srcs).' paths referenced; local-oversized.jpg is generated locally (MANUAL-UPLOAD only)');

/* 6. Authentication inheritance and safe-run isolation */
$problems = [];
$tagCount = [];
$defaultRun = ['GET' => 0, 'other' => []];
foreach ($requests as $r) {
    $req = $r['item']['request'];
    $raw = is_array($req['url']) ? $req['url']['raw'] : $req['url'];
    $tag = preg_match('/^\[([A-Z-]+)\] /', $r['name'], $m) ? $m[1] : null;
    $tagCount[$tag ?? '(none)'] = ($tagCount[$tag ?? '(none)'] ?? 0) + 1;
    if ($tag !== null && ! array_key_exists($tag, SAFETY_TAGS)) {
        $problems[] = "unknown tag [$tag]: {$r['name']}";
    }
    if ($tag === null && $req['method'] !== 'GET') {
        $problems[] = "untagged {$req['method']}: {$r['name']}";
    }
    $type = $r['auth']['type'];
    if (str_contains($raw, '/public/') || str_starts_with($raw, '{{next_url_')) {
        $token = $r['auth']['bearer'][0]['value'] ?? null;
        if ($type !== 'noauth' && ! ($type === 'bearer' && str_starts_with((string) $token, '0|not-a-real-token'))) {
            $problems[] = "public request without noauth: {$r['name']}";
        }
    }
    if (preg_match('#\{\{base_url\}\}/admin/#', $raw) && $type === 'noauth' && ! preg_match('/→ 401$/', $r['name'])) {
        $problems[] = "admin request with noauth that does not expect 401: {$r['name']}";
    }
    if ($type === 'bearer' && ! preg_match('/^(\{\{[a-z_]+\}\}|0\|not-a-real-token-postman-placeholder)$/', $r['auth']['bearer'][0]['value'] ?? '')) {
        $problems[] = "bearer token is not a variable: {$r['name']}";
    }
    if ($tag === null || SAFETY_TAGS[$tag] === []) {
        $req['method'] === 'GET' ? $defaultRun['GET']++ : $defaultRun['other'][] = $r['name'];
    }
}
$pre = implode("\n", $c['event'][0]['script']['exec']);
if (! preg_match('/const REQUIRES = (\{.*?\});/', $pre, $m) || json_decode($m[1], true) !== SAFETY_TAGS) {
    $problems[] = 'collection guard REQUIRES differs from SAFETY_TAGS';
}
foreach (['skipRequest', 'fail closed', 'allow_remote_admin', '.invalid'] as $needle) {
    if (! str_contains($pre, $needle)) {
        $problems[] = "collection guard lacks '$needle'";
    }
}
foreach (['local', 'hostinger'] as $env) {
    foreach ($json[$env]['values'] as $v) {
        if (str_starts_with($v['key'], 'allow_') && $v['value'] !== 'false') {
            $problems[] = "$env: {$v['key']} is not false";
        }
    }
    if (in_array('allow_remote_admin', array_column($json[$env]['values'], 'key'), true)) {
        $problems[] = "$env declares allow_remote_admin";
    }
}
if (! str_ends_with(parse_url($json['hostinger']['values'][0]['value'], PHP_URL_HOST) ?? '', '.invalid')) {
    $problems[] = 'hostinger-dev base_url is not an unresolvable .invalid placeholder';
}
if (($c['auth']['bearer'][0]['value'] ?? '') !== '{{access_token}}') {
    $problems[] = 'collection auth is not bearer {{access_token}}';
}
ksort($tagCount);
$summary = implode(', ', array_map(fn ($k, $v) => "$k $v", array_keys($tagCount), $tagCount));
$report('Auth inheritance & safe-run isolation', $problems, "tags: $summary");

/* 7. Secrets and real personal data */
$problems = [];
$allText = file_get_contents($files['collection']).file_get_contents($files['local']).file_get_contents($files['hostinger']);
if (preg_match_all('/\b\d+\|[A-Za-z0-9]{20,}\b/', $allText, $m)) {
    $problems[] = 'Sanctum-like token: '.implode(', ', array_unique($m[0]));
}
preg_match_all('/[A-Za-z0-9._%+-]+@([A-Za-z0-9.-]+\.[A-Za-z]{2,})/', $allText, $m);
foreach (array_unique($m[1]) as $domain) {
    if (! preg_match('/(^|\.)example\.(invalid|test|com)$/', $domain)) {
        $problems[] = "e-mail address outside example.* domains: @$domain";
    }
}
if (preg_match_all('/(?<![0-9])(?:\+?20)?01[0125][0-9]{8}(?![0-9])/', $allText, $m)) {
    $problems[] = 'Egyptian mobile-number shaped value: '.implode(', ', array_unique($m[0]));
}
if (preg_match_all('/(?:sk|pk|api|secret|key)[_-]?[A-Za-z0-9]{24,}/i', $allText, $m)) {
    $problems[] = 'API-key shaped value: '.implode(', ', array_unique($m[0]));
}
foreach (['local', 'hostinger'] as $env) {
    foreach ($json[$env]['values'] as $v) {
        if ($v['type'] === 'secret' && $v['value'] !== '') {
            $problems[] = "$env: secret {$v['key']} has a value";
        }
    }
    foreach (['admin_identifier', 'admin_password', 'access_token', 'refresh_token', 'otp', 'admin_email', 'admin_phone'] as $k) {
        $row = array_values(array_filter($json[$env]['values'], fn ($v) => $v['key'] === $k))[0] ?? null;
        if (! $row || $row['type'] !== 'secret') {
            $problems[] = "$env: $k is not a secret-type variable";
        }
    }
}
foreach ($c['variable'] as $v) {
    if (! in_array($v['key'], ['missing_id', 'crafted_cursor'], true) && $v['value'] !== '') {
        $problems[] = "collection variable {$v['key']} has a value";
    }
}
$report('No secrets / real personal data', $problems, 'tokens, passwords and identifiers are empty variables; only example.invalid placeholders');

/* 8. Script syntax (needs node; skipped otherwise) */
$scripts = [];
foreach ($c['event'] as $e) {
    $scripts['collection '.$e['listen']] = implode("\n", $e['script']['exec']);
}
foreach ($requests as $r) {
    foreach ($r['item']['event'] as $e) {
        $scripts[$r['name'].' :: '.$e['listen']] = implode("\n", $e['script']['exec']);
    }
}
$tmp = tempnam(sys_get_temp_dir(), 'pmjs');
file_put_contents($tmp, json_encode($scripts, JSON_UNESCAPED_UNICODE));
$node = trim((string) shell_exec(PHP_OS_FAMILY === 'Windows' ? 'where node 2>NUL' : 'command -v node 2>/dev/null'));
if ($node === '') {
    echo "skip  Script syntax — node not found\n";
} else {
    $js = 'const s=JSON.parse(require("fs").readFileSync(process.argv[2],"utf8"));let bad=0;for(const [k,v] of Object.entries(s)){try{new Function(v)}catch(e){bad++;console.log(k+" :: "+e.message)}}console.log("checked "+Object.keys(s).length+" bad "+bad);';
    $runner = $tmp.'.cjs';
    file_put_contents($runner, $js);
    $out = shell_exec('node '.escapeshellarg($runner).' '.escapeshellarg($tmp).' 2>&1');
    @unlink($runner);
    $lines = array_filter(explode("\n", trim((string) $out)));
    $last = array_pop($lines);
    $report('Script syntax', $lines, (string) $last);
}
@unlink($tmp);

require __DIR__.'/verify_safety.inc.php';

echo $fail ? "\n$fail check(s) failed\n" : "\nall checks passed\n";
exit($fail ? 1 : 0);
