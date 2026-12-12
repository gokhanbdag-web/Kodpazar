<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

/** A provider financial group or an explicitly confirmed local item resolves repeated SKUs. */
final class ProviderReturnLine
{
    public function __construct(private Database $db){}

    public static function terms(array $data): ?array
    {
        if(!array_key_exists('line_terms',$data))return null;
        $terms=$data['line_terms'];
        if(!is_array($terms)||!array_key_exists('price',$terms)||!array_key_exists('vat_rate',$terms))throw new \InvalidArgumentException('Complete return line terms required.');
        $vat=Money::minor($terms['vat_rate']);
        if($vat>10000)throw new \InvalidArgumentException('Invalid return VAT rate.');
        return ['price'=>Money::decimal(Money::minor($terms['price'])),'vat_rate'=>Money::decimal($vat)];
    }

    public static function matches(array $line,?array $terms): bool
    {
        return $terms===null||(Money::minor($line['unit_price'])===Money::minor($terms['price'])&&Money::minor($line['vat_rate'])===Money::minor($terms['vat_rate']));
    }

    public static function choose(array $lines,?array $terms,int $explicit=0): int
    {
        if(!$lines)throw new HttpError(422,'Yerel sipariş kalemi bulunamadı.');
        $groups=[];
        foreach($lines as $line)$groups[Money::minor($line['unit_price']).':'.Money::minor($line['vat_rate'])]=true;
        if($terms===null&&count($groups)>1)throw new HttpError(409,'Farklı fiyat veya KDV için sağlayıcı kalem kanıtı gerekli.');
        $matches=array_values(array_filter($lines,static fn($line)=>self::matches($line,$terms)&&($explicit===0||(int)$line['id']===$explicit)));
        if(count($matches)!==1)throw new HttpError(409,'Tekil yerel iade kalemi seçilmeli ve doğrulanmalı.');
        return (int)$matches[0]['id'];
    }

    public function select(int $tenant,int $order,string $sku,?array $terms,int $explicit=0): int
    {
        $lines=$this->db->all('SELECT i.id,i.unit_price,d.vat_rate FROM order_items i JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id JOIN order_line_details d ON d.tenant_id=i.tenant_id AND d.order_id=i.order_id AND d.item_id=i.id WHERE i.tenant_id=? AND i.order_id=? AND v.sku=? FOR UPDATE',[$tenant,$order,$sku]);
        return self::choose($lines,$terms,$explicit);
    }
}
