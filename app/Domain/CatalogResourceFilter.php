<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{HttpError,StaffResourceScope};

final class CatalogResourceFilter
{
    public static function condition(array $filters,?array $scope): array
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
        $sql='';$args=[];
        if($warehouse!==null){
            if(!$warehouse)return [' AND 1=0',[]];
            $sql.=' AND EXISTS (SELECT 1 FROM variants cv JOIN inventory ci ON ci.tenant_id=cv.tenant_id AND ci.variant_id=cv.id WHERE cv.tenant_id=p.tenant_id AND cv.product_id=p.id AND ci.warehouse_id IN ('.implode(',',array_fill(0,count($warehouse),'?')).'))';
            $args=array_merge($args,$warehouse);
        }
        if($stores!==null){
            if(!$stores)return [' AND 1=0',[]];
            $sql.=' AND EXISTS (SELECT 1 FROM listings cl WHERE cl.tenant_id=p.tenant_id AND cl.product_id=p.id AND cl.connection_id IN ('.implode(',',array_fill(0,count($stores),'?')).'))';
            $args=array_merge($args,$stores);
        }
        return [$sql,$args];
    }
}
