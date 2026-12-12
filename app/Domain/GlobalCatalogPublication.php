<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

/** The new adapter contract is explicit; legacy mapping IDs cannot be mistaken for global IDs. */
final class GlobalCatalogPublication
{
    public function __construct(private Database $db){}

    public function enabled(array $manifest): bool
    {
        if($manifest['central_catalog']??false)return true;
        if((new GlobalCatalogPolicy($this->db))->locked())throw new HttpError(409,'Pazaryeri modülü merkezi katalog sözleşmesine geçirilmelidir.');
        return false;
    }

    public function mapping(int $tenant,int $product,int $connection): array
    {
        $cat=$this->db->one('SELECT g.id FROM global_catalog_product_categories p JOIN global_catalog_categories g ON g.id=p.category_id WHERE p.tenant_id=? AND p.product_id=? AND g.active=1 AND g.selectable=1 FOR SHARE',[$tenant,$product]);
        if(!$cat)throw new HttpError(422,'Etkin merkezi son kategori seçilmeli.');
        $c=$this->db->one('SELECT module_id FROM connections WHERE tenant_id=? AND id=? AND active=1 FOR SHARE',[$tenant,$connection]);
        if(!$c)throw new HttpError(404,'Etkin bağlantı bulunamadı.');
        $rows=$this->db->all("SELECT id,category_id,external_id,schema_json,schema_hash FROM global_catalog_provider_categories WHERE category_id=? AND provider=? AND status='verified' AND verified_at IS NOT NULL FOR SHARE",[$cat['id'],$c['module_id']]);
        if(count($rows)!==1||$rows[0]['schema_json']===null||$rows[0]['schema_hash']===null)throw new HttpError(409,'Merkezi pazaryeri kategori eşleştirmesi doğrulanmalı.');
        return $rows[0];
    }

    private function translate(int $mapping,int $category,array $row,bool $variation): array
    {
        if(!(bool)$row['active']||!(bool)$row['attribute_active']||(bool)$row['variation']!==$variation)throw new HttpError(409,'Merkezi nitelik kuralı değişti.');
        $attributes=$this->db->all("SELECT id,external_id FROM global_catalog_provider_attributes WHERE mapping_id=? AND category_id=? AND attribute_id=? AND status='verified' FOR SHARE",[$mapping,$category,$row['attribute_id']]);
        if(count($attributes)!==1)throw new HttpError(409,'Merkezi pazaryeri nitelik eşleştirmesi eksik veya belirsiz.');
        $attribute=$attributes[0];
        if($row['data_type']==='enum'){
            if(!$row['value_id']||!$row['value_active'])throw new HttpError(409,'Merkezi nitelik değeri etkin değil.');
            $values=$this->db->all("SELECT external_id FROM global_catalog_provider_values WHERE mapping_id=? AND attribute_id=? AND value_id=? AND status='verified' FOR SHARE",[$attribute['id'],$row['attribute_id'],$row['value_id']]);
            if(count($values)!==1)throw new HttpError(409,'Merkezi pazaryeri değer eşleştirmesi eksik veya belirsiz.');
            $value=['value_external_id'=>$values[0]['external_id']];
        }elseif($row['data_type']==='text'&&!$variation&&is_string($row['text_value'])&&$row['text_value']!=='')$value=['text_value'=>$row['text_value']];
        else throw new HttpError(422,'Geçersiz merkezi nitelik değeri.');
        return ['attribute_external_id'=>$attribute['external_id']]+$value;
    }

