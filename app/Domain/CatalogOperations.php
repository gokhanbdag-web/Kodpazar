<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class CatalogOperations
{
    public function __construct(private Database $db) {}

    public function search(int $tenant,array $filters,?array $scope=null): array
    {
        $sql='SELECT p.*,EXISTS(SELECT 1 FROM catalog_cost_drafts d WHERE d.tenant_id=p.tenant_id AND d.product_id=p.id) cost_pending,c.name category,b.name brand,(SELECT COUNT(*) FROM variants v WHERE v.tenant_id=p.tenant_id AND v.product_id=p.id) variant_count FROM products p LEFT JOIN categories c ON c.tenant_id=p.tenant_id AND c.id=p.category_id LEFT JOIN brands b ON b.tenant_id=p.tenant_id AND b.id=p.brand_id WHERE p.tenant_id=?';
        $args=[$tenant];
        [$resourceWhere,$resourceArgs]=CatalogResourceFilter::condition($filters,$scope);$sql.=$resourceWhere;$args=array_merge($args,$resourceArgs);
        $q=trim((string)($filters['q']??''));
        if($q!==''){
            $q='%'.substr($q,0,150).'%';
            [$variantWhere,$variantArgs]=CatalogResourceFilter::variantCondition($filters,$scope);
            $sql.=' AND (p.sku LIKE ? OR p.name LIKE ? OR EXISTS(SELECT 1 FROM variants v WHERE v.tenant_id=p.tenant_id AND v.product_id=p.id AND (v.sku LIKE ? OR v.barcode LIKE ?)'.$variantWhere.'))';
            array_push($args,$q,$q,$q,$q,...$variantArgs);
        }
        foreach(['category_id','brand_id'] as $field)if((int)($filters[$field]??0)>0){$sql.=" AND p.$field=?";$args[]=(int)$filters[$field];}
        if(in_array($filters['active']??'',['0','1'],true)){$sql.=' AND p.active=?';$args[]=(int)$filters['active'];}
        if((int)($filters['before']??0)>0){$sql.=' AND p.id<?';$args[]=(int)$filters['before'];}
        return $this->db->all($sql.' ORDER BY p.id DESC LIMIT 50',$args);
    }

    public function active(int $tenant,int $id,bool $active,?int $actor=null): void
    {
        $this->db->transaction(function()use($tenant,$id,$active,$actor){
            $product=$this->db->one('SELECT id,active FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$id]);
            if(!$product)throw new HttpError(404,'Ürün bulunamadı.');
            if($active&&$this->db->one('SELECT product_id FROM catalog_cost_drafts WHERE tenant_id=? AND product_id=?',[$tenant,$id]))throw new HttpError(409,'Önce yetkili kullanıcı alış maliyetini doğrulamalı.');
            if((bool)$product['active']===$active)return;
            // Until a remote unpublish confirmation exists, never imply that archiving stops external sales.
            if(!$active&&$this->db->one("SELECT id FROM listings WHERE tenant_id=? AND product_id=? AND status NOT IN ('rejected','unpublished')",[$tenant,$id]))throw new HttpError(409,'Önce dış kanal satışını doğrulanmış şekilde kapatın.');
            $this->db->execute('UPDATE products SET active=? WHERE tenant_id=? AND id=?',[(int)$active,$tenant,$id]);
            (new Events($this->db))->emit($tenant,'catalog.updated',['product_id'=>$id]);
            \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'product',$id,['active'=>$product['active']],['active'=>(int)$active]);
        });
    }

    public function price(int $tenant,array $ids,string $price,?int $actor=null): void
    {
        $ids=array_values(array_unique(array_map('intval',$ids)));
        if(!$ids||count($ids)>50)throw new \InvalidArgumentException('1–50 ürün seçiniz.');
        $price=Catalog::money($price);
        sort($ids);
        $this->db->transaction(function()use($tenant,$ids,$price,$actor){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            foreach($ids as $id){
                $before=$this->db->one('SELECT price FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$id]);
                if(!$before)throw new HttpError(404,'Ürün bulunamadı.');
                $variants=$this->db->all('SELECT id,price FROM variants WHERE tenant_id=? AND product_id=? ORDER BY id FOR UPDATE',[$tenant,$id]);
                $this->db->execute('UPDATE products SET price=? WHERE tenant_id=? AND id=?',[$price,$tenant,$id]);
                $this->db->execute('UPDATE variants SET price=? WHERE tenant_id=? AND product_id=?',[$price,$tenant,$id]);
                (new SyncQueue($this->db))->forProduct($tenant,$id,'sync_price');
                (new Events($this->db))->emit($tenant,'catalog.updated',['product_id'=>$id]);
                $after=$this->db->one('SELECT price FROM products WHERE tenant_id=? AND id=?',[$tenant,$id]);
                \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'product',$id,$before,$after);
                foreach($variants as $variant){
                    $updated=$this->db->one('SELECT price FROM variants WHERE tenant_id=? AND id=?',[$tenant,$variant['id']]);
                    \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'variant',(int)$variant['id'],['price'=>$variant['price']],$updated);
                }
            }
        });
    }
}
