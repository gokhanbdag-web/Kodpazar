const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const widths=[360,768,1440];
const dir=process.env.KP_SCREEN_CAPTURE==='1'?'/tmp/kp-screen-audit':null;

// Navigate only explicit GET pages or current authorized sidebar links.
// Existing mutation and tenant/role tests remain the source of functional coverage.
async function auditScreens(page,group,entries){
 const old=page.viewportSize();
 const problems=[],report=[];
 const errors=[];
 const handle=error=>errors.push(error.message);
 page.on('pageerror',handle);
 try{
  for(const [index,entry] of entries.entries()){
   const {url,status=200,label=url,prepare}=entry;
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
    const result=await page.evaluate(()=>{
     const root=document.documentElement;
     const ids=Array.from(document.querySelectorAll('[id]'),e=>e.id);
     return {width:root.clientWidth,scrollWidth:root.scrollWidth,
       main:document.querySelectorAll('main').length,
       headings:document.querySelectorAll('h1').length,
       wrappedTopbarButtons:[...document.querySelectorAll('.topbar .btn')].filter(e=>e.getClientRects().length&&getComputedStyle(e).whiteSpace!=='nowrap').map(e=>e.textContent.trim()),
       crampedTables:[...document.querySelectorAll('.table-responsive > .table')].filter(t=>t.querySelector('tr > :nth-child(4)')&&t.getBoundingClientRect().width>0&&window.innerWidth<=991&&t.getBoundingClientRect().width<590).map(t=>t.querySelector('tr')?.textContent.trim().slice(0,80)),
       duplicates:[...new Set(ids.filter((id,i)=>ids.indexOf(id)!==i))],
       missingLabels:Array.from(document.querySelectorAll('label[for]')).filter(label=>!label.control).map(label=>label.htmlFor)};
    });
    report.push({url,label,status,viewport:width,...result});
    if(result.scrollWidth>result.width+1)problems.push(group+' '+url+' '+width+'px overflow '+result.scrollWidth);
    if(result.main!==1||result.headings!==1)problems.push(group+' '+url+' invalid main/h1 structure');
    if(result.wrappedTopbarButtons.length)problems.push(group+' '+url+' topbar buttons can wrap: '+result.wrappedTopbarButtons.join(', '));
    if(result.crampedTables.length)problems.push(group+' '+url+' cramped mobile table: '+result.crampedTables.join(', '));
    if(result.duplicates.length||result.missingLabels.length)problems.push(group+' '+url+' invalid ID/label association: '+JSON.stringify([result.duplicates,result.missingLabels]));
    if(dir){
     fs.mkdirSync(dir,{recursive:true});
     const name=group+'-'+String(index).padStart(2,'0')+'-'+width;
     await page.screenshot({path:path.join(dir,name+'.png'),animations:'disabled'});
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
