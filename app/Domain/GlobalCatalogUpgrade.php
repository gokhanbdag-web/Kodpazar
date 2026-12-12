<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,Maintenance};

/** Additive-only reviewed release upgrade. Destructive changes need a separate migration. */
final class GlobalCatalogUpgrade
{
    public function __construct(private Database $db){}

    private function current(): array
    {
        return [
            'releases'=>$this->db->all("SELECT id,source_version,content_sha256,status FROM global_catalog_releases WHERE source='shopify' AND locale='tr' ORDER BY id"),
            'attributes'=>$this->db->all("SELECT id,source_key,name,data_type,active FROM global_catalog_attributes WHERE source='shopify' ORDER BY id"),
            'values'=>$this->db->all("SELECT v.id,v.attribute_id,v.source_key,v.name,v.active FROM global_catalog_values v JOIN global_catalog_attributes a ON a.id=v.attribute_id WHERE a.source='shopify' ORDER BY v.id"),
            'categories'=>$this->db->all("SELECT id,source_key,parent_id,name,active,selectable FROM global_catalog_categories WHERE source='shopify' ORDER BY id"),
            'rules'=>$this->db->all("SELECT r.category_id,r.attribute_id,r.required,r.variation,r.active FROM global_catalog_category_attributes r JOIN global_catalog_categories c ON c.id=r.category_id JOIN global_catalog_attributes a ON a.id=r.attribute_id WHERE c.source='shopify' AND a.source='shopify' ORDER BY r.category_id,r.attribute_id"),
        ];
    }

    private function inspect(array $data,array $current,string $version,string $digest): array
    {
        $issues=[];$existing=['categories'=>[],'attributes'=>[],'values'=>[],'rules'=>[]];$add=['categories'=>0,'attributes'=>0,'values'=>0,'rules'=>0];
        $approved=array_values(array_filter($current['releases'],static fn($r)=>$r['status']==='approved'));
        if(!$approved)throw new \RuntimeException('Initial approved taxonomy required.');
        foreach($current['releases'] as $r){
            if($r['source_version']===$version){
                if($r['status']!=='approved'||!hash_equals($r['content_sha256'],$digest))throw new \RuntimeException('Release identity conflict.');
                return ['ready'=>true,'already_installed'=>true,'release_id'=>(int)$r['id']];
            }
            if(strcmp($r['source_version'],$version)>=0)$issues[]='Release must be newer than existing release.';
        }
        $attributeKeys=array_column($current['attributes'],'source_key','id');$categoryKeys=array_column($current['categories'],'source_key','id');
        foreach($current['attributes'] as $row){
            $key=$row['source_key'];$next=$data['attributes'][$key]??null;$existing['attributes'][$key]=(int)$row['id'];
            if(!$next||!$row['active']||$next['name']!==$row['name']||($next['values']?'enum':'text')!==$row['data_type'])$issues[]='Changed or removed attribute: '.$key;
        }
        foreach($current['values'] as $row){
            $key=$attributeKeys[$row['attribute_id']];$value=$row['source_key'];$existing['values'][$key][$value]=true;
            if(!$row['active']||($data['attributes'][$key]['values'][$value]??null)!==$row['name'])$issues[]='Changed or removed value: '.$key.' / '.$value;
        }
        foreach($current['categories'] as $row){
            $key=$row['source_key'];$next=$data['categories'][$key]??null;$existing['categories'][$key]=(int)$row['id'];
            $parent=$row['parent_id']===null?null:($categoryKeys[$row['parent_id']]??false);
            if(!$next||!$row['active']||$next['name']!==$row['name']||$next['parent']!==$parent||$next['selectable']!==(bool)$row['selectable'])$issues[]='Changed or removed category: '.$key;
        }
        foreach($current['rules'] as $row){
            $category=$categoryKeys[$row['category_id']];$attribute=$attributeKeys[$row['attribute_id']];$existing['rules'][$category][$attribute]=true;
            if(!$row['active']||!in_array($attribute,$data['categories'][$category]['attributes']??[],true))$issues[]='Changed or removed category rule: '.$category.' / '.$attribute;
        }
        foreach($data['attributes'] as $key=>$row){
            if(!isset($existing['attributes'][$key]))$add['attributes']++;
            foreach($row['values'] as $value=>$unused)if(!isset($existing['values'][$key][$value]))$add['values']++;
        }
        foreach($data['categories'] as $key=>$row){
            if(!isset($existing['categories'][$key]))$add['categories']++;
            foreach($row['attributes'] as $attribute)if(!isset($existing['rules'][$key][$attribute]))$add['rules']++;
        }
        $hash=hash('sha256',json_encode([$version,$digest,$current,$data],JSON_THROW_ON_ERROR));
        return ['ready'=>!$issues,'already_installed'=>false,'version'=>$version,'content_sha256'=>$digest,'plan_sha256'=>$hash,'additions'=>$add,'issue_count'=>count($issues),'issues'=>array_slice($issues,0,100),'existing'=>$existing];
    }

