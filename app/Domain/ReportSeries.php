<?php
declare(strict_types=1);
namespace KodPazar\Domain;

final class ReportSeries
{
    public static function comparison(ReportPeriod $period,array $currentSales,array $previousSales,array $currentReturns=[],array $previousReturns=[]): array
    {
        $previous=new ReportPeriod($period->previousStart(),$period->start,$period->days);
        $current=self::calendar($period,$currentSales,$currentReturns);
        $prior=self::calendar($previous,$previousSales,$previousReturns);
        $rows=[];
        foreach($current as $i=>$day){
            // Use the corresponding calendar day offset, never an unrelated calendar date.
            $old=$prior[$i]??null;
            $rows[]=['day'=>$day['day'],'previous_day'=>$old['day']??'',
                'gross'=>$day['total'],'previous_gross'=>$old['total']??'0.00',
                'orders'=>$day['orders'],'previous_orders'=>$old['orders']??0,
                'refund'=>$day['refund'],'previous_refund'=>$old['refund']??'0.00',
                'returned_quantity'=>$day['returned_quantity'],'previous_returned_quantity'=>$old['returned_quantity']??0];
        }
        return $rows;
    }

    // The requested interval may begin or end partway through a calendar day.
    public static function calendar(ReportPeriod $period,array $sales,array $returns=[]): array
    {
        $start=(new \DateTimeImmutable($period->start))->setTime(0,0);
        $end=new \DateTimeImmutable($period->end);
        $byDay=array_column($sales,null,'day');
        $byReturn=array_column($returns,null,'day');
        $rows=[];
        for($day=$start;$day<$end;$day=$day->modify('+1 day')){
            $key=$day->format('Y-m-d');
            $rows[]=[
                'day'=>$key,
                'total'=>$byDay[$key]['total']??'0.00',
                'orders'=>(int)($byDay[$key]['orders']??0),
                'refund'=>$byReturn[$key]['refund']??'0.00',
                'returned_quantity'=>(int)($byReturn[$key]['quantity']??0),
            ];
        }
        return $rows;
    }
}
