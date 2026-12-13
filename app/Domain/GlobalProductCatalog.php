<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

/** Additive product classification: legacy category and variant identities are never overwritten. */
final class GlobalProductCatalog
{
    public function __construct(private Database $db){}

    private function product(int $tenant,int $product,bool $lock=false): void
    {
        if(!$this->db->one('SELECT id FROM products WHERE tenant_id=? AND id=?'.($lock?' FOR UPDATE':''),[$tenant,$product]))throw new HttpError(404,'Ürün bulunamadı.');
    }

    private function label(int $category): string
    {
        $names=[];$visited=[];
        while($category>0){
            if(isset($visited[$category]))throw new HttpError(409,'Kategori ağacı geçersiz.');
            $visited[$category]=true;
            $row=$this->db->one('SELECT name,parent_id FROM global_catalog_categories WHERE id=?',[$category]);
            if(!$row)throw new HttpError(409,'Kategori ağacı eksik.');
            array_unshift($names,$row['name']);$category=(int)$row['parent_id'];
        }
        return implode(' / ',$names);
    }

    public function search(string $query): array
    {
        if(strlen($query)>255)throw new HttpError(422,'Kategori araması çok uzun.');
        if($query==='')return [];
        $choices=$this->db->all('SELECT id,name FROM global_catalog_categories WHERE active=1 AND selectable=1 AND (LOCATE(?,name)>0 OR CAST(source_key AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_bin=CONVERT(? USING utf8mb4) COLLATE utf8mb4_bin) ORDER BY name,id LIMIT 30',[$query,$query]);
        foreach($choices as &$choice)$choice['name']=$this->label((int)$choice['id']);
        unset($choice);
        return $choices;
    }

    public static function inputId($value): ?int
    {
        if($value===null||$value==='')return null;
        if((!is_int($value)&&!is_string($value))||!preg_match('/^[1-9][0-9]*$/D',(string)$value)||(string)(int)$value!==(string)$value)throw new HttpError(422,'Geçersiz merkezi kategori kimliği.');
        return (int)$value;
    }

    public function read(int $tenant,int $product,string $query=''): array
    {
        $this->product($tenant,$product);
        if(strlen($query)>255)throw new HttpError(422,'Kategori araması çok uzun.');
        $current=$this->db->one('SELECT c.id,c.name,c.active,c.selectable FROM global_catalog_product_categories p JOIN global_catalog_categories c ON c.id=p.category_id WHERE p.tenant_id=? AND p.product_id=?',[$tenant,$product]);
        if($current)$current['path']=$this->label((int)$current['id']);
        $choices=$this->search($query);
        $attributes=$current?$this->db->all('SELECT a.id,a.name,a.data_type,r.required,r.variation,s.value_id,s.text_value FROM global_catalog_category_attributes r JOIN global_catalog_attributes a ON a.id=r.attribute_id LEFT JOIN global_catalog_product_values s ON s.tenant_id=? AND s.product_id=? AND s.category_id=r.category_id AND s.attribute_id=r.attribute_id WHERE r.category_id=? AND r.active=1 AND a.active=1 ORDER BY a.name',[$tenant,$product,$current['id']]):[];
        foreach($attributes as &$attr)$attr['values']=$attr['data_type']==='enum'?$this->db->all('SELECT id,name FROM global_catalog_values WHERE attribute_id=? AND active=1 ORDER BY name,id',[$attr['id']]):[];
        unset($attr);
        $brand=$this->db->one('SELECT b.id,b.name FROM global_catalog_product_brands p JOIN global_catalog_brands b ON b.id=p.brand_id WHERE p.tenant_id=? AND p.product_id=?',[$tenant,$product]);
        $brandChoices=(new GlobalCatalogBrands($this->db))->search($query);
        if($brand&&!in_array((int)$brand['id'],array_map('intval',array_column($brandChoices,'id')),true))array_unshift($brandChoices,$brand);
        return ['brand'=>$brand,'brandChoices'=>$brandChoices,'current'=>$current,'choices'=>$choices,'attributes'=>$attributes,'variantSelections'=>(new GlobalVariantCatalog($this->db))->selections($tenant,$product),'query'=>$query,'available'=>(bool)$this->db->one("SELECT id FROM global_catalog_releases WHERE status='approved' LIMIT 1")];
    }

