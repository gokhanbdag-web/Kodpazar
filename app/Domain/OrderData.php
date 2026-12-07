<?php
declare(strict_types=1);
namespace KodPazar\Domain;

final class OrderData
{
    public static function normalize(array $input): array
    {
        $out=[];
        foreach(['customer_name'=>180,'customer_email'=>190,'customer_phone'=>60,'tax_number'=>32,'tax_office'=>120,'billing_address'=>2000,'shipping_address'=>2000,'shipping_city'=>120,'shipping_district'=>120,'shipping_postcode'=>20] as $field=>$length){
            $value=trim((string)($input[$field]??''));
            if(strlen($value)>$length)throw new \InvalidArgumentException('Sipariş bilgisi çok uzun: '.$field);
            $out[$field]=$value;
        }
        if($out['customer_email']!==''&&!filter_var($out['customer_email'],FILTER_VALIDATE_EMAIL))throw new \InvalidArgumentException('Geçersiz müşteri e-postası.');
        $out['shipping_country']=strtoupper(trim((string)($input['shipping_country']??'TR')));
        if(!preg_match('/^[A-Z]{2}$/D',$out['shipping_country']))throw new \InvalidArgumentException('Ülke kodu iki harf olmalıdır.');
        foreach(['commission','shipping_cost','other_cost'] as $field)$out[$field]=Catalog::money($input[$field]??'0');
        $out['shipping_desi']=Catalog::money($input['shipping_desi']??'0');
        $out['shipping_weight']=trim((string)($input['shipping_weight']??'0'));
        if(!preg_match('/^\d{1,7}(\.\d{1,3})?$/D',$out['shipping_weight'])||(float)$out['shipping_desi']>99999999.99)throw new \InvalidArgumentException('Geçersiz gönderi ölçüsü.');
        return $out;
    }
}
