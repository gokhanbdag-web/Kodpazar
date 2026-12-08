<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class SubscriptionBilling
{
    public function __construct(private Database $db) {}

    public function request(int $tenant,int $plan,string $code='',int $months=1): int
    {
        BillingGuard::paidMode();
        return $this->db->transaction(function()use($tenant,$plan,$code,$months){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $price=(new PlanTerms($this->db))->quote($plan,$months);
            $existing=$this->db->one("SELECT id FROM subscription_payments WHERE tenant_id=? AND status='pending'",[$tenant]);
            if($existing)throw new HttpError(409,'Bekleyen ödeme talebiniz bulunmaktadır.');
            $coupon=trim($code)!==''?(new Coupons($this->db))->reserve($code,$tenant,$price):null;
            $this->db->execute('INSERT INTO subscription_payments(tenant_id,plan_id,amount) VALUES(?,?,?)',[$tenant,$plan,$coupon['amount']??$price]);
            $id=$this->db->id();
            $this->db->execute('INSERT INTO payment_terms(payment_id,months,quoted_price) VALUES(?,?,?)',[$id,$months,$price]);
            if($coupon)$this->db->execute('INSERT INTO coupon_redemptions(payment_id,coupon_id,tenant_id,original_amount,discount_amount) VALUES(?,?,?,?,?)',[$id,$coupon['id'],$tenant,$coupon['original'],$coupon['discount']]);
            return $id;
        });
    }

    // Only platform staff may call this after independently verifying receipt of funds.
    public function confirm(int $id,string $reference): void
    {
        BillingGuard::paidMode();
        $reference=trim($reference);
        if($reference===''||strlen($reference)>160)throw new \InvalidArgumentException('Ödeme referansı gerekli.');
        $this->db->transaction(function()use($id,$reference){
            BillingGuard::lock($this->db);
            BillingGuard::reference($this->db,$reference,null,$id);
            $identity=$this->db->one('SELECT tenant_id FROM subscription_payments WHERE id=?',[$id]);
            if(!$identity)throw new HttpError(404,'Ödeme bulunamadı.');
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$identity['tenant_id']]);
            $payment=$this->db->one('SELECT * FROM subscription_payments WHERE id=? FOR UPDATE',[$id]);
            if(!$payment)throw new HttpError(404,'Ödeme bulunamadı.');
            if($payment['status']==='confirmed'&&$payment['reference']===$reference)return;
            if($payment['status']!=='pending')throw new HttpError(409,'Ödeme artık beklemede değil.');
            $tenant=(int)$payment['tenant_id'];
            $term=$this->db->one('SELECT months FROM payment_terms WHERE payment_id=?',[$id]);
            $months=(int)($term['months']??1);
            if(!in_array($months,[1,12],true))throw new HttpError(409,'Geçersiz ödeme dönemi.');
            $plan=$this->db->one('SELECT id FROM plans WHERE id=? AND active=1',[$payment['plan_id']]);
            if(!$plan)throw new HttpError(409,'Paket artık etkin değil.');
            $this->db->execute("UPDATE subscription_payments SET status='confirmed',reference=?,confirmed_at=NOW() WHERE id=?",[$reference,$id]);
            $this->db->execute("INSERT INTO subscriptions(tenant_id,plan_id,status,ends_at) VALUES(?,?,'active',DATE_ADD(NOW(),INTERVAL $months MONTH)) ON DUPLICATE KEY UPDATE ends_at=DATE_ADD(GREATEST(COALESCE(ends_at,NOW()),NOW()),INTERVAL $months MONTH),plan_id=VALUES(plan_id),status='active'",[$tenant,$payment['plan_id']]);
            (new SyncQueue($this->db))->resyncTenant($tenant);
        });
    }

    public function cancel(int $tenant,int $id): void
    {
        BillingGuard::paidMode();
        $this->db->execute("UPDATE subscription_payments SET status='cancelled' WHERE id=? AND tenant_id=? AND status='pending'",[$id,$tenant]);
    }

    public function rows(?int $tenant=null): array
    {
        BillingGuard::paidMode();
        $sql='SELECT b.*,t.name company,p.name plan,i.id invoice_id,i.invoice_number,COALESCE(pt.months,1) months FROM subscription_payments b JOIN tenants t ON t.id=b.tenant_id JOIN plans p ON p.id=b.plan_id LEFT JOIN subscription_invoices i ON i.payment_id=b.id AND i.tenant_id=b.tenant_id LEFT JOIN payment_terms pt ON pt.payment_id=b.id';
        return $tenant===null?$this->db->all($sql.' ORDER BY b.id DESC LIMIT 200'):$this->db->all($sql.' WHERE b.tenant_id=? ORDER BY b.id DESC LIMIT 200',[$tenant]);
    }
}
