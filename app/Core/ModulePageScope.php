<?php
declare(strict_types=1);
namespace KodPazar\Core;

use KodPazar\Modules\Registry;

final class ModulePageScope
{
    public function __construct(private Database $db,private Registry $registry) {}

    public function read(int $tenant,int $user,string $module): ?array
    {
        $row=$this->db->one('SELECT scope_json FROM staff_module_page_scopes WHERE tenant_id=? AND user_id=? AND module_id=?',[$tenant,$user,$module]);
        return $row?json_decode($row['scope_json'],true,512,JSON_THROW_ON_ERROR):null;
    }

    public function pageRestrictions(int $tenant,int $user): array
    {
        $result=[];
        foreach($this->db->all('SELECT module_id,scope_json FROM staff_module_page_scopes WHERE tenant_id=? AND user_id=?',[$tenant,$user]) as $row){
            $scope=json_decode($row['scope_json'],true,512,JSON_THROW_ON_ERROR);
            if(isset($scope['pages']))$result[$row['module_id']]=$scope['pages'];
        }
        return $result;
    }

    public static function permitsPage(?array $scope,string $page): bool
    {
        return !isset($scope['pages'])||in_array($page,$scope['pages'],true);
    }

    public function choices(int $tenant,array $module): array
    {
        $manifest=json_decode($module['manifest'],true,512,JSON_THROW_ON_ERROR);
        $operations=[];
        foreach($manifest['pages']??[] as $page)foreach($page['actions']??[] as $operation)$operations[$operation]=true;
        return [
            'pages'=>$manifest['pages']??[],
            'connections'=>array_values(array_filter($this->registry->connections($tenant),static fn($c)=>$c['module_id']===$module['id'])),
            'actions'=>array_values(array_filter($manifest['actions']??[],static fn($a)=>isset($operations[$a['operation']]))),
        ];
    }

    public function save(array $actor,int $user,string $module,bool $restricted,array $connections,array $operations,?array $pages=null): void
    {
        Auth::requireRole($actor,['owner']);$tenant=Auth::tenant($actor);
        if(count($connections)>200||count($operations)>\KodPazar\Modules\Actions::MAX_ACTIONS||count($pages??[])>\KodPazar\Modules\Pages::MAX_PAGES)throw new \InvalidArgumentException('Yetki kapsamı çok geniş.');
        $this->db->transaction(function()use($actor,$tenant,$user,$module,$restricted,$connections,$operations,$pages){
            if(!(new ModuleActorRevision($this->db))->lock($tenant,(int)$actor['id'])['active']||!$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND role='owner'",[$tenant,$actor['id']]))throw new HttpError(403,'Firma yönetici yetkisi gerekli.');
            if(!$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND role='staff' FOR UPDATE",[$tenant,$user]))throw new HttpError(404,'Personel bulunamadı.');
            $grant=$this->db->one('SELECT can_execute FROM staff_module_pages WHERE tenant_id=? AND user_id=? AND module_id=? FOR UPDATE',[$tenant,$user,$module]);
            if(!$grant)throw new HttpError(409,'Önce modül sayfası yetkisi verin.');
            $m=$this->registry->require($tenant,$module);$choices=$this->choices($tenant,$m);
            if(!in_array($module,array_column((new StaffModulePages($this->db,$this->registry))->eligible($tenant),'id'),true))throw new HttpError(404,'Modül sayfası bulunamadı.');
            $before=$this->read($tenant,$user,$module);
            $after=null;
            if($restricted){
                $ids=[];
                foreach($connections as $id){
                    if(!is_int($id)&&(!is_string($id)||!ctype_digit($id)))throw new \InvalidArgumentException('Geçersiz bağlantı.');
                    $ids[]=(int)$id;
                }
                $ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);
                if(array_diff($ids,array_map('intval',array_column($choices['connections'],'id'))))throw new HttpError(404,'Bağlantı bulunamadı.');
                foreach($operations as $op)if(!is_string($op)||!in_array($op,array_column($choices['actions'],'operation'),true))throw new HttpError(404,'İşlem bulunamadı.');
                $ops=array_values(array_unique($operations));sort($ops,SORT_STRING);
                $after=['connections'=>$ids,'operations'=>$ops];
                if($pages!==null){
                    foreach($pages as $page)if(!is_string($page)||!in_array($page,array_column($choices['pages'],'id'),true))throw new HttpError(404,'Modül sayfası bulunamadı.');
                    $selected=array_values(array_unique($pages));sort($selected,SORT_STRING);
                    $after['pages']=$selected;
                }
            }
            if($before===$after)return;
            if($after===null)$this->db->execute('DELETE FROM staff_module_page_scopes WHERE tenant_id=? AND user_id=? AND module_id=?',[$tenant,$user,$module]);
            else $this->db->execute('INSERT INTO staff_module_page_scopes(tenant_id,user_id,module_id,scope_json) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE scope_json=VALUES(scope_json)',[$tenant,$user,$module,json_encode($after,JSON_THROW_ON_ERROR)]);
            (new ModuleActorRevision($this->db))->bump($tenant,$user);
            Audit::record($this->db,$actor,'staff.module_page_scope','Personel #'.$user.' / '.$module.' / '.($restricted?'Seçili kapsam':'Tüm bağlantı ve işlemler'));
        });
    }
}
