// Offline validation: compiles scripts, compares live route metadata, simulates guards; no HTTP.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const cp = require('node:child_process');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const c = JSON.parse(fs.readFileSync(path.join(root,'postman/mr-ashraf-auth-v2-frontend-safe.postman_collection.json'),'utf8'));
const walk = items => items.flatMap(i=>i.item?walk(i.item):[i]);
const all = walk(c.item);
const section = c.item.find(i=>i.name==='React Admin Session');
const added = walk(section.item);
const script = (item, event) => (item.event||[]).find(e=>e.listen===event)?.script.exec.join('\n') || '';
const pre = script(c,'prerequest');
const registry = JSON.parse(pre.match(/const REGISTRY = (\{[^\n]*\});/)[1]);
const sessionNames = JSON.parse(pre.match(/const SESSION_REQUESTS = (\{[^\n]*\});/)[1]);
const fnv = s => { let h=0x811c9dc5; for(const b of Buffer.from(s)){h^=b;h=Math.imul(h,0x01000193)>>>0;}return h.toString(16).padStart(8,'0'); };
const rawBody = s => { let out='',inside=false,escape=false;for(const ch of s){if(inside){out+=ch;if(escape)escape=false;else if(ch==='\\')escape=true;else if(ch==='"')inside=false;}else if(ch==='"'){inside=true;out+=ch;}else if(!/\s/.test(ch))out+=ch;}return out;};
let scripts=0;
for(const i of [c,...all])for(const e of i.event||[]){new vm.Script(e.script.exec.join('\n'));scripts++;}
for(const i of all){
    const r=i.request;if(!r.url.path)continue;
    const query=(r.url.query||[]).filter(q=>!q.disabled).map(q=>q.key+'='+(q.value??'')).join('&');
    const body=r.body?.mode==='raw'?rawBody(r.body.raw):r.body?.mode==='formdata'?r.body.formdata.map(p=>p.key+'='+(p.type==='file'?'@'+p.src:(p.value??''))).join('&'):'';
    const auth=r.auth?r.auth.type+(r.auth.type==='bearer'?':'+r.auth.bearer[0].value:''):'inherit';
    const rule=registry[fnv(r.method+' '+r.url.path.join('/')+'?'+query+'|'+body+'|'+auth)];
    assert.ok(rule,'Unregistered request: '+i.name);
    assert.equal(rule[0],i.name.match(/^\[([A-Z-]+)\]/)?.[1]??null,'Classification changed: '+i.name);
}
const routes=JSON.parse(cp.execFileSync('php',['artisan','route:list','--path=api','--json','--no-interaction'],{cwd:root,encoding:'utf8',windowsHide:true}));
const coverage={auth:0,admin:0,public:0};
for(const r of routes){
    const uri=r.uri.replace(/^api\/v1\//,'');
    const pattern=new RegExp('^'+uri.split('/').map(p=>p.startsWith('{')?'[^/]+':p.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')).join('/')+'$');
    assert.ok(all.some(i=>r.method.split('|').includes(i.request.method)&&pattern.test(i.request.url.path?.join('/')||'')),'Missing '+r.method+' '+uri);
    coverage[uri.split('/')[0]]++;
}
for(const i of added){
    const p=i.request.url.path?.join('/')||'';
    if(p.startsWith('public/'))assert.equal(i.request.auth?.type,'noauth');
    if(sessionNames[fnv(i.name)]){
        assert.equal(i.request.auth?.type,'noauth');
        assert.ok(!script(i,'prerequest').includes('"access_token"].filter'));
        assert.ok(!script(i,'test').includes("Authorization: 'Bearer '"),'Bearer auxiliary request: '+i.name);
    }
}
const envDefaults={base_url:'http://127.0.0.1:8021/api/v1',spa_origin:'http://localhost:5173',allow_spa_login:'true',admin_identifier:'test@example.invalid',admin_password:'synthetic'};
function sandbox(item, overrides={}, credentials=true){
    const env=new Map(Object.entries({...envDefaults,...overrides}));
    const values=new Map(c.variable.map(v=>[v.key,v.value]));
    const local=new Map();const headers=new Map([['Authorization','Bearer should-be-removed'],['Cookie','unrelated=stale'],['X-CSRF-TOKEN','stale-csrf'],['Origin','https://unrelated.invalid']]);
    if(credentials){values.set('spa_cookie_admin','sess=encrypted');values.set('spa_csrf_admin','csrf-current');values.set('spa_authenticated_admin','true');values.set('spa_scope_admin',env.get('base_url')+'|offline|'+env.get('spa_origin'));}
    let skipped=false;let calls=0;
    const api=m=>({get:k=>m.get(k),set:(k,v)=>m.set(k,v),unset:k=>m.delete(k),toObject:()=>Object.fromEntries(m)});
    const r=item.request;
    const pm={info:{requestName:item.name},environment:{...api(env),name:'offline'},collectionVariables:api(values),
        variables:{...api(local),get:k=>local.get(k)??values.get(k)??env.get(k),replaceIn:s=>s.replace(/\{\{([^}]+)\}\}/g,(_,k)=>local.get(k)??values.get(k)??env.get(k)??'')},
        execution:{skipRequest:()=>{skipped=true;}},
        request:{method:r.method,url:{path:r.url.path,query:{all:()=>r.url.query||[]},toString:()=>r.url.raw,update:()=>{}},
            auth:r.auth?{type:r.auth.type,parameters:()=>({get:()=>r.auth.bearer?.[0]?.value})}:undefined,
            authorizeUsing:()=>{},headers:{remove:k=>headers.delete(k),upsert:h=>headers.set(h.key,h.value)},
            body:r.body?{mode:r.body.mode,raw:r.body.raw,formdata:{all:()=>r.body.formdata||[]}}:undefined},
        sendRequest:()=>{calls++;},test:()=>{},expect:()=>({to:{be:{below:()=>{}}}})};
    vm.runInNewContext(pre,{pm,console:{log:()=>{},warn:()=>{}},setTimeout:()=>{}},{timeout:1000});
    return{pm,values,headers,get skipped(){return skipped||local.get('__guard_blocked')==='1';},get calls(){return calls;}};
}
const read=added.find(i=>i.request.url.path?.join('/')==='admin/dashboard/statistics');
let s=sandbox(read);assert.equal(s.skipped,false);assert.equal(s.headers.has('Authorization'),false);assert.equal(s.headers.get('Cookie'),'sess=encrypted');assert.equal(s.headers.get('Origin'),envDefaults.spa_origin);
assert.equal(sandbox(read,{},false).skipped,true);
assert.equal(sandbox(read,{base_url:'https://remote.invalid/api/v1',allow_remote_admin:'true'}).skipped,true);
const mutation=added.find(i=>i.request.url.path?.join('/')==='admin/platform/contact-information'&&i.request.method==='PUT'&&i.name.startsWith('[PLATFORM]'));
s=sandbox(mutation,{allow_platform_writes:'true'});assert.equal(s.skipped,false);assert.equal(s.headers.get('X-CSRF-TOKEN'),'csrf-current');assert.equal(s.headers.has('Authorization'),false);
assert.equal(sandbox(mutation).skipped,true);
const edited=structuredClone(mutation);edited.request.body.raw+=' ';edited.request.body.raw=edited.request.body.raw.replace(/\{/, '{"unexpected":true,');assert.equal(sandbox(edited,{allow_platform_writes:'true'}).skipped,true);
const destructive=added.find(i=>i.request.method==='DELETE'&&i.name.startsWith('[DESTRUCTIVE]'));
assert.equal(sandbox(destructive).skipped,true);
assert.equal(sandbox(destructive,{allow_fixture_writes:'true',allow_destructive:'true'}).skipped,true);
const absentImage=added.find(i=>i.name.includes('same image again'));
assert.equal(sandbox(absentImage,{allow_fixture_writes:'true',allow_destructive:'true'}).skipped,true);
const pub=added.find(i=>i.request.url.path?.join('/')==='public/platform/about');s=sandbox(pub);assert.equal(s.skipped,false);assert.equal(s.headers.has('Authorization'),false);assert.equal(s.headers.has('Cookie'),false);assert.equal(s.headers.has('X-CSRF-TOKEN'),false);
s=sandbox(read);
s.pm.response={code:200,headers:{all:()=>[{key:'Set-Cookie',value:'sess=rotated; HttpOnly'}],get:()=>'',has:()=>false},json:()=>({success:true,data:{csrf_token:'csrf-rotated'}})};
vm.runInNewContext(script(c,'test'),{pm:s.pm,console,setTimeout:()=>{}},{timeout:1000});
assert.equal(s.values.get('spa_cookie_admin'),'sess=rotated');assert.equal(s.values.get('spa_csrf_admin'),'csrf-rotated');
const login=added.find(i=>i.request.url.path?.join('/')==='auth/session/login');
s=sandbox(login);assert.equal(s.skipped,false);
s.pm.response={code:200,headers:{all:()=>[],get:()=>'',has:()=>false},json:()=>({success:true,data:{otp_required:true,csrf_token:'pending-csrf'}})};
vm.runInNewContext(script(c,'test'),{pm:s.pm,console,setTimeout:()=>{}},{timeout:1000});
assert.equal(s.values.has('spa_authenticated_admin'),false);assert.equal(s.values.get('spa_csrf_admin'),'pending-csrf');
const otp=added.find(i=>i.request.url.path?.join('/')==='auth/session/otp/verify');
assert.equal(sandbox(otp).skipped,true);
s=sandbox(otp,{login_otp:'123456'});assert.equal(s.skipped,false);
s.values.delete('spa_authenticated_admin');
s.pm.request.url.path=['api','v1','auth','session','otp','verify'];
s.pm.response={code:200,headers:{all:()=>[],get:()=>'',has:()=>false},json:()=>({success:true,data:{user:{id:1},csrf_token:'full-csrf'}})};
vm.runInNewContext(script(c,'test'),{pm:s.pm,console,setTimeout:()=>{}},{timeout:1000});
assert.equal(s.values.get('spa_authenticated_admin'),'true');assert.equal(s.values.get('spa_csrf_admin'),'full-csrf');assert.equal(s.pm.environment.get('login_otp'),'');
for(const key of ['pub_product_id','pub_parent_category_id','pub_child_category_id','pub_supplier_id']) {
    assert.ok(added.some(item=>script(item,'test').includes("set('"+key+"'")),'Public discovery missing: '+key);
}
const logout=added.find(i=>i.request.url.path?.join('/')==='auth/session/logout');
s=sandbox(logout,{allow_session_rotation:'true'});assert.equal(s.skipped,false);
s.pm.response={code:200,headers:{all:()=>[],get:()=>'',has:()=>false},json:()=>({success:true,data:{csrf_token:'guest-csrf'}})};
vm.runInNewContext(script(c,'test'),{pm:s.pm,console,setTimeout:()=>{}},{timeout:1000});
assert.equal(s.values.has('spa_authenticated_admin'),false);assert.equal(s.values.get('spa_csrf_admin'),'guest-csrf');
console.log(JSON.stringify({requests:all.length,compiledScripts:scripts,coverage,total:routes.length,guardChecks:'PASS',cookieAndCsrfRotation:'PASS'},null,2));
