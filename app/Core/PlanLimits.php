<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class PlanLimits
{
    public const LABELS=['staff'=>'Personel','warehouses'=>'Depo','variants'=>'Varyasyon','api_tokens'=>'Etkin API anahtarı'];
    private const COUNTS=[
        'staff'=>"SELECT COUNT(*) n FROM account_identities WHERE tenant_id=? AND role='staff'",
        'warehouses'=>'SELECT COUNT(*) n FROM warehouses WHERE tenant_id=?',
        'variants'=>'SELECT COUNT(*) n FROM variants WHERE tenant_id=?',
        'api_tokens'=>'SELECT COUNT(*) n FROM api_tokens WHERE tenant_id=? AND revoked_at IS NULL',
    ];

    public function __construct(private Database $db) {}

    public function enforce(int $tenant,string $resource): void
    {
        $config=Config::read();
        if(!$config||!Mode::packages($config))return;
        if(!$this->db->pdo->inTransaction()||!isset(self::COUNTS[$resource]))throw new \LogicException('Resource check requires transaction.');
        $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
        $plan=$this->db->one("SELECT p.id FROM plans p JOIN subscriptions s ON s.plan_id=p.id WHERE s.tenant_id=? AND p.active=1 AND s.status IN ('active','trial') AND (s.ends_at IS NULL OR s.ends_at>NOW())",[$tenant]);
        if(!$plan)throw new HttpError(403,'Aktif abonelik gerekli.');
        $limit=$this->db->one('SELECT maximum FROM plan_resource_limits WHERE plan_id=? AND resource=?',[$plan['id'],$resource]);
        if($limit&&(int)$this->db->one(self::COUNTS[$resource],[$tenant])['n']>=(int)$limit['maximum'])throw new HttpError(403,self::LABELS[$resource].' limiti doldu.');
    }

    public function save(int $plan,array $input): void
    {
        $this->db->transaction(function()use($plan,$input){
            if(!$this->db->one('SELECT id FROM plans WHERE id=? FOR UPDATE',[$plan]))throw new HttpError(404,'Paket bulunamadı.');
            foreach(self::LABELS as $resource=>$label){
                $value=trim((string)($input[$resource]??''));
                if($value===''){$this->db->execute('DELETE FROM plan_resource_limits WHERE plan_id=? AND resource=?',[$plan,$resource]);continue;}
                if(!ctype_digit($value)||strlen($value)>9)throw new \InvalidArgumentException('Geçersiz limit: '.$label);
                $this->db->execute('INSERT INTO plan_resource_limits(plan_id,resource,maximum) VALUES(?,?,?) ON DUPLICATE KEY UPDATE maximum=VALUES(maximum)',[$plan,$resource,(int)$value]);
            }
        });
    }
}
