<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Config,Database,Mode,HttpError};

final class BillingGuard
{
    public static function paidMode(): void
    {
        if(!Mode::packages(Config::read()??[]))throw new HttpError(404,'Ücretli paket işlemi bulunamadı.');
    }

    public static function lock(Database $db): void
    {
        if(!$db->pdo->inTransaction())throw new \LogicException('Billing serialization requires transaction.');
        $db->one('SELECT id FROM billing_serial WHERE id=1 FOR UPDATE');
    }

    public static function reference(Database $db,string $reference,?string $intent=null,?int $payment=null): void
    {
        if(trim($reference)!==$reference||$reference===''||strlen($reference)>160||preg_match('/[\x00-\x1f\x7f]/',$reference))throw new HttpError(422,'Geçersiz ödeme referansı.');
        $p=$db->one('SELECT id FROM subscription_payments WHERE reference=?',[$reference]);
        $i=$db->one('SELECT id FROM purchase_intents WHERE reference=?',[$reference]);
        if(($p&&(int)$p['id']!==$payment)||($i&&$i['id']!==$intent))throw new HttpError(409,'Ödeme referansı başka işlemde kullanılmış.');
    }

    public static function rate(Database $db,string $key,string $ip,int $maximum): void
    {
        $bucket=hash('sha256',$key.'|'.$ip);
        $db->execute('INSERT INTO login_attempts(bucket,attempts,expires_at) VALUES(?,1,DATE_ADD(NOW(),INTERVAL 15 MINUTE)) ON DUPLICATE KEY UPDATE attempts=IF(expires_at<NOW(),1,attempts+1),expires_at=IF(expires_at<NOW(),DATE_ADD(NOW(),INTERVAL 15 MINUTE),expires_at)',[$bucket]);
        if((int)$db->one('SELECT attempts FROM login_attempts WHERE bucket=?',[$bucket])['attempts']>$maximum)throw new HttpError(429,'Çok fazla istek.');
    }
}
