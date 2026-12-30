<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('KP_BROWSER_FIXTURE')!=='1'){http_response_code(404);exit(2);}
require dirname(__DIR__).'/app/bootstrap.php';

use KodPazar\Core\{AccountCredentials,Config,Database,HttpError,Mfa,Migrations,Mode,Roles,Totp};
use KodPazar\Domain\{PublicSite,PublicSiteEditor,PublicSiteLayout,PublicSiteMedia,PublicSiteMigration};
use KodPazar\Http\AdminLoginPath;

function cmsCheck(bool $condition,string $message): void
{
    if(!$condition)throw new RuntimeException($message);
    $GLOBALS['cms_checks']=($GLOBALS['cms_checks']??0)+1;
}

function cmsDenied(int $status,callable $operation,string $message): void
{
    try{$operation();}catch(HttpError $e){cmsCheck($e->status===$status,$message.'; expected '.$status.', got '.$e->status);return;}
    throw new RuntimeException($message.'; operation unexpectedly succeeded');
}

function cmsPayload(string $slug,array $changes=[]): array
{
    return array_replace(['id'=>0,'slug'=>$slug,'title'=>'CMS published title','summary'=>'CMS summary','body'=>'<p>CMS_PUBLIC_BODY</p>','seo_title'=>'CMS SEO','seo_description'=>'CMS description','published'=>'1','layout'=>'[]','redirect_old'=>'1'],$changes);
}

function cmsPage(PublicSite $site,int $id): array
{
    foreach($site->pages() as $page)if((int)$page['id']===$id)return $page;
    throw new RuntimeException('CMS fixture page missing');
}

function cmsFields(array $page,array $changes=[]): array
{
    $fields=array_intersect_key($page,array_flip(['id','revision','slug','title','summary','body','seo_title','seo_description','published','layout']));
    $fields['layout']=json_encode($page['layout'],JSON_THROW_ON_ERROR);
    $fields['published']=(string)$page['published'];
    return array_replace($fields,$changes);
}

function cmsMenu(Database $db,int $id): array
{
    $row=$db->one('SELECT * FROM public_site_menus WHERE id=?',[$id]);
    if(!$row)throw new RuntimeException('CMS fixture menu missing');
    return $row;
}

function cmsNavigation(PublicSite $site,array $changes=[]): array
{
    $fields=$site->navigation();
    foreach(['header_menu_id','footer_menu_id','logo_media_id'] as $key)$fields[$key]=(int)($fields[$key]??0);
    return array_replace($fields,$changes);
}

function cmsSnapshot(Database $db): array
{
    $snapshot=[];
    foreach($db->all('SHOW TABLES') as $row){
        $table=(string)array_values($row)[0];
        if(!str_starts_with($table,'public_site_'))continue;
        $rows=$db->all('SELECT * FROM '.$table);
        $serialized=array_map(fn($record)=>serialize($record),$rows);sort($serialized);
        $snapshot[$table]=hash('sha256',serialize($serialized));
    }
    ksort($snapshot);return $snapshot;
}

$config=Config::read();
cmsCheck(is_array($config),'Install the disposable database before running CMS acceptance');
$db=new Database($config);
$mode=$argv[1]??'';$phase=$argv[2]??'run';
cmsCheck(in_array($mode,['personal','saas','saas-free'],true),'Expected explicit CMS test mode');
cmsCheck(Mode::saas($config)===($mode!=='personal')&&Mode::packages($config)===($mode==='saas'),'CMS installed mode matches requested mode');
$tables=array_map(fn($row)=>array_values($row)[0],$db->all('SHOW TABLES'));
$newTables=['public_site_menus','public_site_navigation','public_site_page_design','public_site_page_drafts','public_site_page_history','public_site_page_routes','public_site_media','public_site_media_uses'];
foreach($newTables as $table)cmsCheck(in_array($table,$tables,true)===($mode!=='personal'),'CMS schema isolation: '.$table);
$fixturePath=Config::directory().'/session14-cms-browser.json';

if($phase==='browser-inspect'){
    $fixture=json_decode((string)file_get_contents($fixturePath),true,32,JSON_THROW_ON_ERROR);
    if($mode==='personal'){echo json_encode(['mode'=>$mode],JSON_THROW_ON_ERROR);exit;}
    $site=new PublicSite($db,$config);
    echo json_encode(['pages'=>$site->pages(),'menus'=>$site->menus(),'links'=>$site->links(),'navigation'=>$site->navigation(),'media'=>(new PublicSiteMedia($db,$site))->rows(),'history'=>$site->history()],JSON_THROW_ON_ERROR);exit;
}

