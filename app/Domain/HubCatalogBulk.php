<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Database,HttpError};
use KodPazar\Modules\HubCatalogSnapshot;

/** Exact-preview, replacement-scope wizard. A profile is a versioned list, never a grant. */
final class HubCatalogBulk
{
    public function __construct(private Database $db){}

    private function operator(array $actor): array
    {
        return (new CoreApplicationRegistry($this->db))->operator($actor);
    }

    private static function ownerScope(array $actor): int
    {
        return $actor['tenant_id']===null?0:(int)$actor['tenant_id'];
    }

    private static function ids(array $ids,int $max): array
    {
        if(count($ids)>$max)throw new HttpError(422,'Kategori seçimi sınırı aşıldı.');
        foreach($ids as $id)if(!is_int($id)||$id<1)throw new HttpError(422,'Kategori kimliği geçersiz.');
        $ids=array_values(array_unique($ids,SORT_REGULAR));sort($ids,SORT_NUMERIC);return $ids;
    }

    private static function profileKey(string $key): void
    {
        if(!preg_match('/\A[a-z0-9][a-z0-9._-]{0,63}\z/D',$key))throw new HttpError(422,'Profil anahtarı geçersiz.');
    }

    private function profileStatus(int $scope,string $key,int $revision,string $json): array
    {
        $events=$this->db->all('SELECT event_no,event_type,content_sha256 FROM hub_catalog_selection_profile_events WHERE owner_scope=? AND profile_key=? AND revision=? ORDER BY event_no FOR SHARE',[$scope,$key,$revision]);
        if(!$events)throw new HttpError(409,'Profil geçmişi doğrulanamadı.');
        $digest=hash('sha256',$json);$expected=1;$state=null;
        foreach($events as $event){
            if((int)$event['event_no']!==$expected++||!hash_equals($event['content_sha256'],$digest))throw new HttpError(409,'Profil geçmişi doğrulanamadı.');
            $next=$event['event_type'];
            if($state===null){
                if($next!=='created')throw new HttpError(409,'Profil geçmişi geçişi geçersiz.');
            }elseif($state==='created'){
                if(!in_array($next,['cancelled','restore_quarantine'],true))throw new HttpError(409,'Profil geçmişi geçişi geçersiz.');
            }elseif($state==='cancelled'){
                if($next!=='restore_quarantine')throw new HttpError(409,'Profil geçmişi geçişi geçersiz.');
            }elseif($state==='restore_quarantine'){
                if($next!=='restore_quarantine')throw new HttpError(409,'Profil geçmişi geçişi geçersiz.');
            }else throw new HttpError(409,'Profil geçmişi geçişi geçersiz.');
            $state=$next;
        }
        return ['event_type'=>$state,'content_sha256'=>$digest];
    }

    private function appendProfileEvent(int $scope,string $key,int $revision,string $type,string $json): void
    {
        if(!in_array($type,['created','cancelled','restore_quarantine'],true))throw new \LogicException('Invalid profile history event.');
        $last=$this->db->one('SELECT event_no FROM hub_catalog_selection_profile_events WHERE owner_scope=? AND profile_key=? AND revision=? ORDER BY event_no DESC LIMIT 1 FOR UPDATE',[$scope,$key,$revision]);
        $sequence=(int)($last['event_no']??0)+1;
        if($sequence>2147483647)throw new HttpError(409,'Profil geçmişi sınırı aşıldı.');
        $this->db->execute('INSERT INTO hub_catalog_selection_profile_events(owner_scope,profile_key,revision,event_no,event_type,content_sha256,created_at) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP())',[$scope,$key,$revision,$sequence,$type,hash('sha256',$json)]);
    }

    private function target(array $actor,int $app): array
    {
        $target=$this->db->one("SELECT a.id,a.name,a.revision FROM hub_projection_targets t JOIN hub_applications a ON a.id=t.target_app_id JOIN modules m ON m.id=t.module_id WHERE t.target_app_id=? AND t.active=1 AND a.status='active' AND a.source_kind='web_panel' AND m.active=1 AND m.installed=1 AND m.type='marketplace' FOR UPDATE",[$app]);
        if(!$target||!$this->db->one('SELECT g.app_id FROM hub_application_sectors g JOIN hub_sector_profiles s ON s.id=g.sector_id WHERE g.app_id=? AND g.active=1 AND s.active=1 LIMIT 1 FOR SHARE',[$app])||
            ($actor['tenant_id']!==null&&$this->db->one('SELECT id FROM hub_tenant_bindings WHERE app_id=? AND tenant_id<>? LIMIT 1 FOR SHARE',[$app,$actor['tenant_id']])))throw new HttpError(403,'Hedef uygulama yetkili değil.');
        return $target;
    }

