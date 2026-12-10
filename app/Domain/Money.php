<?php
declare(strict_types=1);
namespace KodPazar\Domain;

final class Money
{
    private const MAX = 99999999999999;

    public static function minor($amount): int
    {
        $parts=explode('.',Catalog::money($amount),2);
        return (int)$parts[0]*100+(int)str_pad($parts[1]??'',2,'0');
    }

    public static function decimal(int $minor): string
    {
        if($minor<0||$minor>self::MAX)throw new \InvalidArgumentException('Tutar sınırı aşıldı.');
        return intdiv($minor,100).'.'.str_pad((string)($minor%100),2,'0',STR_PAD_LEFT);
    }

    public static function multiply(int $minor,int $qty): int
    {
        if($qty<1||$minor<0||$minor>intdiv(self::MAX,$qty))throw new \InvalidArgumentException('Satır tutarı geçersiz.');
        return $minor*$qty;
    }

    public static function includedVat(int $gross,int $rate): int
    {
        if($rate<0||$rate>10000)throw new \InvalidArgumentException('Vergi oranı geçersiz.');
        $divisor=10000+$rate;
        return intdiv($gross*$rate+intdiv($divisor,2),$divisor);
    }
}