    public function snapshot(int $tenant,int $product,int $connection,array $manifest): ?array
    {
        if(!$this->enabled($manifest))return null;
        $mapping=$this->mapping($tenant,$product,$connection);$category=(int)$mapping['category_id'];$mappingId=(int)$mapping['id'];
        $rules=$this->db->all('SELECT r.attribute_id,r.required,r.variation FROM global_catalog_category_attributes r JOIN global_catalog_attributes a ON a.id=r.attribute_id WHERE r.category_id=? AND r.active=1 AND a.active=1 ORDER BY r.attribute_id FOR SHARE',[$category]);
        $rows=$this->db->all('SELECT s.attribute_id,s.value_id,s.text_value,r.active,r.variation,a.active attribute_active,a.data_type,v.active value_active FROM global_catalog_product_values s JOIN global_catalog_category_attributes r ON r.category_id=s.category_id AND r.attribute_id=s.attribute_id JOIN global_catalog_attributes a ON a.id=s.attribute_id LEFT JOIN global_catalog_values v ON v.id=s.value_id AND v.attribute_id=s.attribute_id WHERE s.tenant_id=? AND s.product_id=? AND s.category_id=? ORDER BY s.attribute_id FOR SHARE',[$tenant,$product,$category]);
        $productValues=[];$selected=[];
        foreach($rows as $row){
            $selected[(int)$row['attribute_id']]=true;
            $productValues[]=$this->translate($mappingId,$category,$row,false);
        }
        $variants=$this->db->all('SELECT id FROM variants WHERE tenant_id=? AND product_id=? ORDER BY id FOR SHARE',[$tenant,$product]);
        $variantRows=$this->db->all('SELECT s.variant_id,s.attribute_id,s.value_id,r.active,r.variation,a.active attribute_active,a.data_type,v.active value_active FROM global_catalog_variant_values s JOIN global_catalog_category_attributes r ON r.category_id=s.category_id AND r.attribute_id=s.attribute_id JOIN global_catalog_attributes a ON a.id=s.attribute_id JOIN global_catalog_values v ON v.id=s.value_id AND v.attribute_id=s.attribute_id WHERE s.tenant_id=? AND s.product_id=? AND s.category_id=? ORDER BY s.variant_id,s.attribute_id FOR SHARE',[$tenant,$product,$category]);
        $variantValues=[];$variantSelected=[];
        foreach($variants as $variant)$variantValues[(int)$variant['id']]=[];
        foreach($variantRows as $row){
            $id=(int)$row['variant_id'];
            if(!array_key_exists($id,$variantValues))throw new HttpError(409,'Varyasyon ilişkisi geçersiz.');
            $variantSelected[$id][(int)$row['attribute_id']]=true;
            $variantValues[$id][]=$this->translate($mappingId,$category,$row,true);
        }
        if(count($variants)>1)foreach($variantValues as $values)if(!$values)throw new HttpError(422,'Çoklu varyasyonda merkezi seçim zorunlu.');
        foreach($rules as $rule){
            if(!$rule['required'])continue;
            $id=(int)$rule['attribute_id'];
            if(!$rule['variation']&&!isset($selected[$id]))throw new HttpError(422,'Zorunlu merkezi ürün niteliği eksik.');
            if($rule['variation'])foreach($variantValues as $variant=>$unused)if(!isset($variantSelected[$variant][$id]))throw new HttpError(422,'Zorunlu merkezi varyasyon niteliği eksik.');
        }
        $provider=$this->connectionManifest($tenant,$connection)['id'];
        $brand=(new GlobalCatalogBrands($this->db))->remote($tenant,$product,$provider);
        return ['brand_external_id'=>$brand,'mapping_id'=>$mappingId,'category_id'=>$category,'category_external_id'=>$mapping['external_id'],'schema_hash'=>$mapping['schema_hash'],'product_attributes'=>$productValues,'variant_attributes'=>$variantValues];
    }

    public function connectionManifest(int $tenant,int $connection): array
    {
        $row=$this->db->one("SELECT m.manifest FROM connections c JOIN modules m ON m.id=c.module_id WHERE c.tenant_id=? AND c.id=? AND c.active=1 AND m.active=1 AND m.installed=1 AND m.type='marketplace'",[$tenant,$connection]);
        if(!$row)throw new HttpError(404,'Etkin pazaryeri bağlantısı bulunamadı.');
        return json_decode($row['manifest'],true,512,JSON_THROW_ON_ERROR);
    }
}
