const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const crypto=require('node:crypto');
const {crc32,inflateSync}=require('node:zlib');
const {execFileSync}=require('node:child_process');

const root=path.resolve(__dirname,'..');
const captureDir='/tmp/kp-screen-audit';
const widths=[360,768,1440];
const modes=['personal','saas','saas-free'];
const manifestName='evidence-manifest.json';
const sha256=bytes=>crypto.createHash('sha256').update(bytes).digest('hex');

// Only this explicit public CI context belongs in an artifact. Never serialize
// the environment, request headers, session cookies or database credentials.
function captureContext(){
 const expected=process.env.KP_EXPECTED_HEAD??'';
 assert.match(expected,/^[a-f0-9]{40}$/,'Screen evidence needs an exact expected source head');
 const actual=execFileSync('git',['rev-parse','HEAD'],{cwd:root,encoding:'utf8'}).trim();
 assert.equal(actual,expected,'Screen evidence must use the expected source head');
 assert.equal(execFileSync('git',['status','--porcelain','--untracked-files=no'],{cwd:root,encoding:'utf8'}).trim(),'','Tracked source changed during evidence capture');
 const repository=process.env.GITHUB_REPOSITORY??'';
 assert.match(repository,/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/,'Evidence repository');
 const run=process.env.GITHUB_RUN_ID??'',attempt=process.env.GITHUB_RUN_ATTEMPT??'';
 assert.match(run,/^[1-9][0-9]*$/,'Evidence run ID');
 assert.match(attempt,/^[1-9][0-9]*$/,'Evidence run attempt');
 const event=process.env.GITHUB_EVENT_NAME??'';
 assert.ok(['push','pull_request'].includes(event),'Evidence event');
 const eventSha=process.env.GITHUB_SHA??'';
 assert.match(eventSha,/^[a-f0-9]{40}$/,'Event SHA is recorded separately from source checkout');
 const mode=process.env.KP_SCREEN_MODE??'';
 assert.ok(modes.includes(mode),'Evidence installation mode');
 const requestedPhp=process.env.KP_EXPECTED_PHP??'';
 assert.match(requestedPhp,/^8\.[0-5]$/,'Evidence requested PHP');
 const php=execFileSync('php',['-r','echo PHP_VERSION;'],{cwd:root,encoding:'utf8'}).trim();
 assert.ok(php.startsWith(requestedPhp+'.'),'Evidence actual PHP matches matrix');
 return {source_head:actual,expected_head:expected,repository,run_id:run,run_attempt:attempt,event,event_sha:eventSha,mode,requested_php:requestedPhp,php,node:process.version};
}

function expectedCoverage(mode){
 assert.ok(modes.includes(mode),'Known installation mode');
 // The existing fixture corpus is a declared acceptance inventory. Contiguous
 // indexes alone cannot detect deletion of a complete final route/viewport trio.
 const routes={uninstalled:3,'central-locked':4,staff:9,maintenance:1,
  owner:mode==='personal'?33:mode==='saas'?34:35,guest:mode==='personal'?5:mode==='saas'?11:9};
 if(mode==='personal')Object.assign(routes,{'central-admin':1,'central-admin-inactive':1});
 else Object.assign(routes,{'central-platform-active':1,'central-platform-parent':1,platform:mode==='saas'?21:17,cms:8});
 return Object.fromEntries(Object.entries(routes).map(([group,count])=>{
  const exceptional=group==='staff'?[403]:group==='maintenance'?[503]:['owner','platform'].includes(group)?[404]:
   group==='guest'?(mode==='personal'?[404]:[404,404]):[];
  return [group+'-'+mode,{routes:count,statuses:[...Array(count-exceptional.length).fill(200),...exceptional].sort((a,b)=>a-b)}];
 }));
}

