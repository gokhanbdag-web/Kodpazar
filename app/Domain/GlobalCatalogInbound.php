<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

/** Reverse only operator-reviewed mappings. Incoming provider data never defines taxonomy. */
final class GlobalCatalogInbound
{
    public function __construct(private Database $db){}

    private function remote($id): string
    {
        if(!is_string($id)||$id===''||trim($id)!==$id||strlen($id)>190||preg_match('/[\x00-\x1f\x7f]/',$id))throw new HttpError(422,'Geçersiz uzak katalog kimliği.');
        return $id;
    }

    private function values(int $mapping,int $category,array $rows,bool $variation): array
    {
        if(count($rows)>200||array_values($rows)!==$rows)throw new HttpError(422,'Geçersiz uzak nitelik listesi.');
        $out=[];
        foreach($rows as $row){
            if(!is_array($row))throw new HttpError(422,'Geçersiz uzak nitelik.');
            $remote=$this->remote($row['attribute_external_id']??null);
            $matches=$this->db->all("SELECT m.id,m.attribute_id,a.data_type FROM global_catalog_provider_attributes m JOIN global_catalog_category_attributes r ON r.category_id=m.category_id AND r.attribute_id=m.attribute_id JOIN global_catalog_attributes a ON a.id=m.attribute_id WHERE m.mapping_id=? AND m.category_id=? AND m.external_id=? AND m.status='verified' AND r.active=1 AND r.variation=? AND a.active=1 FOR SHARE",[$mapping,$category,$remote,(int)$variation]);
            if(count($matches)!==1)throw new HttpError(409,'Uzak nitelik eşleştirmesi eksik veya belirsiz.');
            $attr=$matches[0];$id=(int)$attr['attribute_id'];
            if(array_key_exists($id,$out))throw new HttpError(422,'Tekrarlanan uzak nitelik.');
            if($attr['data_type']==='enum'){
                if(array_key_exists('text_value',$row))throw new HttpError(422,'Tanımlı uzak değer kimliği gerekli.');
                $value=$this->remote($row['value_external_id']??null);
                $matches=$this->db->all("SELECT m.value_id FROM global_catalog_provider_values m JOIN global_catalog_values v ON v.attribute_id=m.attribute_id AND v.id=m.value_id WHERE m.mapping_id=? AND m.attribute_id=? AND m.external_id=? AND m.status='verified' AND v.active=1 FOR SHARE",[$attr['id'],$id,$value]);
                if(count($matches)!==1)throw new HttpError(409,'Uzak nitelik değeri eşleşmedi.');
                $out[$id]=(string)$matches[0]['value_id'];
            }elseif($attr['data_type']==='text'&&!$variation){
                $value=$row['text_value']??null;
                if(array_key_exists('value_external_id',$row)||!is_string($value)||trim($value)===''||!preg_match('/^.{1,1000}$/usD',$value)||preg_match('/[\x00-\x1f\x7f]/',$value))throw new HttpError(422,'Geçersiz uzak metin niteliği.');
                $out[$id]=$value;
            }else throw new HttpError(422,'Desteklenmeyen nitelik türü.');
        }
        ksort($out,SORT_NUMERIC);
        return $out;
    }

