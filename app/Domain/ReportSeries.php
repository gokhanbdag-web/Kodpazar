<?php
declare(strict_types=1);
namespace KodPazar\Domain;

final class ReportSeries
{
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
