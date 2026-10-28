// Offline extension: preserve Auth V2 security scenarios and adapt existing business fixtures.
// Run from the repository root: node postman/generator/extend_auth_v2.cjs
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const target = path.join(root, 'mr-ashraf-auth-v2-frontend-safe.postman_collection.json');
const c = JSON.parse(fs.readFileSync(target, 'utf8'));
const legacy = JSON.parse(fs.readFileSync(path.join(root, 'mr-ashraf-api.postman_collection.json'), 'utf8'));
const fnv = s => { let h = 0x811c9dc5; for (const b of Buffer.from(s)) { h ^= b; h = Math.imul(h, 0x01000193) >>> 0; } return h.toString(16).padStart(8, '0'); };
const walk = items => items.flatMap(i => i.item ? walk(i.item) : [i]);
const savedResponses = new Map(walk(c.item).map(item => [item.name, item.response || []]));
const pre = c.event.find(e => e.listen === 'prerequest');
let source = pre.script.exec.join('\n');
const constant = (text, name) => JSON.parse(text.match(new RegExp('const ' + name + ' = (\\{[^\\n]*\\});'))[1]);
const registry = constant(source, 'REGISTRY');
const chains = constant(source, 'CHAINS');
const ident = constant(source, 'IDENT');
const oldRegistry = constant(legacy.event.find(e => e.listen === 'prerequest').script.exec.join('\n'), 'REGISTRY');
const oldChains = constant(legacy.event.find(e => e.listen === 'prerequest').script.exec.join('\n'), 'CHAINS');
const identity = r => {
    const query = (r.url.query || []).filter(q => !q.disabled).map(q => q.key + '=' + (q.value ?? '')).join('&');
    let body = '';
    if (r.body?.mode === 'raw') body = r.body.raw;
    if (r.body?.mode === 'formdata') body = r.body.formdata.map(p => p.key + '=' + (p.type === 'file' ? '@' + p.src : (p.value ?? ''))).join('&');
    const auth = r.auth ? r.auth.type + (r.auth.type === 'bearer' ? ':' + r.auth.bearer[0].value : '') : 'inherit';
    return { method: r.method, path: (r.url.path || []).join('/'), query, body, auth };
};
// Match the guard's whitespace canonicalization without interpreting unresolved JSON variables.
const rawBody = s => { let out = '', inside = false, escape = false; for (const ch of s) { if (inside) { out += ch; if (escape) escape = false; else if (ch === '\\') escape = true; else if (ch === '"') inside = false; } else if (ch === '"') { inside = true; out += ch; } else if (!/\s/.test(ch)) out += ch; } return out; };
const parts = r => { const p = identity(r); if (r.body?.mode === 'raw') p.body = rawBody(p.body); return p; };
const signature = p => fnv(p.method + ' ' + p.path + '?' + p.query + '|' + p.body + '|' + p.auth);
const sessionNames = {};
const H = "{ Accept: 'application/json', Origin: pm.environment.get('spa_origin'), Cookie: pm.collectionVariables.get('spa_cookie_admin') || '' }";
const adaptScripts = item => {
    for (const event of item.event || []) event.script.exec = event.script.exec.map(line => line
        .replace('fx_(?!prefix_history)', 'fx_(?!prefix_history|governorate_id)')
        .replace(/\{ Accept: 'application\/json', Authorization: 'Bearer ' \+ (?:String\(env.get\('access_token'\) \|\| ''\)|pm.environment.get\('access_token'\)) \}/g, H));
};
const selected = /^(02 Public|03 Catalog|04 Admin|10 Fixture|11 Fixture|12 Product|13 Lifecycle|14 Catalog|21 OPT-IN|90 Fixture)/;
const discovery = legacy.item.find(i => i.name.startsWith('00 Setup')).item.filter(i =>
    i.request.url.path?.join('/') === 'admin/validation-limits'
    || i.request.url.path?.join('/') === 'admin/governorates'
    || i.name.includes('discover a public'));
