<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class PersonnelLimits
{
    public const DEFAULT_MAXIMUM=50;
    public function __construct(private Database $db) {}

    public function maximum(int $tenant): int
    {
        return (int)($this->db->one('SELECT maximum FROM tenant_staff_limits WHERE tenant_id=?',[$tenant])['maximum']??self::DEFAULT_MAXIMUM);
    }

    public function enforce(int $tenant): void
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Personnel quota requires transaction.');
        if(!$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE',[$tenant]))throw new HttpError(403,'Firma etkin değil.');
        if(Mode::saas(Config::read()??[])){
            $count=(int)$this->db->one("SELECT COUNT(*) n FROM account_identities WHERE tenant_id=? AND role='staff'",[$tenant])['n'];
            if($count >= $this->maximum($tenant))throw new HttpError(403,'Firma personel limiti doldu.');
        }
        (new PlanLimits($this->db))->enforce($tenant,'staff');
    }

    public function save(array $actor,int $tenant,string $value): void
    {
        Auth::requireRole($actor,['platform_admin']);
        if(!Mode::saas(Config::read()??[]))throw new HttpError(404,'Sayfa bulunamadı.');
        if(!preg_match('/^(0|[1-9][0-9]{0,3}|10000)$/D',$value))throw new \InvalidArgumentException('0–10000 arasında personel limiti girin.');
        $this->db->transaction(function()use($actor,$tenant,$value){
            if(!$this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]))throw new HttpError(404,'Firma bulunamadı.');
            $this->db->execute('INSERT INTO tenant_staff_limits(tenant_id,maximum) VALUES(?,?) ON DUPLICATE KEY UPDATE maximum=VALUES(maximum)',[$tenant,(int)$value]);
            Audit::record($this->db,$actor,'platform.personnel_limit','Tenant #'.$tenant.' maximum '.$value);
        });
    }
}
