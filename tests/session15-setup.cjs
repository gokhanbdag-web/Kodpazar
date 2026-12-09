const assert=require('node:assert/strict');
const {chromium}=require('playwright');
const {auditScreens}=require('./screen-audit.cjs');
const url='http://127.0.0.1:8093/index.php';
const setupKey='session15-disposable-setup-key';
(async()=>{
 const browser=await chromium.launch({headless:true});
 try{
  const ctx=await browser.newContext({viewport:{width:1440,height:900}});
  const page=await ctx.newPage();
  const select=async(p,mode,packages='1')=>{
   await p.locator('input[name=mode][value="'+mode+'"]').check();
   assert.equal(await p.locator('[data-personal]').isVisible(),mode==='personal');
   assert.equal(await p.locator('[data-saas-packages]').isVisible(),mode==='saas');
   if(mode==='saas'){
    await p.locator('input[name=packages_enabled][value="'+packages+'"]').check();
    assert.equal(await p.locator('input[name=packages_enabled]:checked').inputValue(),packages);
   }
  };
  await auditScreens(page,'uninstalled-'+process.argv[2],[
   {url,label:'personal',prepare:p=>select(p,'personal')},
   {url,label:'paid SaaS',prepare:p=>select(p,'saas','1')},
   {url,label:'free SaaS',prepare:p=>select(p,'saas','0')}
  ]);
  const csrf=await page.locator('input[name=_csrf]').getAttribute('value');
  const submit=async(form,status)=>{
   const response=await ctx.request.post(url,{form:{_csrf:csrf,...form},maxRedirects:0});
   assert.equal(response.status(),status);
   const html=await response.text();
   assert.match(html,new RegExp('data-error-status>'+status+'</span>'));
   assert.doesNotMatch(html,/Warning:|Stack trace:|Fatal error:/);
  };
  await submit({setup_key:'wrong'},403);
  await submit({'setup_key[]':setupKey},403);
  await submit({setup_key:setupKey,'host[]':'invalid'},422);
  const validShape={setup_key:setupKey,mode:'personal',host:'127.0.0.1',database:'never_connect',username:'fixture',email:'installer@example.invalid',admin_password:'FixturePassword123!',company:'Fixture'};
  await submit({...validShape,port:'65536'},422);
  assert.equal((await page.goto(url)).status(),200);
  console.log('PASS session 15 isolated pre-install wizard and malformed input rejection: '+process.argv[2]);
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
