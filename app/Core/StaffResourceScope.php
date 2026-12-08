<?php
declare(strict_types=1);
namespace KodPazar\Core;

use KodPazar\Modules\Registry;

final class StaffResourceScope
{
    public const OPERATIONS=['adjust'=>'Stok düzeltme','transfer'=>'Depolar arası transfer','count'=>'Stok sayımı','policy'=>'Stok politikası','reserve'=>'Rezervasyon','release'=>'Rezervasyon bırakma','reserve-timed'=>'Süreli rezervasyon','release-timed'=>'Süreli rezervasyon bırakma','damaged'=>'Hasarlı stok işlemi'];
    public function __construct(private Database $db,private Registry $registry) {}

    public function read(int $tenant,int $user): ?array
    {
        $row=$this->db->one('SELECT scope_json FROM staff_resource_scopes WHERE tenant_id=? AND user_id=?',[$tenant,$user]);
        return $row?json_decode($row['scope_json'],true,32,JSON_THROW_ON_ERROR):null;
    }

    public function choices(int $tenant): array
    {
        return ['warehouses'=>$this->db->all('SELECT id,name FROM warehouses WHERE tenant_id=? ORDER BY name',[$tenant]),'stores'=>$this->registry->connections($tenant,'marketplace')];
    }

    public function save(array $actor,int $user,string $mode,array $ids,array $operations): void
    {
        Auth::requireRole($actor,['owner']);$tenant=Auth::tenant($actor);
        if(!in_array($mode,['all','warehouse','store'],true)||count($ids)>200||count($operations)>count(self::OPERATIONS))throw new \InvalidArgumentException('Geçersiz kaynak kapsamı.');
        $this->db->transaction(function()use($actor,$tenant,$user,$mode,$ids,$operations){
            if(!$this->db->one("SELECT id FROM users WHERE tenant_id=? AND id=? AND role='owner' AND active=1",[$tenant,$actor['id']]))throw new HttpError(403,'Yönetici yetkisi gerekli.');
            if(!$this->db->one("SELECT id FROM users WHERE tenant_id=? AND id=? AND role='staff' FOR UPDATE",[$tenant,$user]))throw new HttpError(404,'Personel bulunamadı.');
            $after=null;
            if($mode!=='all'){
                $selected=[];
                foreach($ids as $id){
                    if((!is_int($id)&&!is_string($id))||!preg_match('/^[1-9][0-9]*$/D',(string)$id)||filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false)throw new \InvalidArgumentException('Geçersiz kaynak.');
                    $selected[]=(int)$id;
                }
                $selected=array_values(array_unique($selected));sort($selected,SORT_NUMERIC);
                $choices=$this->choices($tenant);
                if(array_diff($selected,array_map('intval',array_column($choices[$mode==='warehouse'?'warehouses':'stores'],'id'))))throw new HttpError(404,'Kaynak bulunamadı.');
                foreach($operations as $op)if(!is_string($op)||!isset(self::OPERATIONS[$op]))throw new \InvalidArgumentException('Geçersiz stok işlemi.');
                $ops=$mode==='warehouse'?array_values(array_unique($operations)):[];sort($ops,SORT_STRING);
                $after=['mode'=>$mode,'ids'=>$selected,'operations'=>$ops];
            }
            $before=$this->read($tenant,$user);
            if($before!==null&&$after!==null&&$before==$after)return;
            if($before===null&&$after===null)return;
            if($after===null)$this->db->execute('DELETE FROM staff_resource_scopes WHERE tenant_id=? AND user_id=?',[$tenant,$user]);
            else $this->db->execute('INSERT INTO staff_resource_scopes(tenant_id,user_id,scope_json) VALUES(?,?,?) ON DUPLICATE KEY UPDATE scope_json=VALUES(scope_json)',[$tenant,$user,json_encode($after,JSON_THROW_ON_ERROR)]);
            Audit::record($this->db,$actor,'staff.resource_scope','Personel #'.$user.' / '.json_encode($before,JSON_THROW_ON_ERROR).' → '.json_encode($after,JSON_THROW_ON_ERROR));
        });
    }

    public function apply(array $user): array
    {
        if($user['role']!=='staff')return $user;
        unset($user['resource_scope'],$user['resource_modules']);
        $tenant=Auth::tenant($user);$scope=$this->read($tenant,(int)$user['id']);
        if($scope===null)return $user;
        $user['resource_scope']=$scope;
        if($scope['mode']==='store'){
            $user['resource_modules']=array_values(array_unique(array_column(self::filter($this->registry->connections($tenant,'marketplace'),$scope['ids'],'id'),'module_id')));
        }
        return $user;
    }

    public static function route(array $user,string $route,bool $write): bool
    {
        $scope=$user['resource_scope']??null;
        if($scope===null||$route==='profile')return true;
        if($scope['mode']==='warehouse')return $route==='inventory'||($route==='warehouses'&&!$write);
        if($scope['mode']==='store'&&str_starts_with($route,'module-page:')){
            $parts=explode(':',$route);
            return count($parts)===3&&in_array($parts[1],$user['resource_modules']??[],true);
        }
        return false;
    }

    public static function filter(array $rows,array $ids,string $field='warehouse_id'): array
    {
        return array_values(array_filter($rows,static fn($row)=>isset($row[$field])&&in_array((int)$row[$field],$ids,true)));
    }

    public function enforceInventory(array $user,array $input): void
    {
        $scope=$user['resource_scope']??null;
        if($scope===null)return;
        $action=(string)($input['action']??'');$action=$action===''?'adjust':$action;
        if($scope['mode']!=='warehouse'||!in_array($action,$scope['operations'],true))throw new HttpError(403,'Stok işlemi yetkisi yok.');
        $warehouse=(int)($input['warehouse_id']??0);
        if($action==='release-timed'){
            $row=$this->db->one('SELECT warehouse_id FROM manual_reservations WHERE tenant_id=? AND id=?',[Auth::tenant($user),(int)($input['id']??0)]);
            $warehouse=(int)($row['warehouse_id']??0);
        }
        if(!in_array($warehouse,$scope['ids'],true)||($action==='transfer'&&!in_array((int)($input['to_id']??0),$scope['ids'],true)))throw new HttpError(403,'Depo yetkisi yok.');
    }
}
