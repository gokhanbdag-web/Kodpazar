<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

/** Bounded shared reads; never a tenant definition or product-data query. */
final class GlobalCatalogBrowse
{
    public function __construct(private Database $db){}

    public function page(string $route,string $query='',int $after=0,int $attribute=0): array
    {
        if(strlen($query)>255||$after<0||$attribute<0)throw new HttpError(422,'Geçersiz katalog araması.');
        $selected=null;
        $args=[$after,$query,$query];
        if($route==='attributes'&&$attribute>0){
            $selected=$this->db->one('SELECT id,name,data_type FROM global_catalog_attributes WHERE id=? AND active=1',[$attribute]);
            if(!$selected)throw new HttpError(404,'Etkin nitelik bulunamadı.');
            $sql="SELECT id,name FROM global_catalog_values WHERE active=1 AND id>? AND (?='' OR LOCATE(?,name)>0) AND attribute_id=? ORDER BY id LIMIT 101";
            $args[]=$attribute;
        }else{
            $sql=match($route){
                'categories'=>"SELECT c.id,c.name,c.selectable,p.name parent_name FROM global_catalog_categories c LEFT JOIN global_catalog_categories p ON p.id=c.parent_id WHERE c.active=1 AND c.id>? AND (?='' OR LOCATE(?,c.name)>0) ORDER BY c.id LIMIT 101",
                'brands'=>"SELECT id,name FROM global_catalog_brands WHERE active=1 AND id>? AND (?='' OR LOCATE(?,name)>0) ORDER BY id LIMIT 101",
                'attributes'=>"SELECT id,name,data_type FROM global_catalog_attributes WHERE active=1 AND id>? AND (?='' OR LOCATE(?,name)>0) ORDER BY id LIMIT 101",
                default=>throw new HttpError(404,'Katalog bulunamadı.'),
            };
        }
        $rows=$this->db->all($sql,$args);
        return ['rows'=>array_slice($rows,0,100),'next'=>count($rows)>100?(int)$rows[99]['id']:null,'selected'=>$selected,'query'=>$query,'route'=>$route];
    }
}