const business = structuredClone([{name:'Reference data and public discovery',item:discovery},...legacy.item.filter(i => selected.test(i.name))]);
for (const item of walk(business)) {
    const r = item.request;
    const before = identity(r);
    const rule = oldRegistry[signature(before)];
    const inherited = !r.auth;
    const isPublic = before.path.startsWith('public/');
    if (inherited || isPublic) r.auth = { type: 'noauth' };
    item.protocolProfileBehavior = { ...(item.protocolProfileBehavior || {}), disableCookies: true };
    adaptScripts(item);
    if (inherited && !isPublic) {
        for (const event of item.event || []) if (event.listen === 'prerequest') {
            event.script.exec = event.script.exec.map(line => line.replace(/const __missing = (\[[^\]]*\])/,
                (_, list) => 'const __missing = ' + JSON.stringify(JSON.parse(list).filter(v => v !== 'access_token'))));
        }
    }
    for (const event of item.event || []) if (event.listen === 'test') {
        const lines = event.script.exec;
        const statusLine = lines.findIndex(line => line.includes("pm.test('HTTP "));
        const expected = lines[statusLine]?.match(/have.status\((\d+)\)/)?.[1];
        const alternatives = lines[statusLine]?.match(/pm.expect\((\[[\d, ]+\])\)/)?.[1];
        if (statusLine >= 0 && (expected || alternatives)) {
            const codeMatches = expected ? 'pm.response.code === ' + expected : alternatives + '.includes(pm.response.code)';
            const needsJson = lines.some(line => /j\.(data|errors|meta|message)/.test(line));
            let contentStart = statusLine + 1;
            if (lines[contentStart]?.includes("'broken'")) contentStart++;
            const guarded = [];
            if (needsJson) {
                guarded.push("if (" + codeMatches + ") { pm.test('Response contains JSON', () => pm.expect(j).to.be.an('object')); }");
                const chain = oldChains[fnv(item.name)]?.[0];
                if (chain) guarded.push("if (j === null) { pm.collectionVariables.set('chain_" + chain + "', 'broken'); }");
            }
            guarded.push('if (' + codeMatches + (needsJson ? ' && j !== null' : '') + ') {');
            lines.splice(contentStart, 0, ...guarded);
            lines.splice(lines.length - 1, 0, '}');
        }
    }
    if (item.name.includes('same image again')) {
        r.url.query = [...(r.url.query || []), {key:'postman_check',value:'gone-image'}];
        r.url.raw += (r.url.raw.includes('?') ? '&' : '?') + 'postman_check=gone-image';
    }
    const p = parts(r);
    if (rule) registry[signature(p)] = item.name.includes('same image again') ? [rule[0],rule[1],rule[2],'gone-image'] : rule;
    ident[fnv(item.name)] = [p.auth, fnv(p.method + ' ' + p.path + '?' + p.query), fnv(p.body)];
    if (oldChains[fnv(item.name)]) chains[fnv(item.name)] = oldChains[fnv(item.name)];
    if (inherited && !isPublic) sessionNames[fnv(item.name)] = true;
    r.description = (r.description || '') + '\n\nReact Admin uses the reusable session login below. Public website and Flutter requests use No Auth. Fixture writes require a disposable local database and the existing opt-in/ownership checks.';
}
const request = (label, method, uri, tag, body, status) => {
    const item = { name: (tag ? '[' + tag + '] ' : '') + 'React Admin: ' + label,
        request: { method, auth: { type: 'noauth' }, header: [{key:'Accept',value:'application/json'}],
            url: { raw: '{{base_url}}/' + uri, host: ['{{base_url}}'], path: uri.split('/') },
            description: 'Reusable Admin session. Exact spa_origin; no Bearer. Scripts save rotated cookie and data.csrf_token. Never export runtime cookies or credentials.' },
        protocolProfileBehavior: { disableCookies: true },
        event: [{listen:'test',script:{type:'text/javascript',exec:[`if (pm.variables.get('__guard_blocked') !== '1') { pm.test('HTTP ${status}', () => pm.response.to.have.status(${status})); }`]}}], response: [] };
    if (body) { item.request.body = { mode:'raw', raw:JSON.stringify(body,null,4), options:{raw:{language:'json'}} }; item.request.header.push({key:'Content-Type',value:'application/json'}); }
    const p = parts(item.request);
    registry[signature(p)] = [tag, 0, [], ''];
    ident[fnv(item.name)] = [p.auth,fnv(p.method+' '+p.path+'?'+p.query),fnv(p.body)];
    sessionNames[fnv(item.name)] = true;
    return item;
};
const login = [
    request('1 CSRF bootstrap', 'GET','auth/csrf',null,null,200),
    request('2 Password login (email OTP sent)', 'POST','auth/session/login','SPA-LOGIN',{identifier:'{{admin_identifier}}',password:'{{admin_password}}',remember:false},200),
    request('3 Verify email OTP (set login_otp manually)', 'POST','auth/session/otp/verify','SPA-LOGIN',{code:'{{login_otp}}'},200),
    request('4 Check authenticated session', 'GET','auth/session',null,null,200),
];
const logout = request('Logout current Admin session', 'POST','auth/session/logout','SPA-SESSION',{},200);
const instructions = `React Dashboard alone authenticates. React Website and Flutter use public APIs without login; Bearer tests are optional backend compatibility tests.

Select a LOCAL Postman environment; base_url ends in /api/v1. Set spa_origin to an exact configured ADMIN_SPA_ORIGINS origin, admin_identifier/admin_password, allow_spa_login=true, and login_otp from the test mailbox. Keep all other allow_* flags false until needed. No environment file is generated or modified.

Run 1 CSRF, 2 Password, then enter login_otp and run 3 Verify and 4 Check. Run individually, not the whole collection. Login once, then send protected Admin requests in this section. Cookie and CSRF are saved after every response (including rotation); cookies are scoped to base_url + environment + Origin. Requests use No Auth, explicit Cookie and Origin, and X-CSRF-TOKEN on writes. Automatic cookie jar is disabled to keep public/negative scenarios isolated. Missing session/CSRF fails closed. Expired sessions require login again; a 419 requires bootstrap and one deliberate retry. Never automatically retry a mutation.

Public folders send no Authorization, Cookie, Origin override, or CSRF headers. They work for both the website and current Flutter app. Catalog generation/download repair still needs fixture ownership and opt-in.

Business writes: ONLY a disposable LOCAL database. Start folder 10 for fresh PM-prefixed fixtures, then follow verify-ownership requests before each mutation/DELETE. Enable only the specific existing allow_fixture_writes / allow_destructive / allow_notification_events / allow_catalog_generation / allow_manual_uploads flags needed. Platform edits need allow_platform_writes (and image flag if applicable) and change existing configuration: disposable database only. Do not run these on the existing development database. Select fixture upload files under postman/fixtures. Run folder 90 for owned-fixture cleanup, then enable allow_session_rotation=true and send Logout. No other device is logged out.

Existing security/negative and Bearer folders remain separate and intentionally use different credentials. Their setup may reset state or revoke sessions; re-login before returning here. A skipped guard request is not a pass. The legacy collection is preserved as a source of business examples; do not use its password-only login.`;
c.item = c.item.filter(i => i.name !== 'React Admin Session');
c.item.splice(1,0,{name:'React Admin Session',description:instructions,item:[{name:'Login once',item:login},
    ...business,{name:'Logout after business requests',item:[logout,request('Verify logout (unauthenticated)','GET','auth/session',null,null,401)]}]});
