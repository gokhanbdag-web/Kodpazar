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
            BillingGuard::lock($this->db);
            $life=new SubscriptionLifecycle($this->db);$policy=$life->locked($tenant);$life->syncLocked($tenant,$policy);$policy=$life->locked($tenant);$life->noPending($tenant);
            $sub=$life->current($tenant);
            if($sub&&$sub['status']==='suspended')throw new HttpError(403,'Askıya alınmış abonelik için destek gerekli.');
            if($policy['cancel_at_end'])throw new HttpError(409,'Yenilemek için önce dönem sonu iptalini kaldırın.');
            $price=(new PlanTerms($this->db))->quote($plan,$months);
            if(Money::minor($price)<1)throw new HttpError(422,'Pozitif fiyatlı paket seçin.');
            $kind='renewal';$period=null;$amount=$price;
            $active=$sub&&in_array($sub['status'],['active','trial'],true)&&$sub['plan_active']&&($sub['ends_at']===null||$sub['ends_at']>$sub['stamp']);
            if($policy['next_plan_id']!==null&&($plan!==(int)$policy['next_plan_id']||$months!==(int)$policy['next_months']))throw new HttpError(409,'Planlanan düşük paketi seçin veya değişikliği iptal edin.');
            if($active&&$sub['ends_at']!==null&&$this->db->one('SELECT id FROM subscription_periods WHERE tenant_id=? AND starts_at>=? AND plan_id<>? LIMIT 1',[$tenant,$sub['ends_at'],$sub['plan_id']]))throw new HttpError(409,'Gelecek dönem zaten ödenmiş.');
            if($active&&$plan!==(int)$sub['plan_id']){
                if($policy['next_plan_id']!==null){
                    $kind='downgrade';
                }else{
                    $period=$life->period($tenant,$sub['stamp']);
                    if(!$period||$period['ends_at']!==$sub['ends_at']||(int)$period['months']!==$months||$life->future($tenant,$sub['stamp']))throw new HttpError(409,'Yükseltme aynı mevcut ödeme döneminde ve ön ödemesiz gelecek dönemle yapılabilir.');
                    $difference=Money::minor($price)-Money::minor($period['list_price']);
                    if($difference<=0)throw new HttpError(422,'Düşük paket için dönem sonu düşürme işlemini kullanın.');
                    $kind='upgrade';
                    $amount=Money::decimal(SubscriptionLifecycle::prorate($difference,$period['starts_at'],$period['ends_at'],$sub['stamp']));
                }
            }
            if($kind==='upgrade'&&trim($code)!=='')throw new HttpError(422,'Oransal yükseltmeye kupon uygulanamaz.');
            $coupon=trim($code)!==''?(new Coupons($this->db))->reserve($code,$tenant,$amount):null;
            if($coupon&&Money::minor($coupon['amount'])<1)throw new HttpError(422,'Ücretli abonelikte sıfır tutarlı ödeme oluşturulamaz.');
            $this->db->execute('INSERT INTO subscription_payments(tenant_id,plan_id,amount) VALUES(?,?,?)',[$tenant,$plan,$coupon['amount']??$amount]);
            $id=$this->db->id();
            $this->db->execute('INSERT INTO payment_terms(payment_id,months,quoted_price) VALUES(?,?,?)',[$id,$months,$price]);
            $minutes=$kind==='upgrade'?15:30;
            $this->db->execute("INSERT INTO subscription_payment_quotes(payment_id,kind,expires_at,expected_plan_id,expected_end,period_id,period_price,period_paid) VALUES(?,?,DATE_ADD(NOW(),INTERVAL $minutes MINUTE),?,?,?,?,?)",[$id,$kind,$sub['plan_id']??null,$sub['ends_at']??null,$period['id']??null,$period['list_price']??null,$period['paid_price']??null]);
            if($coupon)$this->db->execute('INSERT INTO coupon_redemptions(payment_id,coupon_id,tenant_id,original_amount,discount_amount) VALUES(?,?,?,?,?)',[$id,$coupon['id'],$tenant,$coupon['original'],$coupon['discount']]);
            return $id;
        });
    }

    // Only verified gateway events or independent platform receipt verification may call this.
    public function confirm(int $id,string $reference): void
    {
        BillingGuard::paidMode();
        $reference=trim($reference);
        $this->db->transaction(function()use($id,$reference){
            BillingGuard::lock($this->db);
            $identity=$this->db->one('SELECT tenant_id FROM subscription_payments WHERE id=?',[$id]);
            if(!$identity)throw new HttpError(404,'Ödeme bulunamadı.');
            $tenant=(int)$identity['tenant_id'];$life=new SubscriptionLifecycle($this->db);
            $policy=$life->locked($tenant);$life->syncLocked($tenant,$policy);$policy=$life->locked($tenant);
            $payment=$this->db->one('SELECT * FROM subscription_payments WHERE id=? FOR UPDATE',[$id]);
            if($payment['status']==='confirmed'&&$payment['reference']===$reference)return;
            BillingGuard::reference($this->db,$reference,null,$id);
            if($payment['status']!=='pending')throw new HttpError(409,'Ödeme artık beklemede değil.');
            $term=$this->db->one('SELECT months,quoted_price FROM payment_terms WHERE payment_id=?',[$id]);
            $months=(int)($term['months']??1);
            if(!in_array($months,[1,12],true))throw new HttpError(409,'Geçersiz ödeme dönemi.');
            $quote=$this->db->one('SELECT *,expires_at>NOW() valid FROM subscription_payment_quotes WHERE payment_id=? FOR UPDATE',[$id]);
            $sub=$life->current($tenant);$stamp=$this->db->one('SELECT NOW() stamp')['stamp'];
            if($quote&&(!$quote['valid']||($quote['expected_plan_id']===null?null:(int)$quote['expected_plan_id'])!==($sub===null?null:(int)$sub['plan_id'])||$quote['expected_end']!==($sub['ends_at']??null)))throw new HttpError(409,'Ödeme teklifi süresi doldu veya abonelik değişti; mutabakat gerekli.');
            if($policy['cancel_at_end']||($sub&&$sub['status']==='suspended'))throw new HttpError(409,'Abonelik artık ödeme kabul etmiyor.');
            $plan=(int)$payment['plan_id'];
            if(!$this->db->one('SELECT id FROM plans WHERE id=? AND active=1 FOR SHARE',[$plan]))throw new HttpError(409,'Paket artık etkin değil.');
            $kind=$quote['kind']??'renewal';$oldPlan=$sub===null?null:(int)$sub['plan_id'];
            $this->db->execute("UPDATE subscription_payments SET status='confirmed',reference=?,confirmed_at=NOW() WHERE id=?",[$reference,$id]);
            if($kind==='upgrade'){
                $period=$life->period($tenant,$stamp);
                if(!$period||(int)$period['id']!==(int)$quote['period_id']||$period['list_price']!==$quote['period_price']||$period['paid_price']!==$quote['period_paid']||$period['ends_at']!==$sub['ends_at']||$life->future($tenant,$stamp))throw new HttpError(409,'Yükseltme dönemi değişti.');
                $paid=Money::decimal(Money::minor($period['paid_price'])+Money::minor($payment['amount']));
                $this->db->execute('UPDATE subscription_periods SET plan_id=?,list_price=?,paid_price=? WHERE id=?',[$plan,$term['quoted_price'],$paid,$period['id']]);
                $this->db->execute("UPDATE subscriptions SET plan_id=?,status='active' WHERE tenant_id=?",[$plan,$tenant]);
                $life->history($tenant,$id,$oldPlan,$plan,'upgrade',$payment['amount'],$stamp);
            }else{
                if($kind==='downgrade'&&((int)$policy['next_plan_id']!==$plan||(int)$policy['next_months']!==$months))throw new HttpError(409,'Planlanan paket değişti.');
                if($kind==='renewal'&&$sub&&$sub['ends_at']!==null&&$sub['ends_at']>$stamp&&$oldPlan!==$plan)throw new HttpError(409,'Aktif dönem için açık paket değişikliği gerekli.');
                $start=$sub&&$sub['ends_at']!==null&&$sub['ends_at']>$stamp?$sub['ends_at']:$stamp;
                $end=SubscriptionPeriods::end($start,$months);
                (new SubscriptionPeriods($this->db))->record($tenant,$plan,$id,$months,$start,$end,$term['quoted_price']??$payment['amount'],$payment['amount']);
                if($kind!=='downgrade'||$start===$stamp){
                    $this->db->execute("INSERT INTO subscriptions(tenant_id,plan_id,status,ends_at) VALUES(?,?,'active',?) ON DUPLICATE KEY UPDATE plan_id=VALUES(plan_id),status='active',ends_at=VALUES(ends_at)",[$tenant,$plan,$end]);
                    $this->db->execute('UPDATE subscription_policies SET next_plan_id=NULL,next_months=NULL WHERE tenant_id=?',[$tenant]);
                }
                $life->history($tenant,$id,$oldPlan,$plan,$kind,$payment['amount'],$start);
            }
            (new SyncQueue($this->db))->resyncTenant($tenant);
        });
    }

    public function cancel(int $tenant,int $id): void
    {
        BillingGuard::paidMode();
        $this->db->transaction(function()use($tenant,$id){
            BillingGuard::lock($this->db);
            $this->db->execute("UPDATE subscription_payments SET status='cancelled' WHERE id=? AND tenant_id=? AND status='pending'",[$id,$tenant]);
        });
    }

    public function rows(?int $tenant=null): array
    {
        BillingGuard::paidMode();
        $sql="SELECT b.*,t.name company,p.name plan,i.id invoice_id,i.invoice_number,COALESCE(pt.months,1) months,COALESCE(q.kind,'renewal') kind,q.expires_at,UNIX_TIMESTAMP(q.expires_at) expiry_epoch,(q.expires_at IS NULL OR q.expires_at>NOW()) valid FROM subscription_payments b JOIN tenants t ON t.id=b.tenant_id JOIN plans p ON p.id=b.plan_id LEFT JOIN subscription_invoices i ON i.payment_id=b.id AND i.tenant_id=b.tenant_id LEFT JOIN payment_terms pt ON pt.payment_id=b.id LEFT JOIN subscription_payment_quotes q ON q.payment_id=b.id";
        return $tenant===null?$this->db->all($sql.' ORDER BY b.id DESC LIMIT 200'):$this->db->all($sql.' WHERE b.tenant_id=? ORDER BY b.id DESC LIMIT 200',[$tenant]);
    }
}
