<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\{ActionFields,Registry};

final class ProviderProductFields
{
    public function __construct(private Database $db,private Registry $registry){}

    public static function validate(array $fields): void
    {
        ActionFields::validate($fields);
        foreach($fields as $field)if(in_array($field['type']??'text',['file','rows'],true))throw new \InvalidArgumentException('Unsupported persistent product field.');
    }

    public function values(int $tenant,int $product,int $connection): array
    {
        $row=$this->db->one('SELECT values_json FROM provider_product_values WHERE tenant_id=? AND product_id=? AND connection_id=?',[$tenant,$product,$connection]);
        return $row?json_decode($row['values_json'],true,32,JSON_THROW_ON_ERROR):[];
    }

    public function forms(int $tenant,int $product): array
    {
        $forms=[];
        foreach($this->registry->connections($tenant,'marketplace') as $c){
            $m=json_decode($this->registry->require($tenant,$c['module_id'])['manifest'],true,512,JSON_THROW_ON_ERROR);
            if(empty($m['product_fields'])&&empty($m['variant_fields'])&&!($m['category_schemas']??false)&&!($m['central_catalog']??false))continue;
            try{$fields=(new ProviderCategorySchema($this->db))->resolve($tenant,$product,(int)$c['id'],$m);}
            catch(HttpError|\InvalidArgumentException $e){$forms[]=['connection'=>$c,'error'=>$e->getMessage()];continue;}
            $forms[]=['connection'=>$c,'values'=>$this->values($tenant,$product,(int)$c['id'])]+$fields;
        }
        return $forms;
    }

    public function save(int $tenant,int $product,int $connection,int $variant,array $input,string $schemaHash=''): void
    {
        $this->db->transaction(function()use($tenant,$product,$connection,$variant,$input,$schemaHash){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            if(!$this->db->one('SELECT id FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$product]))throw new HttpError(404,'Ürün bulunamadı.');
            $c=$this->db->one('SELECT module_id FROM connections WHERE tenant_id=? AND id=? AND active=1 FOR UPDATE',[$tenant,$connection]);
            if(!$c)throw new HttpError(404,'Bağlantı bulunamadı.');
            $this->registry->lockEntitlements($tenant,$c['module_id']);
            $m=json_decode($this->registry->require($tenant,$c['module_id'])['manifest'],true,512,JSON_THROW_ON_ERROR);
            $schema=(new ProviderCategorySchema($this->db))->resolve($tenant,$product,$connection,$m);
            if(isset($schema['schema_hash'])&&!hash_equals($schema['schema_hash'],$schemaHash))throw new HttpError(409,'Kategori şeması değişti; sayfayı yenileyin.');
            $fields=$variant?$schema['variant_fields']:$schema['product_fields'];
            if(!$fields||$m['type']!=='marketplace'||!in_array('publish_product',$m['capabilities'],true))throw new HttpError(403,'Ürün alanları kullanılamıyor.');
            if($variant&&!$this->db->one('SELECT id FROM variants WHERE tenant_id=? AND product_id=? AND id=?',[$tenant,$product,$variant]))throw new HttpError(404,'Varyasyon bulunamadı.');
            if(array_diff(array_keys($input),array_keys($fields)))throw new \InvalidArgumentException('Bilinmeyen ürün alanı.');
            $normalized=ActionFields::normalize($fields,$input);
            $all=$this->values($tenant,$product,$connection);
            if($variant){$all['variants'][$variant]=$normalized;$all['variant_schema'][$variant]=$schema['schema_hash']??'';}
            else{$all['product']=$normalized;$all['product_schema']=$schema['schema_hash']??'';}
            $json=json_encode($all,JSON_THROW_ON_ERROR);
            if(strlen($json)>1048576)throw new \InvalidArgumentException('Ürün alanları çok büyük.');
            $this->db->execute('INSERT INTO provider_product_values(tenant_id,product_id,connection_id,values_json) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE values_json=VALUES(values_json)',[$tenant,$product,$connection,$json]);
        });
    }

    public function payload(int $tenant,int $product,int $connection,array $manifest,array $payload): array
    {
        $all=$this->values($tenant,$product,$connection);
        $schema=(new ProviderCategorySchema($this->db))->resolve($tenant,$product,$connection,$manifest);
        $hash=$schema['schema_hash']??null;
        if($hash!==null){
            if($schema['product_fields']&&($all['product_schema']??null)!==$hash)throw new HttpError(409,'Ürün kategori alanlarını yeniden doğrulayın.');
            $payload['provider_category']=['external_id'=>$schema['category_external_id'],'schema_hash'=>$hash];
        }
        $payload['provider_product_fields']=ActionFields::normalize($schema['product_fields'],$all['product']??[]);
        foreach($payload['variants'] as &$variant){
            if($hash!==null&&$schema['variant_fields']&&($all['variant_schema'][$variant['id']]??null)!==$hash)throw new HttpError(409,'Varyasyon kategori alanlarını yeniden doğrulayın.');
            $variant['provider_fields']=ActionFields::normalize($schema['variant_fields'],$all['variants'][$variant['id']]??[]);
        }
        unset($variant);
        return $payload;
    }
}
