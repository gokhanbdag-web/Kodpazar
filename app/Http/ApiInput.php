<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\HttpError;

final class ApiInput
{
    public static function object(string $body): array
    {
        $input=json_decode($body,true,512,JSON_THROW_ON_ERROR);
        if(!is_array($input)||!str_starts_with(ltrim($body),'{'))throw new HttpError(422,'JSON nesnesi gerekli.');
        return $input;
    }

    public static function integer($value,string $field,int $minimum=1,int $maximum=PHP_INT_MAX): int
    {
        if(!is_int($value)&&!is_string($value))throw new HttpError(422,$field.' tam sayı olmalıdır.');
        if(!preg_match('/^(0|[1-9][0-9]*)$/D',(string)$value))throw new HttpError(422,$field.' tam sayı olmalıdır.');
        $number=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$minimum,'max_range'=>$maximum]]);
        if($number===false)throw new HttpError(422,$field.' geçerli aralıkta olmalıdır.');
        return $number;
    }

    public static function signedInteger($value,string $field,int $minimum,int $maximum): int
    {
        if((!is_int($value)&&!is_string($value))||!preg_match('/^-?(0|[1-9][0-9]*)$/D',(string)$value))throw new HttpError(422,$field.' tam sayı olmalıdır.');
        $number=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$minimum,'max_range'=>$maximum]]);
        if($number===false)throw new HttpError(422,$field.' geçerli aralıkta olmalıdır.');
        return $number;
    }

    public static function orderLines(array $input): array
    {
        $lines=$input['lines']??null;
        if(!is_array($lines)||!$lines||count($lines)>100||array_keys($lines)!==range(0,count($lines)-1))throw new HttpError(422,'1–100 sipariş kalemi gerekli.');
        if(!is_string($input['external_id']??null)||!is_string($input['status']??'pending'))throw new HttpError(422,'Sipariş referansı ve durum metin olmalıdır.');
        foreach($lines as &$line){
            if(!is_array($line))throw new HttpError(422,'Geçersiz sipariş kalemi.');
            $line['variant_id']=self::integer($line['variant_id']??null,'variant_id');
            $line['warehouse_id']=self::integer($line['warehouse_id']??0,'warehouse_id',0);
            $line['quantity']=self::integer($line['quantity']??null,'quantity',1,100000);
            $price=$line['price']??null;
            if(!is_string($price)&&!is_int($price)&&!is_float($price))throw new HttpError(422,'price geçerli bir tutar olmalıdır.');
        }
        unset($line);
        return $lines;
    }
}
