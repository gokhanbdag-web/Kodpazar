const assert=require('node:assert/strict');
const {spawn,execFileSync}=require('node:child_process');
const {once}=require('node:events');
const {performance}=require('node:perf_hooks');
const token=process.env.KP_SCHEMA_TEST_TOKEN;
const base='http://127.0.0.1:8094/index.php';
const insecure='http://127.0.0.1:8095/index.php';
const disabled='http://127.0.0.1:8096/index.php';
const route='schema-update';
function fixture(phase){return execFileSync('php',['tests/schema-http-fixture.php',phase],{encoding:'utf8',timeout:30000});}
function state(){return JSON.parse(fixture('state'));}
function request(url=base,r=route,options={}){
    return fetch(url+'?r='+encodeURIComponent(r),{redirect:'manual',signal:AbortSignal.timeout(45000),...options});
}
function assertPrivateCache(response){
    const directives=(response.headers.get('cache-control')||'').split(',').map(v=>v.trim().toLowerCase());
    for(const directive of ['no-store','no-cache','must-revalidate'])assert.ok(directives.includes(directive),'Missing private response cache directive: '+directive);
    assert.ok(!directives.includes('public'),'Operator response must not be public-cacheable');
}
async function form(){
    const response=await request();
    assert.equal(response.status,200);
    assertPrivateCache(response);
    assert.equal(response.headers.get('referrer-policy'),'no-referrer');
    assert.match(response.headers.get('strict-transport-security'),/max-age=31536000/);
    const cookie=response.headers.get('set-cookie');
    assert.ok(cookie.startsWith('kodpazar_schema_operator='));
    assert.match(cookie,/secure/i);assert.match(cookie,/httponly/i);assert.match(cookie,/samesite=lax/i);
    const html=await response.text();
    const csrf=html.match(/name="_csrf" value="([a-f0-9]{64})"/);
    assert.ok(csrf);assert.ok(!html.includes(token));
    return {cookie:cookie.split(';')[0],csrf:csrf[1]};
}
async function post(session,values={}){
    return request(base,route,{method:'POST',headers:{Cookie:session.cookie,'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({_csrf:session.csrf,operator_token:token,...values})});
}
async function held(phase,fn){
    const child=spawn('php',['tests/schema-http-fixture.php',phase],{stdio:['pipe','pipe','inherit']});
    const closed=once(child,'exit');
    try{
        const [chunk]=await Promise.race([once(child.stdout,'data'),closed.then(()=>{throw new Error('Lock fixture exited before ready');})]);
        assert.equal(chunk.toString().trim(),'ready');
        return await fn();
    }finally{child.stdin.end();await closed;}
}
(async()=>{
    assert.match(token,/^[a-f0-9]{64}$/);
    const before=state();assert.deepEqual(before.pending,[]);
    assert.equal((await request(insecure,route,{headers:{'X-Forwarded-Proto':'https'}})).status,404);
    assert.equal((await request(disabled)).status,404);
    const methodRejected=await request(base,route,{method:'PUT'});
    assert.equal(methodRejected.status,405);
    assert.equal(methodRejected.headers.get('allow'),'GET, HEAD, POST');
    const head=await request(base,route,{method:'HEAD'});
    assert.equal(head.status,200);assert.equal(head.headers.get('set-cookie'),null);
    const session=await form();
    const account=await request(base,'login');
    assert.equal(account.status,200);
    const accountCookie=account.headers.get('set-cookie');
    assert.match(accountCookie,/^kodpazar_session=/);
    const accountCsrf=(await account.text()).match(/name="_csrf" value="([a-f0-9]{64})"/);
    assert.ok(accountCsrf);
    const crossCsrf=await post(session,{_csrf:accountCsrf[1]});
    assert.equal(crossCsrf.status,403);assertPrivateCache(crossCsrf);
    // Replaying an actual account session identifier under the operator cookie name
    // must not recover account-session data from a shared storage backend.
    const renamedAccountCookie=accountCookie.split(';')[0].replace(/^kodpazar_session=/,'kodpazar_schema_operator=');
    assert.equal((await post({cookie:renamedAccountCookie,csrf:accountCsrf[1]})).status,403);
    assert.equal((await post({cookie:accountCookie.split(';')[0],csrf:accountCsrf[1]})).status,403);
    assert.equal((await post(session,{operator_token:'0'.repeat(64)})).status,403);
    assert.equal((await post(session,{_csrf:''})).status,403);
    const malformed=await request(base,route,{method:'POST',headers:{Cookie:session.cookie,'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({_csrf:session.csrf,'operator_token[]':token})});
    assert.equal(malformed.status,403);
    assert.deepEqual(state(),before);
    // A trusted version with pending migrations is upgraded by the first ordinary PHP request.
    fixture('pending');
    assert.equal((await request(base,'login')).status,200);
    const automaticAfter=state();
    assert.deepEqual(automaticAfter.pending,[]);
    assert.equal(automaticAfter.marker,false);
    assert.equal(automaticAfter.audit,before.audit+1);
    assert.equal(automaticAfter.accounts,before.accounts);
    assert.equal(automaticAfter.archives,before.archives+1);
    assert.equal((await request(base,'login')).status,200);
    assert.deepEqual(state(),automaticAfter);
    // Recreate one pending migration to independently exercise the explicit operator recovery route.
    fixture('pending');
    const beforeManual=state();
    const pending=state();
    const parallelSession=await form();
    assert.notEqual(parallelSession.cookie,session.cookie);
    await held('hold',async()=>{
        const start=performance.now();
        const responses=await Promise.all([post(session),post(parallelSession)]);
        assert.ok(responses.every(r=>r.status===503));
        assert.ok(performance.now()-start<10000,'Exclusive maintenance contention must fail promptly');
    });
    assert.deepEqual(state(),pending);
    await held('db-hold',async()=>{
        const start=performance.now();
        const response=await post(session);
        assert.equal(response.status,500);
        const elapsed=performance.now()-start;
        assert.ok(elapsed>=8000&&elapsed<25000,'Database lock wait must actually reach the configured timeout; elapsed='+Math.round(elapsed));
    });
    assert.deepEqual(state(),pending);
    fixture('backup-failure');
    assert.equal((await post(session)).status,500);
    const failed=state();assert.equal(failed.marker,true);assert.deepEqual(failed.pending,pending.pending);assert.equal(failed.audit,beforeManual.audit);assert.equal(failed.archives,beforeManual.archives);
    assert.equal((await request(base,'login')).status,503);
    assert.equal((await request(base,'api/v1/products')).status,503);
    assert.equal((await post(session)).status,503);
    fixture('recover-fixture');
    const result=await post(session);
    assert.equal(result.status,200);assertPrivateCache(result);const body=await result.text();
    assert.match(body,/1 migration uygulandı/);assert.ok(!body.includes(token));
    const after=state();assert.deepEqual(after.pending,[]);assert.equal(after.marker,false);assert.equal(after.audit,beforeManual.audit+1);assert.equal(after.accounts,beforeManual.accounts);assert.equal(after.archives,beforeManual.archives+1);
    assert.equal((await post(session)).status,200);assert.deepEqual(state(),after);
    assert.equal((await request(base,'login')).status,200);
    console.log('PASS schema HTTP operator isolation, CSRF, insecure/disabled transport, pending web/API gate, parallel lock rejection, bounded database wait, backup failure and idempotent success');
})().catch(e=>{console.error(e);process.exitCode=1;});
