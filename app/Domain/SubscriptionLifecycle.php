<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class SubscriptionLifecycle
{
    public function __construct(private Database $db) {}

    public function locked(int $tenant): array
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Subscription lock requires transaction.');
        if(!$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE',[$tenant]))throw new HttpError(404,'Etkin firma bulunamadı.');
        $this->db->execute('INSERT IGNORE INTO subscription_policies(tenant_id) VALUES(?)',[$tenant]);
        return $this->db->one('SELECT * FROM subscription_policies WHERE tenant_id=? FOR UPDATE',[$tenant]);
    }

    public function current(int $tenant): ?array
    {
        return $this->db->one("SELECT s.*,p.active plan_active,NOW() stamp FROM subscriptions s JOIN plans p ON p.id=s.plan_id WHERE s.tenant_id=?".($this->db->pdo->inTransaction()?' FOR UPDATE':''),[$tenant]);
    }

    public function period(int $tenant,string $at): ?array
    {
        return $this->db->one('SELECT * FROM subscription_periods WHERE tenant_id=? AND starts_at<=? AND ends_at>? ORDER BY starts_at DESC,id DESC LIMIT 1',[$tenant,$at,$at]);
    }

    public function future(int $tenant,string $at): ?array
    {
        return $this->db->one('SELECT * FROM subscription_periods WHERE tenant_id=? AND starts_at>? ORDER BY starts_at,id LIMIT 1',[$tenant,$at]);
    }

    public function history(int $tenant,?int $payment,?int $from,?int $to,string $kind,?string $amount,string $effective): void
    {
        $this->db->execute('INSERT INTO subscription_change_history(tenant_id,payment_id,from_plan_id,to_plan_id,kind,amount,effective_at) VALUES(?,?,?,?,?,?,?)',[$tenant,$payment,$from,$to,$kind,$amount,$effective]);
    }

    // Apply only a prepaid future change whose boundary matches the currently persisted entitlement.
    public function syncLocked(int $tenant,array $policy): void
    {
        $sub=$this->current($tenant);
        if(!$sub||!in_array($sub['status'],['active','trial'],true)||$sub['ends_at']===null||$sub['ends_at']>$sub['stamp'])return;
        if($policy['cancel_at_end']){
            $this->db->execute("UPDATE subscriptions SET status='cancelled' WHERE tenant_id=?",[$tenant]);
            $this->history($tenant,null,(int)$sub['plan_id'],null,'cancel_effective',null,$sub['ends_at']);
            return;
        }
        if($policy['next_plan_id']===null)return;
        $next=$this->db->one('SELECT * FROM subscription_periods WHERE tenant_id=? AND plan_id=? AND starts_at=? FOR UPDATE',[$tenant,$policy['next_plan_id'],$sub['ends_at']]);
        if(!$next)return;
        if(!$this->db->one('SELECT id FROM plans WHERE id=? AND active=1 FOR SHARE',[$next['plan_id']]))return;
        $this->db->execute("UPDATE subscriptions SET plan_id=?,status='active',ends_at=? WHERE tenant_id=?",[$next['plan_id'],$next['ends_at'],$tenant]);
        $this->db->execute('UPDATE subscription_policies SET next_plan_id=NULL,next_months=NULL WHERE tenant_id=?',[$tenant]);
        $this->history($tenant,null,(int)$sub['plan_id'],(int)$next['plan_id'],'downgrade_effective',null,$next['starts_at']);
        (new SyncQueue($this->db))->resyncTenant($tenant);
    }

    public function sync(int $tenant): void
    {
        BillingGuard::paidMode();
        if(!$this->db->one("SELECT s.tenant_id FROM subscriptions s JOIN subscription_policies p ON p.tenant_id=s.tenant_id JOIN tenants t ON t.id=s.tenant_id AND t.active=1 WHERE s.tenant_id=? AND s.status IN ('active','trial') AND s.ends_at<=NOW() AND (p.cancel_at_end=1 OR p.next_plan_id IS NOT NULL)",[$tenant]))return;
        $this->db->transaction(function()use($tenant){BillingGuard::lock($this->db);$this->syncLocked($tenant,$this->locked($tenant));});
    }

    public function tick(): void
    {
        BillingGuard::paidMode();
        foreach($this->db->all("SELECT s.tenant_id FROM subscriptions s JOIN subscription_policies p ON p.tenant_id=s.tenant_id JOIN tenants t ON t.id=s.tenant_id AND t.active=1 WHERE s.status IN ('active','trial') AND s.ends_at<=NOW() AND (p.cancel_at_end=1 OR EXISTS(SELECT 1 FROM subscription_periods n WHERE n.tenant_id=s.tenant_id AND n.plan_id=p.next_plan_id AND n.starts_at=s.ends_at)) ORDER BY s.tenant_id LIMIT 200") as $row)$this->sync((int)$row['tenant_id']);
    }

    public function access(int $tenant): string
    {
        $this->sync($tenant);return $this->accessCurrent($tenant);
    }

    // Call after sync when a request already holds its tenant lock. Do not acquire
    // the global billing lock while a tenant lock is held.
    public function accessCurrent(int $tenant): string
    {
        BillingGuard::paidMode();
        $sub=$this->current($tenant);
        if(!$sub||!$sub['plan_active']||!in_array($sub['status'],['active','trial'],true))return 'blocked';
        if($sub['ends_at']===null||$sub['ends_at']>$sub['stamp'])return 'active';
        $p=$this->db->one('SELECT grace_days,cancel_at_end FROM subscription_policies WHERE tenant_id=?',[$tenant]);
        $days=(int)($p['grace_days']??7);
        $grace=(new \DateTimeImmutable($sub['ends_at']))->modify('+'.$days.' days')->format('Y-m-d H:i:s');
        return empty($p['cancel_at_end'])&&$grace>$sub['stamp']?'grace':'blocked';
    }

    public function policy(int $tenant): array
    {
        $access=$this->access($tenant);
        return ($this->db->one('SELECT * FROM subscription_policies WHERE tenant_id=?',[$tenant])??['grace_days'=>7,'cancel_at_end'=>0,'next_plan_id'=>null,'next_months'=>null])+['access'=>$access];
    }

    public function noPending(int $tenant): void
    {
        $this->db->execute("UPDATE subscription_payments b JOIN subscription_payment_quotes q ON q.payment_id=b.id SET b.status='cancelled' WHERE b.tenant_id=? AND b.status='pending' AND q.expires_at<=NOW()",[$tenant]);
        if($this->db->one("SELECT id FROM subscription_payments WHERE tenant_id=? AND status='pending' FOR UPDATE",[$tenant]))throw new HttpError(409,'Bekleyen ödeme talebini önce sonuçlandırın.');
    }

    public function scheduleDowngrade(int $tenant,int $plan,int $months): void
    {
        BillingGuard::paidMode();
        $this->db->transaction(function()use($tenant,$plan,$months){
            BillingGuard::lock($this->db);$policy=$this->locked($tenant);$this->syncLocked($tenant,$policy);$policy=$this->locked($tenant);
            $sub=$this->current($tenant);$this->noPending($tenant);
            if(!$sub||$sub['status']!=='active'||$sub['ends_at']===null||$sub['ends_at']<=$sub['stamp']||!$sub['plan_active']||$policy['cancel_at_end'])throw new HttpError(409,'Aktif süreli abonelik gerekli.');
            if($this->db->one('SELECT id FROM subscription_periods WHERE tenant_id=? AND starts_at>=? AND plan_id<>? LIMIT 1',[$tenant,$sub['ends_at'],$sub['plan_id']]))throw new HttpError(409,'Ödenmiş gelecek paket değiştirilemez.');
            $period=$this->period($tenant,$sub['stamp']);
            $oldMonths=(int)($period['months']??1);
            $oldPrice=Money::minor($period['list_price']??(new PlanTerms($this->db))->quote((int)$sub['plan_id'],$oldMonths));
            $newPrice=Money::minor((new PlanTerms($this->db))->quote($plan,$months));
            if($plan===(int)$sub['plan_id']||$newPrice<1||$newPrice*$oldMonths>=$oldPrice*$months)throw new HttpError(422,'Daha düşük aylık eşdeğer fiyatlı başka bir paket seçin.');
            if((int)($policy['next_plan_id']??0)===$plan&&(int)$policy['next_months']===$months)return;
            $this->db->execute('UPDATE subscription_policies SET next_plan_id=?,next_months=? WHERE tenant_id=?',[$plan,$months,$tenant]);
            $this->history($tenant,null,(int)$sub['plan_id'],$plan,'downgrade_scheduled',null,$sub['ends_at']);
        });
    }

    public function cancellation(int $tenant,bool $cancel): void
    {
        BillingGuard::paidMode();
        $this->db->transaction(function()use($tenant,$cancel){
            BillingGuard::lock($this->db);$p=$this->locked($tenant);$this->syncLocked($tenant,$p);$p=$this->locked($tenant);$sub=$this->current($tenant);
            if(!$sub||$sub['status']==='suspended')throw new HttpError(409,'Abonelik işlemi kullanılamıyor.');
            $this->noPending($tenant);
            if((bool)$p['cancel_at_end']===$cancel)return;
            if($cancel&&($sub['ends_at']===null||$sub['status']!=='active'||$sub['ends_at']<=$sub['stamp']))throw new HttpError(409,'Aktif süreli abonelik gerekli.');
            if($cancel&&$this->db->one('SELECT id FROM subscription_periods WHERE tenant_id=? AND starts_at>=? AND plan_id<>? LIMIT 1',[$tenant,$sub['ends_at'],$sub['plan_id']]))throw new HttpError(409,'Ödenmiş gelecek paket için önce destek mutabakatı gerekli.');
            $this->db->execute('UPDATE subscription_policies SET cancel_at_end=?,next_plan_id=IF(?,NULL,next_plan_id),next_months=IF(?,NULL,next_months) WHERE tenant_id=?',[(int)$cancel,(int)$cancel,(int)$cancel,$tenant]);
            $this->history($tenant,null,(int)$sub['plan_id'],null,$cancel?'cancel_scheduled':'cancel_revoked',null,$sub['ends_at']??$sub['stamp']);
        });
    }

    public function clearDowngrade(int $tenant): void
    {
        BillingGuard::paidMode();
        $this->db->transaction(function()use($tenant){
            BillingGuard::lock($this->db);$p=$this->locked($tenant);$this->syncLocked($tenant,$p);$p=$this->locked($tenant);$sub=$this->current($tenant);
            $this->noPending($tenant);if(!$sub||$p['next_plan_id']===null)return;
            if($this->db->one('SELECT id FROM subscription_periods WHERE tenant_id=? AND plan_id=? AND starts_at>=? LIMIT 1',[$tenant,$p['next_plan_id'],$sub['ends_at']??$sub['stamp']]))throw new HttpError(409,'Ödenmiş gelecek paket için destek mutabakatı gerekli.');
            $this->db->execute('UPDATE subscription_policies SET next_plan_id=NULL,next_months=NULL WHERE tenant_id=?',[$tenant]);
            $this->history($tenant,null,(int)$sub['plan_id'],null,'downgrade_revoked',null,$sub['stamp']);
        });
    }

    public function platformPolicy(int $tenant,int $days,string $action): void
    {
        BillingGuard::paidMode();
        if($days<0||$days>30||!in_array($action,['policy','suspend','restore'],true))throw new HttpError(422,'Geçersiz abonelik politikası.');
        $this->db->transaction(function()use($tenant,$days,$action){
            BillingGuard::lock($this->db);$this->locked($tenant);$sub=$this->current($tenant);
            if(!$sub)throw new HttpError(404,'Abonelik bulunamadı.');
            $this->db->execute('UPDATE subscription_policies SET grace_days=? WHERE tenant_id=?',[$days,$tenant]);
            if($action==='suspend'&&in_array($sub['status'],['active','trial'],true)){
                $this->db->execute('UPDATE subscription_policies SET suspended_status=? WHERE tenant_id=?',[$sub['status'],$tenant]);
                $this->db->execute("UPDATE subscriptions SET status='suspended' WHERE tenant_id=?",[$tenant]);
            }elseif($action==='restore'){
                if($sub['status']!=='suspended')throw new HttpError(409,'Askıda abonelik bulunamadı.');
                $prior=$this->db->one('SELECT suspended_status FROM subscription_policies WHERE tenant_id=?',[$tenant])['suspended_status'];
                if(!in_array($prior,['active','trial'],true))throw new HttpError(409,'Önceki abonelik durumu için destek mutabakatı gerekli.');
                $this->db->execute("UPDATE subscriptions SET status=? WHERE tenant_id=?",[$prior,$tenant]);
                $this->db->execute('UPDATE subscription_policies SET suspended_status=NULL WHERE tenant_id=?',[$tenant]);
                (new SyncQueue($this->db))->resyncTenant($tenant);
            }
            $this->history($tenant,null,(int)$sub['plan_id'],(int)$sub['plan_id'],'platform_'.$action,null,$sub['stamp']);
        });
    }

    /** Integer daily proration, half-up, on the actual paid current cycle; no float money. */
    public static function prorate(int $difference,string $start,string $end,string $at): int
    {
        $zone=new \DateTimeZone('Europe/Istanbul');
        $first=new \DateTimeImmutable(substr($start,0,10),$zone);$last=new \DateTimeImmutable(substr($end,0,10),$zone);$today=new \DateTimeImmutable(substr($at,0,10),$zone);
        $total=(int)$first->diff($last)->format('%r%a');$remaining=(int)$today->diff($last)->format('%r%a');
        if($difference<1||$total<1||$total>366||$remaining<0||$remaining>$total||$at<$start||$at>=$end)throw new HttpError(409,'Oransal ücret hesaplanamadı.');
        return max(1,intdiv($difference*max(1,$remaining)+intdiv($total,2),$total));
    }
}
