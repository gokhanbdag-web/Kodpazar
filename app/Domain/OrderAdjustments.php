<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class OrderAdjustments
{
    public function __construct(private Database $db) {}

    public static function allocate(array $lines,int $discount,array $details): array
    {
        $weights=array_map(fn($line)=>Money::multiply(Money::minor($line['unit']),$line['qty']),$lines);
        if($discount>array_sum($weights))throw new \InvalidArgumentException('İndirim sipariş tutarını aşamaz.');
        $discounts=AmountAllocation::distribute($discount,$weights);
        $net=[];
        foreach($weights as $i=>$gross)$net[]=$gross-$discounts[$i];
        $fees=[];
        foreach(['commission','shipping_cost','other_cost'] as $key)$fees[$key]=AmountAllocation::distribute(Money::minor($details[$key]),$net);
        foreach($lines as $i=>&$line){
            $line['tax']=Money::decimal(Money::includedVat($net[$i],Money::minor($line['vat'])));
            $line['adjustments']=['discount'=>Money::decimal($discounts[$i])];
            foreach($fees as $key=>$values)$line['adjustments'][$key]=Money::decimal($values[$i]);
        }
        unset($line);
        return $lines;
    }

    public function save(int $tenant,int $order,int $item,array $amounts): void
    {
        $this->db->execute('INSERT INTO order_line_adjustments(item_id,tenant_id,order_id,discount,commission,shipping_cost,other_cost) VALUES(?,?,?,?,?,?,?)',[$item,$tenant,$order,$amounts['discount'],$amounts['commission'],$amounts['shipping_cost'],$amounts['other_cost']]);
    }
}
