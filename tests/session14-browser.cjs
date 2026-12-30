const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const fs=require('node:fs');
const path=require('node:path');
const {chromium}=require('playwright');
const {auditScreens,auditMenu}=require('./screen-audit.cjs');
const mode=process.argv[2];
const origin='http://127.0.0.1:8091',base=origin+'/index.php';
const url=(r,extra='')=>base+'?r='+encodeURIComponent(r)+extra;
const phase=(p)=>JSON.parse(execFileSync('php',['tests/session14-state.php',p],{encoding:'utf8'}));
const fixture=phase('setup');
assert.equal(fixture.mode,mode);
const errors=[];
(async()=>{
 const browser=await chromium.launch({headless:true});
 try{
  const guest=await browser.newContext({viewport:{width:1440,height:900}});
  guest.on('weberror',event=>errors.push(event.error().message));
  const page=await guest.newPage();
  const open=async(p,r,status=200,extra='')=>assert.equal((await p.goto(url(r,extra))).status(),status,r);
  const csrf=p=>p.locator('input[name=_csrf]').first().getAttribute('value');
  const post=async(ctx,p,r,fields,status=303,extra='')=>{
    const response=await ctx.request.post(url(r,extra),{form:{_csrf:await csrf(p),...fields},maxRedirects:0});
    assert.equal(response.status(),status,r+' '+fields.action+' '+(await response.text()).slice(0,180));
    return response;
  };
  const login=async(p,email,password,admin=false)=>{
    if(admin)assert.equal((await p.goto(origin+fixture.adminPath)).status(),200);
    else await open(p,'login');
    await p.locator('input[name=email]').fill(email);
    await p.locator('input[name=password]').fill(password);
    if(admin)await p.locator('input[name=mfa_code]').fill(fixture.code);
    await Promise.all([p.waitForURL('**/panel/?r=dashboard'),p.getByRole('button',{name:'Giriş yap',exact:true}).click()]);
  };
  const noOverflow=async(p)=>{
    const size=await p.evaluate(()=>({width:document.documentElement.clientWidth,scroll:document.documentElement.scrollWidth}));
    assert.ok(size.scroll<=size.width+1,'Horizontal overflow: '+JSON.stringify(size));
  };
  assert.equal((await page.goto(origin+'/')).status(),200);
  if(mode==='personal'){
    assert.equal(await page.locator('.site-shell').count(),0);
    for(const route of ['site-home','site-page','site-manage','site-media','plans-public','register','purchase'])await open(page,route,404);
    await open(page,'login');
    await post(guest,page,'site-manage',{action:'page-save',audience:'paid'},404);
    await auditScreens(page,'guest-'+mode,[{url:url('login')},{url:url('personnel-login')},{url:url('personnel-activate')},{url:url('password-reset')},{url:url('site-manage'),status:404}]);
    await open(page,'login');
    await post(guest,page,'login',{'email[]':'invalid',password:'invalid'},422);
    await login(page,'owner@example.invalid','ChangedPassword123!');
    assert.equal(await page.locator('nav a[href*="site-manage"]').count(),0);
    assert.equal(await page.locator('[data-visit-site]').count(),0);
    assert.equal((await guest.request.get(origin+'/admin')).status(),404,'No public admin login in personal mode');
    assert.equal(new URL(page.url()).pathname,'/panel/');
    await open(page,'site-manage',404);
    assert.deepEqual(errors,[]);
    console.log('PASS session 14 personal schema, routes, forms and menu isolation');
    return;
  }
  assert.equal(await page.locator('[data-site-home]').count(),1,'SaaS root must be public');
  assert.match(await page.locator('[data-site-content]').innerText(),/İşletmenizin kontrolü tek bir yerde/);
  assert.equal(await page.locator('.site-header a[href="/login"]').count(),1,'Clean customer login URL');
  assert.equal(await page.locator('.site-footer a[href="/personnel/login"]').count(),1,'Clean personnel login URL');
  const publicLogin=await guest.newPage();
  for(const [route,title] of [['/login','Müşteri girişi'],['/personnel/login','Personel girişi']]){
    assert.equal((await publicLogin.goto(origin+route)).status(),200);
    assert.equal(new URL(publicLogin.url()).pathname,route);
    assert.match(await publicLogin.locator('h1').innerText(),new RegExp(title));
    assert.equal(await publicLogin.locator('form[method=post]').getAttribute('action'),route);
  }
  const adminPath=fixture.adminPath;
  assert.equal((await publicLogin.goto(origin+adminPath)).status(),200);
  assert.equal(new URL(publicLogin.url()).pathname,adminPath);
  assert.equal(await publicLogin.locator('form[method=post]').getAttribute('action'),adminPath);
  if(adminPath==='/admin'){
    assert.equal((await publicLogin.goto(origin+'/index.php/admin/login')).status(),200);
    assert.equal(new URL(publicLogin.url()).pathname,'/admin','Legacy admin GET redirects to clean address');
  }else{
    assert.equal(adminPath,'/yonetim/giris/abc/df','Previous free SaaS test configured a private admin path');
    assert.equal((await publicLogin.goto(origin+'/admin')).status(),404,'Default admin route stays closed');
    assert.equal((await publicLogin.goto(origin+'/index.php/admin/login')).status(),404,'Old legacy admin route stays closed');
    assert.equal((await publicLogin.goto(origin+'/index.php'+adminPath)).status(),200);
    assert.equal(new URL(publicLogin.url()).pathname,adminPath,'Legacy custom URL redirects to clean private path');
  }
  assert.equal((await publicLogin.goto(origin+'/login?r=admin-login')).status(),404);
  assert.equal((await publicLogin.goto(origin+'/invalid-public-route')).status(),404);
  await publicLogin.close();
  assert.equal(await page.locator('.site-hero-visual img').count(),1,'Hero uses the published dashboard image');
  const heroImage=page.locator('.site-hero-visual img');
  assert.match(await heroImage.getAttribute('src'),/id=preview-dashboard/);
  assert.ok(await heroImage.evaluate(async img=>{await img.decode();return img.naturalWidth>0;}),'Published hero visual loads');
  const publicDesign=await page.evaluate(()=>({background:getComputedStyle(document.body).backgroundColor,accent:getComputedStyle(document.body).getPropertyValue('--kp-accent').trim(),hero:getComputedStyle(document.querySelector('.site-hero')).backgroundColor}));
  assert.deepEqual(publicDesign,{background:'rgb(255, 255, 255)',accent:'#17634d',hero:'rgba(0, 0, 0, 0)'},'Public editorial palette');
  const typography=await page.locator('.site-hero h1').evaluate(el=>{const s=getComputedStyle(el);return {tracking:parseFloat(s.letterSpacing)/parseFloat(s.fontSize),word:parseFloat(s.wordSpacing)};});
  assert.ok(typography.tracking>-.04&&typography.word>0,'Editorial heading retains readable word spacing');
  assert.equal(await page.locator('.site-section-integrations').count(),3,'Dedicated integration layouts');
  assert.equal(await page.locator('.site-section-preview').count(),3,'Dedicated product showcases');
  assert.equal(await page.locator('.site-section-cta').count(),1,'Dedicated closing CTA');
  assert.ok(await page.locator('.site-home-copy > div').count()>=10,'Expanded editable homepage');
  for(const key of ['marketplace','shipping','invoice','catalog','operations','security','preview-dashboard','preview-catalog','preview-orders','pricing','faq','cta'])assert.equal(await page.locator('[data-marketing-section="'+key+'"]').count(),1,'Marketing section '+key);
  assert.equal(await page.locator('[data-integration-catalog]').count(),3);
  const seededShipping=page.locator('[data-integration-catalog="shipping"] [data-marketing-brand] img');
  assert.equal(await seededShipping.count(),10,'Sourced shipping logos');
  for(const image of await seededShipping.all()){
    const source=await image.getAttribute('src');
    const response=await guest.request.get(new URL(source,origin).href);
    assert.equal(response.status(),200);
    assert.equal(response.headers()['content-type'],'image/png');
    assert.ok((await response.body()).length>1000);
  }
  for(const [category,count] of [['marketplace',8],['invoice',10]]){
    const logos=page.locator('[data-integration-catalog="'+category+'"] [data-marketing-brand] img');
    assert.equal(await logos.count(),count,'Seeded '+category+' artwork');
    for(const image of await logos.all()){
      const response=await guest.request.get(new URL(await image.getAttribute('src'),origin).href);
      assert.equal(response.status(),200);
      assert.ok(['image/png','image/jpeg','image/webp'].includes(response.headers()['content-type']));
      assert.ok((await response.body()).length>0);
    }
  }
  const brandDigest=require('node:crypto').createHash;
  for(const [category,name,expected] of [
    ['invoice','Nilvera','f99874c79cc8f7b408e72876d07e7bf5ecc772084b95100071440157a0d637b0'],
    ['invoice','NES e-Dönüşüm','3918b7ab14a8e840499206fa80aac656f4a135760c7b0aa8438befed311db237'],
    ['invoice','Trendyol e-Faturam','6002a42d202c73127aac41db9cb43b83d8abca9ae8cb9c4283c852c6414ea51d'],
    ['marketplace','idefix','b77bd91b8a0e2fb4353ef6be46fdb5c930454118807159458e11ed56aa4927f7'],
    ['invoice','Turkcell e-Şirket','0fb42a92963e46efb3da91b6748f322fbc675dd9dc0fe0c0663f7909727223d6'],
  ]){
    const logo=page.locator('[data-integration-catalog="'+category+'"] [data-marketing-brand]').filter({hasText:name}).locator('img');
    assert.equal(await logo.count(),1,'Exact brand '+name);
    const response=await guest.request.get(new URL(await logo.getAttribute('src'),origin).href);
    assert.equal(response.status(),200);
    assert.equal(response.headers()['content-type'],'image/png');
    assert.equal(brandDigest('sha256').update(await response.body()).digest('hex'),expected,'Seed artwork integrity '+name);
  }
  for(const key of ['dashboard','catalog','orders']){
    const response=await guest.request.get(url('site-media','&kind=section&id=preview-'+key));
    assert.equal(response.status(),200,'Default preview '+key);
    assert.equal(response.headers()['content-type'],'image/jpeg');
    assert.ok((await response.body()).length>1000,'Actual default image '+key);
    assert.equal(await page.locator('[data-marketing-section="preview-'+key+'"] img').count(),1);
  }
  assert.ok(await page.locator('[data-marketing-brand][data-integration-state="uninstalled"]').count()>0,'Uninstalled brands must not claim active status');
  const encoding=(await page.goto(origin+'/')).headers()['content-type'];
  assert.match(encoding,/charset=utf-8/i);
  for(const width of [320,360,768]){
    await page.setViewportSize({width,height:900});
    const bounds=await page.evaluate(()=>{const b=document.querySelector('.site-brand').getBoundingClientRect(),t=document.querySelector('.site-menu-toggle').getBoundingClientRect();return {left:b.left,right:innerWidth-t.right,gap:t.left-b.right};});
    assert.ok(bounds.left>=12&&bounds.right>=12&&bounds.gap>=4,'Mobile header gutters: '+JSON.stringify(bounds));
    await noOverflow(page);
  }
  await page.setViewportSize({width:360,height:900});
  const heroPrimary=page.locator('.site-hero-actions .btn');
  if(await heroPrimary.count()){
    const primaryBounds=await heroPrimary.boundingBox(),secondaryBounds=await page.locator('.site-hero-actions .site-text-action').boundingBox();
    assert.ok(primaryBounds&&secondaryBounds&&Math.abs((primaryBounds.y+primaryBounds.height/2)-(secondaryBounds.y+secondaryBounds.height/2))<3,'Mobile hero actions share one compact row at 360px');
  }
  const publicToggle=page.locator('.site-menu-toggle'),publicNav=page.locator('#site-nav');
  await page.setViewportSize({width:360,height:900});
  assert.equal(await publicToggle.isVisible(),true);
  assert.equal(await publicNav.isVisible(),false);
  await publicToggle.click();
  await page.locator('#site-nav.show').waitFor({state:'visible'});
  assert.equal(await publicToggle.getAttribute('aria-expanded'),'true');
  assert.equal(await publicToggle.getAttribute('aria-label'),'Site menüsünü kapat');
  const toggleStyle=await publicToggle.evaluate(e=>{const s=getComputedStyle(e);return {border:s.borderTopWidth,shadow:s.boxShadow,outline:s.outlineStyle,lines:e.querySelectorAll('.site-menu-lines>span').length};});
  assert.deepEqual(toggleStyle,{border:'0px',shadow:'none',outline:'none',lines:2},'Frameless pointer-focused menu');
  await noOverflow(page);
  await page.keyboard.press('Escape');
  await publicNav.waitFor({state:'hidden'});
  assert.equal(await publicToggle.getAttribute('aria-expanded'),'false');
  assert.equal(await publicToggle.evaluate(e=>e===document.activeElement),true);
  for(const width of [959,960,980,1024,1440]){
    await page.setViewportSize({width,height:900});
    assert.equal(await publicToggle.isVisible(),width<960,'Public desktop breakpoint '+width);
    assert.equal(await publicNav.isVisible(),width>=960,'Public navigation visibility '+width);
    await noOverflow(page);
    if(width>=960){
      const aside=page.locator('.site-hero-aside');
      if(await aside.count()){
        const mainBounds=await page.locator('.site-hero-main').boundingBox(),asideBounds=await aside.boundingBox();
        assert.ok(asideBounds.x>mainBounds.x,'Desktop hero columns '+width);
      }
    }
  }
  const font=await page.evaluate(async()=>{
    const faces=await document.fonts.load('700 16px Manrope','İıŞşĞğÇçÖöÜü');
    return {loaded:faces.some(face=>face.status==='loaded'),family:getComputedStyle(document.body).fontFamily};
  });
  assert.equal(font.loaded,true,'Local Google Fonts asset must load');
  assert.match(font.family,/Manrope/);
  if(process.env.KP_SCREEN_CAPTURE==='1'){
    const captureDir='/tmp/kp-screen-audit';fs.mkdirSync(captureDir,{recursive:true});
    for(const width of [360,768,1440]){
      await page.setViewportSize({width,height:900});await open(page,'site-home');await noOverflow(page);
      await page.evaluate(()=>document.fonts.ready);
      await page.locator('.site-hero-visual img').evaluate(img=>img.decode());
      await page.screenshot({animations:'disabled',path:path.join(captureDir,'public-home-'+mode+'-'+width+'.png')});
      await page.locator('[data-site-home]').screenshot({animations:'disabled',path:path.join(captureDir,'public-hero-'+mode+'-'+width+'.png')});
      for(const section of await page.locator('[data-marketing-section]').all()){
        await section.scrollIntoViewIfNeeded();
        for(const image of await section.locator('img').all())await image.evaluate(img=>img.decode());
        const key=await section.getAttribute('data-marketing-section');
        await section.screenshot({animations:'disabled',path:path.join(captureDir,'marketing-'+mode+'-'+key+'-'+width+'.png')});
      }
    }
  }
  await page.setViewportSize({width:1440,height:900});
  const audience=fixture.audience,other=fixture.other,paid=audience==='paid';
  const otherLink='&slug=other-mode-fixture';
  await open(page,'site-page',404,otherLink);
  await open(page,'site-manage',404);
  await open(page,'login');
  await post(guest,page,'login',{'email[]':'invalid',password:'invalid'},422);
  await open(page,'login');
  await post(guest,page,'site-manage',{action:'page-save',audience},404);
  assert.equal(await page.locator('a[href*="'+(paid?'register':'plans')+'"]').count(),0,'Wrong mode link visible');
  const admin=await browser.newContext({viewport:{width:1280,height:900}});
  admin.on('weberror',event=>errors.push(event.error().message));
  const ap=await admin.newPage();
  await login(ap,fixture.adminEmail,paid?'ChangedPassword123!':'PlatformPassword123!',true);
  assert.equal(await ap.locator('nav a[href*="site-manage"]').count(),1);
  assert.equal(new URL(ap.url()).pathname,'/panel/');
  assert.equal(await ap.locator('[data-visit-site]').getAttribute('href'),'/');
  assert.equal(await ap.locator('[data-visit-site]').getAttribute('target'),'_blank');
  const previewPublic=await admin.newPage();
  assert.equal((await previewPublic.goto(origin+'/')).status(),200);
  assert.equal(await previewPublic.locator('[data-site-home]').count(),1);
  assert.equal(await previewPublic.locator('.app-shell').count(),0);
  assert.equal(await previewPublic.getByRole('link',{name:'Yönetim paneline dön'}).count(),1);
  assert.equal((await previewPublic.goto(url('site-page','&slug=home'))).status(),200);
  assert.equal((await previewPublic.goto(url('plans-public'))).status(),paid?200:404);
  if(paid)assert.equal(await previewPublic.locator('a[href^="/purchase"]').count(),0);
  assert.equal((await previewPublic.goto(origin+'/panel/index.php?r=site-home')).status(),404);
  assert.equal((await previewPublic.goto(origin+'/panel/index.php')).status(),200);
  assert.equal(await previewPublic.locator('.app-shell').count(),1);
  await previewPublic.close();
  await open(ap,'site-manage');
  const readForm=async(locator)=>locator.evaluate(form=>Object.fromEntries(new FormData(form)));
  const marketing=await readForm(ap.locator('[data-marketing-section-form="marketplace"]'));
  delete marketing.marketing_image;
  await post(admin,ap,'site-manage',{...marketing,action:'section-save',title:'Session14 marketplace',body:'<p>Editable marketplace section</p><script>window.kpXss=1</script>'});
  await open(page,'site-home');assert.match(await page.locator('[data-marketing-section="marketplace"]').innerText(),/Editable marketplace section/);
  assert.equal(await page.locator('[data-marketing-section="marketplace"] script').count(),0);
  await open(ap,'site-manage');await post(admin,ap,'site-manage',{...marketing,action:'section-save'},409);
  await open(ap,'site-manage');await post(admin,ap,'site-manage',{...marketing,action:'section-save',audience:other},409);
  await open(ap,'site-manage');
  const png=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aKxkAAAAASUVORK5CYII=','base64');
  const upload=async(fields,buffer=png,mimeType='image/png',expected=303)=>{
    const response=await admin.request.post(url('site-manage'),{multipart:{...fields,_csrf:await csrf(ap),marketing_image:{name:'fixture.png',mimeType,buffer}},maxRedirects:0});
    assert.equal(response.status(),expected,'Marketing upload '+fields.action+' '+(await response.text()).slice(0,150));
  };
  phase('marketing-state-active');
  const brand={action:'brand-save',audience,id:'0',revision:'0',category:'marketplace',name:'CI marketing fixture',module_id:'marketing-ci-state',position:'1',visible:'1',remove_image:'0'};
  await post(admin,ap,'site-manage',{...brand,category:'invoice'},422);
  await open(ap,'site-manage');
  await upload(brand,Buffer.from('<svg xmlns="http://www.w3.org/2000/svg"></svg>'),'image/svg+xml',422);
  await open(ap,'site-manage');await upload(brand);
  await open(page,'site-home');
  const brandCard=page.locator('[data-marketing-brand]').filter({hasText:'CI marketing fixture'});
  const brandId=await brandCard.getAttribute('data-marketing-brand');
  assert.equal(await brandCard.getAttribute('data-integration-state'),'installed-active');
  const imageUrl=url('site-media','&kind=brand&id='+brandId);
  let media=await guest.request.get(imageUrl);assert.equal(media.status(),200);assert.equal(media.headers()['content-type'],'image/png');assert.deepEqual(await media.body(),png);
  assert.equal((await guest.request.get(url('site-media','&kind=brand&id='+fixture.otherBrandId))).status(),404);
  for(const [state,expected] of [['inactive','inactive'],['blocked','dependency-blocked'],['uninstalled','uninstalled']]){
    phase('marketing-state-'+state);await open(page,'site-home');assert.equal(await brandCard.getAttribute('data-integration-state'),expected);
  }
  phase('marketing-state-cleanup');
  await open(ap,'site-manage');
  const brandForm=ap.locator('[data-marketing-brand-form="'+brandId+'"]');
  const brandEdit=await readForm(brandForm);delete brandEdit.marketing_image;
  await post(admin,ap,'site-manage',{...brandEdit,action:'brand-save',visible:'0'});
  await open(page,'site-home');assert.equal(await brandCard.count(),0);
  assert.equal((await guest.request.get(imageUrl)).status(),404);
  await open(ap,'site-manage');await post(admin,ap,'site-manage',{...brandEdit,action:'brand-save'},409);
  await open(ap,'site-manage');
  const brandHidden=await readForm(brandForm);delete brandHidden.marketing_image;
  await post(admin,ap,'site-manage',{...brandHidden,action:'brand-save',visible:'1',remove_image:'1'});
  await open(page,'site-home');assert.equal(await brandCard.count(),1);assert.equal(await brandCard.locator('img').count(),0);
  assert.equal((await guest.request.get(imageUrl)).status(),404);
  await open(ap,'site-manage');const brandDelete=await readForm(brandForm);delete brandDelete.marketing_image;
  await post(admin,ap,'site-manage',{...brandDelete,action:'brand-delete'});
  await open(page,'site-home');assert.equal(await brandCard.count(),0);
  await open(ap,'site-manage');
  const sectionForm=ap.locator('[data-marketing-section-form="preview-dashboard"]');
  const sectionEdit=await readForm(sectionForm);delete sectionEdit.marketing_image;
  await upload({...sectionEdit,action:'section-save'});
  const sectionImage=url('site-media','&kind=section&id=preview-dashboard');
  media=await guest.request.get(sectionImage);assert.equal(media.status(),200);assert.deepEqual(await media.body(),png);
  await open(page,'site-home');assert.equal(await page.locator('[data-marketing-section="preview-dashboard"] img').count(),1);
  await open(ap,'site-manage');const sectionUploaded=await readForm(sectionForm);delete sectionUploaded.marketing_image;
  await post(admin,ap,'site-manage',{...sectionUploaded,action:'section-save',visible:'0'});
  assert.equal((await guest.request.get(sectionImage)).status(),404);
  await open(page,'site-home');assert.equal(await page.locator('[data-marketing-section="preview-dashboard"]').count(),0);
  await open(ap,'site-manage');const sectionHidden=await readForm(sectionForm);delete sectionHidden.marketing_image;
  await post(admin,ap,'site-manage',{...sectionHidden,action:'section-save',visible:'1',remove_image:'1'});
  assert.equal((await guest.request.get(sectionImage)).status(),404);
  await open(ap,'site-manage');
  const settings=await readForm(ap.locator('[data-site-settings]'));
  const changed={...settings,brand:'Site14 '+audience,tagline:'Site14 tagline',footer_text:'Site14 footer',highlights_title:'Site14 highlights',highlights:'First fixture\nSecond fixture'};
  if(paid){changed.pricing_title='Site14 pricing';changed.pricing_summary='Site14 current terms';}
  await post(admin,ap,'site-manage',changed);
  await open(ap,'site-manage');
  await post(admin,ap,'site-manage',changed,409);
  await post(admin,ap,'site-manage',{...changed,revision:String(Number(settings.revision)+1),audience:other},409);
  await open(page,'site-home');
  assert.match(await page.locator('.site-brand').innerText(),new RegExp('Site14 '+audience));
  assert.match(await page.locator('.site-hero-card').innerText(),/First fixture/);
  assert.match(await page.locator('.site-footer').innerText(),/Site14 footer/);
  await open(ap,'site-manage');
  const add=ap.locator('[data-site-editor=""]');
  await add.locator('summary').click();
  const addForm=add.locator('[data-site-page-form]');
  await addForm.locator('[name=slug]').fill('session14-help');
  await addForm.locator('[name=title]').fill('Session14 help');
  await addForm.locator('[name=summary]').fill('Session14 summary');
  await addForm.locator('[data-rich-content]').fill('Session14 content');
  await addForm.locator('[name=seo_title]').fill('Session14 SEO');
  await addForm.locator('[name=seo_description]').fill('Session14 meta');
  await Promise.all([ap.waitForURL('**/panel/?r=site-manage'),addForm.getByRole('button',{name:'Sayfayı kaydet'}).click()]);
  await open(ap,'site-manage');
  const draft=await readForm(ap.locator('[data-site-editor="session14-help"] [data-site-page-form]'));
  assert.equal(draft.published,'0');
  assert.equal(await ap.locator('[data-site-editor="other-mode-fixture"]').count(),0);
  const ids=await ap.locator('[id]').evaluateAll(nodes=>nodes.map(n=>n.id));
  assert.equal(ids.length,new Set(ids).size,'Duplicate site editor element IDs');
  await open(page,'site-page',404,'&slug=session14-help');
  await open(ap,'site-manage',200,'&preview=session14-help');
  assert.match(await ap.frameLocator('iframe.site-preview-device').locator('[data-site-content]').innerText(),/Session14 content/);
  await open(ap,'site-manage');
  const link={action:'link-save',audience,id:'0',revision:'0',placement:'header',label:'Session14 navigation',target:'page:session14-help',position:'1',enabled:'1'};
  await post(admin,ap,'site-manage',link);
  await open(ap,'site-manage');
  await post(admin,ap,'site-manage',{...link,target:'page:other-mode-fixture'},422);
  await open(ap,'site-manage');
  await post(admin,ap,'site-manage',{...link,target:paid?'register':'plans-public'},422);
  await open(ap,'site-manage');
  await post(admin,ap,'site-manage',{...draft,action:'page-save',id:String(fixture.otherId)},404);
  await open(page,'site-home');
  assert.equal(await page.locator('a[href*="session14-help"]').count(),0,'Draft link leaked');
  await open(ap,'site-manage');
  const publish={...draft,published:'1',body:'<h2>Session14 published</h2><script>window.kpXss=1</script><img src=x onerror="window.kpXss=2"><p onclick="window.kpXss=3">Safe content</p>'};
  await post(admin,ap,'site-manage',publish);
  await open(ap,'site-manage');
  await post(admin,ap,'site-manage',publish,409);
  await open(page,'site-page',200,'&slug=session14-help');
  assert.equal(await page.title(),'Session14 SEO');
  assert.equal(await page.locator('meta[name=description]').getAttribute('content'),'Session14 meta');
  assert.match(await page.locator('[data-site-content]').innerText(),/Session14 published/);
  assert.equal(await page.locator('[data-site-content] script,[data-site-content] img,[data-site-content] [onclick]').count(),0);
  assert.equal(await page.evaluate(()=>window.kpXss),undefined);
  await open(page,'site-home');
  assert.equal(await page.locator('#site-nav .nav-link').first().innerText(),'Session14 navigation');
  for(const width of [360,768,1440]){
    await page.setViewportSize({width,height:900});
    await noOverflow(page);
    if(width<992){
      await page.locator('[data-bs-target="#site-nav"]').click();
      await page.locator('#site-nav.show').waitFor({state:'visible'});
      await noOverflow(page);
      await page.locator('[data-bs-target="#site-nav"]').click();
      await page.locator('#site-nav').waitFor({state:'hidden'});
    }
  }
  await open(ap,'site-manage');
  const edit=await readForm(ap.locator('[data-site-editor="session14-help"] [data-site-page-form]'));
  await post(admin,ap,'site-manage',{...edit,published:'0'});
  await open(page,'site-page',404,'&slug=session14-help');
  await open(page,'site-home');assert.equal(await page.locator('a[href*="session14-help"]').count(),0);
  await open(ap,'site-manage');
  const current=await readForm(ap.locator('[data-site-editor="session14-help"] [data-site-page-form]'));
  await post(admin,ap,'site-manage',{action:'page-delete',audience,id:current.id,revision:current.revision});
  await open(ap,'site-manage');
  assert.equal(await ap.locator('[data-site-editor="session14-help"]').count(),0);
  assert.equal(await ap.locator('[data-site-menu-editor] select[name=target] option[value="page:session14-help"]').count(),0);
  const home=await readForm(ap.locator('[data-site-editor="home"] [data-site-page-form]'));
  await post(admin,ap,'site-manage',{...home,title:'Site14 updated home',summary:'Site14 updated summary'});
  await open(page,'site-home');assert.match(await page.locator('[data-site-home] h1').innerText(),/Site14 updated home/);
  await open(ap,'site-manage');
  const latestHome=await readForm(ap.locator('[data-site-editor="home"] [data-site-page-form]'));
  await post(admin,ap,'site-manage',{...latestHome,published:'0'},422);
  await open(ap,'site-manage');
  await post(admin,ap,'site-manage',{...latestHome,action:'page-delete'},409);
  await open(ap,'site-manage');
  const footer={action:'link-save',audience,id:'0',revision:'0',placement:'footer',label:'Site14 footer login',target:'login',position:'1',enabled:'1'};
  await post(admin,ap,'site-manage',footer);
  await open(page,'site-home');
  assert.equal(await page.locator('.site-footer nav a').first().innerText(),'Site14 footer login');
  await open(ap,'site-manage');
  const footerForm=ap.locator('[data-site-link-form]').filter({has:ap.locator('input[name=label][value="Site14 footer login"]')});
  const footerCurrent=await readForm(footerForm);
  await post(admin,ap,'site-manage',{...footerCurrent,label:'Site14 footer edited',enabled:'0'});
  await open(page,'site-home');assert.equal(await page.locator('.site-footer').getByText('Site14 footer edited',{exact:true}).count(),0);
  await open(ap,'site-manage');await post(admin,ap,'site-manage',footerCurrent,409);
  await open(ap,'site-manage');
  const footerEdited=await readForm(ap.locator('[data-site-link-form]').filter({has:ap.locator('input[name=label][value="Site14 footer edited"]')}));
  await post(admin,ap,'site-manage',{...footerEdited,enabled:'1'});
  await open(page,'site-home');assert.equal(await page.locator('.site-footer').getByText('Site14 footer edited',{exact:true}).count(),1);
  await open(ap,'site-manage');
  const footerEnabled=await readForm(ap.locator('[data-site-link-form]').filter({has:ap.locator('input[name=label][value="Site14 footer edited"]')}));
  await post(admin,ap,'site-manage',{...footerEnabled,action:'link-delete'});
  await open(page,'site-home');assert.equal(await page.locator('.site-footer').getByText('Site14 footer edited',{exact:true}).count(),0);
  await open(ap,'site-manage');
  await ap.setViewportSize({width:360,height:900});await noOverflow(ap);await ap.setViewportSize({width:1280,height:900});
  await open(ap,'site-manage');
  const owner=await browser.newContext();
  owner.on('weberror',event=>errors.push(event.error().message));
  const op=await owner.newPage();
  await login(op,paid?'tenant@example.invalid':'free@example.invalid',paid?'BrowserPassword123!':'FreePassword123!');
  assert.equal(await op.locator('nav a[href*="site-manage"]').count(),0);
  await post(owner,op,'site-manage',{action:'settings',audience},404);
  await open(op,'site-manage',404);
  await op.setViewportSize({width:1280,height:800});
  for(const [route,selector] of [['products','.catalog-data-table'],['orders','.order-data-table']]){
    await open(op,route);
    await noOverflow(op);
    const wrapped=await op.locator(selector+' thead th,'+selector+' .btn,'+selector+' .workspace-status').evaluateAll(nodes=>nodes.filter(node=>{
      if(!node.getClientRects().length||!node.textContent.trim())return false;
      const range=document.createRange();range.selectNodeContents(node);
      const rects=[...range.getClientRects()].filter(rect=>rect.width>0&&rect.height>0);
      return new Set(rects.map(rect=>Math.round(rect.top))).size>1;
    }).map(node=>node.textContent.trim()));
    assert.deepEqual(wrapped,[],'Compact desktop table text: '+route);
  }
  if(paid&&process.env.KP_SCREEN_CAPTURE==='1'){
    const captureDir='/tmp/kp-screen-audit';
    fs.mkdirSync(captureDir,{recursive:true});
    await op.setViewportSize({width:1280,height:800});
    for(const [key,route] of [['dashboard','dashboard'],['catalog','products'],['orders','orders']]){
      await open(op,route);
      await op.screenshot({type:'jpeg',quality:62,animations:'disabled',path:path.join(captureDir,'marketing-preview-source-'+key+'.jpg')});
    }
  }
  await owner.close();
  if(paid){
    await open(ap,'site-manage');
    const profile=await readForm(ap.locator('[data-site-plan-form="'+fixture.plans.both+'"]'));
    await post(admin,ap,'site-manage',{...profile,description:'Site14 featured copy',position:'0',featured:'1',listed:'1'});
    await open(page,'plans-public');
    assert.match(await page.locator('h1').innerText(),/Site14 pricing/);
    const cards=page.locator('.site-price-card');
    assert.match(await cards.first().innerText(),/Site14 both/);
    assert.match(await cards.first().innerText(),/Site14 featured copy/);
    assert.match(await cards.first().innerText(),/Öne çıkan paket/);
    const text=await page.locator('[data-site-plans]').innerText();
    for(const kind of ['hidden','inactive','zero'])assert.ok(!text.includes('Site14 '+kind),'Unavailable plan leaked');
    assert.equal(await page.locator('a[href*="register"]').count(),0);
    await page.setViewportSize({width:360,height:900});await noOverflow(page);
    await open(page,'purchase',200,'&plan_id='+fixture.plans.both+'&months=12');
    assert.equal(await page.locator('[name=months]').inputValue(),'12');
    assert.match(await page.locator('[data-purchase-price]').innerText(),/1234.00 TL/);
    assert.equal(await page.locator('input[name=password]').count(),0);
    await page.locator('[name=plan_id]').selectOption(String(fixture.plans.monthly));
    assert.equal(await page.locator('[name=months]').inputValue(),'1');
    assert.equal(await page.locator('[name=months] option[value="12"]').isDisabled(),true);
    await page.locator('[name=plan_id]').selectOption(String(fixture.plans.annual));
    assert.equal(await page.locator('[name=months]').inputValue(),'12');
    assert.equal(await page.locator('[name=months] option[value="1"]').isDisabled(),true);
    await noOverflow(page);
    const before=phase('snapshot');
    await post(guest,page,'purchase',{company:'Hidden fixture',email:'hidden-site14@example.invalid',plan_id:String(fixture.plans.hidden),months:'1'},404);
    assert.deepEqual(phase('snapshot'),before,'Hidden purchase created state');
    await open(page,'purchase',404,'&plan_id='+fixture.plans.hidden);
    await open(page,'register',404);
  }else{
    await open(ap,'site-manage');assert.equal(await ap.locator('[data-site-plan-form]').count(),0);
    await post(admin,ap,'site-manage',{action:'plan-presentation',audience,plan_id:'1',revision:'0',position:'1',description:'Denied',listed:'1',featured:'0'},404);
    for(const r of ['plans-public','purchase','purchase-status','purchase-activate'])await open(page,r,404);
    await open(page,'register');
    assert.equal(await page.locator('a[href^="/plans"],a[href*="purchase"]').count(),0);
    await page.setViewportSize({width:360,height:900});await noOverflow(page);
    await open(ap,'registrations');
    await post(admin,ap,'registrations',{action:'configure',enabled:'0'});
    await open(page,'site-home');assert.equal(await page.locator('a[href*="register"]').count(),0);
    await open(page,'register',404);
    await open(ap,'registrations');await post(admin,ap,'registrations',{action:'configure',enabled:'1'});
  }
  await open(ap,'package-mode');
  await post(admin,ap,'package-mode',{expected:paid?'1':'0',enabled:paid?'0':'1',confirmed:'1'});
  await open(page,'site-page',200,otherLink);
  assert.match(await page.locator('[data-site-content]').innerText(),/OTHER_MODE_CONTENT/);
  await open(page,'site-home');assert.ok(!(await page.locator('.site-brand').innerText()).includes('Site14 '+audience));
  await open(ap,'site-manage');
  await post(admin,ap,'site-manage',{...changed,audience},409);
  await open(ap,'package-mode');
  await post(admin,ap,'package-mode',{expected:paid?'0':'1',enabled:paid?'1':'0',confirmed:'1'});
  await open(page,'site-page',404,otherLink);
  await open(page,'site-home');assert.match(await page.locator('.site-brand').innerText(),new RegExp('Site14 '+audience));
  await auditScreens(page,'guest-'+mode,[{url:url('site-home')},{url:url('site-page','&slug=home')},{url:url('site-page','&slug=session14-help'),status:404},{url:url('login')},{url:url('personnel-login')},{url:url('personnel-activate')},{url:url('password-reset')},...(paid?[{url:url('plans-public')},{url:url('purchase')},{url:url('purchase-activate')}]:[{url:url('register')}]),{url:url('site-manage'),status:404}]);
  await open(ap,'platform');
  assert.equal(await ap.locator('#main-sidebar a[aria-current="page"]').count(),1);
  assert.equal(await ap.locator('a[href="#workspace-main"]').count(),1);
  if(paid){await open(ap,'plans');const formIds=await ap.locator('input[name=annual_price]').evaluateAll(nodes=>nodes.map(node=>node.id));assert.ok(formIds.length>1);assert.equal(formIds.length,new Set(formIds).size);}
  await open(ap,'global-catalog');
  const created=await post(admin,ap,'global-catalog',{action:'category-create',name:'Platform browser category',parent_id:'0'});
  const category=new URL(created.headers().location,base).searchParams.get('category_id');
  assert.ok(category,'Platform creates local category');
  await open(ap,'global-catalog');
  await post(admin,ap,'global-catalog',{action:'attribute-create',name:'Platform browser attribute',data_type:'enum'});
  await open(ap,'global-catalog',200,'&q='+encodeURIComponent('Platform browser attribute'));
  const definition=await ap.locator('.badge').filter({hasText:'Platform browser attribute #'}).innerText();
  const attribute=definition.match(/#([0-9]+)/)?.[1];assert.ok(attribute,'Platform creates local attribute');
  await post(admin,ap,'global-catalog',{action:'value-create',attribute_id:attribute,name:'Platform browser value'});
  await open(ap,'global-catalog',200,'&category_id='+category);
  await post(admin,ap,'global-catalog',{action:'attribute-attach',category_id:category,attribute_id:attribute});
  await post(admin,ap,'global-catalog',{action:'attribute-attach',category_id:category,attribute_id:attribute});
  await open(ap,'global-catalog',200,'&category_id='+category);
  const attached=ap.locator('tr').filter({hasText:'Platform browser attribute'});
  assert.equal(await attached.count(),1);
  assert.equal(await attached.locator('td').nth(2).innerText(),'1','Platform value attached');
  await post(admin,ap,'global-catalog',{action:'rule-save',category_id:category,attribute_id:attribute,required:'1',variation:'1'});
  await open(ap,'global-catalog',200,'&category_id='+category);
  assert.ok(await attached.locator('[name=required]').isChecked());
  assert.ok(await attached.locator('[name=variation]').isChecked());
  for(const bad of [{required:'invalid',variation:'1'},{'variation[]':'1',required:'1'},{'required[]':'1',variation:'1'}]){
   await post(admin,ap,'global-catalog',{action:'rule-save',category_id:category,attribute_id:attribute,...bad},422);
   await open(ap,'global-catalog',200,'&category_id='+category);
   assert.ok(await attached.locator('[name=required]').isChecked(),'Malformed rule preserves required');
   assert.ok(await attached.locator('[name=variation]').isChecked(),'Malformed rule preserves variation');
  }
  await post(admin,ap,'global-catalog',{action:'rule-save',category_id:category,attribute_id:attribute,required:'0'});
  await open(ap,'global-catalog',200,'&category_id='+category);
  assert.equal(await attached.locator('[name=required]').isChecked(),false);
  assert.equal(await attached.locator('[name=variation]').isChecked(),false);
  await post(admin,ap,'global-catalog',{action:'rule-save',category_id:category,attribute_id:attribute,required:'1',variation:'1'});
  await open(ap,'global-catalog',200,'&q='+encodeURIComponent('#'+category));
  assert.equal(await ap.locator('a').filter({hasText:'Platform browser category #'+category}).count(),1,'Exact central category ID search');
  await open(ap,'global-catalog',422,'&q='+encodeURIComponent('#0'));
  await open(ap,'global-catalog',200,'&category_id='+category);
  assert.ok(await attached.locator('[name=required]').isChecked());
  assert.ok(await attached.locator('[name=variation]').isChecked());
  console.log('PASS central platform strict rule flags and category ID lookup: '+mode);
  await auditScreens(ap,'central-platform-active-'+mode,[{url:url('global-catalog','&category_id='+category),focus:'[data-central-rule-save]'}]);
  await post(admin,ap,'global-catalog',{action:'category-create',name:'Platform browser child',parent_id:category});
  await open(ap,'global-catalog',200,'&category_id='+category);
  assert.equal(await attached.locator('[data-central-rule-save]').count(),0,'Non-leaf rule is read-only');
  assert.match(await attached.innerText(),/Üst kategori — salt okunur/);
  assert.match(await attached.innerText(),/Zorunlu \/ Varyasyon/);
  await post(admin,ap,'global-catalog',{action:'rule-save',category_id:category,attribute_id:attribute},404);
  await open(ap,'global-catalog',200,'&category_id='+category);
  assert.match(await attached.innerText(),/Zorunlu \/ Varyasyon/,'Rejected write retains flags');
  await auditScreens(ap,'central-platform-parent-'+mode,[{url:url('global-catalog','&category_id='+category),focus:'[data-central-rule-inactive]'}]);
  await open(ap,'platform');
  await auditMenu(ap,'platform-'+mode,[{url:url('session15-not-found'),status:404}]);
  assert.ok(await ap.locator('#main-sidebar nav a').count()>0,'Platform error preserves authorized navigation');
  const fresh=phase('premium-mfa-fixture');
  const mctx=await browser.newContext({viewport:{width:360,height:900}});
  mctx.on('weberror',event=>errors.push(event.error().message));
  const mp=await mctx.newPage();
  const outside=[];
  mp.on('request',request=>{if(!request.url().startsWith(origin+'/')&&!request.url().startsWith('data:'))outside.push(request.url());});
  assert.equal((await mp.goto(origin+fresh.adminPath)).status(),200);
  await mp.locator('input[name=email]').fill(fresh.email);
  await mp.locator('input[name=password]').fill(fresh.password);
  await Promise.all([mp.waitForURL('**/panel/?r=profile'),mp.getByRole('button',{name:'Giriş yap',exact:true}).click()]);
  assert.equal(await mp.locator('#main-sidebar nav a').count(),0,'Mandatory MFA hides privileged navigation');
  assert.ok(await mp.locator('[data-mfa-onboarding]').isVisible());
  await Promise.all([mp.waitForNavigation(),mp.getByRole('button',{name:'Kurulumu başlat',exact:true}).click()]);
  const qr=mp.locator('[data-mfa-image]');
  await qr.waitFor({state:'visible'});
  assert.match(await qr.getAttribute('src'),/^data:image\/gif;base64,/);
  assert.ok(await qr.evaluate(img=>img.complete&&img.naturalWidth>0),'Local QR image loaded');
  const secret=await mp.locator('[data-mfa-secret]').innerText();
  assert.match(secret,/^[A-Z2-7]{32}$/);
  await noOverflow(mp);
  const crypto=require('node:crypto');
  const alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  const bits=[...secret].map(c=>alphabet.indexOf(c).toString(2).padStart(5,'0')).join('');
  const key=Buffer.from(bits.match(/.{8}/g).map(b=>parseInt(b,2)));
  const counter=Buffer.alloc(8);counter.writeBigUInt64BE(BigInt(Math.floor(Date.now()/30000)));
  const hash=crypto.createHmac('sha1',key).update(counter).digest();
  const offset=hash[hash.length-1]&15;
  const code=String((hash.readUInt32BE(offset)&0x7fffffff)%1000000).padStart(6,'0');
  await mp.locator('input[name=current_password]').fill(fresh.password);
  await mp.locator('input[name=mfa_code]').fill(code);
  await Promise.all([mp.waitForNavigation(),mp.getByRole('button',{name:'Etkinleştir',exact:true}).click()]);
  assert.match(await mp.locator('h1').innerText(),/Kurtarma kodları/);
  assert.equal(await mp.locator('.auth-panel code').count(),10);
  const recovery=await mp.locator('.auth-panel code').first().innerText();
  await mp.getByRole('link',{name:'Yeniden giriş yap'}).click();
  await mp.locator('input[name=email]').fill(fresh.email);
  await mp.locator('input[name=password]').fill(fresh.password);
  await mp.locator('input[name=mfa_code]').fill(recovery);
  await Promise.all([mp.waitForURL('**/panel/?r=dashboard'),mp.getByRole('button',{name:'Giriş yap',exact:true}).click()]);
  assert.ok(await mp.locator('#main-sidebar nav a').count()>0,'Verified admin menu restored');
  assert.deepEqual(outside,[],'MFA QR never requests a third-party resource');
  await mctx.close();
  assert.deepEqual(errors,[]);
  console.log('PASS session 14 site CMS, draft/publish/SEO/menu/role/mode isolation and responsive acceptance: '+mode);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