const sessionPre = `// <react-admin-session>
  const SESSION_REQUESTS = ${JSON.stringify(sessionNames)};
  const sessionMode = !!SESSION_REQUESTS[fnv(name)];
  const sessionScope = base + '|' + env.name + '|' + String(env.get('spa_origin') || '');
  if (path.indexOf('public/') === 0) {
    ['Authorization','Cookie','X-CSRF-TOKEN','Origin'].forEach(key => pm.request.headers.remove(key));
  }
  if (sessionMode) {
    const origin = String(env.get('spa_origin') || '');
    const local = /^https?:\\/\\/(localhost|127\\.0\\.0\\.1|\\[::1\\])(?=[:/]|$)/i.test(base);
    if (!local || !/^https?:\\/\\/[^/]+$/.test(origin)) { block('React Admin session requires local base_url and exact spa_origin'); return; }
    if (pm.collectionVariables.get('spa_scope_admin') !== sessionScope) {
      ['spa_cookie_admin','spa_cookie_name_admin','spa_csrf_admin','spa_authenticated_admin'].forEach(k => pm.collectionVariables.unset(k));
      pm.collectionVariables.set('spa_scope_admin', sessionScope);
    }
    pm.request.headers.remove('Authorization');
    pm.request.headers.upsert({key:'Origin',value:origin});
    const cookie = pm.collectionVariables.get('spa_cookie_admin');
    if (cookie) pm.request.headers.upsert({key:'Cookie',value:cookie});
    const csrf = pm.collectionVariables.get('spa_csrf_admin');
    if (path === 'auth/session/otp/verify' && !/^[0-9]{6}$/.test(String(env.get('login_otp') || ''))) { block('Set login_otp to the six-digit code from the test mailbox'); return; }
    if (method !== 'GET' && method !== 'HEAD') {
      if (!cookie || !csrf) { block('Run React Admin CSRF bootstrap first'); return; }
      pm.request.headers.upsert({key:'X-CSRF-TOKEN',value:csrf});
    }
    if (path.indexOf('admin/') === 0 && pm.collectionVariables.get('spa_authenticated_admin') !== 'true') { block('Complete React Admin email OTP login first'); return; }
  }
  // </react-admin-session>`;
