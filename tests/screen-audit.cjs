const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {captureContext}=require('./screen-evidence.cjs');
const widths=[360,768,1440];
const dir=process.env.KP_SCREEN_CAPTURE==='1'?'/tmp/kp-screen-audit':null;

// Resize/focus can leave a previous screenshot's scroll offset in the next
// viewport. Reset the actual window and table scrollers before every top capture.
async function resetCaptureOrigin(page){
 await page.evaluate(async()=>{
  const reset=()=>{
   window.scrollTo({left:0,top:0,behavior:'instant'});
   document.querySelectorAll('.table-responsive').forEach(node=>node.scrollTo({left:0,top:0,behavior:'instant'}));
  };
  reset();
  await new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)));
  reset();
 });
 await assertCaptureOrigin(page);
}
async function assertCaptureOrigin(page){
 assert.deepEqual(await page.evaluate(()=>({x:window.scrollX,y:window.scrollY,tables:[...document.querySelectorAll('.table-responsive')].filter(node=>node.scrollLeft!==0||node.scrollTop!==0).length})),{x:0,y:0,tables:0},'Top viewport evidence starts at the actual origin');
}
async function auditSettlementSelection(page,width){
 const wrapper=page.locator('[data-settlement-order]');
 if(await wrapper.count()===0)return;
 assert.equal(await wrapper.count(),1,'One settlement order selection');
 const select=wrapper.locator('select'),label=wrapper.locator('[data-settlement-order-label]');
 const current=await select.inputValue();
 const match=async()=>{
  const expected=await select.evaluate(el=>el.selectedOptions[0]?.textContent??'');
  assert.equal(await label.textContent(),expected,'Full selected order and account identity');
  const bounds=await label.evaluate(el=>{
   const range=document.createRange();range.selectNodeContents(el);
   return [...range.getClientRects()].map(r=>({left:r.left,right:r.right}));
  });
  assert.ok(bounds.length>0&&bounds.every(r=>r.left>=-1&&r.right<=width+1),'Selected identity is readable within viewport');
 };
 await match();
 if(await select.locator('option').count()>1){
  await select.selectOption({index:1});await match();
  if(width===360){
   await select.press('Home');
   assert.equal(await select.evaluate(el=>el.selectedIndex),0,'Native settlement select supports keyboard selection');
   await match();
  }
  await select.selectOption(current);await match();
 }
 await select.evaluate(el=>el.blur());
}
// Poll real scroll position from the test runner; never weaken the page CSP.
async function waitForCatalogScroll(region,predicate,message){
 const deadline=Date.now()+4000;
 let position,previous,stable=0;
 do{
  position=await region.evaluate(el=>el.scrollLeft);
  stable=position===previous?stable+1:0;
  if(predicate(position)&&stable>=2)return;
  previous=position;
  await new Promise(resolve=>setTimeout(resolve,50));
 }while(Date.now()<deadline);
 assert.fail(message+' (scrollLeft='+position+')');
}
// Exercise the actual focusable catalog scroller, not only a scripted scrollLeft mutation.
async function auditCentralScroll(page,width){
 const regions=page.locator('[data-central-scroll]');
 for(let i=0;i<await regions.count();i++){
  const region=regions.nth(i);
  const details=await region.evaluate(el=>({
   label:document.getElementById(el.getAttribute('aria-labelledby')||'')?.textContent.trim(),
   focusable:el.tabIndex===0&&el.getAttribute('role')==='region',
   overflow:el.scrollWidth-el.clientWidth
  }));
  assert.ok(details.label&&details.focusable,'Catalog table has a named keyboard-focusable region');
  const description=await region.getAttribute('aria-describedby');
  const help=page.locator('#'+description);
  assert.equal(await help.count(),1,'Catalog scroll instructions are associated');
  if(width<992)assert.ok(await help.isVisible(),'Narrow catalog scroll instructions are visible');
  if(details.overflow<=1)continue;
  await region.scrollIntoViewIfNeeded();
  await region.focus();
  assert.ok(await region.evaluate(el=>document.activeElement===el),'Catalog region receives keyboard focus');
  await region.evaluate(el=>{el.scrollLeft=0;});
  try{
   await region.press('ArrowRight');
   await waitForCatalogScroll(region,value=>value>0,'Keyboard scroll right');
   await region.press('ArrowLeft');
   await waitForCatalogScroll(region,value=>value<=1,'Keyboard scroll left');
   await region.press('Tab');
   assert.ok(await region.evaluate(el=>document.activeElement!==el),'Keyboard can leave the scroll region');
   if(width===360&&await region.getAttribute('data-central-rules-scroll')!==null){
    // Chromium touch input exercises the native horizontal scroller without modifying the DOM.
    await region.scrollIntoViewIfNeeded();
    await region.evaluate(el=>{el.scrollLeft=0;});
    const box=await region.boundingBox();
    assert.ok(box&&box.width>140&&box.height>20,'Touch scroll viewport has usable geometry');
    const y=Math.max(5,Math.min(895,box.y+12));
    const start=box.x+box.width-24,end=box.x+24;
    const cdp=await page.context().newCDPSession(page);
    try{
     await cdp.send('Emulation.setTouchEmulationEnabled',{enabled:true,maxTouchPoints:1});
     await cdp.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x:start,y}]});
     for(let step=1;step<=6;step++){
      await cdp.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[{x:start+(end-start)*step/6,y}]});
     }
     await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});
     await waitForCatalogScroll(region,value=>value>0,'Native touch scroll');
    }finally{
     await cdp.send('Emulation.setTouchEmulationEnabled',{enabled:false});
     await cdp.detach();
    }
   }
  }finally{
   await page.evaluate(()=>document.activeElement?.blur());
   await region.evaluate(el=>{el.scrollLeft=0;});
  }
 }
}
// Validate complete identities and lower controls without submitting live forms.
async function auditFormStates(page,group,name,width){
 const route=new URL(page.url()).searchParams.get('r');
 if(route==='orders'&&await page.locator('.order-history').count()){
  const link=page.getByRole('link',{name:'Bu sayfayı Excel olarak indir',exact:true});
  assert.ok(await link.isVisible(),'Order export is a visible link');
  const href=new URL(await link.getAttribute('href'),page.url());
  assert.equal(href.searchParams.get('export'),'xlsx');
  assert.equal(await page.locator('div[data-order-scroll]').count(),1);
  assert.equal(await page.locator('a [data-order-scroll]').count(),0,'Order grid is not inside export link');
  if(width===360){
   const download=await page.request.get(href.href);
   assert.equal(download.status(),200);
   assert.equal((await download.body()).subarray(0,4).toString('hex'),'504b0304','Link downloads XLSX bytes');
  }
 }
 if(route==='products'){
  const labels=await page.locator('.catalog-data-table tbody tr td:last-child a').allTextContents();
  for(const label of labels)assert.equal(label,group.startsWith('staff-')?'Görüntüle':'Düzenle');
 }
 if(route==='notifications'&&group.startsWith('staff-')&&!await page.locator('input[type=checkbox]').count()){
  assert.equal(await page.locator('input[value=preferences]').count(),0,'No empty preferences action');
 }
 const dateWidths=await page.locator('[data-audit-filters] input[type=date]').evaluateAll(fields=>fields.map(el=>el.clientWidth));
 if(dateWidths.length)assert.ok(dateWidths.length===2&&dateWidths.every(w=>w>=160),'Full audit date fits '+width+'px '+dateWidths);
 const selects=page.locator('select.form-select[name=plan_id],select.form-select[name=item_id]');
 let changed=0;
 for(const control of await selects.all()){
  if(!await control.isVisible())continue;
  const check=async()=>{
   const valid=await control.evaluate(el=>{
    const style=getComputedStyle(el),text=el.selectedOptions[0]?.label??'';
    const area=el.clientWidth-parseFloat(style.paddingLeft)-parseFloat(style.paddingRight);
    const range=document.createElement('canvas').getContext('2d');
    range.font=style.fontWeight+' '+style.fontSize+' '+style.fontFamily;
    const helper=el.nextElementSibling;
    if(parseFloat(style.paddingRight)<32)return false;
    if(range.measureText(text).width<=area&&helper.hidden)return true;
    return helper.textContent===text&&helper.clientWidth>0&&helper.scrollWidth<=helper.clientWidth+1
      &&el.getAttribute('aria-describedby')?.split(' ').includes(helper.id);
   });
   assert.ok(valid,'Full selection remains readable: '+name);
  };
  await check();
  const original=await control.evaluate(el=>el.selectedIndex);
  const other=await control.evaluate(el=>Array.from(el.options).findIndex(o=>!o.selected&&!o.disabled));
  if(original>=0&&other>=0){
   await control.selectOption({index:other});await check();
   if(dir&&width===360){
    await control.scrollIntoViewIfNeeded();
    await page.screenshot({path:path.join(dir,name+'-selection-'+(++changed)+'.png'),animations:'disabled'});
   }
   await control.selectOption({index:original});await check();
  }
 }
 if(!dir)return;
 const below=group.startsWith('uninstalled-')||['returns','billing','purchase','orders','products','register','password-reset','personnel-activate'].includes(route);
 if(below&&await page.evaluate(()=>document.documentElement.scrollHeight>innerHeight)){
  const end=page.locator('main form:visible').last();
  if(await end.count()){
   const target=end.locator('button:visible,input:visible,select:visible,textarea:visible').last();
   if(await target.count()){
    await target.scrollIntoViewIfNeeded();
    const box=await target.boundingBox();
    assert.ok(box&&box.y>=-1&&box.y+box.height<=901,'Last form action reachable '+name);
    if(await page.evaluate(()=>window.scrollY>0)){
     await page.screenshot({path:path.join(dir,name+'-lower.png'),animations:'disabled'});
    }
    await resetCaptureOrigin(page);
   }
  }
 }
}
// Navigate only explicit GET pages or current authorized sidebar links.
// Existing mutation and tenant/role tests remain the source of functional coverage.
async function auditScreens(page,group,entries){
 const old=page.viewportSize();
 const evidence=dir?captureContext():null;
 const browserVersion=dir?page.context().browser().version():null;
 const problems=[],report=[];
 const errors=[];
 const handle=error=>errors.push(error.message);
 page.on('pageerror',handle);
 try{
  for(const [index,entry] of entries.entries()){
   const {url,status=200,label=url,prepare,focus}=entry;
   await page.setViewportSize({width:1440,height:900});
   const response=await page.goto(url);
   if(!response||response.status()!==status){
    problems.push(group+' '+url+' status '+response?.status()+' expected '+status);
    continue;
   }
   if(!/text\/html/i.test(response.headers()['content-type']??'')){
    problems.push(group+' '+url+' missing HTML response');continue;
   }
   if(status!==200&&await page.locator('[data-error-status]').innerText()!==String(status))problems.push(group+' '+url+' incorrect error label');
   if(prepare)await prepare(page);
   for(const width of widths){
    await page.setViewportSize({width,height:900});
    await auditSettlementSelection(page,width);
    await auditCentralScroll(page,width);
    await resetCaptureOrigin(page);
    if(dir)fs.mkdirSync(dir,{recursive:true});
    await auditFormStates(page,group,group+'-'+String(index).padStart(2,'0')+'-'+width,width);
    await resetCaptureOrigin(page);
    const result=await page.evaluate(()=>{
     const root=document.documentElement;
     const ids=Array.from(document.querySelectorAll('[id]'),e=>e.id);
     return {width:root.clientWidth,scrollWidth:root.scrollWidth,
       overflowingElements:root.scrollWidth>root.clientWidth+1?[...document.querySelectorAll('main *')].filter(e=>{const r=e.getBoundingClientRect();return r.width>0&&r.right>root.clientWidth+1&&!e.closest('.table-responsive');}).slice(0,12).map(e=>({tag:e.tagName,classes:e.getAttribute('class'),right:Math.round(e.getBoundingClientRect().right)})):[],
       tableScrollFailures:[...document.querySelectorAll('.table-responsive')].filter(e=>{const table=e.querySelector(':scope > .table');if(!table||!e.clientWidth||table.getBoundingClientRect().width<=e.clientWidth+1)return false;const start=e.scrollLeft;e.scrollLeft=e.scrollWidth;const moved=e.scrollLeft>0;e.scrollLeft=start;return !moved;}).map(e=>e.querySelector('tr')?.textContent.trim().slice(0,80)),
       narrowOrderInputs:[...document.querySelectorAll('[data-order-line] input[type=number]')].filter(e=>e.getClientRects().length&&e.getBoundingClientRect().width<80).map(e=>e.name),
       tabletNavigationProblem:window.innerWidth<=991&&!!document.querySelector('.app-shell')&&(!document.querySelector('.mobile-menu')?.getClientRects().length||!!document.querySelector('.sidebar')?.getClientRects().length),
       oversizedIcons:[...document.querySelectorAll('.kp-icon svg')].filter(e=>{const r=e.getBoundingClientRect();return r.width>32||r.height>32;}).map(e=>({width:e.getBoundingClientRect().width,height:e.getBoundingClientRect().height})),
       unversionedAssets:[...document.querySelectorAll('link[rel=stylesheet][href^="/assets/"],script[src^="/assets/"]')].map(e=>new URL(e.href||e.src)).filter(u=>!(/^[a-f0-9]{64}$/).test(u.searchParams.get('v')??'')).map(u=>u.pathname),
       main:document.querySelectorAll('main').length,
       headings:document.querySelectorAll('h1').length,
       wrappedTopbarButtons:[...document.querySelectorAll('.topbar .btn')].filter(e=>e.getClientRects().length&&getComputedStyle(e).whiteSpace!=='nowrap').map(e=>e.textContent.trim()),
       crampedTables:[...document.querySelectorAll('.table-responsive > .table')].filter(t=>t.querySelector('tr > :nth-child(4)')&&t.getBoundingClientRect().width>0&&window.innerWidth<=991&&t.getBoundingClientRect().width<590).map(t=>t.querySelector('tr')?.textContent.trim().slice(0,80)),
       overflowingPlatformMetrics:[...document.querySelectorAll('[data-platform-dashboard] .workspace-financial-metric')].filter(metric=>{
         if(!metric.getClientRects().length)return false;
         const panel=metric.closest('.panel');
         const bounds=metric.getBoundingClientRect();
         const next=metric.nextElementSibling;
         return (panel&&bounds.bottom>panel.getBoundingClientRect().bottom+1)||(next&&next.getClientRects().length>0&&bounds.bottom>next.getBoundingClientRect().top+1);
       }).map(metric=>metric.querySelector('.metric-label')?.textContent.trim()??'metric'),
       wrappedPlatformStates:window.innerWidth<=991?[...document.querySelectorAll('[data-platform-scroll] [data-platform-state]')].filter(e=>e.getClientRects().length&&getComputedStyle(e).whiteSpace!=='nowrap').map(e=>e.textContent.trim()):[],
       oversizedOrderScroll:window.innerWidth<=991?[...document.querySelectorAll('[data-order-scroll]')].filter(e=>e.getClientRects().length&&(e.getBoundingClientRect().right>root.clientWidth+1||e.getBoundingClientRect().width>e.parentElement.clientWidth+1)).map(e=>Math.round(e.getBoundingClientRect().width)):[],
       unreadableOrderHeadings:window.innerWidth<=991?[...document.querySelectorAll('.order-data-table thead th')].filter(th=>{
         if(!th.getClientRects().length)return false;
         const style=getComputedStyle(th);
         const range=document.createRange();range.selectNodeContents(th);
         const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);
         return style.whiteSpace!=='nowrap'||new Set(rects.map(r=>Math.round(r.top))).size>1;
       }).map(th=>th.textContent.trim()):[],
       unreadableRecordActions:[...document.querySelectorAll('[data-record-actions] .btn')].filter(button=>{
         if(!button.getClientRects().length)return false;
         const bounds=button.getBoundingClientRect();
         const range=document.createRange();range.selectNodeContents(button);
         const rects=[...range.getClientRects()].filter(rect=>rect.width>0&&rect.height>0);
         return new Set(rects.map(rect=>Math.round(rect.top))).size>1||rects.some(rect=>rect.left<bounds.left-1||rect.right>bounds.right+1);
       }).map(button=>button.textContent.trim()),
       duplicates:[...new Set(ids.filter((id,i)=>ids.indexOf(id)!==i))],
       missingLabels:Array.from(document.querySelectorAll('label[for]')).filter(label=>!label.control).map(label=>label.htmlFor)};
    });
    const name=group+'-'+String(index).padStart(2,'0')+'-'+width;
    report.push({url,label,status,viewport:width,...result,capture_index:index,focus:focus??null,
      capture_files:dir?[name+'.png',...(focus?[name+'-focus.png']:[])]:[],evidence,browser_version:browserVersion});
    if(result.scrollWidth>result.width+1)problems.push(group+' '+url+' '+width+'px overflow '+result.scrollWidth+' '+JSON.stringify(result.overflowingElements));
    if(result.tableScrollFailures.length)problems.push(group+' '+url+' unscrollable wide table: '+result.tableScrollFailures.join(', '));
    if(result.narrowOrderInputs.length)problems.push(group+' '+url+' '+width+'px narrow order inputs: '+result.narrowOrderInputs.join(', '));
    if(result.tabletNavigationProblem)problems.push(group+' '+url+' '+width+'px tablet navigation must be collapsed by default');
    if(result.oversizedIcons.length)problems.push(group+' '+url+' oversized icons '+JSON.stringify(result.oversizedIcons));
    if(result.unversionedAssets.length)problems.push(group+' '+url+' unversioned assets '+result.unversionedAssets.join(', '));
    if(result.main!==1||result.headings!==1)problems.push(group+' '+url+' invalid main/h1 structure');
    if(result.wrappedTopbarButtons.length)problems.push(group+' '+url+' topbar buttons can wrap: '+result.wrappedTopbarButtons.join(', '));
    if(result.crampedTables.length)problems.push(group+' '+url+' cramped mobile table: '+result.crampedTables.join(', '));
    if(result.overflowingPlatformMetrics.length)problems.push(group+' '+url+' '+width+'px platform metric exceeds its panel or overlaps following content: '+result.overflowingPlatformMetrics.join(', '));
    if(result.wrappedPlatformStates.length)problems.push(group+' '+url+' '+width+'px wrapped platform states: '+result.wrappedPlatformStates.join(', '));
    if(result.oversizedOrderScroll.length)problems.push(group+' '+url+' '+width+'px oversized order scroll viewport: '+result.oversizedOrderScroll.join(', '));
    if(result.unreadableOrderHeadings.length)problems.push(group+' '+url+' '+width+'px unreadable order headings: '+result.unreadableOrderHeadings.join(', '));
    if(result.unreadableRecordActions.length)problems.push(group+' '+url+' '+width+'px unreadable record actions: '+result.unreadableRecordActions.join(', '));
    if(result.duplicates.length||result.missingLabels.length)problems.push(group+' '+url+' invalid ID/label association: '+JSON.stringify([result.duplicates,result.missingLabels]));
    if(dir){
     fs.mkdirSync(dir,{recursive:true});
     await assertCaptureOrigin(page);
     await page.screenshot({path:path.join(dir,name+'.png'),animations:'disabled'});
     await assertCaptureOrigin(page);
    }
    if(focus){
     const target=page.locator(focus);
     assert.equal(await target.count(),1,'Focused screen evidence selector '+focus);
     await target.scrollIntoViewIfNeeded();
     const box=await target.boundingBox();
     assert.ok(box&&box.x<width&&box.x+box.width>0&&box.y<900&&box.y+box.height>0,'Focused screen evidence in viewport '+focus);
     if(focus==='[data-central-rule-save]'||focus==='[data-central-rule-inactive]'){
      const ruleLabel=target.locator('[data-central-rule-context]');
      assert.equal(await ruleLabel.count(),1,'Catalog rule retains attribute identity');
      const attribute=await target.locator('xpath=ancestor::tr[1]/td[1]').innerText();
      assert.equal(await ruleLabel.textContent(),attribute,'Catalog rule context matches its row');
      if(width<992){
       assert.ok(await ruleLabel.isVisible(),'Mobile rule context visible');
       const bounds=await ruleLabel.evaluate(e=>{
        const r=e.getBoundingClientRect(),p=e.closest('.table-responsive').getBoundingClientRect();
        return {left:r.left,right:r.right,clipLeft:Math.max(0,p.left),clipRight:Math.min(innerWidth,p.right),height:r.height};
       });
       assert.ok(bounds.height>0&&bounds.left>=bounds.clipLeft-1&&bounds.right<=bounds.clipRight+1,'Mobile rule identity fully within the scrolled table '+JSON.stringify(bounds));
      }else assert.equal(await ruleLabel.isVisible(),false,'Desktop uses the existing attribute column');
     }
     if(dir)await page.screenshot({path:path.join(dir,group+'-'+String(index).padStart(2,'0')+'-'+width+'-focus.png'),animations:'disabled'});
     await resetCaptureOrigin(page);
    }
   }
  }
 }finally{
  page.off('pageerror',handle);
  if(old)await page.setViewportSize(old);
  if(dir){fs.mkdirSync(dir,{recursive:true});fs.writeFileSync(path.join(dir,group+'.json'),JSON.stringify(report,null,2));}
 }
 const diagnostics=report.filter(r=>r.viewport===1440&&(r.duplicates.length||r.missingLabels.length));
 if(diagnostics.length)console.log('Session 15 DOM diagnostics '+group+': '+JSON.stringify(diagnostics));
 assert.deepEqual([...problems,...errors],[],'Session 15 screen audit '+group);
 console.log('PASS session 15 '+group+': '+entries.length+' routes, '+report.length+' viewport checks');
}
async function auditMenu(page,group,extra=[]){
 const links=await page.locator('#main-sidebar nav a').evaluateAll(nodes=>nodes.map(node=>node.href));
 assert.ok(links.length>0,'Authorized menu must not be empty');
 const entries=[...new Set(links)].map(url=>({url}));
 await auditScreens(page,group,[...entries,...extra]);
}
module.exports={auditScreens,auditMenu};
