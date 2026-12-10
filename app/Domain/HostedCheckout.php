<?php
declare(strict_types=1);
namespace KodPazar\Domain;

/** Generic deployment-provided HTTPS checkout bridge. No payment-provider adapter or card data. */
final class HostedCheckout
{
    public static function enabled(): bool
    {
        $url=(string)getenv('KODPAZAR_CHECKOUT_URL');$parts=parse_url($url);
        return is_array($parts)&&($parts['scheme']??null)==='https'&&!empty($parts['host'])&&!isset($parts['user'])&&!isset($parts['pass'])&&!isset($parts['query'])&&!isset($parts['fragment'])&&filter_var($url,FILTER_VALIDATE_URL)!==false&&preg_match('/^[a-fA-F0-9]{64}$/D',(string)getenv('KODPAZAR_CHECKOUT_KEY'))===1&&BillingWebhook::enabled()&&!hash_equals(strtolower((string)getenv('KODPAZAR_CHECKOUT_KEY')),strtolower((string)getenv('KODPAZAR_BILLING_WEBHOOK_KEY')));
    }

    public static function url(array $intent): string
    {
        if(!self::enabled()||$intent['state']!=='pending'||!$intent['valid'])throw new \KodPazar\Core\HttpError(503,'Ödeme sayfası yapılandırılmadı veya satın alma süresi doldu.');
        $payload=json_encode(['intent_id'=>$intent['id'],'plan_id'=>(int)$intent['plan_id'],'months'=>(int)$intent['months'],'amount'=>$intent['amount'],'currency'=>'TRY','expires_at'=>(int)$intent['expiry_epoch']],JSON_THROW_ON_ERROR);
        return (string)getenv('KODPAZAR_CHECKOUT_URL').'?'.http_build_query(['payload'=>base64_encode($payload),'signature'=>hash_hmac('sha256',$payload,hex2bin((string)getenv('KODPAZAR_CHECKOUT_KEY')))],'','&',PHP_QUERY_RFC3986);
    }

    public static function renewalUrl(array $payment): string
    {
        if(!self::enabled()||$payment['status']!=='pending'||!$payment['valid'])throw new \KodPazar\Core\HttpError(503,'Ödeme sayfası yapılandırılmadı veya teklif süresi doldu.');
        $payload=json_encode(['payment_id'=>(int)$payment['id'],'plan_id'=>(int)$payment['plan_id'],'months'=>(int)$payment['months'],'amount'=>$payment['amount'],'currency'=>'TRY','expires_at'=>$payment['expiry_epoch']===null?null:(int)$payment['expiry_epoch']],JSON_THROW_ON_ERROR);
        return (string)getenv('KODPAZAR_CHECKOUT_URL').'?'.http_build_query(['payload'=>base64_encode($payload),'signature'=>hash_hmac('sha256',$payload,hex2bin((string)getenv('KODPAZAR_CHECKOUT_KEY')))],'','&',PHP_QUERY_RFC3986);
    }

    public static function sendActivation(?array $activation): void
    {
        if($activation===null)return;
        $body="KodPazar satın alma numaranız:\n".$activation['id']."\nTek kullanımlık etkinleştirme kodunuz:\n".$activation['code']."\nKod 24 saat geçerlidir. KodPazar paket etkinleştirme ekranına girerek parolanızı oluşturun.";
        if(!\KodPazar\Core\AccountMail::send($activation['email'],'KodPazar account activation',$body))error_log('KodPazar purchase activation email delivery failed; resend available');
    }
}
