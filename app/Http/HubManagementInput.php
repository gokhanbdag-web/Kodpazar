<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\HttpError;

final class HubManagementInput
{
    public static function keys(array $input,array $required,array $optional=[]): void
    {
        if(array_diff($required,array_keys($input))||array_diff(array_keys($input),array_merge($required,$optional)))throw new HttpError(422,'Geçersiz Hub alanları.');
    }

    public static function string($value,int $max=190): string
    {
        if(!is_string($value)||$value===''||strlen($value)>$max||!preg_match('//u',$value)||preg_match('/[\x00-\x1f\x7f]/',$value))throw new HttpError(422,'Geçersiz Hub metin alanı.');
        return $value;
    }

    public static function signature($value): string
    {
        if(!is_string($value)||strlen($value)!==88||($decoded=base64_decode($value,true))===false||strlen($decoded)!==SODIUM_CRYPTO_SIGN_BYTES||base64_encode($decoded)!==$value)throw new HttpError(403,'Servis imzası geçersiz.');
        return $decoded;
    }

    public static function confirm($value): bool
    {
        if($value!==true&&$value!=='1')throw new HttpError(422,'Açık onay gerekli.');
        return true;
    }

    private static function identifier($value,int $max): string
    {
        $s=self::string($value,$max);
        if(!preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._:-]*\z/D',$s))throw new HttpError(422,'Geçersiz stok kimliği.');
        return $s;
    }

    /** Canonical member ordering and types are also the signed management arguments. */
    public static function arguments(string $action,array $data): array
    {
        switch($action){
            case 'projection-stage':
                self::keys($data,['sku','source_version','target_connection_id','expected_revision','quantity','title','price_minor','currency']);
                $currency=self::string($data['currency'],3);
                if(!preg_match('/\A[A-Z]{3}\z/D',$currency))throw new HttpError(422,'Para birimi geçersiz.');
                return ['sku'=>self::identifier($data['sku'],190),'source_version'=>ApiInput::integer($data['source_version'],'source_version',1,2147483647),'target_connection_id'=>ApiInput::integer($data['target_connection_id'],'target_connection_id'),'expected_revision'=>ApiInput::integer($data['expected_revision'],'expected_revision',0,2147483647),'quantity'=>ApiInput::integer($data['quantity'],'quantity',1,2147483647),'title'=>self::string($data['title'],180),'price_minor'=>ApiInput::integer($data['price_minor'],'price_minor',1,2147483647),'currency'=>$currency];
            case 'source-cutoff':
                self::keys($data,[]);
                return [];
            case 'projection-fetch':case 'projection-close':
                self::keys($data,['ref','revision','digest']);
                $ref=self::string($data['ref'],32);$digest=self::string($data['digest'],64);
                if(!preg_match('/\A[a-f0-9]{32}\z/D',$ref)||!preg_match('/\A[a-f0-9]{64}\z/D',$digest))throw new HttpError(422,'Projeksiyon kimliği geçersiz.');
                return ['ref'=>$ref,'revision'=>ApiInput::integer($data['revision'],'revision',1,2147483647),'digest'=>$digest];
            case 'authority-snapshot':
                self::keys($data,['sku','source_version','offered_quantity','category_id','product_type','country']);
                return ['sku'=>self::identifier($data['sku'],190),'source_version'=>ApiInput::integer($data['source_version'],'source_version',1,2147483647),'offered_quantity'=>ApiInput::integer($data['offered_quantity'],'offered_quantity',0,2147483647),'category_id'=>ApiInput::integer($data['category_id'],'category_id'),'product_type'=>self::identifier($data['product_type'],80),'country'=>self::identifier($data['country'],80)];
            case 'targets':
                self::keys($data,[],['after']);
                return ['after'=>ApiInput::integer($data['after']??0,'after',0)];
            case 'preview':
                self::keys($data,['mapping_id']);
                return ['mapping_id'=>ApiInput::integer($data['mapping_id'],'mapping_id')];
            case 'approve':
                self::keys($data,['mapping_id','digest','confirmed']);
                return ['mapping_id'=>ApiInput::integer($data['mapping_id'],'mapping_id'),'digest'=>self::string($data['digest'],64),'confirmed'=>self::confirm($data['confirmed'])];
            case 'revoke':
                self::keys($data,['category_id','revision','confirmed']);
                return ['category_id'=>ApiInput::integer($data['category_id'],'category_id'),'revision'=>ApiInput::integer($data['revision'],'revision'),'confirmed'=>self::confirm($data['confirmed'])];
            default:throw new HttpError(404,'Hub işlemi bulunamadı.');
        }
    }
}
