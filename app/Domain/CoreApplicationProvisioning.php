<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Config,Database,HttpError,Mode};

/** Internal trust boundary: only the verified backend principal of session 02 may invoke provisioning.
 * No route, desktop-supplied claims or authentication mechanism is exposed in session 01.
 */
final class CoreApplicationProvisioning
{
    public function __construct(private Database $db){}

    public function approve(array $actor,int $app,bool $active): void
    {
        $config=Config::read()??[];
        if(!Mode::saas($config)||Mode::packages($config))throw new HttpError(403,'Otomatik firma yalnız ücretsiz modelde.');
        $this->db->transaction(function()use($actor,$app,$active){
            $admin=(new CoreApplicationRegistry($this->db))->operator($actor);
            if(!$this->db->one("SELECT id FROM hub_applications WHERE id=? AND source_kind='sector_erp' AND status<>'revoked' FOR UPDATE",[$app]))throw new HttpError(403,'Uygulama yetkisi yok.');
            $this->db->execute('INSERT INTO hub_auto_provisioning(app_id,active) VALUES(?,?) ON DUPLICATE KEY UPDATE active=VALUES(active)',[$app,(int)$active]);
            $this->db->execute('UPDATE hub_applications SET revision=revision+1 WHERE id=?',[$app]);
            Audit::record($this->db,$admin,'core_app.auto_approval','app='.$app.'; active='.(int)$active);
        });
    }

    public function provision(array $verified,int $sector,string $company,string $request): int
    {
        $config=Config::read()??[];
        if(!Mode::saas($config)||Mode::packages($config))throw new HttpError(403,'Otomatik firma yalnız ücretsiz modelde.');
        $app=$verified['app_id']??null;$external=$verified['external_tenant_id']??null;$subject=$verified['subject']??null;
        if(!is_int($app)||$app<1||($verified['role']??null)!=='owner'||($verified['active']??null)!==true)throw new HttpError(403,'Doğrulanmış etkin işletme sahibi gerekli.');
        foreach([$external,$subject,$request] as $key)if(!is_string($key)||!preg_match('/^[a-zA-Z0-9._:-]{1,190}$/D',$key))throw new HttpError(422,'Geçersiz bağlantı kimliği.');
        $company=trim($company);
        if(!preg_match('/^.{1,180}$/usD',$company)||preg_match('/[\x00-\x1f\x7f]/',$company))throw new HttpError(422,'Geçersiz firma adı.');
        $digest=hash('sha256',json_encode(['automatic',$app,$external,$subject,$sector,$company],JSON_THROW_ON_ERROR));
        return $this->db->transaction(function()use($app,$external,$subject,$sector,$company,$request,$digest){
            BillingGuard::lock($this->db);
            if(!(new Registration($this->db))->enabled()||!$this->db->one("SELECT a.id FROM hub_applications a JOIN hub_auto_provisioning p ON p.app_id=a.id WHERE a.id=? AND a.source_kind='sector_erp' AND a.status='active' AND p.active=1 FOR UPDATE",[$app])||!$this->db->one('SELECT g.app_id FROM hub_application_sectors g JOIN hub_sector_profiles s ON s.id=g.sector_id WHERE g.app_id=? AND g.sector_id=? AND g.active=1 AND s.active=1 FOR UPDATE',[$app,$sector]))throw new HttpError(403,'Otomatik bağlantı yetkisi yok.');
            $prior=$this->db->one('SELECT *,expires_at>NOW() valid FROM hub_provisioning_requests WHERE app_id=? AND request_key=? FOR UPDATE',[$app,$request]);
            if($prior&&(!hash_equals($prior['payload_sha256'],$digest)||!$prior['valid']||$prior['status']!=='complete'))throw new HttpError(409,'Bağlantı isteği çakışıyor veya süresi doldu.');
            $old=$this->db->one('SELECT b.id,b.tenant_id,b.status,t.active,m.binding_id service_binding,m.owner_subject_sha256 FROM hub_tenant_bindings b JOIN tenants t ON t.id=b.tenant_id LEFT JOIN hub_service_tenants m ON m.binding_id=b.id WHERE b.app_id=? AND b.external_tenant_id=? FOR UPDATE',[$app,$external]);
            if($old&&($old['status']!=='active'||!$old['active']||$old['service_binding']===null||!hash_equals($old['owner_subject_sha256'],hash('sha256',$subject))))throw new HttpError(409,'Mevcut bağlantı otomatik olarak devralınamaz.');
            if($old){
                $id=(int)$old['id'];
                if(!$this->db->one('SELECT binding_id FROM hub_binding_sectors WHERE binding_id=? AND sector_id=? AND active=1 FOR UPDATE',[$id,$sector]))throw new HttpError(403,'Ek sektör için açık onay gerekli.');
                if($prior){if((int)$prior['binding_id']!==$id)throw new HttpError(409,'Önceki bağlantı geçersiz.');return $id;}
            }else{
                if($prior)throw new HttpError(409,'Önceki bağlantı geçersiz.');
                BillingGuard::rate($this->db,'core-app-registration|'.$app,hash('sha256',$subject),5);
                $this->db->execute('INSERT INTO tenants(name) VALUES(?)',[$company]);$tenant=$this->db->id();
                $this->db->execute("INSERT INTO hub_tenant_bindings(app_id,external_tenant_id,tenant_id,status) VALUES(?,?,?,'active')",[$app,$external,$tenant]);$id=$this->db->id();
                $this->db->execute('INSERT INTO hub_binding_sectors(app_id,binding_id,sector_id,active) VALUES(?,?,?,1)',[$app,$id,$sector]);
                $this->db->execute('INSERT INTO hub_service_tenants(binding_id,tenant_id,owner_subject_sha256) VALUES(?,?,?)',[$id,$tenant,hash('sha256',$subject)]);
            }
            $this->db->execute("INSERT INTO hub_provisioning_requests(app_id,request_key,payload_sha256,binding_id,status,expires_at) VALUES(?,?,?,?,'complete',DATE_ADD(NOW(),INTERVAL 1 DAY))",[$app,$request,$digest,$id]);
            Audit::record($this->db,['id'=>null,'tenant_id'=>null],'core_app.auto_bind','app='.$app.'; binding='.$id.'; sector='.$sector.'; request='.hash('sha256',$request));
            return $id;
        });
    }
}