if($phase==='browser-setup'){
    $tag='cms-browser-'.bin2hex(random_bytes(5));$password='CmsBrowserFixture123!';
    $db->execute('INSERT INTO tenants(name) VALUES(?)',[$tag]);$tenant=$db->id();
    $credentials=new AccountCredentials($db);
    $owner=$credentials->createOwner($tenant,$tag.'-owner@example.invalid',$password);
    $staff=$credentials->createStaff($tenant,$tag.'-staff@example.invalid',$password);
    $roles=new Roles($db);
    $roles->assign($tenant,$staff,$roles->save($tenant,0,$tag.' viewer',['dashboard.read'],$owner),$owner);
    if($mode==='saas'){
        $db->execute('INSERT INTO plans(name,monthly_price,product_limit,connection_limit) VALUES(?,100,100,10)',[$tag]);$plan=$db->id();
        $db->execute("INSERT INTO subscriptions(tenant_id,plan_id,status) VALUES(?,?,'active')",[$tenant,$plan]);
    }
    $fixture=['mode'=>$mode,'tag'=>$tag,'password'=>$password,'ownerEmail'=>$tag.'-owner@example.invalid','staffEmail'=>$tag.'-staff@example.invalid','ownerId'=>$owner,'staffId'=>$staff];
    if($mode!=='personal'){
        $db->execute("INSERT INTO account_identities(tenant_id,email,role,active) VALUES(NULL,?,'platform_admin',1)",[$tag.'-admin@example.invalid']);$adminId=$db->id();
        $db->execute('INSERT INTO platform_admins(user_id,password_hash) VALUES(?,?)',[$adminId,password_hash($password,PASSWORD_DEFAULT)]);
        $secret=Totp::generate();$codes=(new Mfa($db,$config['key']))->enable($adminId,$password,$secret,Totp::code($secret,intdiv(time(),30)));
        $actor=$db->one('SELECT id,tenant_id,role FROM account_identities WHERE id=?',[$adminId]);
        $site=new PublicSite($db,$config);$audience=$site->audience();$other=$audience==='paid'?'free':'paid';
        $editor=new PublicSiteEditor($db,$site,$actor);
        $editor->save(cmsPayload($tag.'-live')+['action'=>'page-save','audience'=>$audience]);$liveId=(int)$db->one('SELECT id FROM public_site_pages WHERE audience=? AND slug=?',[$audience,$tag.'-live'])['id'];
        $editor->save(cmsPayload($tag.'-draft',['title'=>'CMS_DRAFT_ONLY','body'=>'<p>CMS_DRAFT_SECRET</p>'])+['action'=>'page-draft','audience'=>$audience]);$draftId=(int)$db->one('SELECT id FROM public_site_pages WHERE audience=? AND slug=?',[$audience,$tag.'-draft'])['id'];
        $db->execute('INSERT INTO public_site_pages(audience,slug,title,body,published) VALUES(?,?,?,?,1)',[$other,$tag.'-foreign','CMS_FOREIGN_TITLE','<p>CMS_FOREIGN_BODY</p>']);$foreignId=$db->id();
        $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aKxkAAAAASUVORK5CYII=',true);
        $db->execute('INSERT INTO public_site_media(audience,name,image_mime,image_data) VALUES(?,?,?,?)',[$other,$tag.' foreign media','image/png',$png]);$foreignMedia=$db->id();
        $fixture+=['audience'=>$audience,'other'=>$other,'adminEmail'=>$tag.'-admin@example.invalid','adminId'=>$adminId,'adminPath'=>AdminLoginPath::url($config),'code'=>$codes[0],'secondCode'=>$codes[1],'liveId'=>$liveId,'draftId'=>$draftId,'foreignId'=>$foreignId,'foreignMedia'=>$foreignMedia,'navigation'=>$site->navigation()];
    }
    file_put_contents($fixturePath,json_encode($fixture,JSON_THROW_ON_ERROR),LOCK_EX);chmod($fixturePath,0600);
    echo json_encode($fixture,JSON_THROW_ON_ERROR);exit;
}

if($mode==='personal'){
    cmsDenied(404,fn()=>new PublicSite($db,$config),'Personal mode does not construct CMS');
    cmsCheck($db->one("SELECT version FROM schema_versions WHERE version='3.86.0-saas'")===null,'Personal mode omits SaaS CMS migration');
    echo 'PASS CMS personal schema and domain isolation ('.$GLOBALS['cms_checks']." checks)\n";exit;
}

