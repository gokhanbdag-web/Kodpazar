<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class BillingWebhook
{
    public function __construct(private Database $db,private string $secret) {}

    public static function enabled(): bool
    {
        return preg_match('/^[a-fA-F0-9]{64}$/D',(string)getenv('KODPAZAR_BILLING_WEBHOOK_KEY'))===1;
    }

    public function receive(string $timestamp,string $signature,string $body): void
    {
        if(!preg_match('/^[a-fA-F0-9]{64}$/D',$this->secret)||!preg_match('/^[0-9]{10}$/D',$timestamp)||abs(time()-(int)$timestamp)>300||strlen($body)>16384)throw new HttpError(401,'Geçersiz ödeme bildirimi.');
        $expected=hash_hmac('sha256',$timestamp.'.'.$body,hex2bin($this->secret));
        if(!hash_equals($expected,$signature))throw new HttpError(401,'Geçersiz ödeme bildirimi.');
        $data=json_decode($body,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($data)||!is_string($data['event_id']??null)||strlen($data['event_id'])<1||strlen($data['event_id'])>160||!is_int($data['payment_id']??null)||$data['payment_id']<1||!is_string($data['reference']??null)||strlen($data['reference'])<1||strlen($data['reference'])>150||($data['currency']??null)!=='TRY'||($data['status']??null)!=='paid'||!is_string($data['amount']??null))throw new HttpError(422,'Geçersiz ödeme verisi.');
        $amount=Money::minor($data['amount']);
        $hash=hash('sha256',$data['event_id']);
        $bodyHash=hash('sha256',$body);
        $this->db->transaction(function()use($data,$amount,$hash,$bodyHash){
            $identity=$this->db->one('SELECT tenant_id FROM subscription_payments WHERE id=?',[$data['payment_id']]);
            if(!$identity)throw new HttpError(409,'Ödeme kaydı uyuşmuyor.');
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$identity['tenant_id']]);
            $payment=$this->db->one('SELECT id,amount,tenant_id FROM subscription_payments WHERE id=? FOR UPDATE',[$data['payment_id']]);
            if(!$payment||Money::minor($payment['amount'])!==$amount)throw new HttpError(409,'Ödeme tutarı veya kaydı uyuşmuyor.');
            $seen=$this->db->one('SELECT body_hash FROM billing_webhook_events WHERE event_hash=?',[$hash]);
            if($seen){
                if(!hash_equals($seen['body_hash'],$bodyHash))throw new HttpError(409,'Olay kimliği çakışması.');
                return;
            }
            (new SubscriptionBilling($this->db))->confirm($data['payment_id'],'gateway:'.$data['reference']);
            $this->db->execute('INSERT INTO billing_webhook_events(event_hash,body_hash,payment_id) VALUES(?,?,?)',[$hash,$bodyHash,$data['payment_id']]);
            $this->db->execute("INSERT INTO audit_log(tenant_id,user_id,action,detail) VALUES(?,NULL,'billing.webhook_confirm',?)",[$payment['tenant_id'],'Payment '.$data['payment_id']]);
        });
    }
}
