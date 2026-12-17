const assert=require('node:assert/strict');
const fs=require('node:fs');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
const phase=(name,...args)=>JSON.parse(execFileSync('php',['tests/h04-browser-fixture.php',name,...args],{encoding:'utf8'}));
const f=phase('setup');
const root='http://127.0.0.1:8141', tls='https://127.0.0.1:8143';
const route=(r,extra='')=>root+'/panel/?r='+r+extra;
const endpoint='/index.php?r=api/hub/v1/targets';
const cert=process.argv[2];
const secure=(path,payload)=>JSON.parse(execFileSync('curl',['--silent','--show-error','--fail','--cacert',cert,'-H','Content-Type: application/json','--data-binary',JSON.stringify(payload),tls+path],{encoding:'utf8'}));
(async()=>{
 const browser=await chromium.launch({headless:true});
 try{
  const capture=async(page,selector,label)=>{
   for(const width of [360,768,1440]){
    await page.setViewportSize({width,height:900});
    const el=page.locator(selector).first();await el.scrollIntoViewIfNeeded();
    const bounds=await page.evaluate(()=>({view:document.documentElement.clientWidth,content:document.documentElement.scrollWidth}));
    assert.ok(bounds.content<=bounds.view+1,'H04 '+label+' viewport '+width+' overflow');
    if(process.env.KP_SCREEN_CAPTURE==='1'){
     fs.mkdirSync('/tmp/kp-screen-audit',{recursive:true});
     await page.screenshot({path:'/tmp/kp-screen-audit/h04-'+label+'-'+width+'.png',animations:'disabled'});
    }
   }
  };
  const login=async role=>{
   const ctx=await browser.newContext(), p=await ctx.newPage();
   const path=role==='admin'?f.adminPath:role==='staff'?'/personnel/login':'/login';
   assert.equal((await p.goto(root+path)).status(),200);
   await p.locator('[name=email]').fill(f[role+'Email']);
   await p.locator('[name=password]').fill(f.password);
   if(role==='admin')await p.locator('[name=mfa_code]').fill(f.code);
   await Promise.all([p.waitForURL(u=>u.searchParams.get('r')==='dashboard'),p.getByRole('button',{name:'Giriş yap',exact:true}).click()]);
   return {ctx,p};
  };
  const owner=await login('owner');
  const admin=f.mode==='personal'?owner:await login('admin');
  const p=admin.p;
  assert.equal((await p.goto(route('hub-admin'))).status(),200);
  const submit=async(action,values)=>{
   const form=p.locator('form').filter({has:p.locator('input[name=action][value="'+action+'"]')}).first();
   for(const [name,value] of Object.entries(values)){
    const field=form.locator('[name='+name+']');
    if(await field.evaluate(e=>e.tagName)==='SELECT')await field.selectOption(String(value));
    else await field.fill(String(value));
   }
   await form.locator('[name=confirmed]').check();
   await Promise.all([p.waitForNavigation(),form.locator('button').click()]);
   assert.equal(await p.locator('h1').innerText(),'Universal Hub yönetimi');
  };
  await submit('register',{app_key:f.tag,name:'H04 browser application',version:'1',source_kind:'sector_erp'});
  await submit('sector',{namespace:'retail',schema_version:'1'});
  let state=phase('inspect');assert.ok(state.app&&state.sector);
  const app=state.app.id,sector=state.sector.id;
  await submit('status',{status:'active'});
  await submit('grant',{app_id:app,sector_id:sector,enabled:1});
  await submit('bind',{app_id:app,sector_id:sector,owner_id:f.owner,external_id:f.tag,request_id:f.tag});
  state=phase('inspect');assert.ok(state.binding);
  await submit('connection',{app_id:app,binding_id:state.binding.id,sector_id:sector,module:f.tag,name:'H04 browser store'});
  await submit('key',{app_id:app,public_key:f.pub});
  state=phase('inspect');assert.ok(state.connection&&state.key);
  phase('policy');
  const connection=state.connection.id;
  const op=owner.p;
  assert.equal((await op.goto(route('hub-management','&connection_id='+connection))).status(),200);
  assert.equal(await op.getByText('H04 verified category',{exact:true}).count(),1);
  await op.getByRole('button',{name:'Önizle',exact:true}).click();
  await op.locator('#hub-preview').waitFor();
  assert.equal(phase('inspect').target,null,'preview is read only');
  await capture(op,'#hub-preview','preview');
  const preview=op.locator('#hub-preview');
  await preview.locator('[name=confirmed]').check();
  await Promise.all([op.waitForNavigation(),preview.getByRole('button',{name:'Hedefi kaydet'}).click()]);
  assert.ok(await op.getByText('Onaylı ve güncel',{exact:false}).count());
  state=phase('inspect');assert.equal(Number(state.target.mapping_id),Number(f.mapping));assert.equal(Number(state.target.active),1);
  await capture(op,'form:has(input[name=action][value=revoke])','approved');
  const delegate=op.locator('form').filter({has:op.locator('input[name=action][value=delegate]')});
  await delegate.locator('[name=subject]').fill('h04-browser-subject');
  await delegate.locator('[name=scope]').selectOption('connection.read');
  await delegate.locator('[name=confirmed]').check();
  await delegate.getByRole('button',{name:'Yetki oluştur'}).click();
  await op.locator('#hub-grant').waitFor();
  const grant=await op.locator('#hub-grant').inputValue();
  assert.match(grant,/^[a-f0-9]{32}$/);
  const payload=phase('sign',grant);
  assert.equal((await owner.ctx.request.post(root+endpoint,{data:payload})).status(),403,'HTTP API rejects signed input');
  const result=secure(endpoint,payload);assert.equal(Number(result.targets[0].id),Number(f.mapping));assert.equal(result.targets[0].selected,true);
  for(const role of ['staff','other']){
   const unauthorized=await login(role);
   assert.equal((await unauthorized.p.goto(route('hub-management','&connection_id='+connection))).status(),403,'owner/staff boundary '+role);
  }
  console.log('PASS H04 real UI registration, binding, preview, explicit approval, DB readback, signed TLS API and cross-tenant denial');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
