<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{AccountCredentials,Database,HttpError};

final class PurchaseIntents
{
    public function __construct(private Database $db) {}

    public function create(string $company,string $email,int $plan,int $months,string $ip): string
    {
        BillingGuard::paidMode();
        BillingGuard::rate($this->db,'purchase',$ip,10);
        $email=strtolower(trim($email));$company=trim($company);
        BillingGuard::rate($this->db,'purchase-email',$email,10);
        if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>190||$company===''||strlen($company)>180)throw new HttpError(422,'Firma adı ve geçerli e-posta gerekli.');
        return $this->db->transaction(function()use($company,$email,$plan,$months){
            BillingGuard::lock($this->db);
            if($this->db->one('SELECT id FROM account_identities WHERE email=?',[$email]))throw new HttpError(409,'Mevcut hesabınızla giriş yapın.');
            if($this->db->one("SELECT id FROM purchase_intents WHERE email=? AND (state='paid' OR (state='pending' AND expires_at>NOW()))",[$email]))throw new HttpError(409,'Bu e-posta için açık satın alma mevcut.');
            (new PublicPlanProfile($this->db))->requireListed($plan);
            $price=(new PlanTerms($this->db))->quote($plan,$months);
            if(Money::minor($price)<1)throw new HttpError(422,'Pozitif fiyatlı paket gerekli.');
            $id=bin2hex(random_bytes(32));
            $this->db->execute("INSERT INTO purchase_intents(id,email,company,plan_id,months,amount,expires_at) VALUES(?,?,?,?,?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE))",[$id,$email,$company,$plan,$months,$price]);
            return $id;
        });
    }

    public function read(string $id): array
    {
        BillingGuard::paidMode();
        if(!preg_match('/^[a-f0-9]{64}$/D',$id))throw new HttpError(404,'Satın alma bulunamadı.');
        $row=$this->db->one('SELECT i.*,p.name plan,(i.expires_at>NOW()) valid,UNIX_TIMESTAMP(i.expires_at) expiry_epoch FROM purchase_intents i JOIN plans p ON p.id=i.plan_id WHERE i.id=?',[$id]);
        if(!$row)throw new HttpError(404,'Satın alma bulunamadı.');
        return $row;
    }

    /** Called only after the gateway HMAC and event shape are checked. */
    public function receive(array $data,string $eventHash,string $bodyHash): ?array
    {
        BillingGuard::paidMode();
        return $this->db->transaction(function()use($data,$eventHash,$bodyHash){
            BillingGuard::lock($this->db);
            if($this->db->one('SELECT event_hash FROM billing_webhook_events WHERE event_hash=?',[$eventHash]))throw new HttpError(409,'Olay kimliği çakışması.');
            $seen=$this->db->one('SELECT body_hash FROM purchase_events WHERE event_hash=?',[$eventHash]);
            if($seen){
                if(!hash_equals($seen['body_hash'],$bodyHash))throw new HttpError(409,'Olay kimliği çakışması.');
                return null;
            }
            $row=$this->db->one('SELECT *,expires_at>NOW() valid FROM purchase_intents WHERE id=? FOR UPDATE',[$data['intent_id']]);
            if(!$row||(int)$row['plan_id']!==$data['plan_id']||(int)$row['months']!==$data['months']||Money::minor($row['amount'])!==Money::minor($data['amount'])||$row['currency']!==$data['currency'])throw new HttpError(409,'Satın alma tutarı, paket veya dönem uyuşmuyor.');
            $reference='gateway:'.$data['reference'];
            if($row['state']==='paid'||$row['state']==='activated'){
                if($data['status']!=='paid'||$row['reference']!==$reference)throw new HttpError(409,'Ödenmiş satın alma değiştirilemez.');
                $this->db->execute('INSERT INTO purchase_events(event_hash,body_hash,intent_id) VALUES(?,?,?)',[$eventHash,$bodyHash,$row['id']]);
                return null;
            }
            if(in_array($row['state'],['failed','cancelled'],true)&&$row['state']===$data['status']&&$row['reference']===$reference){
                $this->db->execute('INSERT INTO purchase_events(event_hash,body_hash,intent_id) VALUES(?,?,?)',[$eventHash,$bodyHash,$row['id']]);
                return null;
            }
            if($row['state']!=='pending'||!$row['valid'])throw new HttpError(409,'Satın alma süresi dolmuş veya kapanmış; ödeme sağlayıcısıyla mutabakat gerekli.');
            BillingGuard::reference($this->db,$reference,$row['id']);
            if($data['status']!=='paid'){
                $this->db->execute('UPDATE purchase_intents SET state=?,reference=? WHERE id=?',[$data['status'],$reference,$row['id']]);
                $this->db->execute('INSERT INTO purchase_events(event_hash,body_hash,intent_id) VALUES(?,?,?)',[$eventHash,$bodyHash,$row['id']]);
                return null;
            }
            $this->db->execute("UPDATE purchase_intents SET state='paid',reference=?,paid_at=NOW() WHERE id=?",[$reference,$row['id']]);
            $this->db->execute('INSERT INTO purchase_events(event_hash,body_hash,intent_id) VALUES(?,?,?)',[$eventHash,$bodyHash,$row['id']]);
            return $this->issue($row);
        });
    }

    private function issue(array $row): array
    {
        $code=bin2hex(random_bytes(32));
        $this->db->execute('UPDATE purchase_intents SET activation_hash=?,activation_expires=DATE_ADD(NOW(),INTERVAL 24 HOUR),activation_sent_at=NOW() WHERE id=?',[hash('sha256',$code),$row['id']]);
        return ['email'=>$row['email'],'id'=>$row['id'],'code'=>$code];
    }

    public function resend(string $id,string $email,string $ip): ?array
    {
        BillingGuard::paidMode();
        BillingGuard::rate($this->db,'purchase-resend',$ip,10);
        return $this->db->transaction(function()use($id,$email){
            BillingGuard::lock($this->db);
            $row=$this->db->one("SELECT * FROM purchase_intents WHERE id=? AND email=? AND state='paid' AND (activation_sent_at IS NULL OR activation_sent_at<=DATE_SUB(NOW(),INTERVAL 2 MINUTE)) FOR UPDATE",[$id,strtolower(trim($email))]);
            return $row?$this->issue($row):null;
        });
    }

    public function activate(string $id,string $code,string $password,string $ip): int
    {
        BillingGuard::paidMode();
        BillingGuard::rate($this->db,'purchase-activate',$ip,20);
        if(!preg_match('/^[a-f0-9]{64}$/D',$id)||!preg_match('/^[a-f0-9]{64}$/D',$code)||strlen($password)<12||strlen($password)>72)throw new HttpError(422,'Etkinleştirme bilgileri geçersiz.');
        return $this->db->transaction(function()use($id,$code,$password){
            BillingGuard::lock($this->db);
            $row=$this->db->one("SELECT *,activation_expires>NOW() valid FROM purchase_intents WHERE id=? AND state='paid' FOR UPDATE",[$id]);
            if(!$row||!$row['valid']||!is_string($row['activation_hash'])||!hash_equals($row['activation_hash'],hash('sha256',$code)))throw new HttpError(422,'Etkinleştirme bilgileri geçersiz veya kullanılmış.');
            if($this->db->one('SELECT id FROM account_identities WHERE email=?',[$row['email']]))throw new HttpError(409,'E-posta mevcut bir hesaba ait; ödeme mutabakatı gerekli.');
            // Honor the paid price snapshot; a disabled plan requires administrative reconciliation.
            if(!$this->db->one('SELECT id FROM plans WHERE id=? AND active=1 FOR SHARE',[$row['plan_id']]))throw new HttpError(409,'Ödenmiş paket pasif; destek ile görüşün.');
            BillingGuard::reference($this->db,$row['reference'],$id);
            $this->db->execute('INSERT INTO tenants(name) VALUES(?)',[$row['company']]);$tenant=$this->db->id();
            (new AccountCredentials($this->db))->createOwner($tenant,$row['email'],$password);
            $this->db->execute("INSERT INTO subscription_payments(tenant_id,plan_id,amount,status,reference,confirmed_at) VALUES(?,?,?,'confirmed',?,?)",[$tenant,$row['plan_id'],$row['amount'],$row['reference'],$row['paid_at']]);
            $payment=$this->db->id();
            $this->db->execute('INSERT INTO payment_terms(payment_id,months,quoted_price) VALUES(?,?,?)',[$payment,$row['months'],$row['amount']]);
            $start=$this->db->one('SELECT NOW() stamp')['stamp'];$end=SubscriptionPeriods::end($start,(int)$row['months']);
            $this->db->execute("INSERT INTO subscriptions(tenant_id,plan_id,status,ends_at) VALUES(?,?,'active',?)",[$tenant,$row['plan_id'],$end]);
            (new SubscriptionPeriods($this->db))->record($tenant,(int)$row['plan_id'],$payment,(int)$row['months'],$start,$end,$row['amount'],$row['amount']);
            (new SubscriptionLifecycle($this->db))->history($tenant,$payment,null,(int)$row['plan_id'],'initial_purchase',$row['amount'],$start);
            $this->db->execute("UPDATE purchase_intents SET state='activated',tenant_id=?,payment_id=?,activation_hash=NULL,activation_expires=NULL,activated_at=NOW() WHERE id=?",[$tenant,$payment,$id]);
            return $tenant;
        });
    }

    public function rows(): array
    {
        BillingGuard::paidMode();
        return $this->db->all('SELECT i.id,i.company,i.email,p.name plan,i.months,i.amount,i.state,i.reference,i.created_at,i.expires_at,i.paid_at,i.activated_at,(i.expires_at>NOW()) valid FROM purchase_intents i JOIN plans p ON p.id=i.plan_id ORDER BY i.created_at DESC LIMIT 200');
    }
}
