<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class BillingWebhook
{
    public function __construct(private Database $db,private string $secret,private ?\Closure $activationMail=null) {}

    public static function enabled(): bool
    {
        return preg_match('/^[a-fA-F0-9]{64}$/D',(string)getenv('KODPAZAR_BILLING_WEBHOOK_KEY'))===1;
    }

    public function receive(string $timestamp,string $signature,string $body): void
    {
        BillingGuard::paidMode();
        if(!preg_match('/^[a-fA-F0-9]{64}$/D',$this->secret)||!preg_match('/^[0-9]{10}$/D',$timestamp)||abs(time()-(int)$timestamp)>300||strlen($body)>16384)throw new HttpError(401,'Geçersiz ödeme bildirimi.');
        $expected=hash_hmac('sha256',$timestamp.'.'.$body,hex2bin($this->secret));
        if(!hash_equals($expected,$signature))throw new HttpError(401,'Geçersiz ödeme bildirimi.');
        $data=json_decode($body,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($data)||!is_string($data['event_id']??null)||strlen($data['event_id'])<1||strlen($data['event_id'])>160||!is_string($data['reference']??null)||strlen($data['reference'])<1||strlen($data['reference'])>150||preg_match('/[\x00-\x1f\x7f]/',$data['reference'].$data['event_id'])||($data['currency']??null)!=='TRY'||!in_array($data['status']??null,['paid','failed','cancelled'],true)||!is_string($data['amount']??null))throw new HttpError(422,'Geçersiz ödeme verisi.');
        $amount=Money::minor($data['amount']);$hash=hash('sha256',$data['event_id']);$bodyHash=hash('sha256',$body);
        try{
        if(isset($data['intent_id'])){
            if(isset($data['payment_id'])||!is_string($data['intent_id'])||!preg_match('/^[a-f0-9]{64}$/D',$data['intent_id'])||!is_int($data['plan_id']??null)||!in_array($data['months']??null,[1,12],true))throw new HttpError(422,'Geçersiz satın alma bildirimi.');
            $activation=(new PurchaseIntents($this->db))->receive($data,$hash,$bodyHash);
            if($activation!==null){
                if($this->activationMail)($this->activationMail)($activation);
                else HostedCheckout::sendActivation($activation);
            }
            return;
        }
        if(!is_int($data['payment_id']??null)||$data['payment_id']<1)throw new HttpError(422,'Geçersiz abonelik ödeme verisi.');
        $this->db->transaction(function()use($data,$amount,$hash,$bodyHash){
            BillingGuard::lock($this->db);
            if($this->db->one('SELECT event_hash FROM purchase_events WHERE event_hash=?',[$hash]))throw new HttpError(409,'Olay kimliği çakışması.');
            $seen=$this->db->one('SELECT body_hash FROM billing_webhook_events WHERE event_hash=?',[$hash]);
            if($seen){
                if(!hash_equals($seen['body_hash'],$bodyHash))throw new HttpError(409,'Olay kimliği çakışması.');
                return;
            }
            $identity=$this->db->one('SELECT tenant_id FROM subscription_payments WHERE id=?',[$data['payment_id']]);
            if(!$identity)throw new HttpError(409,'Ödeme kaydı uyuşmuyor.');
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$identity['tenant_id']]);
            $payment=$this->db->one('SELECT b.*,COALESCE(t.months,1) months FROM subscription_payments b LEFT JOIN payment_terms t ON t.payment_id=b.id WHERE b.id=? FOR UPDATE',[$data['payment_id']]);
            if(!$payment||Money::minor($payment['amount'])!==$amount)throw new HttpError(409,'Ödeme tutarı veya kaydı uyuşmuyor.');
            if(($data['plan_id']??null)!==(int)$payment['plan_id']||($data['months']??null)!==(int)$payment['months'])throw new HttpError(409,'Ödeme paketi veya dönemi uyuşmuyor.');
            if($data['status']==='paid'){
                (new SubscriptionBilling($this->db))->confirm($data['payment_id'],'gateway:'.$data['reference']);
            }else{
                if($payment['status']!=='pending')throw new HttpError(409,'Ödeme artık beklemede değil.');
                BillingGuard::reference($this->db,'gateway:'.$data['reference'],null,$data['payment_id']);
                $this->db->execute("UPDATE subscription_payments SET status=?,reference=? WHERE id=?",[$data['status'],'gateway:'.$data['reference'],$data['payment_id']]);
            }
            $this->db->execute('INSERT INTO billing_webhook_events(event_hash,body_hash,payment_id) VALUES(?,?,?)',[$hash,$bodyHash,$data['payment_id']]);
            $this->db->execute("INSERT INTO audit_log(tenant_id,user_id,action,detail) VALUES(?,NULL,'billing.webhook_confirm',?)",[$payment['tenant_id'],'Payment '.$data['payment_id']]);
        });
        }catch(HttpError $e){
            // Persist signed but unapplicable paid receipts outside the rolled-back business transaction.
            // This is a reconciliation queue, not accepted payment evidence.
            if($e->status===409&&$data['status']==='paid'){
                $intent=is_string($data['intent_id']??null)&&preg_match('/^[a-f0-9]{64}$/D',$data['intent_id'])?$data['intent_id']:null;
                $payment=is_int($data['payment_id']??null)&&$data['payment_id']>0?$data['payment_id']:null;
                $this->db->execute('INSERT IGNORE INTO billing_review_events(body_hash,event_hash,intent_id,payment_id,reference,amount,reason) VALUES(?,?,?,?,?,?,?)',[$bodyHash,$hash,$intent,$payment,'gateway:'.$data['reference'],Money::decimal($amount),substr($e->getMessage(),0,500)]);
            }
            throw $e;
        }
    }
}
