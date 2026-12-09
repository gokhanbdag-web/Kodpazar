const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const {performance}=require('node:perf_hooks');
const mode=process.argv[2];
const base='http://127.0.0.1:8092/index.php';
const fixture=JSON.parse(execFileSync('php',['tests/session-acceptance.php','load-setup',mode],{encoding:'utf8'}));
const auth={Authorization:'Bearer '+fixture.token};
async function get(route,headers=auth,method='GET',body){
    return fetch(base+'?r='+encodeURIComponent(route),{headers,method,body,redirect:'manual',signal:AbortSignal.timeout(15000)});
}
(async()=>{
    const start=performance.now(),times=[];
    await Promise.all(Array.from({length:8},async(_,lane)=>{
        for(let i=0;i<8;i++){
            const began=performance.now();
            const response=await get((lane+i)%2?'api/v1/products':'api/v1/attributes');
            assert.equal(response.status,200);
            assert.equal(response.headers.get('cache-control'),'no-store');
            assert.equal(response.headers.get('set-cookie'),null,'API must not start web session');
            assert.equal(response.headers.get('x-content-type-options'),'nosniff');
            assert.equal(response.headers.get('x-frame-options'),'DENY');
            assert.ok(response.headers.get('content-security-policy').includes("frame-ancestors 'none'"));
            const body=await response.json();assert.ok(Array.isArray(body.data)&&body.data.length<=100);
            times.push(performance.now()-began);
        }
    }));
    times.sort((a,b)=>a-b);
    const p95=times[Math.ceil(times.length*.95)-1],elapsed=performance.now()-start;
    assert.equal(times.length,64);
    assert.ok(p95<15000&&elapsed<60000,'CI load safety budget exceeded');
    assert.equal((await get('api/v1/products',{Authorization:'Bearer kp_'+'a'.repeat(64)})).status,401);
    assert.equal((await get('api/v1/orders')).status,403);
    assert.equal((await get('api/v1/products',auth,'PUT')).status,405);
    assert.equal((await fetch(base+'?r[]=dashboard',{redirect:'manual'})).status,422);
    assert.equal((await get('dashboard',{},'PUT')).status,405);
    assert.equal((await get('login',{'Content-Type':'application/x-www-form-urlencoded'},'POST','_csrf%5B%5D=bad')).status,403);
    const loginAttempts=await Promise.all(Array.from({length:12},async()=>{
        const response=await get('login',{});
        assert.equal(response.status,200);
        const cookie=response.headers.get('set-cookie').split(';')[0];
        const html=await response.text(),csrf=html.match(/name="_csrf" value="([a-f0-9]+)"/);
        assert.ok(csrf,'Login CSRF missing');
        const attempt=await get('login',{'Content-Type':'application/x-www-form-urlencoded',Cookie:cookie},'POST',new URLSearchParams({_csrf:csrf[1],email:'session13-invalid@example.invalid',password:'not-valid'}).toString());
        return attempt.status;
    }));
    assert.ok(loginAttempts.every(status=>status===401||status===429));
    assert.ok(loginAttempts.filter(status=>status===429).length>=2,'Concurrent login rate limit not enforced');
    console.log('PASS session 13 parallel HTTP load, security headers, stateless API, scope, method and CSRF: '+mode+'; count=64; p95_ms='+Math.round(p95)+'; elapsed_ms='+Math.round(elapsed));
})().catch(e=>{console.error(e);process.exitCode=1;});
