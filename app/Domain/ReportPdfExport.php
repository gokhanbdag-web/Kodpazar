<?php
declare(strict_types=1);
namespace KodPazar\Domain;
use KodPazar\Core\{Database,Permissions};
use KodPazar\Modules\Registry;
final class ReportPdfExport
{
    public static function tenant(Database $db,Registry $registry,int $tenant,array $user,ReportPeriod $period): void
    {
        $rows=$db->transaction(function()use($db,$registry,$tenant,$user,$period){
            $scope=$user['resource_scope']??null;
            if($scope===null&&Permissions::financial($user))return ReportExport::rows($period,(new ReportDetails($db,$registry))->read($tenant,$period));
            $rows=[['Başlangıç',$period->start],['Bitiş (hariç)',$period->end],['Yetkili satış özeti'],['Tarih','Ödenmiş sipariş','Brüt satış (TL)']];
            foreach((new ScopedOrders($db))->daily($tenant,$scope,$period) as $row)$rows[]=[$row['day'],$row['orders'],$row['total']];
            if($scope!==null&&Permissions::financial($user)){
                $rows[]=[];$rows[]=['Yetkili finansal katkı'];$rows[]=array_values(ScopedFinancialReport::HEADERS);
                foreach((new ScopedFinancialReport($db))->rows($tenant,$scope,$period) as $row)$rows[]=array_map(static fn($key)=>$row[$key],array_keys(ScopedFinancialReport::HEADERS));
            }
            return $rows;
        });
        ReportPdf::download('KodPazar - İşletme raporu','kodpazar-rapor',$rows);
    }
}
