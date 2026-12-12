<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\HttpError;

/** Historical local classification is evidence, never a central adapter input. */
final class GlobalCatalogPayload
{
    public const OPERATIONS=['publish_product','update_product','republish_product','sync_stock','sync_price'];

    public static function required(string $operation,array $manifest,bool $locked): bool
    {
        return in_array($operation,self::OPERATIONS,true)&&($locked||($manifest['central_catalog']??false));
    }

    public static function project(array $payload,string $operation): array
    {
        unset($payload['product']['category_id'],$payload['product']['brand_id'],$payload['product']['cost'],$payload['product_attributes']);
        foreach($payload['variants']??[] as $index=>$variant){
            unset($variant['attributes'],$variant['attribute_values'],$variant['cost'],$variant['variant_cost']);
            $payload['variants'][$index]=$variant;
        }
        $payload['mappings']=array_values(array_filter($payload['mappings']??[],static fn($m)=>in_array($m['kind'],['warehouse','carrier'],true)));
        // Stock and price updates address an existing listing by remote ID and SKU.
        // They must not resend taxonomy or require a new taxonomy mapping to lower stock.
        if(in_array($operation,['sync_stock','sync_price'],true)){
            unset($payload['central_catalog'],$payload['provider_category'],$payload['provider_product_fields']);
            foreach($payload['variants']??[] as $index=>$variant){
                unset($variant['provider_fields']);
                $payload['variants'][$index]=$variant;
            }
        }
        return $payload;
    }

    public static function assertIsolated(array $payload,string $operation): void
    {
        if(self::project($payload,$operation)!==$payload)throw new HttpError(409,'Eski katalog verisi uzak işleme gönderilemez.');
        if(in_array($operation,['sync_stock','sync_price'],true)&&empty($payload['external_id']))throw new HttpError(409,'Mevcut uzak ürün kimliği gerekli.');
    }
}
