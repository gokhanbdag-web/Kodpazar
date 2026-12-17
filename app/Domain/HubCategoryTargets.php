<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Database,HttpError};

/** H04 records reviewed routing intent. It never publishes products or changes stock. */
final class HubCategoryTargets
{
    public function __construct(private Database $db){}

    public static function categoryKey(int $category): string
    {
        return 'category-'.$category;
    }

    private static function digest(array $value): string
    {
        return hash('sha256',json_encode($value,JSON_THROW_ON_ERROR));
    }

    public function canManage(array $metadata): bool
    {
        return $metadata['type']==='marketplace'&&isset($metadata['operations']['category_map']);
    }

    private function requireManage(array $metadata,bool $ui): void
    {
        if(!$this->canManage($metadata)||($ui&&$metadata['operations']['category_map']['ui']!==true))throw new HttpError(403,'Kategori hedefi yetkisi yok.');
    }

    /** The policy uses category-<central numeric ID>, not an untrusted remote category name. */
    public function choices(array $context,array $metadata,int $after=0,bool $ui=false): array
    {
        $this->requireManage($metadata,$ui);
        $ids=[];
        foreach($metadata['categories'] as $key){
            if(preg_match('/^category-([1-9][0-9]*)$/D',$key,$m)&&filter_var($m[1],FILTER_VALIDATE_INT)!==false)$ids[]=(int)$m[1];
        }
        if(!$ids)return [];
        $markers=implode(',',array_fill(0,count($ids),'?'));
        $rows=$this->db->all("SELECT m.id,m.category_id,c.name,m.external_id,m.schema_hash FROM global_catalog_provider_categories m JOIN global_catalog_categories c ON c.id=m.category_id WHERE m.provider=? AND m.status='verified' AND m.schema_hash IS NOT NULL AND c.active=1 AND c.selectable=1 AND m.id>? AND m.category_id IN ($markers) ORDER BY m.id LIMIT 100",[$metadata['module'],$after,...$ids]);
        foreach($rows as &$row){
            $target=$this->target($context,(int)$row['category_id']);
            $row['target_revision']=$target?(int)$target['revision']:0;
            $row['selected']=$this->current($target,$context,$metadata,$row);
        }
        unset($row);
        return $rows;
    }

    private function target(array $context,int $category): ?array
    {
        return $this->db->one('SELECT * FROM hub_category_targets WHERE binding_id=? AND tenant_id=? AND connection_id=? AND sector_id=? AND category_id=? FOR UPDATE',[$context['binding_id'],$context['tenant_id'],$context['connection_id'],$context['sector_id'],$category]);
    }

    private function current(?array $target,array $context,array $metadata,array $mapping): bool
    {
        return $target!==null&&(int)$target['active']===1&&(int)$target['mapping_id']===(int)$mapping['id']&&
            hash_equals($target['schema_hash'],$mapping['schema_hash'])&&hash_equals($target['policy_digest'],self::digest($metadata))&&
            (int)$target['app_revision']===(int)$context['app_revision']&&(int)$target['binding_revision']===(int)$context['binding_revision'];
    }

    public function preview(array $context,array $metadata,int $mappingId,bool $ui=false): array
    {
        $this->requireManage($metadata,$ui);
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Hub management requires transaction.');
        $row=$this->db->one("SELECT m.id,m.category_id,c.name,m.external_id,m.schema_hash FROM global_catalog_provider_categories m JOIN global_catalog_categories c ON c.id=m.category_id WHERE m.id=? AND m.provider=? AND m.status='verified' AND c.active=1 AND c.selectable=1 FOR UPDATE",[$mappingId,$metadata['module']]);
        if(!$row||!is_string($row['schema_hash'])||!preg_match('/^[a-f0-9]{64}$/D',$row['schema_hash'])||!in_array(self::categoryKey((int)$row['category_id']),$metadata['categories'],true))throw new HttpError(403,'Kategori eşleştirmesi yetkili veya güncel değil.');
        $old=$this->target($context,(int)$row['category_id']);
        $preview=['mapping_id'=>(int)$row['id'],'category_id'=>(int)$row['category_id'],'category_name'=>$row['name'],'external_id'=>$row['external_id'],'schema_hash'=>$row['schema_hash'],'provider'=>$metadata['module'],'connection_id'=>(int)$context['connection_id'],'revision'=>$old?(int)$old['revision']:0,'selected'=>$this->current($old,$context,$metadata,$row)];
        $preview['digest']=self::digest([(int)$context['app_id'],(int)$context['binding_id'],(int)$context['tenant_id'],(int)$context['sector_id'],(int)$context['app_revision'],(int)$context['binding_revision'],self::digest($metadata),$preview]);
        return $preview;
    }

    public function approve(array $context,array $metadata,int $mapping,string $digest,bool $confirmed,bool $ui=false): array
    {
        if(!$confirmed||!preg_match('/^[a-f0-9]{64}$/D',$digest))throw new HttpError(422,'Önizlemeyi açıkça onaylayın.');
        $preview=$this->preview($context,$metadata,$mapping,$ui);
        if(!hash_equals($preview['digest'],$digest))throw new HttpError(409,'Önizleme artık güncel değil.');
        if($preview['selected'])return $preview;
        $this->db->execute('INSERT INTO hub_category_targets(binding_id,tenant_id,connection_id,sector_id,category_id,mapping_id,schema_hash,approval_digest,policy_digest,app_revision,binding_revision,active,approved_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,1,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE mapping_id=VALUES(mapping_id),schema_hash=VALUES(schema_hash),approval_digest=VALUES(approval_digest),policy_digest=VALUES(policy_digest),app_revision=VALUES(app_revision),binding_revision=VALUES(binding_revision),active=1,revision=revision+1,approved_at=UTC_TIMESTAMP()',[$context['binding_id'],$context['tenant_id'],$context['connection_id'],$context['sector_id'],$preview['category_id'],$mapping,$preview['schema_hash'],$digest,self::digest($metadata),$context['app_revision'],$context['binding_revision']]);
        Audit::record($this->db,['id'=>$context['owner_id'],'tenant_id'=>$context['tenant_id']],'hub.category.approve','connection='.$context['connection_id'].'; mapping='.$mapping);
        return $this->preview($context,$metadata,$mapping,$ui);
    }

    public function revoke(array $context,array $metadata,int $category,int $revision,bool $confirmed,bool $ui=false): array
    {
        $this->requireManage($metadata,$ui);
        if(!$confirmed||!in_array(self::categoryKey($category),$metadata['categories'],true))throw new HttpError(403,'Kategori iptali yetkili değil.');
        if($this->db->execute('UPDATE hub_category_targets SET active=0,revision=revision+1 WHERE binding_id=? AND tenant_id=? AND connection_id=? AND sector_id=? AND category_id=? AND revision=? AND active=1',[$context['binding_id'],$context['tenant_id'],$context['connection_id'],$context['sector_id'],$category,$revision])->rowCount()!==1)throw new HttpError(409,'Kategori hedefi değişti.');
        Audit::record($this->db,['id'=>$context['owner_id'],'tenant_id'=>$context['tenant_id']],'hub.category.revoke','connection='.$context['connection_id'].'; category='.$category);
        return ['revoked'=>true];
    }
}
