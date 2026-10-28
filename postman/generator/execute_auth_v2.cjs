// Real HTTP execution against a NEW workspace-local database. Never selects the development DB.
const fs = require('node:fs');
const path = require('node:path');
const cp = require('node:child_process');
const crypto = require('node:crypto');
const net = require('node:net');
const root = path.resolve(__dirname, '../..');
process.chdir(root);
if(process.argv[2])process.env.AUTHV2_HTTP_MODE=process.argv[2];
const newman = require(path.join(root,'storage/framework/testing/authv2-tools/node_modules/newman'));
const file='postman/mr-ashraf-auth-v2-frontend-safe.postman_collection.json';
const collection=JSON.parse(fs.readFileSync(file,'utf8'));
const flat=items=>items.flatMap(i=>i.item?flat(i.item):[i]);
const local={};for(const line of fs.readFileSync('.env','utf8').split(/\r?\n/)){const m=line.match(/^([A-Z_0-9]+)=(.*)$/);if(m)local[m[1]]=m[2].trim().replace(/^(['"])(.*)\1$/,'$2');}
for(const key of ['APP_KEY','ADMIN_SEED_EMAIL','ADMIN_SEED_PHONE','ADMIN_SEED_PASSWORD'])if(!local[key])throw Error('Missing local '+key+' (value withheld)');
const directory=path.join(root,'storage/framework/testing','auth-v2-http-'+crypto.randomUUID());
const storage=path.join(directory,'storage');
for(const dir of ['app/public','app/private/catalogs','framework/cache/data','framework/sessions','framework/views','logs'])fs.mkdirSync(path.join(storage,dir),{recursive:true});
const database=path.join(directory,'disposable.sqlite');fs.writeFileSync(database,'');
const env={};for(const [k,v]of Object.entries(process.env))if(/^(SystemRoot|windir|ComSpec|PATH|PATHEXT|TEMP|TMP|USERPROFILE|APPDATA|LOCALAPPDATA)$/i.test(k))env[k]=v;
Object.assign(env,{APP_ENV:'testing',APP_DEBUG:'false',APP_KEY:local.APP_KEY,APP_MAINTENANCE_DRIVER:'file',LARAVEL_STORAGE_PATH:storage,
    DB_CONNECTION:'sqlite',DB_DATABASE:database,DB_URL:'',DB_HOST:'127.0.0.1',DB_PORT:'1',DB_USERNAME:'',DB_PASSWORD:'',DB_SOCKET:'',SESSION_CONNECTION:'sqlite',SESSION_DRIVER:'database',SESSION_COOKIE:'authv2_http_session',SESSION_SECURE_COOKIE:'false',SESSION_DOMAIN:'null',SESSION_ENCRYPT:'true',CACHE_STORE:'file',QUEUE_CONNECTION:'sync',MAIL_MAILER:'array',LOG_CHANNEL:'null',
    FCM_ENABLED:'false',FCM_CREDENTIALS_PATH:'',FCM_PROJECT_ID:'',CLOUDFLARE_ACCOUNT_ID:'',CLOUDFLARE_BROWSER_RUN_TOKEN:'',FILESYSTEM_DISK:'local',AUTH_SESSION_ENABLED:'true',ADMIN_SPA_ORIGINS:'http://localhost:5173',CORS_ALLOWED_ORIGINS:'http://localhost:5173,http://localhost:5174',AUTHV2_HTTP_DIRECTORY:directory,BCRYPT_ROUNDS:'4',CATALOG_ENABLED:'false',LOG_CHANNEL:'single',
    ADMIN_SEED_EMAIL:local.ADMIN_SEED_EMAIL,ADMIN_SEED_PHONE:local.ADMIN_SEED_PHONE,ADMIN_SEED_PASSWORD:local.ADMIN_SEED_PASSWORD});
if(process.env.AUTHV2_HTTP_MODE==='expiry')env.ADMIN_SESSION_IDLE_MINUTES='1';
if(process.env.AUTHV2_HTTP_MODE==='unsafe')env.AUTHV2_HTTP_UNSAFE='1';
if(process.env.AUTHV2_HTTP_MODE==='lockout')env.AUTHV2_HTTP_CLIENT_IPS='1';
const provision=cp.spawnSync('php',['tests/Fixtures/auth-v2-http.php','provision'],{cwd:root,env,encoding:'utf8',windowsHide:true});
if(provision.status!==0||!provision.stdout.includes('Isolated HTTP database provisioned'))throw Error('Disposable provisioning did not complete (details withheld).');
console.log('Verified new disposable SQLite HTTP target; mail captured, external HTTP blocked.');
let values={base_url:'',spa_origin:'http://localhost:5173',admin_identifier:local.ADMIN_SEED_EMAIL,admin_password:local.ADMIN_SEED_PASSWORD,admin_email:local.ADMIN_SEED_EMAIL,admin_phone:local.ADMIN_SEED_PHONE,
    public_delay_ms:'550',catalog_enabled_expected:'false',new_email:'http-new-admin@example.invalid',new_phone:'01099999999',expiry_wait_seconds:'65'};
for(const k of ['allow_spa_login','allow_session_rotation','allow_fixture_writes','allow_destructive','allow_manual_uploads','allow_platform_writes','allow_platform_image_writes','allow_catalog_generation','allow_notification_events','allow_otp_flows','allow_identifier_checks','allow_rate_limit_tests'])values[k]='true';
if(process.env.AUTHV2_HTTP_MODE==='expiry')values.allow_slow_expiry_tests='true';
if(process.env.AUTHV2_HTTP_MODE==='unsafe')values.allow_unsafe_config_check='true';
if(process.env.AUTHV2_HTTP_MODE==='lockout')values.allow_lockout_tests='true';
let variables=collection.variable;
const deviceCodes={};
let pendingDevice;
const records=[];const routeHits=new Set();const captures={};
const sanitize=value=>{
    if(Array.isArray(value))return value.map(sanitize);
    if(value&&typeof value==='object')return Object.fromEntries(Object.entries(value).map(([k,v])=>[k,/^(access_token|remember_token|refresh_token|otp_token|token|csrf_token|password|current_password|password_confirmation|otp)$/i.test(k)?'<redacted>':sanitize(v)]));
    if(typeof value==='string'){let s=value;for(const secret of [local.ADMIN_SEED_EMAIL,local.ADMIN_SEED_PHONE,local.ADMIN_SEED_PASSWORD,local.APP_KEY,...Object.entries(values).filter(([k])=>/token|cookie|csrf/.test(k)).map(([,v])=>v),...variables.filter(v=>/token|cookie|csrf/.test(v.key)).map(v=>v.value)])if(typeof secret==='string'&&secret.length>5)s=s.split(secret).join('<redacted>');return s.replace(/[A-Za-z0-9_+\/=|-]{48,}/g,'<redacted>');}
    return value;
};
function mail(){try{return JSON.parse(fs.readFileSync(path.join(directory,'mail.json'),'utf8'));}catch{return {};}}
async function execute(item){
    const codes=mail();
    if(pendingDevice){deviceCodes[pendingDevice]=codes.login;pendingDevice=undefined;}
    const scripts=(item.event||[]).flatMap(e=>e.script.exec).join('\n');
    const device=scripts.match(/get\('spa_cookie_([a-z]+)'\)/)?.[1]||'admin';
    values.login_otp=deviceCodes[device]||codes.login||'';values.step_up_otp=codes.step_up||'';
    const purpose=item.request.url.raw.includes('change-email')?'change_email':item.request.url.raw.includes('change-phone')?'change_phone':'password_reset';values.otp=codes[purpose]||'';
    const input={...collection,variable:variables,item:[item]};
    const record={name:item.name,method:item.request.method,path:(item.request.url.path||[]).join('/'),executed:false,passed:false,failures:[]};
    let scriptVariables;
    let scriptEnvironment;
    await new Promise(resolve=>{
        const run=newman.run({collection:input,environment:{name:'Auth V2 disposable HTTP',values:Object.entries(values).map(([key,value])=>({key,value,enabled:true}))},reporters:[],workingDir:path.join(root,'postman'),timeoutRequest:15000,timeoutScript:75000},(err,summary)=>{
            if(err)record.failures.push('Runner error');
            if(summary){values=scriptEnvironment||Object.fromEntries(summary.environment.values.toJSON().filter(v=>!v.disabled).map(v=>[v.key,v.value]));variables=scriptVariables||summary.collection.variables.toJSON();
                record.failures.push(...summary.run.failures.map(f=>sanitize(f.error?.message||f.error?.name||'Assertion failed')));
            }
            record.passed=record.executed&&record.failures.length===0;
            records.push(record);resolve();
        });
        run.on('script',(_,args)=>{
            if(args.execution?.collectionVariables)scriptVariables=args.execution.collectionVariables.values.toJSON();
            if(args.execution?.environment)scriptEnvironment=Object.fromEntries(args.execution.environment.values.toJSON().map(v=>[v.key,v.value]));
        });
        run.on('console',(_,args)=>{ const message=(args.messages||[]).join(' '); if (/SKIPPED|SAFETY GUARD/.test(message)) record.skipReason=sanitize(message); });
        run.on('request',(err,args)=>{
            if(args.cursor?.scriptId)return;
            if(err||!args.response){record.failures.push('HTTP transport error');return;}
            const url=args.request.url.toString();if(!url.startsWith(values.base_url+'/'))return;
            record.executed=true;record.status=args.response.code;
            if(process.env.AUTHV2_HTTP_MODE==='lockout'&&args.response.json().errors?.code!=='LOGIN_LOCKED')record.failures.push('Account lockout was not enforced');
            if(record.status===429){try{record.retryAfter=args.response.json().errors?.retry_after_seconds;}catch{}}
            if(args.request.url.toString().split('?')[0].endsWith('/auth/session/login')&&args.response.code===200)pendingDevice=device;
            let body;try{body=sanitize(args.response.json());}catch{body=String(args.response.headers.get('Content-Type')||'').includes('pdf')?'[Binary PDF; content omitted]':sanitize(args.response.text().slice(0,1000));}
            const headers=args.response.headers.toJSON().filter(h=>!['set-cookie','authorization'].includes(h.key.toLowerCase())).map(h=>({key:h.key,value:sanitize(h.value)}));
            captures[item.name]={name:'HTTP verified — '+args.response.code+' (sanitized)',originalRequest:structuredClone(item.request),status:args.response.status,code:args.response.code,header:headers,body:typeof body==='string'?body:JSON.stringify(body,null,4),_postman_previewlanguage:'json'};
            const routes=JSON.parse(fs.readFileSync(path.join(directory,'routes.json'),'utf8'));
            const pathname=new URL(url).pathname.replace(/^\/api\/v1\//,'');
            for(const r of routes){const p=r.uri.replace(/^api\/v1\//,'');const re=new RegExp('^'+p.split('/').map(s=>s.startsWith('{')?'[^/]+':s.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')).join('/')+'$');if(r.method.split('|').includes(args.request.method)&&re.test(pathname))routeHits.add(r.method+' '+r.uri);}
        });
    });
    if(records.length%20===0||record.failures.length)console.log(JSON.stringify({at:records.length,name:record.name.slice(0,100),status:record.status,executed:record.executed,passed:record.passed,failures:record.failures.slice(0,2)}));
    fs.writeFileSync(path.join(directory,'progress.json'),JSON.stringify({records,captures,coverage:[...routeHits]},null,2));
}
async function executeBatch(items){
    const batch=items.map(item=>({item,record:{name:item.name,method:item.request.method,path:(item.request.url.path||[]).join('/'),executed:false,passed:false,failures:[]}}));
    let current;
    await new Promise(resolve=>{
        const run=newman.run({collection:{...collection,variable:variables,item:items},environment:{name:'Auth V2 disposable HTTP',values:Object.entries(values).map(([key,value])=>({key,value,enabled:true}))},reporters:[],workingDir:path.join(root,'postman'),timeoutRequest:15000,timeoutScript:75000},(err,summary)=>{
            if(err)console.log('Batch runtime error (details withheld).');
            for(const failure of summary?.run.failures||[]){const entry=batch[failure.cursor?.position];if(entry)entry.record.failures.push(sanitize(failure.error?.message||'Script failed'));}
            for(const entry of batch){entry.record.passed=entry.record.executed&&entry.record.failures.length===0;records.push(entry.record);}
            resolve();
        });
        run.on('beforeItem',(_,args)=>{current=batch[args.cursor.position];});
        run.on('console',(_,args)=>{const message=(args.messages||[]).join(' ');if(current&&/SKIPPED|SAFETY GUARD/.test(message))current.record.skipReason=sanitize(message);});
        run.on('request',(err,args)=>{
            if(args.cursor?.scriptId||err||!args.response)return;
            const entry=batch[args.cursor.position];if(!entry)return;
            const record=entry.record;record.executed=true;record.status=args.response.code;
            let body;try{body=JSON.stringify(sanitize(args.response.json()),null,4);}catch{body='[Non-JSON response; binary content omitted]';}
            captures[entry.item.name]={name:'HTTP verified — '+args.response.code+' (sanitized)',originalRequest:structuredClone(entry.item.request),status:args.response.status,code:args.response.code,header:args.response.headers.toJSON().filter(h=>!['set-cookie','authorization'].includes(h.key.toLowerCase())).map(h=>({key:h.key,value:sanitize(h.value)})),body,_postman_previewlanguage:'json'};
            const pathname=new URL(args.request.url.toString()).pathname.replace(/^\/api\/v1\//,'');
            for(const r of JSON.parse(fs.readFileSync(path.join(directory,'routes.json'),'utf8'))){const p=r.uri.replace(/^api\/v1\//,'');const re=new RegExp('^'+p.split('/').map(s=>s.startsWith('{')?'[^/]+':s.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')).join('/')+'$');if(r.method.split('|').includes(args.request.method)&&re.test(pathname))routeHits.add(r.method+' '+r.uri);}
        });
        run.on('item',(_,args)=>{const entry=batch[args.cursor.position];if(entry&&(args.cursor.position+1)%40===0)console.log(JSON.stringify({batch:args.cursor.position+1,name:entry.item.name.slice(0,75),status:entry.record.status}));});
    });
    fs.writeFileSync(path.join(directory,'progress.json'),JSON.stringify({records,captures,coverage:[...routeHits]},null,2));
}
async function main(){
    const probe=net.createServer();await new Promise(r=>probe.listen(0,'127.0.0.1',r));const port=probe.address().port;await new Promise(r=>probe.close(r));values.base_url='http://127.0.0.1:'+port+'/api/v1';env.APP_URL='http://127.0.0.1:'+port;
    const routes=cp.spawnSync('php',['artisan','route:list','--path=api','--json','--no-interaction'],{cwd:root,env,encoding:'utf8'});if(routes.status!==0)throw Error('Route inventory failed');fs.writeFileSync(path.join(directory,'routes.json'),routes.stdout);
    const server=cp.spawn('php',['-S','127.0.0.1:'+port,'tests/Fixtures/auth-v2-http.php'],{cwd:root,env,stdio:'ignore',windowsHide:true,detached:true});
    server.unref();
    fs.writeFileSync(path.join(directory,'server.json'),JSON.stringify({pid:server.pid,port}));
    process.once('SIGINT',()=>{server.kill();process.exit(130);});
    await new Promise(r=>setTimeout(r,800));
    try{
        if(process.env.AUTHV2_HTTP_MODE==='serve'){
            const safeValues=Object.fromEntries(Object.entries(values).map(([key,value])=>[key,/password|identifier|email|phone|otp|token/.test(key)?'':key.startsWith('allow_')?'false':value]));
            safeValues.allow_spa_login='true';safeValues.allow_session_rotation='true';
            const output={name:'MR Ashraf Auth V2 — disposable localhost',values:Object.entries(safeValues).map(([key,value])=>({key,value,type:/password|identifier|otp|token/.test(key)?'secret':'default',enabled:true})),_postman_variable_scope:'environment'};
            fs.writeFileSync('postman/environments/auth-v2-local.postman_environment.json',JSON.stringify(output,null,4)+'\n');
            fs.writeFileSync('postman/docs/auth-v2-frontend/http-local-server.json',JSON.stringify({pid:server.pid,port,directory,base_url:values.base_url,services:'mail fake; FCM disabled; external HTTP blocked'},null,2));
            console.log('Disposable localhost server ready; non-secret Postman environment exported.');
            return;
        }
        if(process.env.AUTHV2_HTTP_MODE==='auth'){
            let cookie='',csrf='',access='',refresh='';
            let identifier=local.ADMIN_SEED_EMAIL;
            const hit=async(method,uri,body,expected,kind='session')=>{
                const headers={Accept:'application/json'};
                if(body!==undefined)headers['Content-Type']='application/json';
                if(kind==='session'){headers.Origin=values.spa_origin;if(cookie)headers.Cookie=cookie;if(csrf)headers['X-CSRF-TOKEN']=csrf;}
                if(kind==='access')headers.Authorization='Bearer '+access;
                if(kind==='refresh')headers.Authorization='Bearer '+refresh;
                const response=await fetch(values.base_url+'/'+uri,{method,headers,body:body===undefined?undefined:JSON.stringify(body)});
                const j=await response.json();
                await new Promise(resolve=>setTimeout(resolve,75));
                const next=response.headers.getSetCookie?.()[0];if(next&&kind==='session')cookie=next.split(';')[0];
                if(j.data?.csrf_token)csrf=j.data.csrf_token;
                const name='HTTP auth probe '+method+' '+uri;
                records.push({name,method,path:uri,executed:true,status:response.status,passed:response.status===expected,failures:response.status===expected?[]:['Expected '+expected+' got '+response.status]});
                const routeList=JSON.parse(routes.stdout);for(const r of routeList)if(r.uri==='api/v1/'+uri&&r.method.split('|').includes(method))routeHits.add(r.method+' '+r.uri);
                captures[name]={name:'HTTP verified — '+response.status+' (sanitized)',code:response.status,status:response.statusText,header:[],body:JSON.stringify(sanitize(j),null,4)};
                fs.writeFileSync(path.join(directory,'progress.json'),JSON.stringify({records,captures,coverage:[...routeHits]},null,2));
                if(response.status!==expected)console.log(JSON.stringify({name,status:response.status,expected}));
                return j;
            };
            const bearerLogin=async()=>{const j=await hit('POST','auth/login',{identifier,password:local.ADMIN_SEED_PASSWORD},200,'public');await hit('POST','auth/login/resend',{otp_token:j.data.otp_token},429,'public');const token=await hit('POST','auth/login/verify',{otp_token:j.data.otp_token,code:mail().login},200,'public');access=token.data.access_token;refresh=token.data.remember_token;};
            await hit('GET','auth/csrf',undefined,200);
            await hit('POST','auth/session/login',{identifier,password:local.ADMIN_SEED_PASSWORD},200);
            await hit('POST','auth/session/otp/resend',{},429);
            await hit('GET','admin/products',undefined,401);
            await hit('POST','auth/session/otp/verify',{code:mail().login},200);
            await hit('GET','auth/session',undefined,200);
            await hit('GET','auth/me',undefined,200);
            await hit('POST','auth/session/confirm/otp',{},200);
            await hit('POST','auth/session/confirm',{password:local.ADMIN_SEED_PASSWORD,code:mail().step_up},200);
            await hit('POST','auth/session/logout-all',{},200);
            await hit('POST','auth/session/logout',{},200);
            await bearerLogin();
            await hit('POST','auth/refresh',{},403,'access');
            const rotated=await hit('POST','auth/refresh',{},200,'refresh');access=rotated.data.access_token;refresh=rotated.data.remember_token;
            await hit('GET','admin/products',undefined,200,'access');
            const newEmail='http-admin-changed@example.invalid';
            await hit('POST','auth/change-email',{current_password:local.ADMIN_SEED_PASSWORD,new_email:newEmail,new_email_confirmation:newEmail},200,'access');
            await hit('POST','auth/change-email/verify',{otp:mail().change_email},200,'access');identifier=newEmail;
            await bearerLogin();
            await hit('POST','auth/change-phone',{current_password:local.ADMIN_SEED_PASSWORD,new_phone:'01099999999',new_phone_confirmation:'01099999999'},200,'access');
            await hit('POST','auth/change-phone/verify',{otp:mail().change_phone},200,'access');
            await bearerLogin();
            await hit('POST','auth/change-password',{current_password:local.ADMIN_SEED_PASSWORD,password:'HttpDisposablePassword!42',password_confirmation:'HttpDisposablePassword!42'},200,'access');
            await hit('POST','auth/forgot-password',{identifier},200,'public');
            const grant=await hit('POST','auth/verify-otp',{identifier,otp:mail().password_reset},200,'public');
            await hit('POST','auth/reset-password',{identifier,token:grant.data.token,password:local.ADMIN_SEED_PASSWORD,password_confirmation:local.ADMIN_SEED_PASSWORD},200,'public');
            await bearerLogin();
            await hit('POST','auth/logout',{},200,'access');
            await hit('GET','admin/products',undefined,401,'access');
        } else {
        if(process.env.AUTHV2_HTTP_MODE==='lockout'){
            for(let i=1;i<=10;i++){
                const response=await fetch(values.base_url+'/auth/login',{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-AuthV2-Test-IP':'198.51.100.'+i},body:JSON.stringify({identifier:local.ADMIN_SEED_EMAIL,password:'WrongDisposablePassword!'})});
                if(response.status!==422)throw Error('Lockout priming did not reach the account password check');
                records.push({name:'HTTP account-lockout priming '+i,method:'POST',path:'auth/login',executed:true,status:422,passed:true,failures:[]});
            }
        }
        const reusable=collection.item.find(i=>i.name==='React Admin Session');
        const reusableFlat=flat(reusable.item);
        const targetedItems=[...flat(reusable.item.find(i=>i.name==='Login once').item),reusableFlat.find(i=>i.name.includes('full list, pick one for delivery tests')),...flat(reusable.item.find(i=>i.name.startsWith('10 ')).item),reusableFlat.find(i=>i.name.includes('delivery on with days and one governorate')),...flat(reusable.item.find(i=>i.name.startsWith('12 ')).item)];
        const section=process.env.AUTHV2_HTTP_MODE==='targeted'
            ? {item:targetedItems}
            : process.env.AUTHV2_HTTP_MODE==='lockout'
            ? {item:flat(collection.item.find(i=>i.name.startsWith('09 ')).item).filter(i=>i.name.startsWith('[LOCKOUT]'))}
            : process.env.AUTHV2_HTTP_MODE==='unsafe'
            ? {item:flat(collection.item.find(i=>i.name.startsWith('09 ')).item).filter(i=>i.name.startsWith('[MANUAL-CONFIG]'))}
            : process.env.AUTHV2_HTTP_MODE==='rates'
            ? {item:flat(collection.item.find(i=>i.name.startsWith('09 ')).item).filter(i=>i.name.startsWith('[RATE-LIMIT]'))}
            : process.env.AUTHV2_HTTP_MODE==='expiry'
            ? {item:flat(collection.item.find(i=>i.name.startsWith('09 ')).item).filter(i=>i.name.startsWith('[MANUAL-EXPIRY]'))}
            : ['profiles','recovery','security'].includes(process.env.AUTHV2_HTTP_MODE)
            ? {item:[{item:flat(collection.item.find(i=>i.name.startsWith('05 ')).item).slice(0,2)},collection.item.find(i=>i.name.startsWith(({profiles:'07 ',recovery:'06 ',security:'08 '})[process.env.AUTHV2_HTTP_MODE]))]}
            : process.env.AUTHV2_HTTP_MODE==='cursors'
            ? {item:flat(collection.item.find(i=>i.name==='React Admin Session').item).filter(i=>/public\/suppliers — cursor traversal|public\/suppliers — same cursor after search|GET \/public\/notifications/.test(i.name))}
            : process.env.AUTHV2_HTTP_MODE==='sessions'
            ? {item:[collection.item.find(i=>i.name.startsWith('00 ')),{item:flat(collection.item.find(i=>i.name.startsWith('05 ')).item).slice(0,2)},...collection.item.filter(i=>/^(01 |02 |03 |04 )/.test(i.name))]}
            : process.env.AUTHV2_HTTP_MODE==='bearer'
            ? collection.item.find(i=>i.name.startsWith('05 '))
            : collection.item.find(i=>i.name==='React Admin Session');
        const all=flat(section.item);
        const limit=Number(process.env.AUTHV2_HTTP_LIMIT||0);
        if(process.env.AUTHV2_HTTP_MODE==='batch'){
            for(const item of all.slice(0,3))await execute(item);
            await executeBatch(all.slice(3));
        }else for(const item of limit?all.slice(0,limit):all){
            await execute(item);
            const last=records.at(-1);
            if(last.status===429&&last.retryAfter>0&&last.retryAfter<=180&&item.name.includes('→ 200')){
                console.log('Respecting server cooldown before one automatic retry ('+last.retryAfter+' seconds).');
                await new Promise(resolve=>setTimeout(resolve,(last.retryAfter+1)*1000));
                await execute(item);
            }
        }
        }
        const report={requests:records.length,executed:records.filter(r=>r.executed).length,passed:records.filter(r=>r.passed).length,failed:records.filter(r=>r.executed&&!r.passed).length,skipped:records.filter(r=>!r.executed).length,routeCoverage:routeHits.size,records};
        fs.writeFileSync(path.join(directory,'report.json'),JSON.stringify(report,null,2));
        const reportName=process.env.AUTHV2_HTTP_MODE&&process.env.AUTHV2_HTTP_MODE!=='batch'?'http-'+process.env.AUTHV2_HTTP_MODE+'-execution.json':'http-execution-latest.json';
        fs.writeFileSync(path.join(root,'postman/docs/auth-v2-frontend',reportName),JSON.stringify({...report,privateRunDirectory:directory},null,2));
        fs.writeFileSync(path.join(directory,'captures.json'),JSON.stringify(captures,null,2));
        for(const item of flat(collection.item))if(captures[item.name])item.response=[captures[item.name]];
        if(!process.env.AUTHV2_HTTP_MODE)fs.writeFileSync(file,JSON.stringify(collection,null,4)+'\n');
        console.log(JSON.stringify({...report,records:undefined}));
    }finally{if(process.env.AUTHV2_HTTP_MODE!=='serve')server.kill();}
}
main().catch(error=>{console.error('HTTP execution stopped: '+sanitize(error.message));process.exitCode=1;});
