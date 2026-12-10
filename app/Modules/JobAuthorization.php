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
        if(!$auth){
            if(!Actions::systemOperation($job['operation']))throw new HttpError(403,'Eski etkileşimli işlem için yeni onay gerekli.');
            if(isset(\KodPazar\Domain\DocumentExchange::TYPES[$job['operation']])||in_array($job['operation'],['shipping_quote','answer_question'],true))throw new HttpError(403,'Etkileşimli işlem için güncel kullanıcı yetkisi gerekli.');
            return; // Reserved system operations are not delegated custom actions.
        }
        $grant=$this->db->one('SELECT actor_revision FROM module_job_grants WHERE job_id=?',[$job['id']]);
        if(!$grant||(string)$grant['actor_revision']!==(new \KodPazar\Core\ModuleActorRevision($this->db))->current((int)$auth['actor_id']))throw new HttpError(403,'İşlem yetki sürümü değişti; yeni işlem oluşturun.');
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
        if($auth['page_id']==='@integration'){
            if($user['role']!=='owner')throw new HttpError(403,'Firma yönetici yetkisi gerekli.');
            $definition=null;
            if(in_array($job['operation'],['test_connection','shipping_quote','answer_question'],true)||in_array($job['operation'],ImportPagination::OPERATIONS,true)||isset(\KodPazar\Domain\DocumentExchange::TYPES[$job['operation']]))$definition=['fields'=>[]];
            else foreach($manifest['actions']??[] as $action)if($action['operation']===$job['operation'])$definition=$action;
            $connections=array_filter($this->registry->connections($tenant),static fn($c)=>$c['module_id']===$module&&in_array($job['operation'],$c['capabilities'],true));
            if($definition===null||!in_array((int)$job['connection_id'],array_map('intval',array_column($connections,'id')),true))throw new HttpError(403,'İşlem veya bağlantı yetkisi iptal edildi.');
            WarehouseActionScope::enforce($this->db,$tenant,$definition,$payload,null);
            return;
        }
        $page=(new Pages($this->db,$this->registry))->page($tenant,$module,$auth['page_id'],$scope,$resource===null?null:StaffResourceScope::stores($resource));
        $definitions=array_column($page['actions'],null,'operation');
        if(!isset($definitions[$job['operation']])||!in_array((int)$job['connection_id'],array_map('intval',array_column($page['connections'],'id')),true))throw new HttpError(403,'İşlem veya bağlantı yetkisi iptal edildi.');
        WarehouseActionScope::enforce($this->db,$tenant,$definitions[$job['operation']],$payload,$resource);
    }
}
