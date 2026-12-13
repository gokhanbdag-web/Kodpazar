<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

/** Platform rule changes never discard selections already made by tenants. */
final class GlobalCatalogRules
{
    public function __construct(private Database $db){}
    public function save(int $category,int $attribute,bool $required,bool $variation): void
    {
        $this->db->transaction(function()use($category,$attribute,$required,$variation){
            if(!$this->db->one('SELECT id FROM global_catalog_categories WHERE id=? AND active=1 AND selectable=1 FOR UPDATE',[$category]))throw new HttpError(404,'Etkin son kategori bulunamadı.');
            $rule=$this->db->one('SELECT r.variation,a.data_type FROM global_catalog_category_attributes r JOIN global_catalog_attributes a ON a.id=r.attribute_id WHERE r.category_id=? AND r.attribute_id=? AND r.active=1 AND a.active=1 FOR UPDATE',[$category,$attribute]);
            if(!$rule)throw new HttpError(404,'Merkezi kategori niteliği bulunamadı.');
            if($variation&&$rule['data_type']!=='enum')throw new HttpError(422,'Varyasyon yalnız seçimli nitelikten oluşturulabilir.');
            if((bool)$rule['variation']!==$variation){
                if($this->db->one('SELECT attribute_id FROM global_catalog_product_values WHERE category_id=? AND attribute_id=? LIMIT 1',[$category,$attribute])||$this->db->one('SELECT attribute_id FROM global_catalog_variant_values WHERE category_id=? AND attribute_id=? LIMIT 1',[$category,$attribute]))throw new HttpError(409,'Mevcut ürün veya varyasyon değerleri önce güvenli şekilde uzlaştırılmalı.');
            }
            $this->db->execute('UPDATE global_catalog_category_attributes SET required=?,variation=? WHERE category_id=? AND attribute_id=?',[(int)$required,(int)$variation,$category,$attribute]);
        });
    }
}