    public function translate(string $provider,array $data): array
    {
        $central=$data['central_catalog']??null;
        if(!is_array($central))throw new HttpError(409,'Uzak merkezi katalog bilgisi gerekli.');
        $external=$this->remote($central['category_external_id']??null);
        $rows=$this->db->all("SELECT m.id,m.category_id FROM global_catalog_provider_categories m JOIN global_catalog_categories c ON c.id=m.category_id WHERE m.provider=? AND m.external_id=? AND m.status='verified' AND m.verified_at IS NOT NULL AND m.schema_hash IS NOT NULL AND m.schema_json IS NOT NULL AND c.active=1 AND c.selectable=1 FOR SHARE",[$provider,$external]);
        if(count($rows)!==1)throw new HttpError(409,'Uzak kategori eşleştirmesi eksik veya belirsiz.');
        $mapping=(int)$rows[0]['id'];$category=(int)$rows[0]['category_id'];
        $brand=null;
        if(isset($central['brand_external_id']))$brand=(new GlobalCatalogBrands($this->db))->reverse($provider,$this->remote($central['brand_external_id']));
        $product=$central['product_attributes']??[];$variants=$data['variants']??[];
        if(!is_array($product)||!is_array($variants)||count($variants)>100||array_values($variants)!==$variants)throw new HttpError(422,'Geçersiz uzak katalog verisi.');
        $values=$this->values($mapping,$category,$product,false);$out=[];$seen=[];$primary=trim((string)($data['sku']??''));
        foreach($variants as $variant){
            if(!is_array($variant)||!is_string($variant['sku']??null)||trim($variant['sku'])!==$variant['sku']||$variant['sku']===''||isset($out[$variant['sku']])||!is_array($variant['central_attributes']??null)||!empty($variant['attributes']))throw new HttpError(422,'Geçersiz merkezi varyasyon.');
            $selection=$this->values($mapping,$category,$variant['central_attributes'],true);
            if(count($variants)>1&&!$selection)throw new HttpError(422,'Varyasyon merkezi seçimleri gerekli.');
            $signature=json_encode($selection,JSON_THROW_ON_ERROR);
            if(isset($seen[$signature]))throw new HttpError(409,'Uzak varyasyon kombinasyonu tekrarlanıyor.');
            $seen[$signature]=true;$out[$variant['sku']]=$selection;
        }
        if($variants&&!array_key_exists($primary,$out))throw new HttpError(422,'Temel SKU uzak varyasyon listesinde yer almalı.');
        if(!$variants)$out[$primary]=[];
        foreach($this->db->all('SELECT r.attribute_id,r.variation FROM global_catalog_category_attributes r JOIN global_catalog_attributes a ON a.id=r.attribute_id WHERE r.category_id=? AND r.required=1 AND r.active=1 AND a.active=1',[$category]) as $rule){
            $id=(int)$rule['attribute_id'];
            if(!$rule['variation']&&!isset($values[$id]))throw new HttpError(422,'Zorunlu uzak ürün niteliği eksik.');
            if($rule['variation'])foreach($out as $selection)if(!isset($selection[$id]))throw new HttpError(422,'Zorunlu uzak varyasyon niteliği eksik.');
        }
        return ['category_id'=>$category,'brand_id'=>$brand,'values'=>$values,'variants'=>$out];
    }

    /** Existing products may only be linked, never silently overwritten. */
    public function assertExisting(int $tenant,int $product,array $translated): void
    {
        $row=$this->db->one('SELECT g.category_id,b.brand_id FROM products p LEFT JOIN global_catalog_product_categories g ON g.tenant_id=p.tenant_id AND g.product_id=p.id LEFT JOIN global_catalog_product_brands b ON b.tenant_id=p.tenant_id AND b.product_id=p.id WHERE p.tenant_id=? AND p.id=? FOR UPDATE',[$tenant,$product]);
        if(!$row||(int)$row['category_id']!==$translated['category_id']||($row['brand_id']===null?null:(int)$row['brand_id'])!==$translated['brand_id'])throw new HttpError(409,'Mevcut ürün merkezi kategori veya markası farklı.');
        $values=[];
        foreach($this->db->all('SELECT attribute_id,value_id,text_value FROM global_catalog_product_values WHERE tenant_id=? AND product_id=? ORDER BY attribute_id',[$tenant,$product]) as $value)$values[(int)$value['attribute_id']]=(string)($value['value_id']??$value['text_value']);
        if($values!==$translated['values'])throw new HttpError(409,'Mevcut ürün merkezi nitelikleri farklı.');
        $selected=(new GlobalVariantCatalog($this->db))->selections($tenant,$product);
        $variants=[];
        foreach($this->db->all('SELECT id,sku FROM variants WHERE tenant_id=? AND product_id=?',[$tenant,$product]) as $variant){
            $selection=array_map('strval',$selected[(int)$variant['id']]??[]);ksort($selection,SORT_NUMERIC);
            $variants[$variant['sku']]=$selection;
        }
        $expected=$translated['variants'];ksort($variants,SORT_STRING);ksort($expected,SORT_STRING);
        if($variants!==$expected)throw new HttpError(409,'Mevcut ürün merkezi varyasyonları farklı.');
    }
}
