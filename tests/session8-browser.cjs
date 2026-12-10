const assert=require('node:assert/strict');
const fs=require('node:fs');
const crypto=require('node:crypto');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
const mode=process.argv[2];
const base='http://127.0.0.1:8091/index.php';
const url=(route,extra='')=>base+'?r='+encodeURIComponent(route)+extra;
const phase=(...args)=>JSON.parse(execFileSync('php',['tests/session8-state.php',...args],{encoding:'utf8'}));
const setup=phase('setup');assert.equal(setup.mode,mode);
const log=process.env.KODPAZAR_STORAGE+'/session8-mail.log';
const password='Session8Password123!';
const sign=(secret,body)=>crypto.createHmac('sha256',Buffer.from(secret,'hex')).update(body).digest('hex');
(async()=>{
 const browser=await chromium.launch({headless:true});
 try{
  const ctx=await browser.newContext({viewport:{width:1366,height:900}});
  const page=await ctx.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
  const open=async(route,status=200,extra='')=>assert.equal((await page.goto(url(route,extra))).status(),status,route);
  const csrf=()=>page.locator('input[name=_csrf]').first().getAttribute('value');
  const post=async(route,form,status=303)=>{
    const response=await ctx.request.post(url(route),{form:{_csrf:await csrf(),...form},maxRedirects:0});
    assert.equal(response.status(),status,route+' '+JSON.stringify(form).replace(password,'[fixture password]')+' '+(await response.text()).slice(0,200));return response;
  };
  const event=async(data,status=200,bad=false)=>{
    const stamp=String(Math.floor(Date.now()/1000)),body=JSON.stringify(data);
    const sig=bad?'0'.repeat(64):sign(process.env.KODPAZAR_BILLING_WEBHOOK_KEY,stamp+'.'+body);
    const response=await ctx.request.post(url('billing-webhook'),{data:body,headers:{'Content-Type':'application/json','X-KP-Timestamp':stamp,'X-KP-Signature':sig}});
    assert.equal(response.status(),status,'gateway event '+data.event_id+' '+await response.text());
  };
  const mailCode=()=>{
    const s=fs.readFileSync(log,'utf8');const last=s.split('---MESSAGE---').filter(x=>x.trim()).pop();
    const matches=last.match(/[a-f0-9]{64}/g);assert.ok(matches?.length);return matches[matches.length-1];
  };
  const login=async(email)=>{
    await open('login');await post('login',{email,password});await open('dashboard');
  };
  const snap=()=>phase('snapshot');
  await open('login');
  if(mode!=='saas'){
    for(const r of ['plans-public','purchase','purchase-status','purchase-activate'])await open(r,404);
    await open('login');await post('purchase',{company:'Denied',email:'denied@example.invalid',plan_id:'1',months:'1'},404);
    await event({event_id:'denied'},404);
    if(mode==='personal'){await open('register',404);}
    else{
      await open('register');
      await post('register',{action:'request',company:'Free session 8',email:'session8-free@example.invalid',password});
      const code=mailCode();await open('register');
      await post('register',{action:'verify',email:'session8-free@example.invalid',password,code});
      assert.equal(phase('free-approve').approved,true);
      await login('session8-free@example.invalid');await open('products');await open('billing',404);
    }
    assert.deepEqual(errors,[]);console.log('PASS session 8 mode isolation: '+mode);return;
  }
  const p=setup.plans;
  assert.equal(await page.locator('a[href*="register"]').count(),0,'paid login has no registration');
  await open('register',404);await open('login');await post('register',{action:'request',company:'Denied',email:'denied@example.invalid',password},404);
  await open('plans-public');assert.equal(await page.locator('a[href*="register"]').count(),0);
  await open('purchase');assert.equal(await page.locator('input[name=password]').count(),0,'no prepayment password');
  await post('purchase',{company:'Session 8',email:'session8@example.invalid',plan_id:String(p.zero),months:'1'},422);
  await post('purchase',{company:'Session 8',email:'session8@example.invalid',plan_id:String(p.basic),months:'1'});
  await open('purchase-status');
  const checkout=new URL(await page.getByRole('link',{name:'Güvenli ödeme sayfasına git'}).getAttribute('href'));
  const payload=Buffer.from(checkout.searchParams.get('payload'),'base64').toString();
  assert.equal(checkout.searchParams.get('signature'),sign(process.env.KODPAZAR_CHECKOUT_KEY,payload));
  assert.equal(checkout.hostname,'checkout.example.invalid');
  const intent=JSON.parse(payload);
  assert.equal(intent.amount,'100.00');assert.equal(intent.plan_id,p.basic);assert.equal(intent.months,1);assert.ok(Number.isInteger(intent.expires_at)&&intent.expires_at>Date.now()/1000);
  assert.ok(!payload.includes('session8@example.invalid'),'no PII in checkout URL');
  let s=snap();assert.equal(s.tenant,0);assert.equal(s.firms,setup.firms);assert.equal(s.owners,setup.owners);
  await open('purchase-activate');
  await post('purchase-activate',{intent_id:intent.intent_id,code:'a'.repeat(64),password,confirmation:password},422);
  const paid={intent_id:intent.intent_id,plan_id:p.basic,months:1,amount:'100.00',currency:'TRY',status:'paid',reference:'session8-purchase',event_id:'session8-purchase'};
  await event(paid,401,true);
  await event({...paid,amount:'0.01'},409);
  await event({...paid,months:12},409);
  await event({...paid,plan_id:p.higher},409);
  await event({...paid,currency:'USD'},422);
  await event(paid);s=snap();assert.equal(s.intent.state,'paid');assert.equal(s.tenant,0);assert.equal(s.firms,setup.firms);
  let finance=phase('finance',String(p.basic));assert.equal(Number(finance.amount),100);assert.equal(Number(finance.unactivated_amount),100);assert.equal(Number(finance.mrr),0);
  const firstCode=mailCode();await event(paid);assert.equal(mailCode(),firstCode,'replay cannot rotate activation');
  await event({...paid,amount:'99.00'},409);
  assert.ok(snap().reviews>=4,'signed mismatches are recorded for reconciliation');
  phase('expire-activation',intent.intent_id);await open('purchase-activate');
  await post('purchase-activate',{intent_id:intent.intent_id,code:firstCode,password,confirmation:password},422);
  await post('purchase-activate',{action:'resend',intent_id:intent.intent_id,email:'session8@example.invalid'});
  const code=mailCode();assert.notEqual(code,firstCode,'resend invalidates previous code');
  await open('purchase-activate');await post('purchase-activate',{intent_id:intent.intent_id,code:firstCode,password,confirmation:password},422);
  assert.equal(phase('race',intent.intent_id,code).blocked,true);
  await open('purchase-activate');await post('purchase-activate',{intent_id:intent.intent_id,code,password,confirmation:password});
  s=snap();assert.equal(s.intent.state,'activated');assert.ok(s.tenant);assert.equal(s.firms,setup.firms+1);assert.equal(s.owners,setup.owners+1);
  assert.equal(s.sub.status,'active');assert.equal(Number(s.sub.plan_id),p.basic);assert.equal(s.payments.length,1);
  finance=phase('finance',String(p.basic));assert.equal(Number(finance.amount),100,'activation cannot double count cash');assert.equal(Number(finance.unactivated_amount),0);assert.equal(Number(finance.mrr),100);
  await open('purchase-activate');await post('purchase-activate',{intent_id:intent.intent_id,code,password,confirmation:password},422);
  // Distinct purchase failures and stale callbacks never create a tenant or owner.
  for(const status of ['failed','cancelled','expired']){
    await open('purchase');await post('purchase',{company:'Failed fixture',email:'session8-'+status+'@example.invalid',plan_id:String(p.basic),months:'12'});
    await open('purchase-status');
    const link=new URL(await page.getByRole('link',{name:'Güvenli ödeme sayfasına git'}).getAttribute('href'));
    const data=JSON.parse(Buffer.from(link.searchParams.get('payload'),'base64').toString());
    assert.equal(data.amount,'1000.00');
    if(status==='expired')phase('expire-intent',data.intent_id);
    await event({intent_id:data.intent_id,plan_id:p.basic,months:12,amount:'1000.00',currency:'TRY',status:status==='expired'?'paid':status,reference:'session8-'+status,event_id:'session8-'+status},status==='expired'?409:200);
    await open('purchase-activate');await post('purchase-activate',{intent_id:data.intent_id,code:'a'.repeat(64),password,confirmation:password},422);
    assert.equal(snap().firms,setup.firms+1);assert.equal(snap().owners,setup.owners+1);
  }
  await login('session8@example.invalid');
  const apiToken=phase('proration-window').token;
  const apiHeaders={Authorization:'Bearer '+apiToken};
  await open('billing');
  const end=snap().sub.ends_at;
  await post('billing',{action:'request',plan_id:String(p.higher),months:'1'});
  s=snap();let quote=s.payments.at(-1);assert.equal(quote.kind,'upgrade');assert.equal(quote.amount,'40.00');
  await event({payment_id:Number(quote.id),plan_id:p.higher,months:1,amount:'40.00',currency:'TRY',status:'paid',reference:'session8-upgrade',event_id:'session8-upgrade'});
  s=snap();assert.equal(Number(s.sub.plan_id),p.higher);assert.equal(s.sub.ends_at,end);assert.equal(s.periods[0].paid_price,'140.00');
  finance=phase('finance');assert.equal(Number(finance.amount),140);assert.equal(Number(finance.mrr),160);
  await open('billing');await post('billing',{action:'downgrade',plan_id:String(p.lower),months:'1'});
  s=snap();assert.equal(Number(s.policy.next_plan_id),p.lower);assert.equal(Number(s.sub.plan_id),p.higher);
  await open('billing');await post('billing',{action:'request',plan_id:String(p.lower),months:'1'});
  quote=snap().payments.at(-1);assert.equal(quote.kind,'downgrade');
  await event({payment_id:Number(quote.id),plan_id:p.lower,months:1,amount:'50.00',currency:'TRY',status:'paid',reference:'session8-downgrade',event_id:'session8-downgrade'});
  s=snap();assert.equal(Number(s.sub.plan_id),p.higher);assert.equal(s.sub.ends_at,end);
  finance=phase('finance');assert.equal(Number(finance.amount),190);assert.equal(Number(finance.mrr),160,'prepaid future downgrade is cash but not yet MRR');
  phase('advance-downgrade');await open('subscription');
  s=snap();assert.equal(Number(s.sub.plan_id),p.lower);assert.equal(s.policy.next_plan_id,null);
  finance=phase('finance');assert.equal(Number(finance.amount),190);assert.equal(Number(finance.mrr),50,'effective downgrade changes contract MRR');
  await open('billing');await post('billing',{action:'cancel-subscription'});
  assert.equal(Number(snap().policy.cancel_at_end),1);
  await open('billing');await post('billing',{action:'request',plan_id:String(p.lower),months:'1'},409);
  await post('billing',{action:'resume-subscription'});assert.equal(Number(snap().policy.cancel_at_end),0);
  await post('billing',{action:'cancel-subscription'});
  phase('expire-subscription','1');await open('subscription');
  assert.equal(snap().sub.status,'cancelled');await open('products',403);
  await open('billing');await post('billing',{action:'resume-subscription'});
  await post('billing',{action:'request',plan_id:String(p.lower),months:'1'});
  quote=snap().payments.at(-1);
  const renewal={payment_id:Number(quote.id),plan_id:p.lower,months:1,amount:'50.00',currency:'TRY',status:'paid',reference:'session8-renewal',event_id:'session8-renewal'};
  await event({...renewal,reference:'session8-purchase'},409);
  await event(renewal);const renewed=snap().sub.ends_at;await event(renewal);assert.equal(snap().sub.ends_at,renewed);
  await open('products');
  phase('expire-subscription','1');await open('products');assert.equal((await ctx.request.get(url('api/v1/products'),{headers:apiHeaders})).status(),200);
  assert.equal((await ctx.request.post(url('api/v1/products'),{headers:apiHeaders,data:{name:'Denied',sku:'DENIED',cost:'1',price:'2'}})).status(),403);
  phase('expire-subscription','8');await open('products',403);assert.equal((await ctx.request.get(url('api/v1/products'),{headers:apiHeaders})).status(),403);
  await open('billing');await post('billing',{action:'request',plan_id:String(p.lower),months:'1'});
  quote=snap().payments.at(-1);
  const recovered={...renewal,payment_id:Number(quote.id),reference:'session8-recovered',event_id:'session8-recovered'};
  await event(recovered);await open('products');
  await page.setViewportSize({width:390,height:844});
  await open('billing');assert.ok(await page.locator('[data-subscription-policy]').isVisible());
  await open('subscription');assert.ok(await page.locator('[data-subscription-usage]').isVisible());
  assert.deepEqual(errors,[]);
  console.log('PASS session 8 paid checkout, activation, proration, lifecycle and grace HTTP acceptance');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
