const assert=require('node:assert/strict');
const fs=require('node:fs');
const {execFileSync,execFile,spawn}=require('node:child_process');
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
 let h05=false;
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
  const h=phase('h05-setup');h05=true;
  assert.equal((await p.goto(route('hub-admin'))).status(),200);
  await submit('source-review',{app_id:h.app,binding_id:h.binding,sector_id:h.sector,connection_id:h.source,pool_ref:'h05-http-pool'});
  for(let i=0;i<2;i++){
   await submit('projection-target',{app_id:h.targetApps[i],module:h.modules[i]});
   await submit('projection-category',{app_id:h.targetApps[i],category_id:h.category,enabled:1});
   await submit('projection-tariff',{app_id:h.targetApps[i],category_id:h.category,expected_revision:1,commission_bps:(i+1)*300,vat_bps:2000,inherit:0});
  }
  await capture(p,'form:has(input[name=action][value=source-review])','h05-source-review');
  await capture(p,'form:has(input[name=action][value=projection-tariff])','h05-tariff');
  assert.equal((await op.goto(route('hub-management','&connection_id='+h.source))).status(),200);
  assert.ok(await op.getByText('İncelenmiş havuz:',{exact:false}).count());
  await capture(op,'form:has(input[name=action][value=delegate])','h05-stock-grant');
  const url=action=>'/index.php?r=api/hub/v1/'+action;
  const sign=(action,args,index=0)=>phase('h05-sign',action,JSON.stringify(args),String(index));
  const call=(action,args,index=0)=>secure(url(action),sign(action,args,index));
  const status=(action,args,index=0)=>Number(execFileSync('curl',['--silent','--show-error','--cacert',cert,'-o','/dev/null','-w','%{http_code}','-H','Content-Type: application/json','--data-binary',JSON.stringify(sign(action,args,index)),tls+url(action)],{encoding:'utf8'}));
  const catalog=call('catalog-categories',{after:0,limit:1},0);
  const otherCatalog=call('catalog-categories',{after:0,limit:1},1);
  assert.equal(catalog.target_app_id,Number(h.targetApps[0]));
  assert.equal(otherCatalog.target_app_id,Number(h.targetApps[1]));
  assert.equal(catalog.categories[0].category_id,h.category);
  assert.equal(catalog.next_after,h.category);
  assert.equal(otherCatalog.next_after,null);
  const extraCatalog=call('catalog-categories',{after:catalog.next_after,limit:1,selection_token:catalog.selection_token},0);
  assert.equal(extraCatalog.categories[0].category_id,h.sibling);
  const applyCatalog=(index,page)=>phase('h05-target-catalog',String(index),JSON.stringify(page));
  assert.equal(applyCatalog(0,catalog).nodes.length,2);
  assert.equal(applyCatalog(0,extraCatalog).nodes.length,3);
  assert.equal(applyCatalog(1,otherCatalog).nodes.length,2);
  phase('h05-target-local-title','0',JSON.stringify({id:h.category,title:'Local presentation title'}));
  const reread=applyCatalog(0,catalog);
  assert.equal(reread.nodes.find(n=>Number(n.id)===h.category).local_title,'Local presentation title');
  assert.equal(reread.nodes.find(n=>Number(n.id)===h.parent).scope_revision,null);
  const catalogArgs={selected_category_id:h.category,category_id:h.category,scope_revision:catalog.categories[0].scope_revision,after:0,limit:100};
  const attrs=call('catalog-attributes',catalogArgs);
  assert.equal(attrs.attributes.length,1);
  assert.equal(attrs.attributes[0].attribute_id,h.attribute);
  assert.equal(applyCatalog(0,attrs).attributes,1);
  const otherAttrs=call('catalog-attributes',{...catalogArgs,scope_revision:otherCatalog.categories[0].scope_revision},1);
  assert.equal(applyCatalog(1,otherAttrs).attributes,1);
  for(let i=0;i<2;i++){
   const valArgs={...catalogArgs,limit:1,attribute_id:h.attribute,schema_token:(i===0?attrs:otherAttrs).schema_token};
   const page=call('catalog-values',valArgs,i);
   assert.equal(page.values.length,1);
   assert.equal(applyCatalog(i,page).values,1);
   const secondPage=call('catalog-values',{...valArgs,after:page.next_after},i);
   assert.equal(secondPage.next_after,null);
   assert.equal(applyCatalog(i,secondPage).values,2);
   assert.equal(applyCatalog(i,page).values,2);
  }
  assert.equal(status('catalog-attributes',{...catalogArgs,selected_category_id:h.sibling,category_id:h.sibling},1),403);
  assert.equal(status('catalog-attributes',{...catalogArgs,scope_revision:999}),409);
  assert.equal(status('catalog-categories',{after:0,limit:101}),422);
  assert.equal((await owner.ctx.request.post(root+url('catalog-categories'),{data:sign('catalog-categories',{after:0,limit:1})})).status(),403);
  console.log('PASS H05 real signed HTTPS catalog bootstrap, independent target DBs, local title preservation, isolated scopes and enum pagination');
  assert.equal(status('source-enroll',{pool_ref:'h05-http-pool',confirmed:true}),403,'local-owner grant denied at real TLS service enrollment endpoint');
  const stock={sku:'h05-http-item',source_version:1,offered_quantity:5,category_id:h.category,product_type:'shipping',country:'tr'};
  assert.equal((await owner.ctx.request.post(root+url('authority-snapshot'),{data:sign('authority-snapshot',stock)})).status(),403);
  assert.equal(call('authority-snapshot',stock).staged,true);
  const a={sku:stock.sku,source_version:1,target_connection_id:Number(h.targets[0]),expected_revision:0,quantity:3,title:'H05 HTTP public product',price_minor:15000,currency:'TRY'};
  const one=call('projection-stage',a);
  const b={...a,target_connection_id:Number(h.targets[1]),quantity:3,price_minor:18000};
  assert.equal(status('projection-stage',b),409);
  b.quantity=2;
  const two=call('projection-stage',b);
  const ref=p=>({ref:p.ref,revision:p.revision,digest:p.digest});
  const firstResponse=call('projection-fetch',ref(one),0), secondResponse=call('projection-fetch',ref(two),1);
  const first=firstResponse.projection, second=secondResponse.projection;
  const firstDb=phase('h05-target-apply','0',JSON.stringify(firstResponse)), secondDb=phase('h05-target-apply','1',JSON.stringify(secondResponse));
  assert.equal(firstDb.active,true);assert.equal(secondDb.active,true);
  assert.equal(firstDb.quantity,3);assert.equal(secondDb.quantity,2);
  assert.equal(firstDb.stored.price_minor,15000);assert.equal(secondDb.stored.price_minor,18000);
  assert.equal(first.quantity,3);assert.equal(second.quantity,2);
  assert.equal(first.price_minor,15000);assert.equal(second.price_minor,18000);
  assert.equal(first.policy.tariff.commission_bps,300);assert.equal(second.policy.tariff.commission_bps,600);
  assert.equal(status('projection-close',ref(one),1),403);
  // Two independent PHP processes/DB connections compete while a third holds the authority row.
  const raceStock={...stock,sku:'h05-http-race',offered_quantity:1};
  call('authority-snapshot',raceStock);
  const raceA={...a,sku:raceStock.sku,quantity:1}, raceB={...b,sku:raceStock.sku,quantity:1};
  const signedRace=[sign('projection-stage',raceA),sign('projection-stage',raceB)];
  const locker=spawn('php',['tests/h04-browser-fixture.php','h05-race-lock'],{stdio:['ignore','pipe','inherit']});
  const locked=new Promise((resolve,reject)=>{
   locker.once('error',reject);locker.stdout.once('data',chunk=>{if(String(chunk).includes('LOCKED'))resolve();else reject(new Error('H05 lock barrier missing'));});
   locker.once('exit',code=>{if(code!==0)reject(new Error('H05 lock fixture failed: '+code));});
  });
  const unlocked=new Promise((resolve,reject)=>{locker.once('exit',code=>code===0?resolve():reject(new Error('H05 lock fixture failed')));locker.once('error',reject);});
  await locked;
  const pending=signedRace.map(payload=>new Promise((resolve,reject)=>{
   execFile('php',['tests/h04-browser-fixture.php','h05-race-dispatch',JSON.stringify(payload)],{timeout:30000},(error,stdout)=>{if(error)reject(error);else{try{resolve(JSON.parse(stdout));}catch(e){reject(e);}}});
  }));
  const race=await Promise.all(pending);await unlocked;
  assert.deepEqual(race.map(x=>x.status).sort(),[200,409],'one of two DB competitors obtains the last allocation');
  const winner=race.findIndex(x=>x.status===200);
  const raceRef=ref(race[winner].result);
  const raceResponse=call('projection-fetch',raceRef,winner);
  assert.equal(phase('h05-target-apply',String(winner),JSON.stringify(raceResponse)).quantity,1);
  assert.equal(phase('h05-target-close',String(winner),JSON.stringify(raceRef)).closed,true);
  assert.equal(call('projection-close',raceRef,winner).closed,true);
  console.log('PASS H05 real two DB connection last-unit race admits exactly one hold');
  assert.equal(call('source-cutoff',[]).cutoff,true);
  assert.equal(status('projection-fetch',ref(one),0),403);
  assert.equal(phase('h05-target-close','0',JSON.stringify(ref(one))).closed,true);
  assert.equal(call('projection-close',ref(one),0).closed,true);
  assert.equal(call('projection-close',ref(one),0).duplicate,true);
  assert.equal(phase('h05-target-close','1',JSON.stringify(ref(two))).closed,true);
  assert.equal(call('projection-close',ref(two),1).closed,true);
  const report=call('source-reconcile',{sku:stock.sku});
  assert.equal(report.held_quantity,0);assert.equal(report.cutoff,true);assert.equal(report.records.length,2);
  assert.ok(report.records.every(p=>p.state==='closed'&&p.closed_at));
  console.log('PASS H05 distinct restricted target DBs applied central product/price/stock contracts and closed listings before signed reconciliation');
  console.log('PASS H05 real root-index HTTPS signed source and two independent target contracts, exact tariff/price snapshots, bounded holds, cutoff and scoped close acknowledgments');
 }finally{if(h05)phase('h05-clean');await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
