<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Config,Database,HttpError,Mode};

/** Explicit operator-authorized binding of an existing owner. No public route. */
final class CoreApplicationBindings
{
    public function __construct(private Database $db){}

    public function bind(array $operator,int $app,int $sector,string $external,int $owner,string $request): int
    {
        if(!preg_match('/^[a-zA-Z0-9._:-]{1,190}$/D',$external)||!preg_match('/^[a-zA-Z0-9._:-]{1,190}$/D',$request))throw new HttpError(422,'Geçersiz bağlantı kimliği.');
        $digest=hash('sha256',json_encode([$app,$sector,$external,$owner],JSON_THROW_ON_ERROR));
        return $this->db->transaction(function()use($operator,$app,$sector,$external,$owner,$request,$digest){
            $admin=(new CoreApplicationRegistry($this->db))->operator($operator);
            if(!$this->db->one("SELECT id FROM hub_applications WHERE id=? AND status='active' FOR UPDATE",[$app])||!$this->db->one('SELECT g.app_id FROM hub_application_sectors g JOIN hub_sector_profiles s ON s.id=g.sector_id WHERE g.app_id=? AND g.sector_id=? AND g.active=1 AND s.active=1 FOR UPDATE',[$app,$sector]))throw new HttpError(403,'Uygulama sektörü yetkili değil.');
            $identity=$this->db->one("SELECT u.tenant_id FROM account_identities u JOIN tenants t ON t.id=u.tenant_id WHERE u.id=? AND u.role='owner' AND u.active=1 AND t.active=1 FOR UPDATE",[$owner]);
            if(!$identity)throw new HttpError(403,'Etkin firma sahibi gerekli.');
            $tenant=(int)$identity['tenant_id'];$config=Config::read()??[];
            if(!Mode::saas($config)&&$tenant!==(int)$admin['tenant_id'])throw new HttpError(403,'Kişisel firma sınırı.');
            if(Mode::packages($config)&&!$this->db->one("SELECT s.tenant_id FROM subscriptions s JOIN plans p ON p.id=s.plan_id WHERE s.tenant_id=? AND s.status='active' AND p.active=1 AND (s.ends_at IS NULL OR s.ends_at>NOW()) FOR UPDATE",[$tenant]))throw new HttpError(403,'Etkin ücretli abonelik gerekli.');
            $prior=$this->db->one('SELECT *,expires_at>NOW() valid FROM hub_provisioning_requests WHERE app_id=? AND request_key=? FOR UPDATE',[$app,$request]);
            if($prior&&(!hash_equals($prior['payload_sha256'],$digest)||!$prior['valid']||$prior['status']!=='complete'))throw new HttpError(409,'Bağlantı isteği çakışıyor veya süresi doldu.');
            $old=$this->db->one('SELECT id,tenant_id,status FROM hub_tenant_bindings WHERE app_id=? AND external_tenant_id=? FOR UPDATE',[$app,$external]);
            if($old&&((int)$old['tenant_id']!==$tenant||$old['status']!=='active'))throw new HttpError(409,'Firma bağlantısı değiştirilemez.');
            if($prior&&(!$old||(int)$prior['binding_id']!==(int)$old['id']||!$this->db->one('SELECT binding_id FROM hub_binding_sectors WHERE binding_id=? AND sector_id=? AND active=1',[$old['id'],$sector])))throw new HttpError(409,'Önceki yetki artık geçerli değil.');
            if($prior)return (int)$old['id'];
            if(!$old){
                $this->db->execute("INSERT INTO hub_tenant_bindings(app_id,external_tenant_id,tenant_id,status) VALUES(?,?,?,'active')",[$app,$external,$tenant]);$id=$this->db->id();
            }else $id=(int)$old['id'];
            $this->db->execute('INSERT INTO hub_binding_sectors(app_id,binding_id,sector_id,active) VALUES(?,?,?,1) ON DUPLICATE KEY UPDATE active=1,revision=revision+1',[$app,$id,$sector]);
            $this->db->execute("INSERT INTO hub_provisioning_requests(app_id,request_key,payload_sha256,binding_id,status,expires_at) VALUES(?,?,?,?,'complete',DATE_ADD(NOW(),INTERVAL 1 DAY))",[$app,$request,$digest,$id]);
            Audit::record($this->db,$admin,'core_app.bind','app='.$app.'; binding='.$id.'; sector='.$sector.'; request='.hash('sha256',$request));
            return $id;
        });
    }

    public function suspend(array $operator,int $app,int $binding,int $revision): void
    {
        $this->db->transaction(function()use($operator,$app,$binding,$revision){
            $admin=(new CoreApplicationRegistry($this->db))->operator($operator);
            $row=$this->db->one('SELECT tenant_id FROM hub_tenant_bindings WHERE app_id=? AND id=? FOR UPDATE',[$app,$binding]);
            if(!$row||($admin['tenant_id']!==null&&(int)$admin['tenant_id']!==(int)$row['tenant_id']))throw new HttpError(403,'Firma bağlantısı yetkili değil.');
            if($this->db->execute("UPDATE hub_tenant_bindings SET status='suspended',revision=revision+1 WHERE app_id=? AND id=? AND revision=? AND status='active'",[$app,$binding,$revision])->rowCount()!==1)throw new HttpError(409,'Bağlantı sürümü geçersiz.');
            Audit::record($this->db,$admin,'core_app.suspend','app='.$app.'; binding='.$binding);
        });
    }
}
