<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class CatalogRemoval
{
    public function __construct(private Database $db) {}

    public function named(int $tenant,string $table,int $id): void
    {
        if(in_array($table,['categories','brands'],true))(new GlobalCatalogPolicy($this->db))->denyLegacyWrite();
        $dependencies=[
            'categories'=>[['products','category_id'],['category_parents','parent_id']],
            'brands'=>[['products','brand_id']],
            'warehouses'=>[['inventory','warehouse_id'],['stock_movements','warehouse_id'],['order_line_details','warehouse_id'],['damaged_inventory','warehouse_id'],['damaged_movements','warehouse_id']],
        ];
        if(!isset($dependencies[$table]))throw new \InvalidArgumentException('Geçersiz kayıt türü.');
        $this->db->transaction(function()use($tenant,$table,$id,$dependencies){
            if($table==='categories')$this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            if(!$this->db->one("SELECT id FROM $table WHERE tenant_id=? AND id=? FOR UPDATE",[$tenant,$id]))throw new HttpError(404,'Kayıt bulunamadı.');
            foreach($dependencies[$table] as [$relation,$column]){
                if($this->db->one("SELECT 1 FROM $relation WHERE tenant_id=? AND $column=? LIMIT 1",[$tenant,$id]))throw new HttpError(409,'Kayıt kullanılıyor; silinemez.');
            }
            if($table==='warehouses'&&$this->db->one("SELECT id FROM mappings WHERE tenant_id=? AND kind='warehouse' AND local_id=?",[$tenant,$id]))throw new HttpError(409,'Önce depo eşleştirmesini kaldırın.');
            if($table!=='warehouses'){
                $kind=$table==='categories'?'category':'brand';
                if($this->db->one('SELECT id FROM mappings WHERE tenant_id=? AND kind=? AND local_id=?',[$tenant,$kind,$id]))throw new HttpError(409,'Önce eşleştirmeyi kaldırın.');
            }
            $this->db->execute("DELETE FROM $table WHERE tenant_id=? AND id=?",[$tenant,$id]);
        });
    }

    public function products(int $tenant,array $ids): void
    {
        $ids=BulkCatalog::ids($ids);
        $this->db->transaction(function()use($tenant,$ids){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            foreach($ids as $id){
                $p=$this->db->one('SELECT active FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$id]);
                if(!$p)throw new HttpError(404,'Ürün bulunamadı.');
                if($p['active'])throw new HttpError(409,'Silmeden önce ürünü arşivleyin.');
                foreach(['listings','product_images','listing_content'] as $table){
                    if($this->db->one("SELECT 1 FROM $table WHERE tenant_id=? AND product_id=? LIMIT 1",[$tenant,$id]))throw new HttpError(409,'Ürüne bağlı kayıt var; silinemez.');
                }
                if($this->db->one("SELECT id FROM jobs WHERE tenant_id=? AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.product_id'))=? LIMIT 1",[$tenant,(string)$id]))throw new HttpError(409,'İş geçmişi bulunan ürün silinemez.');
                foreach($this->db->all('SELECT id FROM variants WHERE tenant_id=? AND product_id=? FOR UPDATE',[$tenant,$id]) as $v){
                    foreach(['inventory','stock_movements','order_items','inventory_policies','listing_variant_prices','damaged_inventory','damaged_movements'] as $table){
                        if($this->db->one("SELECT 1 FROM $table WHERE tenant_id=? AND variant_id=? LIMIT 1",[$tenant,$v['id']]))throw new HttpError(409,'Varyasyon geçmişi bulunan ürün silinemez.');
                    }
                }
                $this->db->execute('DELETE FROM variants WHERE tenant_id=? AND product_id=?',[$tenant,$id]);
                $this->db->execute('DELETE FROM products WHERE tenant_id=? AND id=?',[$tenant,$id]);
            }
        });
    }

    public function variant(int $tenant,int $product,int $variant): void
    {
        $this->db->transaction(function()use($tenant,$product,$variant){
            if(!$this->db->one('SELECT id FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$product]))throw new HttpError(404,'Ürün bulunamadı.');
            if(!$this->db->one('SELECT id FROM variants WHERE tenant_id=? AND product_id=? AND id=? FOR UPDATE',[$tenant,$product,$variant]))throw new HttpError(404,'Varyasyon bulunamadı.');
            if((int)$this->db->one('SELECT COUNT(*) n FROM variants WHERE tenant_id=? AND product_id=?',[$tenant,$product])['n']<=1)throw new HttpError(409,'Son varyasyon silinemez.');
            if($this->db->one('SELECT id FROM listings WHERE tenant_id=? AND product_id=?',[$tenant,$product]))throw new HttpError(409,'Dış kanal kaydı bulunan ürünün varyasyonu silinemez.');
            foreach(['inventory','stock_movements','order_items','product_images','damaged_inventory','damaged_movements'] as $table){
                if($this->db->one("SELECT 1 FROM $table WHERE tenant_id=? AND variant_id=? LIMIT 1",[$tenant,$variant]))throw new HttpError(409,'Varyasyonun bağlı kayıtları var; silinemez.');
            }
            $this->db->execute('DELETE FROM variants WHERE tenant_id=? AND product_id=? AND id=?',[$tenant,$product,$variant]);
        });
    }
}
