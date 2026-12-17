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

    /** Canonical member ordering and types are also the signed management arguments. */
    public static function arguments(string $action,array $data): array
    {
        switch($action){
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
