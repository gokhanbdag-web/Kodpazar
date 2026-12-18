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

    private function target(array $actor,int $app): array
    {
        $target=$this->db->one("SELECT a.id,a.name,a.revision FROM hub_projection_targets t JOIN hub_applications a ON a.id=t.target_app_id JOIN modules m ON m.id=t.module_id WHERE t.target_app_id=? AND t.active=1 AND a.status='active' AND a.source_kind='web_panel' AND m.active=1 AND m.installed=1 AND m.type='marketplace' FOR UPDATE",[$app]);
        if(!$target||!$this->db->one('SELECT g.app_id FROM hub_application_sectors g JOIN hub_sector_profiles s ON s.id=g.sector_id WHERE g.app_id=? AND g.active=1 AND s.active=1 LIMIT 1 FOR SHARE',[$app])||
            ($actor['tenant_id']!==null&&$this->db->one('SELECT id FROM hub_tenant_bindings WHERE app_id=? AND tenant_id<>? LIMIT 1 FOR SHARE',[$app,$actor['tenant_id']])))throw new HttpError(403,'Hedef uygulama yetkili değil.');
        return $target;
    }

    /** Display dynamic target registry and latest profile versions within the operator's own scope. */
    public function options(array $actor,string $query): array
    {
        return $this->db->transaction(function()use($actor,$query){
            $actor=$this->operator($actor);
            $filter=$actor['tenant_id']===null?'':' AND NOT EXISTS (SELECT 1 FROM hub_tenant_bindings b WHERE b.app_id=a.id AND b.tenant_id<>?)';
            $params=$actor['tenant_id']===null?[]:[$actor['tenant_id']];
            $targets=$this->db->all("SELECT a.id,a.name FROM hub_projection_targets t JOIN hub_applications a ON a.id=t.target_app_id JOIN modules m ON m.id=t.module_id WHERE t.active=1 AND a.status='active' AND a.source_kind='web_panel' AND m.active=1 AND m.installed=1 AND m.type='marketplace'".$filter." ORDER BY a.name,a.id LIMIT 200",$params);
            $profiles=$this->db->all('SELECT p.profile_key,p.revision,p.name FROM hub_catalog_selection_profiles p WHERE p.owner_scope=? AND NOT EXISTS (SELECT 1 FROM hub_catalog_selection_profiles n WHERE n.owner_scope=p.owner_scope AND n.profile_key=p.profile_key AND n.revision>p.revision) ORDER BY p.name,p.profile_key LIMIT 200',[self::ownerScope($actor)]);
            $categories=$this->db->all("SELECT c.id,c.name,c.selectable FROM global_catalog_categories c JOIN global_catalog_releases r ON r.id=c.release_id WHERE c.active=1 AND r.status='approved' AND ".($query===''?'c.parent_id IS NULL':'c.name LIKE ?')." ORDER BY c.name,c.id LIMIT 100",$query===''?[]:['%'.$query.'%']);
            return ['targets'=>$targets,'profiles'=>$profiles,'categories'=>$categories];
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

    private function build(array $actor,int $app,array $roots,array $exclusions,string $profile): array
    {
        $roots=self::ids($roots,200);$exclusions=self::ids($exclusions,200);
        $target=$this->target($actor,$app);
        $tree=[];$children=[];
        $rows=$this->db->all("SELECT c.id,c.parent_id,c.name,c.selectable,c.active,r.status FROM global_catalog_categories c JOIN global_catalog_releases r ON r.id=c.release_id ORDER BY c.id LIMIT 100001 FOR SHARE");
        if(count($rows)>100000)throw new HttpError(409,'Katalog ağacı önizleme sınırı aşıldı.');
        foreach($rows as $r){
            $id=(int)$r['id'];
            $tree[$id]=['name'=>$r['name'],'approved'=>(int)$r['active']===1&&$r['status']==='approved','selectable'=>(int)$r['selectable']===1];
            if($r['parent_id']!==null)$children[(int)$r['parent_id']][]=$id;
        }
        $selected=[];
        if($profile!==''){
            if(!preg_match('/\A([a-z0-9][a-z0-9._-]{0,63})@([1-9][0-9]{0,9})\z/D',$profile,$m))throw new HttpError(422,'Profil sürümü geçersiz.');
            $saved=$this->db->one('SELECT category_ids_json FROM hub_catalog_selection_profiles WHERE owner_scope=? AND profile_key=? AND revision=? FOR SHARE',[self::ownerScope($actor),$m[1],(int)$m[2]]);
            if(!$saved)throw new HttpError(403,'Profil kapsamı yetkili değil.');
            $savedIds=json_decode($saved['category_ids_json'],true,32,JSON_THROW_ON_ERROR);
            if(!is_array($savedIds))throw new HttpError(409,'Profil içeriği geçersiz.');
            foreach(self::ids($savedIds,HubCatalogSnapshot::MAX_SELECTIONS) as $id){
                if(!isset($tree[$id])||!$tree[$id]['approved']||!$tree[$id]['selectable'])throw new HttpError(409,'Profil kategorisi değişti; yeni profil gerekli.');
                $selected[$id]=true;
            }
        }
        $ineligible=[];
        foreach(self::walk($roots,$tree,$children) as $id=>$unused){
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
        $manifest=(new HubCatalogExport($this->db,new HubServiceIdentity($this->db,'local-management')))->selectionManifest($app,(int)$target['revision'],$proposed);
        $digest=hash('sha256',json_encode(['h05.catalog.bulk.v1',$app,(int)$target['revision'],$roots,$exclusions,$profile,$current,$excluded,$ineligible,$manifest['snapshot_token']],JSON_THROW_ON_ERROR));
        $removedPreview=[];foreach(array_slice($remove,0,100) as $id)$removedPreview[]=['id'=>$id,'name'=>$tree[$id]['name']??('#'.$id)];
        return ['app_id'=>$app,'target_name'=>$target['name'],'digest'=>$digest,'roots'=>$roots,'exclusions'=>$exclusions,'profile'=>$profile,'selected_ids'=>array_keys($selected),'proposed'=>$proposed,'add'=>$add,'remove'=>$remove,'removed_preview'=>$removedPreview,'excluded_count'=>count($excluded),'excluded_preview'=>array_slice($excluded,0,100),'ineligible_count'=>count($ineligible)]+$manifest;
    }

    public function preview(array $actor,int $app,array $roots,array $exclusions,string $profile=''): array
    {
        return $this->db->transaction(fn()=>$this->build($this->operator($actor),$app,$roots,$exclusions,$profile));
    }

    public function approve(array $actor,int $app,array $roots,array $exclusions,string $profile,string $digest,bool $confirmed): array
    {
        if(!$confirmed)throw new HttpError(422,'Tam kategori değişimi açıkça onaylanmalıdır.');
        return $this->db->transaction(function()use($actor,$app,$roots,$exclusions,$profile,$digest){
            $actor=$this->operator($actor);$preview=$this->build($actor,$app,$roots,$exclusions,$profile);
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
    public function saveProfile(array $actor,int $app,array $roots,array $exclusions,string $profile,string $digest,string $key,string $name,int $expected,bool $confirmed): int
    {
        self::profileKey($key);$name=trim($name);
        if(!$confirmed||$expected<0||$expected>=2147483647||!preg_match('/\A.{1,180}\z/usD',$name)||preg_match('/[\x00-\x1f\x7f]/',$name))throw new HttpError(422,'Profil onayı geçersiz.');
        return $this->db->transaction(function()use($actor,$app,$roots,$exclusions,$profile,$digest,$key,$name,$expected){
            $actor=$this->operator($actor);$preview=$this->build($actor,$app,$roots,$exclusions,$profile);
            if(!hash_equals($preview['digest'],$digest))throw new HttpError(409,'Profil önizlemesi değişti.');
            $scope=self::ownerScope($actor);
            $latest=$this->db->one('SELECT revision FROM hub_catalog_selection_profiles WHERE owner_scope=? AND profile_key=? ORDER BY revision DESC LIMIT 1 FOR UPDATE',[$scope,$key]);
            if((int)($latest['revision']??0)!==$expected)throw new HttpError(409,'Profil sürümü değişti.');
            try{$this->db->execute('INSERT INTO hub_catalog_selection_profiles(owner_scope,profile_key,revision,name,category_ids_json) VALUES(?,?,?,?,?)',[$scope,$key,$expected+1,$name,json_encode($preview['selected_ids'],JSON_THROW_ON_ERROR)]);}
            catch(\PDOException $e){if((int)($e->errorInfo[1]??0)===1062)throw new HttpError(409,'Profil sürümü değişti.');throw $e;}
            Audit::record($this->db,$actor,'hub.catalog.profile','key='.$key.'; revision='.($expected+1).'; count='.count($preview['selected_ids']));
            return $expected+1;
        });
    }
}
