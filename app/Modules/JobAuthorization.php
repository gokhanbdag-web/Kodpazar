<?php
declare(strict_types=1);
namespace KodPazar\Modules;

use KodPazar\Core\{Database,HttpError,ModulePageScope,StaffModulePages,StaffResourceScope,Permissions};

final class JobAuthorization
{
    public function __construct(private Database $db,private Registry $registry) {}

    public function enforce(array $job,string $module,array $manifest,array $payload): void
    {
        $auth=$this->db->one('SELECT * FROM module_job_authorizations WHERE job_id=?',[$job['id']]);
        if(!$auth)return; // System jobs have no interactive principal.
        $tenant=(int)$job['tenant_id'];
        if((int)$auth['tenant_id']!==$tenant||$auth['module_id']!==$module||$auth['module_version']!==$manifest['version'])throw new HttpError(403,'Modül işlem yetkisi değişti.');
        $user=$this->db->one("SELECT id,tenant_id,role FROM account_identities WHERE tenant_id=? AND id=? AND active=1 AND role IN ('owner','staff')",[$tenant,$auth['actor_id']]);
        if(!$user)throw new HttpError(403,'İşlem kullanıcısı etkin değil.');
        $scope=null;
        if($user['role']==='staff'){
            $user=(new StaffResourceScope($this->db,$this->registry))->apply($user);
            $user['module_pages']=(new StaffModulePages($this->db,$this->registry))->grants($tenant,(int)$user['id']);
            $service=new ModulePageScope($this->db,$this->registry);
            $scope=$service->read($tenant,(int)$user['id'],$module);
            $user['module_page_restrictions']=$service->pageRestrictions($tenant,(int)$user['id']);
            if(!Permissions::allows($user,'module-page:'.$module.':'.$auth['page_id'],true))throw new HttpError(403,'Modül işlem yetkisi iptal edildi.');
            if(($user['resource_scope']['mode']??'')==='combined'&&$scope===null)throw new HttpError(403,'Açık işlem kapsamı gerekli.');
        }
        $resource=$user['resource_scope']??null;
        $page=(new Pages($this->db,$this->registry))->page($tenant,$module,$auth['page_id'],$scope,$resource===null?null:StaffResourceScope::stores($resource));
        $definitions=array_column($page['actions'],null,'operation');
        if(!isset($definitions[$job['operation']])||!in_array((int)$job['connection_id'],array_map('intval',array_column($page['connections'],'id')),true))throw new HttpError(403,'İşlem veya bağlantı yetkisi iptal edildi.');
        WarehouseActionScope::enforce($this->db,$tenant,$definitions[$job['operation']],$payload,$resource);
    }
}