$site=new PublicSite($db,$config);$audience=$site->audience();$other=$audience==='paid'?'free':'paid';
$actor=$db->one("SELECT id,tenant_id,role FROM account_identities WHERE role='platform_admin' AND tenant_id IS NULL AND active=1 ORDER BY id LIMIT 1");
cmsCheck($actor!==null,'CMS active platform administrator fixture exists');
$editor=new PublicSiteEditor($db,$site,$actor);
$save=function(string $action,array $fields)use($editor,$audience):void{$editor->save($fields+['action'=>$action,'audience'=>$audience]);};

if($phase==='race-child'){
    $path=$argv[3]??'';$real=realpath($path);$storage=realpath(Config::directory());
    cmsCheck(is_string($real)&&str_starts_with($real,$storage.DIRECTORY_SEPARATOR.'cms-race-'),'Race input belongs to private test storage');
    $task=json_decode((string)file_get_contents($real),true,32,JSON_THROW_ON_ERROR);
    touch($real.'.ready');$until=microtime(true)+15;
    while(!is_file(dirname($real).'/start')){if(microtime(true)>$until)throw new RuntimeException('CMS race barrier timeout');usleep(10000);}
    try{$save('page-save',$task);$result=['status'=>200,'title'=>$task['title']];}catch(HttpError $e){$result=['status'=>$e->status];}
    echo json_encode($result,JSON_THROW_ON_ERROR);exit;
}
cmsCheck($phase==='run','Unknown CMS test phase');
cmsCheck($db->one("SELECT version FROM schema_versions WHERE version='3.86.0-saas'")!==null,'CMS additive migration version is recorded');
cmsCheck((new Migrations($db,'saas'))->pending()===[],'CMS installed schema has no pending migration');
$before=cmsSnapshot($db);(new PublicSiteMigration($db))->apply();(new PublicSiteMigration($db))->apply();
cmsCheck(cmsSnapshot($db)===$before,'CMS repeated migration preserves existing site data and IDs');

