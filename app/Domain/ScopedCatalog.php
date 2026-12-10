<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError,StaffResourceScope};

/** Read-only projection; never select financial data or unassigned variant rows. */
final class ScopedCatalog
{
    public function __construct(private Database $db) {}

    public function detail(int $tenant,int $id,array $scope): array
    {
        [$where,$args]=CatalogResourceFilter::condition([],$scope);
        $p=$this->db->one('SELECT p.id,p.name,p.sku,p.description,p.price,p.active,c.name category,b.name brand FROM products p LEFT JOIN categories c ON c.tenant_id=p.tenant_id AND c.id=p.category_id LEFT JOIN brands b ON b.tenant_id=p.tenant_id AND b.id=p.brand_id WHERE p.tenant_id=? AND p.id=?'.$where,[$tenant,$id,...$args]);
        if(!$p)throw new HttpError(403,'Ürün kaynak kapsamı dışında.');
        [$where,$args]=CatalogResourceFilter::variantCondition([],$scope);
        $variants=$this->db->all('SELECT v.id,v.sku,v.barcode,v.attributes,v.price FROM variants v WHERE v.tenant_id=? AND v.product_id=?'.$where.' ORDER BY v.id',[$tenant,$id,...$args]);
        $warehouses=[];$stores=[];
        if(in_array($scope['mode'],['warehouse','combined'],true)&&$scope['ids']){
            $marks=implode(',',array_fill(0,count($scope['ids']),'?'));
            $ids=array_map('intval',array_column($variants,'id'));
            if($ids)$warehouses=$this->db->all('SELECT i.variant_id,w.name warehouse,i.quantity,i.reserved FROM inventory i JOIN warehouses w ON w.tenant_id=i.tenant_id AND w.id=i.warehouse_id WHERE i.tenant_id=? AND i.warehouse_id IN ('.$marks.') AND i.variant_id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY i.variant_id,w.name',[$tenant,...$scope['ids'],...$ids]);
            // Combined scope must not expose quantities owned by other stores.
            if($scope['mode']==='combined')$warehouses=[];
        }
        $allowed=StaffResourceScope::stores($scope);
        if(in_array($scope['mode'],['store','combined'],true)&&$allowed)$stores=$this->db->all('SELECT c.name,l.status FROM listings l JOIN connections c ON c.tenant_id=l.tenant_id AND c.id=l.connection_id WHERE l.tenant_id=? AND l.product_id=? AND l.connection_id IN ('.implode(',',array_fill(0,count($allowed),'?')).') ORDER BY c.name',[$tenant,$id,...$allowed]);
        return ['product'=>$p,'variants'=>$variants,'stockRows'=>$warehouses,'storeRows'=>$stores];
    }
}
