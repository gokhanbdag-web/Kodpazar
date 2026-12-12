<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\HttpError;
use KodPazar\Domain\ProductSpecs;

final class ApiMutationInput
{
    private const TEXT = [
        'products'=>['name','sku','description','barcode'],
        'categories'=>['name'], 'brands'=>['name'],
        'attributes'=>['name','kind'],
        'variants'=>['sku','barcode'],
        'warehouses'=>['name','address','city','district','postcode','phone'],
        'orders'=>['external_id','status','customer_name','customer_email','customer_phone','tax_number','tax_office','billing_address','shipping_address','shipping_city','shipping_district','shipping_postcode','shipping_country'],
        'returns'=>['reason','note'], 'documents'=>['kind'],
    ];
    private const DECIMAL = [
        'products'=>['cost','price'], 'variants'=>['price','variant_cost'],
        'orders'=>['discount','commission','shipping_cost','other_cost','shipping_desi','shipping_weight'],
    ];

    public static function validate(string $resource,array $input): array
    {
        foreach(self::TEXT[$resource]??[] as $field){
            if(!array_key_exists($field,$input))continue;
            if($field==='barcode'&&$input[$field]===null)continue;
            if(!is_string($input[$field]))throw new HttpError(422,$field.' metin olmalıdır.');
        }
        foreach(self::DECIMAL[$resource]??[] as $field){
            if(array_key_exists($field,$input))self::decimal($input[$field],$field);
        }
        foreach(['products'=>['active'],'attributes'=>['is_variant']][$resource]??[] as $field){
            if(array_key_exists($field,$input)&&!is_bool($input[$field]))throw new HttpError(422,$field.' boolean olmalıdır.');
        }
        $nullable=['products'=>['category_id','brand_id'],'categories'=>['parent_id']][$resource]??[];
        foreach($nullable as $field){
            if(array_key_exists($field,$input)&&$input[$field]!==null){
                $input[$field]=ApiInput::integer($input[$field],$field,0);
            }
        }
        if($resource==='products'&&array_key_exists('global_brand_id',$input))$input['global_brand_id']=ApiInput::integer($input['global_brand_id'],'global_brand_id');
        if($resource==='products'&&array_key_exists('global_category_id',$input))$input['global_category_id']=ApiInput::integer($input['global_category_id'],'global_category_id');
        if($resource==='products'&&array_key_exists('specs',$input)){
            if(!is_array($input['specs']))throw new HttpError(422,'specs nesne olmalıdır.');
            foreach($input['specs'] as $key=>$value){
                if(!isset(ProductSpecs::LABELS[$key]))throw new HttpError(422,'Geçersiz ürün ölçüsü.');
                self::decimal($value,$key);
            }
        }
        if($resource==='variants'){
            foreach(['attributes','attribute_values','global_variant_values'] as $field){
                if(!array_key_exists($field,$input))continue;
                if($field==='attributes'&&is_string($input[$field])){
                    $input[$field]=json_decode($input[$field],true,512,JSON_THROW_ON_ERROR);
                }
                if(!is_array($input[$field]))throw new HttpError(422,$field.' nesne olmalıdır.');
                foreach($input[$field] as $key=>$value){
                    if(in_array($field,['attribute_values','global_variant_values'],true)){
                        ApiInput::integer($key,'attribute_id');
                        ApiInput::integer($value,'value_id');
                    }elseif(!is_string($value)||!is_string($key)){
                        throw new HttpError(422,'Varyasyon niteliği metin olmalıdır.');
                    }
                }
            }
            if(count(array_intersect(array_keys($input),['attributes','attribute_values','global_variant_values']))>1)throw new HttpError(422,'Tek bir nitelik biçimi gönderin.');
        }
        if($resource==='warehouses'&&array_key_exists('priority',$input))$input['priority']=ApiInput::integer($input['priority'],'priority',0,2147483647);
        if($resource==='orders'){
            if(array_key_exists('customer_address_id',$input)&&$input['customer_address_id']!==null)$input['customer_address_id']=ApiInput::integer($input['customer_address_id'],'customer_address_id',0);
            if(array_key_exists('reservation_minutes',$input)&&$input['reservation_minutes']!==null&&$input['reservation_minutes']!=='')$input['reservation_minutes']=ApiInput::integer($input['reservation_minutes'],'reservation_minutes',5,10080);
            $input['lines']=ApiInput::orderLines($input);
            foreach($input['lines'] as $line){
                if(array_key_exists('vat_rate',$line))self::decimal($line['vat_rate'],'vat_rate');
            }
        }
        if($resource==='returns')$input['quantity']=ApiInput::integer($input['quantity']??null,'quantity',1,2147483647);
        return $input;
    }

    private static function decimal($value,string $field): void
    {
        if(!is_string($value)&&!is_int($value)&&!is_float($value))throw new HttpError(422,$field.' sayısal tutar olmalıdır.');
    }
}
