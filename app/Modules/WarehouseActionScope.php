<?php
declare(strict_types=1);
namespace KodPazar\Modules;

use KodPazar\Core\{Database,HttpError,StaffResourceScope};

final class WarehouseActionScope
{
    public function __construct(private Database $db) {}

    public static function validate(array $definition): void
    {
        $kind=$definition['resource_scope']??'store';
        if(!in_array($kind,['store','warehouse'],true))throw new \InvalidArgumentException('Geçersiz işlem kaynak kapsamı.');
        $field=$definition['fields']['warehouse_id']??null;
        if($kind==='warehouse'&&(!is_array($field)||($field['type']??null)!=='number'||($field['required']??true)!==true))throw new \InvalidArgumentException('Depo işlemi zorunlu sayısal warehouse_id gerektirir.');
    }

    public static function allows(array $definition,?array $scope): bool
    {
        if($scope===null)return true;
        if(($definition['resource_scope']??'store')==='warehouse')return ($scope['mode']==='combined'&&!empty($scope['ids']));
        return $scope['mode']==='store'||($scope['mode']==='combined'&&!empty($scope['store_operations']));
    }

    public function choices(int $tenant,?array $scope): array
    {
        $rows=$this->db->all('SELECT id,name FROM warehouses WHERE tenant_id=? ORDER BY name,id',[$tenant]);
        if($scope===null)return $rows;
        return $scope['mode']==='combined'?StaffResourceScope::filter($rows,$scope['ids'],'id'):[];
    }

    public static function enforce(Database $db,int $tenant,array $definition,array $values,?array $scope): void
    {
        if(!self::allows($definition,$scope))throw new HttpError(403,'Modül işlem kaynak yetkisi yok.');
        if(($definition['resource_scope']??'store')!=='warehouse')return;
        self::validate($definition);
        $id=$values['warehouse_id']??null;
        if((!is_string($id)&&!is_int($id))||!preg_match('/^[1-9][0-9]*$/D',(string)$id)||filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false)throw new HttpError(422,'Geçerli depo seçin.');
        if($scope!==null&&!in_array((int)$id,$scope['ids'],true))throw new HttpError(403,'Depo yetkisi yok.');
        if(!$db->one('SELECT id FROM warehouses WHERE tenant_id=? AND id=?',[$tenant,(int)$id]))throw new HttpError(403,'Depo yetkisi yok.');
    }
}
