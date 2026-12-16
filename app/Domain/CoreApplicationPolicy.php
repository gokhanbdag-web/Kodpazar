<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Config,Database,HttpError,Mode};

/** Server-side sector gate. Caller identity verification belongs to session 02. */
final class CoreApplicationPolicy
{
    public function __construct(private Database $db){}

    public function requireSector(int $app,int $binding,int $tenant,int $sector,int $appRevision,int $bindingRevision): void
    {
        $row=$this->db->one("SELECT b.id FROM hub_tenant_bindings b JOIN hub_applications a ON a.id=b.app_id JOIN tenants t ON t.id=b.tenant_id JOIN hub_binding_sectors bs ON bs.binding_id=b.id AND bs.app_id=b.app_id JOIN hub_application_sectors g ON g.app_id=b.app_id AND g.sector_id=bs.sector_id JOIN hub_sector_profiles s ON s.id=bs.sector_id WHERE a.id=? AND b.id=? AND b.tenant_id=? AND s.id=? AND a.revision=? AND b.revision=? AND a.status='active' AND b.status='active' AND t.active=1 AND bs.active=1 AND g.active=1 AND s.active=1",[$app,$binding,$tenant,$sector,$appRevision,$bindingRevision]);
        if(!$row)throw new HttpError(403,'Uygulama veya sektör yetkisi yok.');
        $config=Config::read()??[];
        $service=$this->db->one('SELECT binding_id FROM hub_service_tenants WHERE binding_id=?',[$binding]);
        if($service&&(!Mode::saas($config)||Mode::packages($config)||!$this->db->one('SELECT app_id FROM hub_auto_provisioning WHERE app_id=? AND active=1',[$app])))throw new HttpError(403,'Otomatik bağlantı yetkisi iptal edildi.');
        if(!$service&&!$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND role='owner' AND active=1 LIMIT 1",[$tenant]))throw new HttpError(403,'Etkin firma sahibi gerekli.');
        if(Mode::packages($config)&&!$this->db->one("SELECT s.tenant_id FROM subscriptions s JOIN plans p ON p.id=s.plan_id WHERE s.tenant_id=? AND s.status='active' AND p.active=1 AND (s.ends_at IS NULL OR s.ends_at>NOW())",[$tenant]))throw new HttpError(403,'Etkin abonelik gerekli.');
    }
}
