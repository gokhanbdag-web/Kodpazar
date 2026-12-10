<?php
declare(strict_types=1);
namespace KodPazar\Domain;

final class AmountAllocation
{
    /** floor(amount * weight / total), without overflowing a 64-bit integer. */
    public static function share(int $amount,int $weight,int $total): int
    {
        if($amount<0||$weight<0||$total<1||$weight>$total)throw new \InvalidArgumentException('Geçersiz dağıtım oranı.');
        Money::decimal($amount);Money::decimal($total);
        $quotient=0;$remainder=0;
        foreach(str_split(decbin($weight)) as $bit){
            $quotient*=2;$remainder=$remainder*2+($bit==='1'?$amount:0);
            $quotient+=intdiv($remainder,$total);$remainder%=$total;
        }
        return $quotient;
    }

    /** Allocate by cumulative weights so the sum is exact to one kuruş. */
    public static function distribute(int $amount,array $weights): array
    {
        if(!$weights||min($weights)<0)throw new \InvalidArgumentException('Geçersiz dağıtım ağırlıkları.');
        $total=array_sum($weights);
        if($total===0){
            // Zero-priced orders can still have operating costs.
            $weights=array_fill(0,count($weights),1);$total=count($weights);
        }
        $result=[];$cumulative=0;$previous=0;
        foreach($weights as $weight){
            $cumulative+=$weight;
            $next=self::share($amount,$cumulative,$total);
            $result[]=$next-$previous;$previous=$next;
        }
        return $result;
    }
}
