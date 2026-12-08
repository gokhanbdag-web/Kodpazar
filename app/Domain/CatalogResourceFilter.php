<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{HttpError,StaffResourceScope};

final class CatalogResourceFilter
{
    private static function dimensions(array $filters,?array $scope): array
    {
        $warehouse=$scope!==null&&in_array($scope['mode'],['warehouse','combined'],true)?$scope['ids']:null;
        $stores=$scope!==null&&in_array($scope['mode'],['store','combined'],true)?StaffResourceScope::stores($scope):null;
        foreach(['warehouse_id','connection_id'] as $field){
            $id=$filters[$field]??'';
            if($id==='')continue;
            if(!is_scalar($id)||!preg_match('/^[1-9][0-9]*$/D',(string)$id))throw new HttpError(422,'Geçersiz katalog filtresi.');
            $allowed=$field==='warehouse_id'?$warehouse:$stores;
            if($scope!==null&&($allowed===null||!in_array((int)$id,$allowed,true)))throw new HttpError(403,'Kaynak yetkisi yok.');
            if($field==='warehouse_id')$warehouse=[(int)$id];else $stores=[(int)$id];
        }
        return [$warehouse,$stores];
    }

    /** Restrict individual variant rows (alias v), never match a hidden variant's barcode. */
    public static function variantCondition(array $filters,?array $scope): array
    {
        [$warehouse,$stores]=self::dimensions($filters,$scope);
        if($warehouse===[]||$stores===[])return [' AND 1=0',[]];
        $sql='';$args=[];
        if($warehouse!==null){
            $sql.=' AND EXISTS (SELECT 1 FROM inventory ci WHERE ci.tenant_id=v.tenant_id AND ci.variant_id=v.id AND ci.warehouse_id IN ('.implode(',',array_fill(0,count($warehouse),'?')).'))';
            $args=array_merge($args,$warehouse);
        }
        if($stores!==null){
            $sql.=' AND EXISTS (SELECT 1 FROM listings cl WHERE cl.tenant_id=v.tenant_id AND cl.product_id=v.product_id AND cl.connection_id IN ('.implode(',',array_fill(0,count($stores),'?')).'))';
            $args=array_merge($args,$stores);
            // Exclusive stock belongs to its store and, when scoped, its permitted depot.
            $sql.=' AND (NOT EXISTS (SELECT 1 FROM channel_stock_allocations x WHERE x.tenant_id=v.tenant_id AND x.variant_id=v.id) OR EXISTS (SELECT 1 FROM channel_stock_allocations a WHERE a.tenant_id=v.tenant_id AND a.variant_id=v.id AND a.connection_id IN ('.implode(',',array_fill(0,count($stores),'?')).')';
            $args=array_merge($args,$stores);
            if($warehouse!==null){$sql.=' AND a.warehouse_id IN ('.implode(',',array_fill(0,count($warehouse),'?')).')';$args=array_merge($args,$warehouse);}
            $sql.='))';
        }
        return [$sql,$args];
    }

    public static function condition(array $filters,?array $scope): array
    {
        [$sql,$args]=self::variantCondition($filters,$scope);
        return $sql===''?['',[]]:[' AND EXISTS (SELECT 1 FROM variants v WHERE v.tenant_id=p.tenant_id AND v.product_id=p.id'.$sql.')',$args];
    }
}