source = source.replace(/\n?\s*\/\/ <react-admin-session>[\s\S]*?\/\/ <\/react-admin-session>/g,'');
source = source.replace('  // <ownership>', sessionPre + '\n  // <ownership>');
source = source.replace("const H = { Accept: 'application/json', Authorization: 'Bearer ' + String(env.get('access_token') || '') };", "const H = sessionMode || path.indexOf('public/') === 0 ? " + H + " : { Accept: 'application/json', Authorization: 'Bearer ' + String(env.get('access_token') || '') };");
source = source.replace("C.product(j.data) && (j.data.images || []).some((i) => String(i.id) === id)", "C.product(j.data) && (reg[3] === 'gone-image' ? !(j.data.images || []).some((i) => String(i.id) === id) : (j.data.images || []).some((i) => String(i.id) === id))");
for (const [key,value] of Object.entries({REGISTRY:registry,CHAINS:chains,IDENT:ident})) source = source.replace(new RegExp('const '+key+' = \\{[^\\n]*\\};'), 'const '+key+' = '+JSON.stringify(value)+';');
pre.script.exec = source.split('\n');
const sessionTest = `// <react-admin-capture>
(function () {
  const ids = ${JSON.stringify(sessionNames)};
  if (!ids[(${fnv.toString()})(pm.info.requestName)] || pm.variables.get('__guard_blocked') === '1') return;
  const cookieName = pm.collectionVariables.get('spa_cookie_name_admin');
  for (const header of pm.response.headers.all().filter(h => h.key.toLowerCase() === 'set-cookie')) {
    const pair = String(header.value).split(';')[0]; const name = pair.split('=')[0];
    if (cookieName ? name === cookieName : !/^(XSRF-TOKEN|remember_)/.test(name)) { pm.collectionVariables.set('spa_cookie_admin',pair); pm.collectionVariables.set('spa_cookie_name_admin',name); break; }
  }
  let j; try { j = pm.response.json(); } catch (_) { return; }
  if (typeof j?.data?.csrf_token === 'string') pm.collectionVariables.set('spa_csrf_admin',j.data.csrf_token);
  const p = (pm.request.url.path || []).join('/').replace(/^api\\/v1\\//, '');
  if (p === 'auth/session/login' && pm.response.code === 200) pm.collectionVariables.unset('spa_authenticated_admin');
  if ((p === 'auth/session/otp/verify' || p === 'auth/session') && pm.response.code === 200 && j?.data?.user) pm.collectionVariables.set('spa_authenticated_admin','true');
  if (p === 'auth/session/otp/verify' && pm.response.code === 200) pm.environment.set('login_otp','');
  if (p === 'auth/session/logout' && pm.response.code === 200 || pm.response.code === 401) pm.collectionVariables.unset('spa_authenticated_admin');
})();
// </react-admin-capture>`;
// Use a portable browser implementation rather than Node's Buffer inside Postman.
const portableFnv = "s => { let h=0x811c9dc5; const b=unescape(encodeURIComponent(s)); for(let i=0;i<b.length;i++){h^=b.charCodeAt(i);h=Math.imul(h,0x01000193)>>>0;}return h.toString(16).padStart(8,'0'); }";
const test = c.event.find(e=>e.listen==='test');
test.script.exec = test.script.exec.join('\n').replace(/\n?\/\/ <react-admin-capture>[\s\S]*?\/\/ <\/react-admin-capture>/,'').split('\n');
test.script.exec.push(sessionTest.replace(fnv.toString(),portableFnv));
const variables = new Map(c.variable.map(v=>[v.key,v]));
for(const v of legacy.variable || []) if(!variables.has(v.key)) variables.set(v.key,v);
for(const key of ['spa_cookie_admin','spa_csrf_admin','spa_authenticated_admin','spa_scope_admin','spa_cookie_name_admin']) variables.set(key,{key,value:'',type:'string'});
c.variable=[...variables.values()];
for (const item of walk(c.item)) {
    if (!item.name.includes('→ 429')) continue;
    for (const event of item.event || []) if (event.listen === 'test') {
        event.script.exec = event.script.exec.map(line => line.includes('no Retry-After header')
            ? line.replace('no Retry-After header','Retry-After header preserved').replace('.to.be.false','.to.be.true')
            : line);
    }
}
for (const item of walk(c.item)) {
    const previous = savedResponses.get(item.name);
    if (previous?.length) item.response = previous;
}
c.info.description = instructions + '\n\nAll 107 routes: 23 authentication, 60 Admin, 24 public. Existing Auth V2 scenarios preserved. Instructions: postman/docs/auth-v2-frontend/13-REACT-ADMIN-REGRESSION.md. Offline extender: node postman/generator/extend_auth_v2.cjs.';
fs.writeFileSync(target,JSON.stringify(c,null,4)+'\n');
console.log('Updated frontend-safe collection:',walk(c.item).length,'requests; original security scenarios retained.');