$tag='cms-domain-'.bin2hex(random_bytes(5));
$db->pdo->beginTransaction();
try{
    $db->execute('INSERT INTO tenants(name) VALUES(?)',[$tag]);$tenant=$db->id();
    $owner=(new AccountCredentials($db))->createOwner($tenant,$tag.'@example.invalid','CmsDomainFixture123!');
    $spoof=['id'=>$owner,'tenant_id'=>null,'role'=>'platform_admin'];
    cmsDenied(403,fn()=>(new PublicSiteEditor($db,$site,$spoof))->save(cmsPayload($tag)+['action'=>'page-save','audience'=>$audience]),'Owner cannot impersonate platform actor');
    $db->execute("INSERT INTO account_identities(tenant_id,email,role,active) VALUES(NULL,?,'platform_admin',0)",[$tag.'-inactive@example.invalid']);$inactive=$db->id();
    cmsDenied(403,fn()=>(new PublicSiteEditor($db,$site,['id'=>$inactive,'tenant_id'=>null,'role'=>'platform_admin']))->save(cmsPayload($tag)+['action'=>'page-save','audience'=>$audience]),'Inactive administrator cannot mutate site');
    cmsDenied(409,fn()=>$editor->save(cmsPayload($tag)+['action'=>'page-save','audience'=>$other]),'Stale model cannot mutate other audience');

    $save('page-save',cmsPayload($tag));$id=(int)$site->page($tag)['id'];$live=$site->page($tag);
    cmsCheck($live['title']==='CMS published title'&&$live['layout']===[],'Published page created with stable ID');
    $draftLayout=[['columns'=>[['blocks'=>[['type'=>'text','body'=>'<p>CMS_LAYOUT_DRAFT</p>']]]]]];
    $save('page-draft',cmsFields(cmsPage($site,$id),['title'=>'CMS_DRAFT_TITLE','body'=>'<p>CMS_DRAFT_BODY</p>','layout'=>json_encode($draftLayout)]));
    cmsCheck($site->page($tag)['title']===$live['title']&&$site->page($tag)['body']===$live['body']&&$site->page($tag)['layout']===[],'Saving draft does not alter published title/body/layout');
    cmsCheck($site->pageById($id,true)['title']==='CMS_DRAFT_TITLE'&&str_contains(json_encode($site->pageById($id,true)['layout']),'CMS_LAYOUT_DRAFT'),'Authorized draft preview overlays latest draft');
    cmsCheck(cmsPage($site,$id)['has_draft']===true&&cmsPage($site,$id)['saved_slug']===$tag,'Editor distinguishes saved slug and draft state');
    cmsDenied(409,fn()=>$save('page-save',cmsFields($live,['title'=>'STALE_WRITE'])),'Stale page revision rejected');
    $save('page-save',cmsFields(cmsPage($site,$id)));
    cmsCheck($site->page($tag)['title']==='CMS_DRAFT_TITLE'&&!cmsPage($site,$id)['has_draft'],'Publishing atomically adopts draft and clears draft overlay');
    $history=$db->one("SELECT id FROM public_site_page_history WHERE page_id=? AND kind='save' ORDER BY revision LIMIT 1",[$id]);
    $save('page-restore',['id'=>$id,'revision'=>cmsPage($site,$id)['revision'],'history_id'=>$history['id']]);
    cmsCheck($site->page($tag)['title']==='CMS_DRAFT_TITLE'&&$site->pageById($id,true)['title']==='CMS published title','Restore creates a draft and leaves current publication unchanged');
    $save('page-save',cmsFields(cmsPage($site,$id),['slug'=>$tag.'-renamed']));
    cmsCheck((int)$site->page($tag)['id']===$id&&$site->page($tag)['redirect']===true&&$site->page($tag)['slug']===$tag.'-renamed','Old slug redirects to current page ID after publish');
    cmsDenied(409,fn()=>$save('page-save',cmsPayload($tag)),'Historical redirect slug cannot be claimed by another page');
    $save('page-save',cmsFields(cmsPage($site,$id),['slug'=>$tag.'-final','redirect_old'=>'0']));
    cmsDenied(404,fn()=>$site->page($tag.'-renamed'),'Unredirected renamed path no longer resolves');
    cmsCheck($site->page($tag)['slug']===$tag.'-final','Historical route resolves directly to latest slug without chain');
    $save('page-draft',cmsPayload($tag.'-new-draft',['title'=>'UNPUBLISHED_SECRET']));$newDraft=(int)$db->one('SELECT id FROM public_site_pages WHERE audience=? AND slug=?',[$audience,$tag.'-new-draft'])['id'];
    cmsDenied(404,fn()=>$site->page($tag.'-new-draft'),'New draft is not public');
    cmsCheck($site->pageById($newDraft,true)['title']==='UNPUBLISHED_SECRET','New draft is available to protected preview');
    $db->execute('INSERT INTO public_site_pages(audience,slug,title,body,published) VALUES(?,?,?,?,1)',[$other,$tag.'-foreign','FOREIGN_TITLE','FOREIGN_BODY']);$foreign=$db->id();
    cmsDenied(404,fn()=>$site->pageById($foreign,true),'Other audience cannot be previewed');
    cmsDenied(404,fn()=>$save('page-save',cmsPayload($tag.'-foreign',['id'=>$foreign,'revision'=>1])),'Other audience page ID cannot be edited');
    cmsDenied(404,fn()=>$save('page-restore',['id'=>$id,'revision'=>cmsPage($site,$id)['revision'],'history_id'=>PHP_INT_MAX]),'Unknown history version cannot be restored');

    foreach(['login','register','admin','panel','api','page','plans','purchase','assets','with/slash','UpperCase','bad--slug','bad?slug',str_repeat('x',81)] as $slug)cmsDenied(422,fn()=>$save('page-save',cmsPayload($slug)),'Reserved/invalid slug rejected: '.$slug);
    $privateSite=new PublicSite($db,array_replace($config,['admin_login_path'=>'/private-console/login']));
    $privateEditor=new PublicSiteEditor($db,$privateSite,$actor);
    cmsDenied(422,fn()=>$privateEditor->save(cmsPayload('private-console')+['action'=>'page-save','audience'=>$audience]),'Private administrator prefix cannot become content slug');
    foreach(['javascript:alert(1)','data:text/html,x','//example.invalid','https://user:pass@example.invalid/','/a/../login','/%2e%2e/login','/%2f%2fevil.invalid','/panel/','/index.php?r=site-manage','/page?r=plans-public','/private-console/login','/%70rivate-console/login','/%2570rivate-console/login','https://example.invalid/private-console/login'] as $url)cmsDenied(422,fn()=>$privateSite->safeUrl($url),'Unsafe URL rejected: '.$url);
    foreach(['/contact','/page?slug=help','/login','https://example.invalid/help#contact'] as $url)cmsCheck($site->safeUrl($url)===$url,'Safe public URL preserved: '.$url);
    $modeUrls=$audience==='free'?['/plans','/%70lans','/%2570lans','/purchase','/%70urchase','/%2570urchase','https://127.0.0.1/plans']:['/register','/%72egister','/%2572egister','https://127.0.0.1/register'];
    foreach($modeUrls as $url)cmsDenied(422,fn()=>$site->safeUrl($url),'Model-gated URL cannot bypass encoding/origin: '.$url);

    $layout=new PublicSiteLayout($db,$site);
    $sanitized=$layout->validate(json_encode([['columns'=>[['blocks'=>[['type'=>'text','body'=>'<script>window.CMS_XSS=1</script><p onclick="alert(1)">safe</p><a href="javascript:alert(1)">bad</a>']]]]]]));
    $safeBody=$sanitized[0]['columns'][0]['blocks'][0]['body'];
    cmsCheck(!preg_match('~<script|onclick|javascript:~i',$safeBody)&&str_contains($safeBody,'safe'),'Builder body strips executable markup while preserving text');
    foreach(['{broken',json_encode(['wrong'=>'object']),json_encode([['columns'=>[]]]),json_encode([['columns'=>array_fill(0,5,['blocks'=>[]])]]),json_encode(array_fill(0,21,['columns'=>[['blocks'=>[]]]])),json_encode([['columns'=>[['blocks'=>array_fill(0,13,['type'=>'text'])]]]])] as $invalid)cmsDenied(422,fn()=>$layout->validate($invalid),'Malformed/oversized layout rejected');
    $overfullRows=array_fill(0,11,['columns'=>[['blocks'=>array_fill(0,12,['type'=>'text'])]]]);
    cmsDenied(422,fn()=>$layout->validate(json_encode($overfullRows)),'Global component count enforced');
    foreach([['type'=>'script'],['type'=>'hero'],['type'=>'button','label'=>'Click','url'=>'javascript:alert(1)'],['type'=>'button','label'=>'Click'],['type'=>'image','alt'=>'Picture'],['type'=>'integrations','category'=>'invalid']] as $block)cmsDenied(422,fn()=>$layout->validate(json_encode([['columns'=>[['blocks'=>[$block]]]]])),'Invalid builder component rejected');
    $planLayout=json_encode([['columns'=>[['blocks'=>[['type'=>'plans']]]]]]);
    if($audience==='free')cmsDenied(422,fn()=>$layout->validate($planLayout),'Free site cannot publish paid plan component');
    else cmsCheck($layout->validate($planLayout)[0]['columns'][0]['blocks'][0]['type']==='plans','Paid site accepts dynamic plans component');

    $save('menu-save',['id'=>0,'name'=>$tag.' menu','enabled'=>'1']);$menu=(int)$db->one('SELECT id FROM public_site_menus WHERE audience=? AND name=?',[$audience,$tag.' menu'])['id'];
    $save('menu-save',['id'=>0,'name'=>$tag.' second','enabled'=>'1']);$second=(int)$db->one('SELECT id FROM public_site_menus WHERE audience=? AND name=?',[$audience,$tag.' second'])['id'];
    $link=function(string $target,string $label,int $parent=0,array $changes=[])use($save,$db,$audience,$menu):int{
        $save('link-save',array_replace(['id'=>0,'menu_id'=>$menu,'parent_id'=>$parent,'placement'=>'header','label'=>$label,'target'=>$target,'position'=>0,'enabled'=>'1','new_tab'=>'0'],$changes));
        return (int)$db->one('SELECT id FROM public_site_links WHERE audience=? AND menu_id=? AND label=? ORDER BY id DESC LIMIT 1',[$audience,$changes['menu_id']??$menu,$label])['id'];
    };
    $parent=$link('page-id:'.$id,'CMS page link');$child=$link('login','CMS child',$parent);$grandchild=$link('personnel-login','CMS grandchild',$child);$fourth=$link('custom','CMS fourth',$grandchild,['custom_url'=>'https://example.invalid/contact','new_tab'=>'1']);
    cmsDenied(422,fn()=>$link('custom','Too deep',$fourth,['custom_url'=>'https://example.invalid/deep']),'Fifth menu hierarchy level rejected');
    cmsDenied(409,fn()=>$link('page-id:'.$id,'Duplicate page'),'Duplicate target rejected within a menu');
    $link('page-id:'.$id,'Same page different menu',0,['menu_id'=>$second]);
    cmsDenied(422,fn()=>$link('page-id:'.$foreign,'Cross audience'),'Other audience page cannot become menu target');
    cmsDenied(422,fn()=>$link('custom','Unknown parent',PHP_INT_MAX,['custom_url'=>'https://example.invalid/unknown']),'Unknown menu parent rejected');
    $parentRow=$db->one('SELECT * FROM public_site_links WHERE id=?',[$parent]);
    cmsDenied(422,fn()=>$save('link-save',array_replace($parentRow,['parent_id'=>$grandchild])),'Link edit cannot introduce parent cycle');
    cmsDenied(409,fn()=>$save('link-save',array_replace($parentRow,['menu_id'=>$second,'parent_id'=>0,'target'=>'custom','custom_url'=>'https://example.invalid/parent-move'])),'Parent with children cannot move to another menu');
    $nav=$site->navigation();
    $save('navigation',array_replace($nav,['header_menu_id'=>$menu,'footer_menu_id'=>$second,'logo_media_id'=>0]));
    $public=$site->publicData();
    cmsCheck($public['menu']['header'][0]['target']==='page:'.$tag.'-final'&&$public['menu']['header'][0]['children'][0]['label']==='CMS child','Named menu assignment renders page-ID target and nested links');
    $save('page-save',cmsFields(cmsPage($site,$id),['slug'=>$tag.'-linked']));
    cmsCheck($site->publicData()['menu']['header'][0]['target']==='page:'.$tag.'-linked','Menu page-ID follows slug rename');
    $save('page-save',cmsFields(cmsPage($site,$id),['published'=>'0']));
    cmsCheck($site->publicData()['menu']['header']===[],'Unpublished parent page and its descendants disappear from public menu');
    $save('page-save',cmsFields(cmsPage($site,$id),['published'=>'1']));
    cmsDenied(409,fn()=>$save('navigation',$nav),'Stale navigation revision rejected');
    cmsDenied(422,fn()=>$save('navigation',array_replace($site->navigation(),['homepage_id'=>$newDraft])),'Draft cannot become public homepage');
    cmsDenied(422,fn()=>$save('navigation',array_replace($site->navigation(),['homepage_id'=>$foreign])),'Other audience page cannot become homepage');
    cmsDenied(409,fn()=>$save('menu-delete',['id'=>$menu,'revision'=>cmsMenu($db,$menu)['revision']]),'Assigned menu cannot be deleted');
    $save('menu-duplicate',['id'=>$menu,'revision'=>cmsMenu($db,$menu)['revision'],'name'=>$tag.' copy']);$copy=(int)$db->one('SELECT id FROM public_site_menus WHERE audience=? AND name=?',[$audience,$tag.' copy'])['id'];
    $copyLinks=$db->all('SELECT * FROM public_site_links WHERE menu_id=? ORDER BY id',[$copy]);
    cmsCheck(count($copyLinks)===4&&(int)cmsMenu($db,$copy)['enabled']===0,'Duplicated menu preserves links and starts disabled');
    cmsCheck((int)$copyLinks[1]['parent_id']===(int)$copyLinks[0]['id']&&(int)$copyLinks[2]['parent_id']===(int)$copyLinks[1]['id']&&(int)$copyLinks[3]['parent_id']===(int)$copyLinks[2]['id'],'Duplicate menu remaps parent IDs to its own copied links');
    $order=[['id'=>$parent,'parent_id'=>0,'position'=>3],['id'=>$child,'parent_id'=>0,'position'=>2],['id'=>$grandchild,'parent_id'=>0,'position'=>1],['id'=>$fourth,'parent_id'=>0,'position'=>0]];
    $orderSave=function(array $rows,?int $revision=null)use($save,$db,$menu):void{$save('menu-order',['menu_id'=>$menu,'revision'=>$revision??cmsMenu($db,$menu)['revision'],'order'=>json_encode($rows)]);};
    cmsDenied(422,fn()=>$orderSave(array_slice($order,1)),'Menu reorder must include every link');
    $bad=$order;$bad[3]=$bad[0];cmsDenied(422,fn()=>$orderSave($bad),'Menu reorder rejects duplicate IDs');
    $bad=$order;$bad[0]['parent_id']=$child;$bad[1]['parent_id']=$parent;cmsDenied(422,fn()=>$orderSave($bad),'Menu reorder rejects cycles atomically');
    $bad=$order;$bad[0]['parent_id']=$copyLinks[0]['id'];cmsDenied(422,fn()=>$orderSave($bad),'Menu reorder rejects cross-menu parent');
    $oldRevision=(int)cmsMenu($db,$menu)['revision'];$orderSave($order);
    cmsCheck(array_column($site->publicData()['menu']['header'],'label')===['CMS fourth','CMS grandchild','CMS child','CMS page link'],'Reorder commits requested sibling order');
    cmsDenied(409,fn()=>$orderSave($order,$oldRevision),'Stale menu ordering revision rejected');
    $save('menu-delete',['id'=>$copy,'revision'=>cmsMenu($db,$copy)['revision']]);
    cmsCheck(!$db->one('SELECT id FROM public_site_links WHERE menu_id=?',[$copy]),'Deleting unassigned menu removes its links');
    $save('page-delete',['id'=>$id,'revision'=>cmsPage($site,$id)['revision']]);
    cmsCheck(!$db->one('SELECT id FROM public_site_links WHERE page_id=?',[$id])&&!$db->one('SELECT page_id FROM public_site_page_routes WHERE page_id=?',[$id]),'Deleting page removes all menu page-ID links and old routes');
    $home=$site->pageById((int)$site->navigation()['homepage_id']);
    cmsDenied(409,fn()=>$save('page-delete',['id'=>$home['id'],'revision'=>$home['revision']]),'Selected homepage cannot be deleted');
    cmsDenied(422,fn()=>$save('page-save',cmsFields($home,['published'=>'0'])),'Selected homepage cannot be unpublished');

    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aKxkAAAAASUVORK5CYII=',true);
    $db->execute('INSERT INTO public_site_media(audience,name,image_mime,image_data) VALUES(?,?,?,?)',[$audience,'CMS media','image/png',$png]);$image=$db->id();
    $db->execute('INSERT INTO public_site_media(audience,name,image_mime,image_data) VALUES(?,?,?,?)',[$other,'Foreign CMS media','image/png',$png]);$foreignImage=$db->id();
    $imgLayout=json_encode([['columns'=>[['blocks'=>[['type'=>'image','image_id'=>$image,'alt'=>'CMS test image']]]]]]);
    cmsDenied(422,fn()=>$layout->validate(str_replace('"image_id":'.$image,'"image_id":'.$foreignImage,$imgLayout)),'Builder image must belong to current audience');
    cmsDenied(404,fn()=>$save('media-save',['id'=>$foreignImage,'revision'=>1,'name'=>'Cross audience']),'Other audience media cannot be renamed');
    cmsDenied(422,fn()=>$save('media-upload',['name'=>'Missing upload']),'Missing multipart media upload rejected');
    $save('page-save',cmsPayload($tag.'-image',['layout'=>$imgLayout]));$mediaPage=(int)$site->page($tag.'-image')['id'];
    cmsDenied(409,fn()=>$save('media-delete',['id'=>$image,'revision'=>1]),'Published page image cannot be deleted');
    $save('page-save',cmsFields(cmsPage($site,$mediaPage),['layout'=>'[]']));
    $save('page-draft',cmsFields(cmsPage($site,$mediaPage),['layout'=>$imgLayout]));
    cmsDenied(409,fn()=>$save('media-delete',['id'=>$image,'revision'=>1]),'Draft image cannot be deleted');
    $save('page-save',cmsFields(cmsPage($site,$mediaPage),['layout'=>'[]']));
    $save('navigation',array_replace($site->navigation(),['logo_media_id'=>$image]));
    cmsDenied(409,fn()=>$save('media-delete',['id'=>$image,'revision'=>1]),'Selected logo cannot be deleted');
    $save('navigation',array_replace($site->navigation(),['logo_media_id'=>0]));
    cmsDenied(409,fn()=>$save('media-delete',['id'=>$image,'revision'=>1]),'Image retained by restorable page history cannot be deleted');
    $db->execute('INSERT INTO public_site_media(audience,name,image_mime,image_data) VALUES(?,?,?,?)',[$audience,'Unused CMS media','image/png',$png]);$unusedImage=$db->id();
    $save('media-save',['id'=>$unusedImage,'revision'=>1,'name'=>'CMS renamed media']);
    cmsDenied(409,fn()=>$save('media-delete',['id'=>$unusedImage,'revision'=>1]),'Stale media revision rejected');
    $save('media-delete',['id'=>$unusedImage,'revision'=>2]);
    cmsCheck(!$db->one('SELECT id FROM public_site_media WHERE id=?',[$unusedImage]),'Unused image deletion succeeds without active, draft or historical references');
}finally{if($db->pdo->inTransaction())$db->pdo->rollBack();}

