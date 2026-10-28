// Publish only sanitized real captures; unexecuted requests receive explicitly labelled schemas.
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'../..');process.chdir(root);
const target='postman/mr-ashraf-auth-v2-frontend-safe.postman_collection.json';
const c=JSON.parse(fs.readFileSync(target,'utf8'));
const walk=items=>items.flatMap(i=>i.item?walk(i.item):[i]);
const items=walk(c.item);
const scrub=value=>Array.isArray(value)?value.map(scrub):value&&typeof value==='object'
    ?Object.fromEntries(Object.entries(value).map(([key,entry])=>[key,/^(masked_email|access_token|refresh_token|remember_token|otp_token|token|csrf_token|password|current_password|password_confirmation|otp)$/i.test(key)?'<redacted>':scrub(entry)]))
    :value;
const reports=[];const captures={};const latest=new Map();const coverage=new Set();
for(const name of fs.readdirSync('postman/docs/auth-v2-frontend').filter(n=>/^http-(execution-latest|[a-z]+-execution)\.json$/.test(n))){
    const report=JSON.parse(fs.readFileSync('postman/docs/auth-v2-frontend/'+name,'utf8'));
    if(!report.privateRunDirectory||!fs.existsSync(report.privateRunDirectory+'/progress.json'))continue;
    reports.push({name,...report});
    const progress=JSON.parse(fs.readFileSync(report.privateRunDirectory+'/progress.json','utf8'));
    Object.assign(captures,fs.existsSync(report.privateRunDirectory+'/captures.json')?JSON.parse(fs.readFileSync(report.privateRunDirectory+'/captures.json','utf8')):progress.captures);
    for(const hit of progress.coverage)coverage.add(hit);
    for(const record of report.records){const old=latest.get(record.name);if(!old||record.passed||!old.passed&&record.executed)latest.set(record.name,record);}
}
let actual=0,schemas=0,missingAdded=0,existingReplaced=0;
for(const item of items){
    const oldCount=(item.response||[]).length;
    if(captures[item.name]){
        item.response=[captures[item.name]];
        try{item.response[0].body=JSON.stringify(scrub(JSON.parse(item.response[0].body)),null,4);}catch{}
        actual++;
    }else{
        const expected=Number(item.name.match(/→ (\d{3})/)?.[1]||item.event?.find(e=>e.listen==='test')?.script.exec.join('\n').match(/have.status\((\d+)\)/)?.[1]||0);
        item.response=[{
            name:'SCHEMA-DERIVED — UNVERIFIED (not an HTTP capture)',
            originalRequest:item.request,code:expected,status:'UNVERIFIED expected status; not observed',header:[],
            body:JSON.stringify({$schema:'https://json-schema.org/draft/2020-12/schema',title:'Generic API envelope only; request not executed',description:'Derived from app/Traits/ApiResponseTrait.php and bootstrap/app.php. No resource fields or example values are claimed. This document is a schema, not an actual API response.',type:'object',properties:{success:{type:'boolean'},message:{type:'string'},data:{},errors:{type:'object'}}},null,4),
            _postman_previewlanguage:'json',
        }];schemas++;
    }
    if(oldCount===0)missingAdded++;else existingReplaced++;
}
// Never export runtime credentials or session state.
for(const v of c.variable||[])if(/cookie|csrf|token|otp|password|authenticated|scope_admin/.test(v.key))v.value='';
fs.writeFileSync(target,JSON.stringify(c,null,4)+'\n');
const current=items.map(i=>latest.get(i.name)||{name:i.name,executed:false,passed:false,failures:[],skipReason:'Not executed in the selected HTTP runs'});
const routeCounts={auth:0,admin:0,public:0};for(const route of coverage){const group=route.split(' api/v1/')[1]?.split('/')[0];if(group in routeCounts)routeCounts[group]++;}
const summary={collectionRequests:items.length,actualHttpExamples:actual,schemaOnlyUnverified:schemas,missingExamplesAdded:missingAdded,existingExamplesReplaced:existingReplaced,
    finalVerificationAttempts:{executed:reports.reduce((n,r)=>n+r.executed,0),passed:reports.reduce((n,r)=>n+r.passed,0),failed:reports.reduce((n,r)=>n+r.failed,0),skipped:reports.reduce((n,r)=>n+r.skipped,0)},
    currentCollection:{executed:current.filter(r=>r.executed).length,passed:current.filter(r=>r.passed).length,failed:current.filter(r=>r.executed&&!r.passed).length,unexecuted:current.filter(r=>!r.executed).length},
    routeExecutionCoverage:routeCounts,totalExecutedRoutes:coverage.size,
    runs:reports.map(r=>({name:r.name,requests:r.requests,executed:r.executed,passed:r.passed,failed:r.failed,skipped:r.skipped})),
    remaining:current.filter(r=>!r.passed).map(r=>({name:r.name,executed:r.executed,status:r.status,reason:r.skipReason||r.failures.join('; ')}))};
fs.writeFileSync('postman/docs/auth-v2-frontend/HTTP-EXECUTION-SUMMARY.json',JSON.stringify(summary,null,2)+'\n');
console.log(JSON.stringify({...summary,remaining:undefined},null,2));
