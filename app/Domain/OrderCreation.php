<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\HttpError;

final class OrderCreation
{
    public static function integer($value,int $min,int $max): int
    {
        if((!is_string($value)&&!is_int($value))||!preg_match('/^(0|[1-9][0-9]*)$/D',(string)$value))throw new HttpError(422,'Geçerli tam sayı gerekli.');
        $number=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
        if($number===false)throw new HttpError(422,'Sayı aralık dışında.');
        return $number;
    }

    public static function fingerprint(array $lines,array $details,string $status): string
    {
        $normalized=[];
        foreach($lines as $line){
            if(!is_array($line))throw new HttpError(422,'Geçersiz sipariş kalemi.');
            $normalized[]=[self::integer($line['variant_id']??null,1,PHP_INT_MAX),self::integer($line['warehouse_id']??0,0,PHP_INT_MAX),self::integer($line['quantity']??null,1,100000),Money::minor($line['price']??''),($line['vat_rate']??'')===''?null:Money::minor($line['vat_rate'])];
        }
        sort($normalized);
        $data=OrderData::normalize($details);
        $data['discount']=Money::minor(($details['discount']??'')===''?'0':$details['discount']);
        $data['customer_address_id']=self::integer(($details['customer_address_id']??'')===''?0:$details['customer_address_id'],0,PHP_INT_MAX);
        $data['reservation_minutes']=($details['reservation_minutes']??'')===''?null:self::integer($details['reservation_minutes'],5,10080);
        return hash('sha256',json_encode([$status,$normalized,$data],JSON_THROW_ON_ERROR));
    }
}