// Separate committed processes prove row locking and optimistic revision behavior.
$save('page-save',cmsPayload($tag.'-race'));$race=$site->page($tag.'-race');$dir=Config::directory().'/cms-race-'.bin2hex(random_bytes(6));
cmsCheck(mkdir($dir,0700),'Race private directory created');$children=[];$results=[];
try{
    for($i=0;$i<2;$i++){
        $path=$dir.'/'.$i.'.json';file_put_contents($path,json_encode(cmsFields($race,['title'=>'CMS_RACE_'.$i]),JSON_THROW_ON_ERROR),LOCK_EX);chmod($path,0600);
        $process=proc_open([PHP_BINARY,__FILE__,$mode,'race-child',$path],[0=>['pipe','r'],1=>['file',$dir.'/'.$i.'.out','w'],2=>['file',$dir.'/'.$i.'.err','w']],$pipes);
        cmsCheck(is_resource($process),'Race child starts');fclose($pipes[0]);$children[$i]=$process;
    }
    $until=microtime(true)+20;while(count(glob($dir.'/*.ready'))!==2){if(microtime(true)>$until)throw new RuntimeException('CMS parent race barrier timeout');usleep(10000);}
    touch($dir.'/start');
    foreach($children as $i=>$process){
        do{$status=proc_get_status($process);if(!$status['running'])break;if(microtime(true)>$until)throw new RuntimeException('CMS race completion timeout');usleep(10000);}while(true);
        $closed=proc_close($process);unset($children[$i]);cmsCheck($status['exitcode']===0||$closed===0,'Race child exits successfully: '.substr((string)file_get_contents($dir.'/'.$i.'.err'),0,500));
        $results[]=json_decode((string)file_get_contents($dir.'/'.$i.'.out'),true,32,JSON_THROW_ON_ERROR);
    }
    $statuses=array_column($results,'status');sort($statuses);
    cmsCheck($statuses===[200,409],'Concurrent same-revision writes yield exactly one success and one conflict');
    $winner=array_values(array_filter($results,fn($result)=>$result['status']===200))[0];$after=$site->pageById((int)$race['id']);
    cmsCheck($after['title']===$winner['title']&&(int)$after['revision']===(int)$race['revision']+1,'Race stores exactly the winning content and one revision');
}finally{
    foreach($children as $process){proc_terminate($process,9);proc_close($process);}
    foreach(glob($dir.'/*') as $file)unlink($file);rmdir($dir);
    $save('page-delete',['id'=>$race['id'],'revision'=>cmsPage($site,(int)$race['id'])['revision']]);
}