function pngSize(bytes){
 assert.ok(bytes.length>=57&&bytes.subarray(0,8).equals(Buffer.from([137,80,78,71,13,10,26,10])),'Evidence is a complete PNG');
 assert.equal(bytes.toString('ascii',12,16),'IHDR','PNG dimensions are explicit');
 assert.equal(bytes.readUInt32BE(8),13,'PNG header length');
 const width=bytes.readUInt32BE(16),height=bytes.readUInt32BE(20);
 assert.ok(width>0&&height>0,'PNG has positive dimensions');
 assert.ok(bytes[24]===8&&[2,6].includes(bytes[25])&&bytes[26]===0&&bytes[27]===0&&bytes[28]===0,'Expected noninterlaced RGB/RGBA browser PNG');
 const rowBytes=width*(bytes[25]===2?3:4),decodedBytes=(rowBytes+1)*height;
 assert.ok(Number.isSafeInteger(decodedBytes)&&decodedBytes<=128*1024*1024,'Bounded decoded browser image');
 let offset=8,ended=false;
 const data=[];
 while(offset<bytes.length){
  assert.ok(offset+12<=bytes.length,'Complete PNG chunk');
  const length=bytes.readUInt32BE(offset),end=offset+12+length;
  assert.ok(end<=bytes.length,'Complete PNG chunk payload');
  const type=bytes.toString('ascii',offset+4,offset+8);
  assert.match(type,/^[A-Za-z]{4}$/,'PNG chunk type');
  assert.equal(crc32(bytes.subarray(offset+4,end-4)),bytes.readUInt32BE(end-4),'PNG chunk CRC');
  if(type==='IHDR')assert.equal(offset,8,'Only one leading PNG header');
  if(type==='IDAT')data.push(bytes.subarray(offset+8,end-4));
  if(type==='IEND'){
   assert.ok(length===0&&end===bytes.length,'PNG ends at its terminal chunk');
   ended=true;
  }
  offset=end;
 }
 assert.ok(ended&&data.length>0,'PNG needs image data and a terminal chunk');
 const decoded=inflateSync(Buffer.concat(data),{maxOutputLength:decodedBytes});
 assert.equal(decoded.length,decodedBytes,'Complete decoded PNG scanlines');
 for(let row=0;row<height;row++)assert.ok(decoded[row*(rowBytes+1)]<=4,'PNG scanline filter');
 return {width,height};
}

