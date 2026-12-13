<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class ProviderCategorySchema
{
    public function __construct(private Database $db){}

    public static function normalize(array $schema): array
    {
        if(array_diff(array_keys($schema),['product_fields','variant_fields']))throw new \InvalidArgumentException('Unknown category schema property.');
        $out=[];
        foreach(['product_fields','variant_fields'] as $scope){
            $fields=$schema[$scope]??[];
            if(!is_array($fields))throw new \InvalidArgumentException('Invalid category fields.');
            ProviderProductFields::validate($fields);
            ksort($fields,SORT_STRING);
            $out[$scope]=$fields;
        }
        if(strlen(json_encode($out,JSON_THROW_ON_ERROR))>65536)throw new \InvalidArgumentException('Category schema too large.');
        return $out;
    }

    public static function combine(array $manifest,array $schema): array
    {
        $out=[];
        foreach(['product_fields','variant_fields'] as $scope){
            $static=$manifest[$scope]??[];$dynamic=$schema[$scope]??[];
            if(array_intersect_key($static,$dynamic))throw new \InvalidArgumentException('Duplicate static and category field.');
            $out[$scope]=$static+$dynamic;
            ProviderProductFields::validate($out[$scope]);
        }
        return $out;
    }

    public function resolve(int $tenant,int $product,int $connection,array $manifest): array
    {
        if($manifest['central_catalog']??false){
            $row=(new GlobalCatalogPublication($this->db))->mapping($tenant,$product,$connection);
            $schema=self::normalize(json_decode($row['schema_json'],true,32,JSON_THROW_ON_ERROR));
            $fields=self::combine($manifest,$schema);
            return $fields+['category_external_id'=>$row['external_id'],'schema_hash'=>hash('sha256',json_encode([$row['external_id'],$fields],JSON_THROW_ON_ERROR))];
        }
        if(!($manifest['category_schemas']??false))return self::combine($manifest,[]);
        $row=$this->db->one("SELECT m.external_id,r.payload FROM products p JOIN mappings m ON m.tenant_id=p.tenant_id AND m.local_id=p.category_id AND m.connection_id=? AND m.kind='category' JOIN channel_records r ON r.tenant_id=m.tenant_id AND r.connection_id=m.connection_id AND r.external_id=m.external_id AND r.kind='category' WHERE p.tenant_id=? AND p.id=?",[$connection,$tenant,$product]);
        if(!$row)throw new HttpError(409,'Önce mağaza kategori eşleştirmesini yapın ve kategori şemasını getirin.');
        $remote=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
        if(!is_array($remote['category_schema']??null))throw new HttpError(409,'Güncel uzak kategori şeması gerekli.');
        $schema=self::normalize($remote['category_schema']);
        $fields=self::combine($manifest,$schema);
        return $fields+['category_external_id'=>$row['external_id'],'schema_hash'=>hash('sha256',json_encode([$row['external_id'],$fields],JSON_THROW_ON_ERROR))];
    }
}
