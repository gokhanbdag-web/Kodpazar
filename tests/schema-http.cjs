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
async function form(){
    const response=await request();
    assert.equal(response.status,200);
    assert.equal(response.headers.get('cache-control'),'no-store');
    assert.equal(response.headers.get('referrer-policy'),'no-referrer');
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
    assert.equal((await request(base,route,{method:'PUT'})).status,405);
    const head=await request(base,route,{method:'HEAD'});
    assert.equal(head.status,200);assert.equal(head.headers.get('set-cookie'),null);
    const session=await form();
    const account=await request(base,'login');
    assert.equal(account.status,200);
    assert.match(account.headers.get('set-cookie'),/^kodpazar_session=/);
    const accountCsrf=(await account.text()).match(/name="_csrf" value="([a-f0-9]{64})"/);
    assert.ok(accountCsrf);
    assert.equal((await post(session,{_csrf:accountCsrf[1]})).status,403);
    assert.equal((await post(session,{operator_token:'0'.repeat(64)})).status,403);
    assert.equal((await post(session,{_csrf:''})).status,403);
    const malformed=await request(base,route,{method:'POST',headers:{Cookie:session.cookie,'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({_csrf:session.csrf,'operator_token[]':token})});
    assert.equal(malformed.status,403);
    assert.deepEqual(state(),before);
    fixture('pending');
    assert.equal((await request(base,'login')).status,503);
    assert.equal((await request(base,'api/v1/products')).status,503);
    const pending=state();
    await held('hold',async()=>{
        const start=performance.now();
        const responses=await Promise.all([post(session),post(await form())]);
        assert.ok(responses.every(r=>r.status===503));
        assert.ok(performance.now()-start<10000,'Exclusive maintenance contention must fail promptly');
    });
    assert.deepEqual(state(),pending);
    await held('db-hold',async()=>{
        const start=performance.now();
        const response=await post(session);
        assert.equal(response.status,500);
        assert.ok(performance.now()-start<25000,'Database lock wait must be bounded');
    });
    assert.deepEqual(state(),pending);
    fixture('backup-failure');
    assert.equal((await post(session)).status,500);
    const failed=state();assert.equal(failed.marker,true);assert.deepEqual(failed.pending,pending.pending);assert.equal(failed.audit,before.audit);assert.equal(failed.archives,before.archives);
    assert.equal((await request(base,'login')).status,503);
    assert.equal((await request(base,'api/v1/products')).status,503);
    assert.equal((await post(session)).status,503);
    fixture('recover-fixture');
    const result=await post(session);
    assert.equal(result.status,200);const body=await result.text();
    assert.match(body,/1 migration uygulandı/);assert.ok(!body.includes(token));
    const after=state();assert.deepEqual(after.pending,[]);assert.equal(after.marker,false);assert.equal(after.audit,before.audit+1);assert.equal(after.accounts,before.accounts);assert.equal(after.archives,before.archives+1);
    assert.equal((await post(session)).status,200);assert.deepEqual(state(),after);
    assert.equal((await request(base,'login')).status,200);
    console.log('PASS schema HTTP operator isolation, CSRF, insecure/disabled transport, pending web/API gate, parallel lock rejection, bounded database wait, backup failure and idempotent success');
})().catch(e=>{console.error(e);process.exitCode=1;});