    public function assign(int $tenant,int $product,int $category): void
    {
        $this->db->transaction(function()use($tenant,$product,$category){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $this->product($tenant,$product,true);
            if(!$this->db->one('SELECT id FROM global_catalog_categories WHERE id=? AND active=1 AND selectable=1 FOR UPDATE',[$category]))throw new HttpError(422,'Etkin son kategori seçilmeli.');
            $old=$this->db->one('SELECT category_id FROM global_catalog_product_categories WHERE tenant_id=? AND product_id=? FOR UPDATE',[$tenant,$product]);
            if($old&&(int)$old['category_id']===$category)return;
            if($old&&($this->db->one('SELECT attribute_id FROM global_catalog_product_values WHERE tenant_id=? AND product_id=? LIMIT 1',[$tenant,$product])||$this->db->one('SELECT attribute_id FROM global_catalog_variant_values WHERE tenant_id=? AND product_id=? LIMIT 1',[$tenant,$product])))throw new HttpError(409,'Önce merkezi nitelik seçimlerini inceleyip kaldırın.');
            $this->db->execute('INSERT INTO global_catalog_product_categories(tenant_id,product_id,category_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE category_id=VALUES(category_id),assigned_at=CURRENT_TIMESTAMP',[$tenant,$product,$category]);
        });
    }

    public function saveValue(int $tenant,int $product,int $attribute,$value): void
    {
        if(!is_string($value)||strlen($value)>4000||preg_match('/[\x00-\x1f\x7f]/',$value))throw new HttpError(422,'Geçersiz nitelik değeri.');
        $this->db->transaction(function()use($tenant,$product,$attribute,$value){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $this->product($tenant,$product,true);
            $row=$this->db->one('SELECT c.category_id,a.data_type,r.required FROM global_catalog_product_categories c JOIN global_catalog_categories g ON g.id=c.category_id JOIN global_catalog_category_attributes r ON r.category_id=c.category_id JOIN global_catalog_attributes a ON a.id=r.attribute_id WHERE c.tenant_id=? AND c.product_id=? AND r.attribute_id=? AND g.active=1 AND g.selectable=1 AND r.active=1 AND a.active=1 AND r.variation=0 FOR UPDATE',[$tenant,$product,$attribute]);
            if(!$row)throw new HttpError(422,'Nitelik seçili ürün kategorisine ait değil.');
            if($value===''){
                if($row['required']&&(new GlobalCatalogPolicy($this->db))->locked())throw new HttpError(422,'Zorunlu merkezi nitelik kaldırılamaz.');
                $this->db->execute('DELETE FROM global_catalog_product_values WHERE tenant_id=? AND product_id=? AND attribute_id=?',[$tenant,$product,$attribute]);
                return;
            }
            $id=null;$text=null;
            if($row['data_type']==='enum'){
                if(!preg_match('/^[1-9][0-9]*$/D',$value)||(string)(int)$value!==$value||!$this->db->one('SELECT id FROM global_catalog_values WHERE id=? AND attribute_id=? AND active=1',[(int)$value,$attribute]))throw new HttpError(422,'Tanımlı nitelik değeri seçilmeli.');
                $id=(int)$value;
            }elseif($row['data_type']==='text'){
                if(!preg_match('/^.{1,1000}$/usD',$value)||trim($value)==='')throw new HttpError(422,'Geçersiz metin değeri.');
                $text=$value;
            }else throw new HttpError(422,'Nitelik türü henüz desteklenmiyor.');
            $this->db->execute('INSERT INTO global_catalog_product_values(tenant_id,product_id,category_id,attribute_id,value_id,text_value) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE value_id=VALUES(value_id),text_value=VALUES(text_value)',[$tenant,$product,$row['category_id'],$attribute,$id,$text]);
        });
    }
}