// Restart after user edits must not depend on a literal home slug or seed menu name.
$navigation=$site->navigation();$originalHome=$site->pageById((int)$navigation['homepage_id']);$header=cmsMenu($db,(int)$navigation['header_menu_id']);
$save('page-save',cmsPayload($tag.'-new-home'));$newHome=$site->page($tag.'-new-home');
try{
    $save('navigation',cmsNavigation($site,['homepage_id'=>$newHome['id']]));
    $save('page-save',cmsFields(cmsPage($site,(int)$originalHome['id']),['slug'=>$tag.'-former-home']));
    $save('menu-save',['id'=>$header['id'],'revision'=>$header['revision'],'name'=>$tag.' renamed menu','enabled'=>(string)$header['enabled']]);
    $edited=cmsSnapshot($db);(new PublicSiteMigration($db))->apply();(new PublicSiteMigration($db))->apply();
    cmsCheck(cmsSnapshot($db)===$edited,'Restartable migration preserves chosen homepage, renamed original home, named menus and all IDs');
}finally{
    $save('page-save',cmsFields(cmsPage($site,(int)$originalHome['id']),['slug'=>$originalHome['slug'],'redirect_old'=>'0']));
    $save('menu-save',['id'=>$header['id'],'revision'=>cmsMenu($db,(int)$header['id'])['revision'],'name'=>$header['name'],'enabled'=>(string)$header['enabled']]);
    $save('navigation',cmsNavigation($site,['homepage_id'=>$navigation['homepage_id']]));
    $save('page-delete',['id'=>$newHome['id'],'revision'=>cmsPage($site,(int)$newHome['id'])['revision']]);
}
echo 'PASS CMS '.$mode.' publication, drafts, revisions, routes, menus, media, URL and migration acceptance ('.$GLOBALS['cms_checks']." checks)\n";
