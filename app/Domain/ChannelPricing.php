<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\Registry;

final class ChannelPricing
{
    public function __construct(private Database $db,private Registry $registry) {}

    /** Cost and fixed expense are VAT-exclusive. Commission is a percentage of gross sales,
     * desired margin is a percentage of net sales. Result rounds upward to a full kuruş. */
    public static function calculate(string $cost,string $fixed,string $vat,string $commission,string $margin): string
    {
        $base=Money::minor($cost)+Money::minor($fixed);
        $v=Money::minor($vat);$c=Money::minor($commission);$m=Money::minor($margin);
        if($v>10000||$c>=10000||$m>=10000)throw new \InvalidArgumentException('Oranlar geçersiz.');
        $denominator=10000*(10000-$m)-$c*(10000+$v);
        if($denominator<=0)throw new \InvalidArgumentException('Komisyon ve hedef marj için geçerli satış fiyatı yok.');
        // Restrict the calculation domain to keep integer products inside signed 64-bit.
        if($base>10000000000)throw new \InvalidArgumentException('Hesaplama maliyet sınırı aşıldı.');
        $numerator=$base*10000*(10000+$v);
        return Money::decimal(intdiv($numerator+$denominator-1,$denominator));
    }

    public function apply(int $tenant,int $product,int $connection,string $fixed,string $commission,string $margin): array
    {
        $allowed=array_map('intval',array_column($this->registry->connections($tenant,'marketplace'),'id'));
        if(!in_array($connection,$allowed,true))throw new HttpError(404,'Etkin mağaza bulunamadı.');
        return $this->db->transaction(function()use($tenant,$product,$connection,$fixed,$commission,$margin){
            $p=$this->db->one('SELECT id FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$product]);
            if(!$p)throw new HttpError(404,'Ürün bulunamadı.');
            $rows=$this->db->all('SELECT v.id,COALESCE(vc.cost,p.cost) cost,COALESCE(s.vat_rate,0) vat FROM variants v JOIN products p ON p.tenant_id=v.tenant_id AND p.id=v.product_id LEFT JOIN variant_costs vc ON vc.tenant_id=v.tenant_id AND vc.variant_id=v.id LEFT JOIN product_specs s ON s.tenant_id=p.tenant_id AND s.product_id=p.id WHERE v.tenant_id=? AND v.product_id=? ORDER BY v.id',[$tenant,$product]);
            $prices=[];
            foreach($rows as $row)$prices[(int)$row['id']]=self::calculate($row['cost'],$fixed,$row['vat'],$commission,$margin);
            $listing=new ListingOperations($this->db,$this->registry);
            $old=$listing->overrides($tenant,$product,$connection);
            $listing->content($tenant,$product,$connection,$old['title']??'',$old['description']??'',$prices);
            return $prices;
        });
    }
}
