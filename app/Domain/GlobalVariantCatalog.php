<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

/** Shared enum selections for an existing variant; legacy SKU and JSON are retained. */
final class GlobalVariantCatalog
{
    public function __construct(private Database $db){}

    public function selections(int $tenant,int $product): array
    {
        $out=[];
        foreach($this->db->all('SELECT variant_id,attribute_id,value_id FROM global_catalog_variant_values WHERE tenant_id=? AND product_id=? ORDER BY variant_id,attribute_id',[$tenant,$product]) as $row)$out[(int)$row['variant_id']][(int)$row['attribute_id']]=(int)$row['value_id'];
        return $out;
    }

    public function save(int $tenant,int $product,int $variant,array $input): void
    {
        if(count($input)>200)throw new HttpError(422,'En fazla 200 nitelik seçilebilir.');
        $this->db->transaction(function()use($tenant,$product,$variant,$input){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            if(!$this->db->one('SELECT id FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$product])||!$this->db->one('SELECT id FROM variants WHERE tenant_id=? AND product_id=? AND id=? FOR UPDATE',[$tenant,$product,$variant]))throw new HttpError(404,'Varyasyon bulunamadı.');
            $cat=$this->db->one('SELECT c.category_id FROM global_catalog_product_categories c JOIN global_catalog_categories g ON g.id=c.category_id WHERE c.tenant_id=? AND c.product_id=? AND g.active=1 AND g.selectable=1 FOR UPDATE',[$tenant,$product]);
            if(!$cat)throw new HttpError(422,'Önce etkin merkezi ürün kategorisi seçilmeli.');
            $category=(int)$cat['category_id'];$selected=[];
            foreach($input as $attribute=>$value){
                if($value==='')continue;
                $a=GlobalProductCatalog::inputId($attribute);$v=GlobalProductCatalog::inputId($value);
                if($a===null||$v===null||!$this->db->one("SELECT r.attribute_id FROM global_catalog_category_attributes r JOIN global_catalog_attributes a ON a.id=r.attribute_id JOIN global_catalog_values v ON v.attribute_id=a.id WHERE r.category_id=? AND r.attribute_id=? AND v.id=? AND r.active=1 AND r.variation=1 AND a.active=1 AND a.data_type='enum' AND v.active=1 FOR UPDATE",[$category,$a,$v]))throw new HttpError(422,'Yalnız kategoriye bağlı tanımlı varyasyon değeri seçilebilir.');
                $selected[$a]=$v;
            }
            if((new GlobalCatalogPolicy($this->db))->locked()){
                $required=$this->db->all('SELECT attribute_id FROM global_catalog_category_attributes WHERE category_id=? AND active=1 AND variation=1 AND required=1',[$category]);
                foreach($required as $rule)if(!isset($selected[(int)$rule['attribute_id']]))throw new HttpError(422,'Zorunlu merkezi varyasyon niteliği eksik.');
                if(!$selected&&(int)$this->db->one('SELECT COUNT(*) n FROM variants WHERE tenant_id=? AND product_id=?',[$tenant,$product])['n']>1)throw new HttpError(422,'Çoklu varyasyonda merkezi seçim zorunlu.');
            }
            ksort($selected,SORT_NUMERIC);
            if($selected)foreach($this->selections($tenant,$product) as $other=>$values){
                ksort($values,SORT_NUMERIC);
                if($other!==$variant&&$values===$selected)throw new HttpError(409,'Bu merkezi varyasyon kombinasyonu mevcut.');
            }
            $this->db->execute('DELETE FROM global_catalog_variant_values WHERE tenant_id=? AND product_id=? AND variant_id=?',[$tenant,$product,$variant]);
            foreach($selected as $attribute=>$value)$this->db->execute('INSERT INTO global_catalog_variant_values(tenant_id,product_id,variant_id,category_id,attribute_id,value_id) VALUES(?,?,?,?,?,?)',[$tenant,$product,$variant,$category,$attribute,$value]);
        });
    }
}