    /** Caller must hold the installation's exclusive maintenance lock for apply. */
    public function run(array $categories,array $attributes,string $version,string $digest,?string $approval=null): array
    {
        if(!preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/D',$version)||!preg_match('/^[a-f0-9]{64}$/D',$digest))throw new \InvalidArgumentException('Explicit release version and digest required.');
        if($approval!==null&&(PHP_SAPI!=='cli'||!Maintenance::enabled()))throw new \RuntimeException('Exclusive maintenance required.');
        $data=GlobalCatalogImport::normalize($categories,$attributes,$version);
        return $this->db->transaction(function()use($data,$version,$digest,$approval){
            $plan=$this->inspect($data,$this->current(),$version,$digest);
            if($plan['already_installed'])return $plan;
            $ids=$plan['existing'];unset($plan['existing']);
            if($approval===null)return $plan;
            if(!$plan['ready']||!hash_equals($plan['plan_sha256'],$approval))throw new \RuntimeException('Release plan rejected or changed since preview.');
            $this->db->execute("INSERT INTO global_catalog_releases(source,source_version,locale,content_sha256,status) VALUES('shopify',?,'tr',?,'staged')",[$version,$digest]);
            $release=$this->db->id();
            foreach($data['attributes'] as $key=>$row){
                if(!isset($ids['attributes'][$key])){
                    $this->db->execute('INSERT INTO global_catalog_attributes(source,source_key,name,data_type,active,release_id) VALUES(?,?,?,?,1,?)',['shopify',$key,$row['name'],$row['values']?'enum':'text',$release]);
                    $ids['attributes'][$key]=$this->db->id();
                }
                foreach($row['values'] as $value=>$label)if(!isset($ids['values'][$key][$value]))$this->db->execute('INSERT INTO global_catalog_values(attribute_id,source_key,name,active,release_id) VALUES(?,?,?,1,?)',[$ids['attributes'][$key],$value,$label,$release]);
            }
            foreach($data['categories'] as $key=>$row){
                if(!isset($ids['categories'][$key])){
                    $this->db->execute('INSERT INTO global_catalog_categories(source,source_key,parent_id,name,active,selectable,release_id) VALUES(?,?,?,?,1,?,?)',['shopify',$key,$row['parent']===null?null:$ids['categories'][$row['parent']],$row['name'],(int)$row['selectable'],$release]);
                    $ids['categories'][$key]=$this->db->id();
                }
                foreach($row['attributes'] as $attribute)if(!isset($ids['rules'][$key][$attribute]))$this->db->execute('INSERT INTO global_catalog_category_attributes(category_id,attribute_id,required,variation,active) VALUES(?,?,0,0,1)',[$ids['categories'][$key],$ids['attributes'][$attribute]]);
            }
            $this->db->execute("UPDATE global_catalog_releases SET status='approved' WHERE id=?",[$release]);
            return $plan+['release_id'=>$release,'applied'=>true];
        });
    }
}