    /** Starter recommendations use verified pinned taxonomy source identities, never installation IDs.
     * General is an intentionally small starting subset; none is a publishing permission or tariff.
     */
    public function starterProfiles(): array
    {
        $templates=[
            'jewelry'=>['Kuyumculuk',['aa-6']],
            'clothing'=>['Giyim',['aa-1']],
            'electronics'=>['Elektronik',['el']],
            'general'=>['Genel pazaryeri (başlangıç)',['aa','el','hg','fr','os','tg']],
        ];
        $available=[];
        foreach($templates as $key=>$template){
            $roots=[];
            foreach($template[1] as $code){
                $row=$this->db->one("SELECT c.id FROM global_catalog_categories c JOIN global_catalog_releases r ON r.id=c.release_id WHERE c.source='shopify' AND c.source_key=? AND c.active=1 AND r.source='shopify' AND r.source_version=? AND r.locale='tr' AND r.status='approved' FOR SHARE",['gid://shopify/TaxonomyCategory/'.$code,GlobalCatalogImport::VERSION]);
                if(!$row){$roots=[];break;}
                $roots[]=(int)$row['id'];
            }
            if($roots)$available[$key]=['name'=>$template[0],'roots'=>$roots];
        }
        return $available;
    }

    /** Bounded central category browse, independent of option selection. The operator gate is in options(). */
    public function categoryOptions(string $query,int $page=1,int $parent=0): array
    {
        if($page<1||$page>1000||$parent<0||strlen($query)>180)throw new HttpError(422,'Geçersiz kategori sayfası.');
        $base=" FROM global_catalog_categories c JOIN global_catalog_releases r ON r.id=c.release_id WHERE c.active=1 AND r.status='approved'";
        $branch=$parent===0?null:$this->db->one('SELECT c.id,c.name,c.parent_id'.$base.' AND c.id=?',[$parent]);
        if($parent!==0&&!$branch)throw new HttpError(409,'Kategori dalı güncel değil.');
        $args=[];
        if($query===''){
            $where=$parent===0?' AND c.parent_id IS NULL':' AND c.parent_id=?';
            if($parent!==0)$args[]=$parent;
        }elseif(preg_match('/\\A#([1-9][0-9]{0,18})\\z/D',$query,$m)){
            $id=filter_var($m[1],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($id===false)throw new HttpError(422,'Kategori kimliği geçersiz.');
            $where=' AND c.id=?';$args[]=$id;
        }else{$where=' AND LOCATE(?,c.name)>0';$args[]=$query;}
        $offset=($page-1)*100;
        $count=(int)$this->db->one('SELECT COUNT(*) n'.$base.$where,$args)['n'];
        $rows=$this->db->all("SELECT c.id,c.name,c.selectable,c.parent_id,EXISTS (SELECT 1 FROM global_catalog_categories cc JOIN global_catalog_releases rr ON rr.id=cc.release_id WHERE cc.parent_id=c.id AND cc.active=1 AND rr.status='approved') has_children".$base.$where.' ORDER BY c.id LIMIT 101 OFFSET '.$offset,$args);
        return ['categories'=>array_slice($rows,0,100),'category_page'=>$page,'category_parent'=>$parent,'category_branch'=>$branch,'category_total'=>$count,'category_has_next'=>count($rows)>100];
    }

    /** Display dynamic target registry and latest profile versions within the operator's own scope. */
    public function options(array $actor,string $query,int $page=1,int $parent=0): array
    {
        return $this->db->transaction(function()use($actor,$query,$page,$parent){
            $actor=$this->operator($actor);
            $filter=$actor['tenant_id']===null?'':' AND NOT EXISTS (SELECT 1 FROM hub_tenant_bindings b WHERE b.app_id=a.id AND b.tenant_id<>?)';
            $params=$actor['tenant_id']===null?[]:[$actor['tenant_id']];
            $targets=$this->db->all("SELECT a.id,a.name FROM hub_projection_targets t JOIN hub_applications a ON a.id=t.target_app_id JOIN modules m ON m.id=t.module_id WHERE t.active=1 AND a.status='active' AND a.source_kind='web_panel' AND m.active=1 AND m.installed=1 AND m.type='marketplace'".$filter." ORDER BY a.name,a.id LIMIT 200",$params);
            $history=$this->db->all("SELECT p.profile_key,p.revision,p.name,
                COALESCE((SELECT IF(e.content_sha256=SHA2(p.category_ids_json,256),e.event_type,'corrupt') FROM hub_catalog_selection_profile_events e WHERE e.owner_scope=p.owner_scope AND e.profile_key=p.profile_key AND e.revision=p.revision ORDER BY e.event_no DESC LIMIT 1),'missing') state,
                (SELECT MAX(n.revision) FROM hub_catalog_selection_profiles n WHERE n.owner_scope=p.owner_scope AND n.profile_key=p.profile_key) latest_revision
                FROM hub_catalog_selection_profiles p WHERE p.owner_scope=? ORDER BY p.name,p.profile_key,p.revision DESC LIMIT 200",[self::ownerScope($actor)]);
            $latest=array_values(array_filter($history,static fn($p)=>(int)$p['revision']===(int)$p['latest_revision']));
            $profiles=array_values(array_filter($latest,static fn($p)=>$p['state']==='created'));
            return ['targets'=>$targets,'profiles'=>$profiles,'profile_history'=>$history,'starter_profiles'=>$this->starterProfiles()]+$this->categoryOptions($query,$page,$parent);
        });
    }

    /** Resolve a finite, actual approved subtree. New children are not included in old saved ID profiles. */
    private static function walk(array $roots,array $tree,array $children): array
    {
        $stack=$roots;$seen=[];
        foreach($roots as $id)if(!isset($tree[$id])||!$tree[$id]['approved'])throw new HttpError(409,'Seçilen kategori artık güncel değil.');
        while($stack){
            $id=array_pop($stack);
            if(isset($seen[$id]))continue;
            $seen[$id]=true;
            foreach($children[$id]??[] as $child)$stack[]=$child;
        }
        return $seen;
    }

    private function build(array $actor,int $app,array $roots,array $exclusions,string $profile,array $singles=[],bool $includeAll=false,int $previewPage=1): array
    {
        $roots=self::ids($roots,200);$exclusions=self::ids($exclusions,200);$singles=self::ids($singles,200);
        if($previewPage<1||$previewPage>1001)throw new HttpError(422,'Geçersiz önizleme sayfası.');
        $target=$this->target($actor,$app);
        $tree=[];$children=[];
        $rows=$this->db->all("SELECT c.id,c.parent_id,c.name,c.selectable,c.active,r.status FROM global_catalog_categories c JOIN global_catalog_releases r ON r.id=c.release_id ORDER BY c.id LIMIT 100001 FOR SHARE");
        if(count($rows)>100000)throw new HttpError(409,'Katalog ağacı önizleme sınırı aşıldı.');
        foreach($rows as $r){
            $id=(int)$r['id'];
            $tree[$id]=['name'=>$r['name'],'approved'=>(int)$r['active']===1&&$r['status']==='approved','selectable'=>(int)$r['selectable']===1];
            if($r['parent_id']!==null)$children[(int)$r['parent_id']][]=$id;
        }
        $selected=[];$resolvedRoots=$roots;
        if(str_starts_with($profile,'starter:')){
            $starter=$this->starterProfiles()[substr($profile,8)]??null;
            if(!$starter)throw new HttpError(409,'Başlangıç profili için onaylı kaynak kategorileri mevcut değil.');
            $resolvedRoots=self::ids(array_merge($roots,$starter['roots']),206);
        }elseif($profile!==''){
            if(!preg_match('/\A([a-z0-9][a-z0-9._-]{0,63})@([1-9][0-9]{0,9})\z/D',$profile,$m))throw new HttpError(422,'Profil sürümü geçersiz.');
            $saved=$this->db->one('SELECT category_ids_json FROM hub_catalog_selection_profiles WHERE owner_scope=? AND profile_key=? AND revision=? FOR SHARE',[self::ownerScope($actor),$m[1],(int)$m[2]]);
            if(!$saved)throw new HttpError(403,'Profil kapsamı yetkili değil.');
            $state=$this->profileStatus(self::ownerScope($actor),$m[1],(int)$m[2],$saved['category_ids_json']);
            if($state['event_type']!=='created')throw new HttpError(409,'Profil iptal edilmiş veya kurtarma sonrasında karantinaya alınmış.');
            $savedIds=json_decode($saved['category_ids_json'],true,32,JSON_THROW_ON_ERROR);
            if(!is_array($savedIds)||array_values($savedIds)!==$savedIds)throw new HttpError(409,'Profil içeriği geçersiz.');
            foreach(self::ids($savedIds,HubCatalogSnapshot::MAX_SELECTIONS) as $id){
                if(!isset($tree[$id])||!$tree[$id]['approved']||!$tree[$id]['selectable'])throw new HttpError(409,'Profil kategorisi değişti; yeni profil gerekli.');
                $selected[$id]=true;
            }
        }
        foreach($singles as $id){
            if(!isset($tree[$id])||!$tree[$id]['approved']||!$tree[$id]['selectable'])throw new HttpError(409,'Tekil kategori artık seçilebilir değil.');
            $selected[$id]=true;
        }
        $ineligible=[];
        // "All" means this target's already authorized scope, not all central sectors.
        if($includeAll){
            foreach($this->db->all('SELECT category_id FROM hub_projection_categories WHERE target_app_id=? AND active=1 ORDER BY category_id FOR UPDATE',[$app]) as $row){
                $id=(int)$row['category_id'];
                if(!isset($tree[$id])||!$tree[$id]['approved'])throw new HttpError(409,'Hedefin mevcut kategori kapsamı güncel değil.');
                if($tree[$id]['selectable'])$selected[$id]=true;
            }
        }
        foreach(self::walk($resolvedRoots,$tree,$children) as $id=>$unused){
            if(!$tree[$id]['approved']){$ineligible[]=$id;continue;}
            if($tree[$id]['selectable'])$selected[$id]=true;
        }
        $excluded=[];
        foreach(self::walk($exclusions,$tree,$children) as $id=>$unused)if(isset($selected[$id])){
            unset($selected[$id]);$excluded[]=['id'=>$id,'name'=>$tree[$id]['name']];
        }
        if(count($selected)>HubCatalogSnapshot::MAX_SELECTIONS)throw new HttpError(409,'Kategori kapsamı fazla.');
        ksort($selected,SORT_NUMERIC);$current=[];$active=[];
        foreach($this->db->all('SELECT category_id,revision,active FROM hub_projection_categories WHERE target_app_id=? ORDER BY category_id FOR UPDATE',[$app]) as $row){
            $id=(int)$row['category_id'];$current[$id]=['revision'=>(int)$row['revision'],'active'=>(int)$row['active']===1];
            if($current[$id]['active'])$active[$id]=true;
        }
        $add=array_keys(array_diff_key($selected,$active));$remove=array_keys(array_diff_key($active,$selected));$proposed=[];
        foreach($selected as $id=>$unused){
            $rev=isset($current[$id])?$current[$id]['revision']+($current[$id]['active']?0:1):1;
            if($rev>2147483647)throw new HttpError(409,'Kategori kapsam sürümü sınırda.');
            $proposed[]=['category_id'=>$id,'revision'=>$rev];
        }
        $manifest=(new HubCatalogExport($this->db,new HubServiceIdentity($this->db,'local-management')))->selectionManifest($app,(int)$target['revision'],$proposed,$previewPage);
        $digest=hash('sha256',json_encode(['h05.catalog.bulk.v2',$app,(int)$target['revision'],$roots,$exclusions,$profile,$singles,$includeAll,$resolvedRoots,$current,$excluded,$ineligible,$manifest['snapshot_token']],JSON_THROW_ON_ERROR));
        $offset=($previewPage-1)*100;$removedPreview=[];foreach(array_slice($remove,$offset,100) as $id)$removedPreview[]=['id'=>$id,'name'=>$tree[$id]['name']??('#'.$id)];
        $pages=max(1,(int)ceil(max(count($selected),count($remove),count($excluded))/100));
        return ['app_id'=>$app,'target_name'=>$target['name'],'digest'=>$digest,'roots'=>$roots,'exclusions'=>$exclusions,'profile'=>$profile,'singles'=>$singles,'include_all'=>$includeAll,'preview_page'=>$previewPage,'preview_pages'=>$pages,'selected_ids'=>array_keys($selected),'proposed'=>$proposed,'add'=>$add,'remove'=>$remove,'removed_preview'=>$removedPreview,'excluded_count'=>count($excluded),'excluded_preview'=>array_slice($excluded,$offset,100),'ineligible_count'=>count($ineligible)]+$manifest;
    }

    public function preview(array $actor,int $app,array $roots,array $exclusions,string $profile='',array $singles=[],bool $includeAll=false,int $page=1,?string $expectedDigest=null): array
    {
        return $this->db->transaction(function()use($actor,$app,$roots,$exclusions,$profile,$singles,$includeAll,$page,$expectedDigest){
            $result=$this->build($this->operator($actor),$app,$roots,$exclusions,$profile,$singles,$includeAll,$page);
            if($expectedDigest!==null&&!hash_equals($result['digest'],$expectedDigest))throw new HttpError(409,'Önizleme değişti; ilk sayfadan tekrar inceleyin.');
            if($page>$result['preview_pages'])throw new HttpError(422,'Önizleme sayfası bulunamadı.');
            return $result;
        });
    }

    public function approve(array $actor,int $app,array $roots,array $exclusions,string $profile,string $digest,bool $confirmed,array $singles=[],bool $includeAll=false): array
    {
        if(!$confirmed)throw new HttpError(422,'Tam kategori değişimi açıkça onaylanmalıdır.');
        return $this->db->transaction(function()use($actor,$app,$roots,$exclusions,$profile,$digest,$singles,$includeAll){
            $actor=$this->operator($actor);$preview=$this->build($actor,$app,$roots,$exclusions,$profile,$singles,$includeAll);
            if(!hash_equals($preview['digest'],$digest))throw new HttpError(409,'Kategori önizlemesi değişti; tekrar inceleyin.');
            foreach($preview['remove'] as $id)$this->db->execute('UPDATE hub_projection_categories SET active=0,revision=revision+1 WHERE target_app_id=? AND category_id=? AND active=1',[$app,$id]);
            foreach($preview['add'] as $id)$this->db->execute('INSERT INTO hub_projection_categories(target_app_id,category_id,active) VALUES(?,?,1) ON DUPLICATE KEY UPDATE active=1,revision=revision+1',[$app,$id]);
            $actual=[];
            foreach($this->db->all('SELECT category_id,revision FROM hub_projection_categories WHERE target_app_id=? AND active=1 ORDER BY category_id FOR SHARE',[$app]) as $row)$actual[]=['category_id'=>(int)$row['category_id'],'revision'=>(int)$row['revision']];
            if($actual!==$preview['proposed'])throw new HttpError(409,'Kategori kapsamı mutabakatı başarısız.');
            Audit::record($this->db,$actor,'hub.catalog.bulk','app='.$app.'; add='.count($preview['add']).'; remove='.count($preview['remove']).'; digest='.$digest);
            return $preview;
        });
    }

    /** Profiles save exactly the reviewed IDs as a new immutable version; no target scope is written. */
    public function saveProfile(array $actor,int $app,array $roots,array $exclusions,string $profile,string $digest,string $key,string $name,int $expected,bool $confirmed,array $singles=[],bool $includeAll=false): int
    {
        self::profileKey($key);$name=trim($name);
        if(!$confirmed||$expected<0||$expected>=2147483647||!preg_match('/\A.{1,180}\z/usD',$name)||preg_match('/[\x00-\x1f\x7f]/',$name))throw new HttpError(422,'Profil onayı geçersiz.');
        return $this->db->transaction(function()use($actor,$app,$roots,$exclusions,$profile,$digest,$key,$name,$expected,$singles,$includeAll){
            $actor=$this->operator($actor);$preview=$this->build($actor,$app,$roots,$exclusions,$profile,$singles,$includeAll);
            if(!hash_equals($preview['digest'],$digest))throw new HttpError(409,'Profil önizlemesi değişti.');
            $scope=self::ownerScope($actor);
            $latest=$this->db->one('SELECT revision FROM hub_catalog_selection_profiles WHERE owner_scope=? AND profile_key=? ORDER BY revision DESC LIMIT 1 FOR UPDATE',[$scope,$key]);
            if((int)($latest['revision']??0)!==$expected)throw new HttpError(409,'Profil sürümü değişti.');
            $json=json_encode($preview['selected_ids'],JSON_THROW_ON_ERROR);
            try{$this->db->execute('INSERT INTO hub_catalog_selection_profiles(owner_scope,profile_key,revision,name,category_ids_json) VALUES(?,?,?,?,?)',[$scope,$key,$expected+1,$name,$json]);}
            catch(\PDOException $e){if((int)($e->errorInfo[1]??0)===1062)throw new HttpError(409,'Profil sürümü değişti.');throw $e;}
            $this->appendProfileEvent($scope,$key,$expected+1,'created',$json);
            Audit::record($this->db,$actor,'hub.catalog.profile','key='.$key.'; revision='.($expected+1).'; count='.count($preview['selected_ids']));
            return $expected+1;
        });
    }
    /** Cancel every currently usable version of one profile key without deleting its immutable records. */
    public function cancelProfile(array $actor,string $key,int $expectedLatest,bool $confirmed): int
    {
        self::profileKey($key);
        if(!$confirmed||$expectedLatest<1||$expectedLatest>2147483647)throw new HttpError(422,'Profil iptal onayı geçersiz.');
        return $this->db->transaction(function()use($actor,$key,$expectedLatest){
            $actor=$this->operator($actor);$scope=self::ownerScope($actor);
            $latest=$this->db->one('SELECT revision FROM hub_catalog_selection_profiles WHERE owner_scope=? AND profile_key=? ORDER BY revision DESC LIMIT 1 FOR UPDATE',[$scope,$key]);
            if(!$latest)throw new HttpError(404,'Profil bulunamadı.');
            if((int)$latest['revision']!==$expectedLatest)throw new HttpError(409,'Profil sürümü değişti; iptal listesini yenileyin.');
            $rows=$this->db->all('SELECT revision,category_ids_json FROM hub_catalog_selection_profiles WHERE owner_scope=? AND profile_key=? ORDER BY revision FOR UPDATE',[$scope,$key]);
            $cancelled=0;
            foreach($rows as $row){
                $revision=(int)$row['revision'];$state=$this->profileStatus($scope,$key,$revision,$row['category_ids_json']);
                if($state['event_type']==='created'){$this->appendProfileEvent($scope,$key,$revision,'cancelled',$row['category_ids_json']);$cancelled++;}
                elseif(!in_array($state['event_type'],['cancelled','restore_quarantine'],true))throw new HttpError(409,'Profil geçmişi durumu geçersiz.');
            }
            if($cancelled===0)throw new HttpError(409,'Profilin kullanılabilir sürümü kalmadı.');
            Audit::record($this->db,$actor,'hub.catalog.profile.cancel','key='.$key.'; latest='.$expectedLatest.'; versions='.$cancelled);
            return $cancelled;
        });
    }

    /** Export one active immutable version with its digest and append-only history proof. */
    public function exportProfile(array $actor,string $key,int $revision): array
    {
        self::profileKey($key);
        if($revision<1||$revision>2147483647)throw new HttpError(422,'Profil sürümü geçersiz.');
        return $this->db->transaction(function()use($actor,$key,$revision){
            $actor=$this->operator($actor);$scope=self::ownerScope($actor);
            $profile=$this->db->one('SELECT name,category_ids_json,created_at FROM hub_catalog_selection_profiles WHERE owner_scope=? AND profile_key=? AND revision=? FOR SHARE',[$scope,$key,$revision]);
            if(!$profile)throw new HttpError(404,'Profil sürümü bulunamadı.');
            $state=$this->profileStatus($scope,$key,$revision,$profile['category_ids_json']);
            if($state['event_type']!=='created')throw new HttpError(409,'İptal edilmiş veya kurtarma sonrası karantinadaki profil dışa aktarılamaz.');
            $ids=json_decode($profile['category_ids_json'],true,32,JSON_THROW_ON_ERROR);
            if(!is_array($ids)||array_values($ids)!==$ids||self::ids($ids,HubCatalogSnapshot::MAX_SELECTIONS)!==$ids)throw new HttpError(409,'Profil içeriği geçersiz.');
            $events=$this->db->all('SELECT event_no,event_type,content_sha256,created_at FROM hub_catalog_selection_profile_events WHERE owner_scope=? AND profile_key=? AND revision=? ORDER BY event_no',[$scope,$key,$revision]);
            Audit::record($this->db,$actor,'hub.catalog.profile.export','key='.$key.'; revision='.$revision);
            return ['format'=>'kodpazar.category-profile.v1','profile'=>['key'=>$key,'revision'=>$revision,'name'=>$profile['name'],'created_at'=>$profile['created_at']],'category_ids'=>$ids,'content_sha256'=>hash('sha256',$profile['category_ids_json']),'history'=>$events];
        });
    }

}