// Validate the completed, actual browser corpus. Its inventory is not a manual
// visual approval, a production screenshot, or evidence for another source SHA.
function inspectEvidence(dir,source){
 assert.ok(fs.existsSync(dir)&&fs.lstatSync(dir).isDirectory()&&!fs.lstatSync(dir).isSymbolicLink(),'Screen evidence directory is required');
 const names=fs.readdirSync(dir).filter(name=>name!==manifestName).sort();
 assert.ok(names.length>0,'Screen evidence cannot be empty');
 const files=new Map();
 for(const name of names){
  assert.match(name,/^[a-z0-9][a-z0-9.-]*\.(json|png|jpg)$/,'Bounded evidence file name');
  const file=path.join(dir,name),stat=fs.lstatSync(file);
  assert.ok(stat.isFile()&&!stat.isSymbolicLink()&&stat.size>0,'Nonempty regular evidence file: '+name);
  files.set(name,fs.readFileSync(file));
 }
 const coverage=expectedCoverage(source.mode),groups=Object.keys(coverage).sort();
 assert.deepEqual(names.filter(name=>name.endsWith('.json')),groups.map(group=>group+'.json'),'All expected role/state reports must exist without foreign groups');
 const referenced=new Set(),browsers=new Set(),reports=[];
 let measured=0,focused=0;
 for(const group of groups){
  const catalogFocus=group===('central-admin-'+source.mode)||group===('central-platform-active-'+source.mode)?'[data-central-rule-save]':
   group===('central-admin-inactive-'+source.mode)||group===('central-platform-parent-'+source.mode)?'[data-central-rule-inactive]':null;
  const cmsFocus={5:'[data-site-editor][open] [data-site-builder]',6:'[data-site-named-menu][open] [data-site-menu-order]',7:'[data-site-media-editor][open]'};
  const rows=JSON.parse(files.get(group+'.json').toString('utf8'));
  assert.ok(Array.isArray(rows)&&rows.length>0&&rows.length%widths.length===0,'Complete viewport report: '+group);
  assert.equal(rows.length,coverage[group].routes*widths.length,'Declared route coverage is preserved: '+group);
  const entries=new Map();
  const routed=new Set(rows.map(row=>new URL(row.url).searchParams.get('r')));
  if(group==='owner-'+source.mode){assert.ok(routed.has('hub-management'),'H04 owner Hub route is mandatory');if(source.mode==='personal')assert.ok(routed.has('hub-admin'),'H04 personal Hub admin route is mandatory');}
  if(group==='platform-'+source.mode)assert.ok(routed.has('hub-admin'),'H04 platform Hub admin route is mandatory');
  for(const row of rows){
   assert.deepEqual(row.evidence,source,'Report belongs to this exact head/run/mode/PHP: '+group);
   assert.equal(typeof row.browser_version,'string','Actual browser version is required');
   assert.match(row.browser_version,/^[0-9]+(?:\.[0-9]+){3}$/,'Actual Chromium version');
   browsers.add(row.browser_version);
   assert.ok(Number.isSafeInteger(row.capture_index)&&row.capture_index>=0,'Capture index');
   assert.ok(widths.includes(row.viewport)&&row.width===row.viewport,'Actual report viewport');
   assert.ok(Number.isSafeInteger(row.status)&&[200,403,404,503].includes(row.status),'Expected HTTP state');
   assert.equal(typeof row.url,'string','Capture URL');
   const url=new URL(row.url);
   assert.equal(url.hostname,'127.0.0.1','Only isolated local browser fixture pages');
   assert.equal(url.protocol,'http:','Local fixture protocol');
   const identity=JSON.stringify({url:row.url,label:row.label,status:row.status});
   if(!entries.has(row.capture_index))entries.set(row.capture_index,{identity,status:row.status,widths:[]});
   const entry=entries.get(row.capture_index);
   assert.equal(entry.identity,identity,'Viewport trio keeps the same route/label/state');
   assert.ok(!entry.widths.includes(row.viewport),'No duplicate viewport record');
   entry.widths.push(row.viewport);
   const prefix=group+'-'+String(row.capture_index).padStart(2,'0')+'-'+row.viewport;
   const expectedFiles=[prefix+'.png'];
   const expectedFocus=group==='cms-'+source.mode?(cmsFocus[row.capture_index]??null):catalogFocus;
   assert.equal(row.focus,expectedFocus,'Required focused screen state: '+group);
   if(row.focus!==null){
    assert.ok(['[data-central-rule-save]','[data-central-rule-inactive]',...Object.values(cmsFocus)].includes(row.focus),'Known focused screen evidence');
    expectedFiles.push(prefix+'-focus.png');focused++;
   }
   assert.deepEqual(row.capture_files,expectedFiles,'Captured files match their exact report row');
   for(const name of expectedFiles){
    assert.ok(files.has(name),'Missing browser image: '+name);
    assert.ok(!referenced.has(name),'One image cannot stand in for two captures');
    referenced.add(name);
    assert.deepEqual(pngSize(files.get(name)),{width:row.viewport,height:900},'Actual viewport PNG dimensions: '+name);
   }
  }
  assert.deepEqual([...entries.keys()].sort((a,b)=>a-b),Array.from({length:entries.size},(_,i)=>i),'Complete ordered route inventory');
  for(const entry of entries.values())assert.deepEqual(entry.widths.sort((a,b)=>a-b),widths,'Every route needs all three viewports');
  assert.deepEqual([...entries.values()].map(entry=>entry.status).sort((a,b)=>a-b),coverage[group].statuses,'Declared HTTP states are preserved: '+group);
  if(catalogFocus!==null)assert.equal(entries.size,1,'Focused catalog group has one route in all viewports');
  measured+=rows.length;
  reports.push({group,routes:entries.size,viewport_records:rows.length});
 }
 assert.equal(browsers.size,1,'One actual Chromium version per matrix artifact');
 // Other images are existing public-home, hero, marketing and preview captures.
 // Keep and hash them, but do not count them as additional DOM measurements.
 const inventory=names.map(name=>({name,kind:name.endsWith('.json')?'viewport-report':referenced.has(name)?'viewport-image':'supplemental-image',bytes:files.get(name).length,sha256:sha256(files.get(name))}));
 for(const file of inventory.filter(file=>file.kind==='supplemental-image')){
  if(file.name.endsWith('.png'))pngSize(files.get(file.name));
  else assert.ok(file.name.endsWith('.jpg')&&files.get(file.name).subarray(0,2).equals(Buffer.from([255,216])),'Supplemental image encoding');
 }
 return {schema_version:1,source,browser_versions:[...browsers],widths,groups:reports,viewport_records:measured,focused_images:focused,
  png_images:names.filter(name=>name.endsWith('.png')).length,jpeg_images:names.filter(name=>name.endsWith('.jpg')).length,
  manual_visual_acceptance:false,production_acceptance:false,files:inventory};
}

if(require.main===module){
 assert.equal(process.env.KP_SCREEN_CAPTURE,'1','Evidence gate only runs in a capture matrix job');
 const manifest=inspectEvidence(captureDir,captureContext());
 fs.writeFileSync(path.join(captureDir,manifestName),JSON.stringify(manifest,null,2)+'\n',{flag:'wx'});
 console.log('PASS exact-head screen evidence: '+JSON.stringify({head:manifest.source.source_head,event:manifest.source.event,mode:manifest.source.mode,php:manifest.source.php,browser:manifest.browser_versions[0],groups:manifest.groups.length,viewport_records:manifest.viewport_records,png_images:manifest.png_images,focused_images:manifest.focused_images,files:manifest.files.length}));
}

module.exports={captureContext,inspectEvidence};
