<?php
declare(strict_types=1);
namespace KodPazar\Domain;

final class SaasFinanceExport
{
    public const METRICS=[
        'mrr'=>'MRR (TL)','arr'=>'ARR (TL)','opening_mrr'=>'Açılış MRR (TL)',
        'opening_customers'=>'Açılış ücretli firma','closing_customers'=>'Kapanış ücretli firma',
        'churned'=>'Kaybedilen firma','churn_rate'=>'Firma kayıp oranı (%)','added'=>'Yeni / geri dönen firma',
        'migrated_out'=>'Paket değiştiren açılış firması','due'=>'Vadesi gelen dönem','renewed'=>'Zamanında yenilenen dönem',
        'renewal_rate'=>'Zamanında yenileme oranı (%)','amount'=>'Doğrulanmış tahsilat (TL)','payments'=>'Tahsilat adedi',
        'unactivated_amount'=>'Aktivasyon bekleyen tahsilat (TL)','unactivated_count'=>'Aktivasyon bekleyen ödeme',
        'upgrade_amount'=>'Oransal yükseltme tahsilatı (TL)'
    ];

    public static function rows(SaasFinanceRange $range,array $data): array
    {
        $rows=[['KodPazar SaaS finans raporu'],['Başlangıç (dahil)',$range->start],['Bitiş (hariç)',$range->end],
            ['Önceki dönem başlangıcı',$range->previous],['Paket ID (0=tümü)',$range->plan],['Firma ID (0=tümü)',$range->tenant],
            ['Ödeme geçmişi durum filtresi',$range->paymentState],['Anlık tarihçesiz aktif/deneme firma',$data['legacy']],
            ['MRR/ARR: doğrulanmış ücretli sözleşme dönemi; yıllık tutar aylığa normalize, dönem indirimi dahil, oransal tahsilat hariç.'],
            ['Tahsilat: doğrulanmış ödeme, aktivasyon bekleyen ödeme dahil; muhasebe geliri veya net kâr değildir.'],
            ['Oranlar: boş değer paydanın sıfır olduğunu gösterir. Paket geçişi müşteri kaybı değildir.'],
            [],['Gösterge','Seçilen dönem','Önceki eşit süre']];
        foreach(self::METRICS as $key=>$label)$rows[]=[$label,$data['current'][$key]??'',$data['previous'][$key]??''];
        $rows[]=[];$rows[]=['Ay','MRR (TL)','ARR (TL)','Tahsilat (TL)','Ücretli firma','Kayıp (%)','Yenileme (%)'];
        foreach($data['monthly'] as $m)$rows[]=[$m['month'],$m['mrr'],$m['arr'],$m['amount'],$m['closing_customers'],$m['churn_rate']??'',$m['renewal_rate']??''];
        $rows[]=[];$rows[]=['Paket ID','Paket','Ücretli firma','MRR (TL)','ARR (TL)','Tahsilat adedi','Tahsilat (TL)'];
        foreach($data['byPlan'] as $p)$rows[]=[$p['plan_id'],$p['plan'],$p['customers'],$p['mrr'],$p['arr'],$p['payments'],$p['amount']];
        $rows[]=[];$rows[]=['Ödeme kaynağı','Kayıt','Firma ID','Firma','Paket','Dönem (ay)','Tutar (TL)','Durum','İşlem','Referans','Kayıt zamanı','Tahsilat zamanı'];
        foreach($data['payments'] as $p)$rows[]=array_map(static fn($k)=>$p[$k]??'',['source','record_id','tenant_id','company','plan','months','amount','state','kind','reference','event_at','received_at']);
        $rows[]=[];$rows[]=['Abonelik değişiklik ID','Firma ID','Firma','İşlem','Önceki paket','Sonraki paket','Tutar (TL)','Kayıt zamanı','Etkin zaman','Ödeme ID'];
        foreach($data['changes'] as $c)$rows[]=array_map(static fn($k)=>$c[$k]??'',['id','tenant_id','company','kind','from_plan','to_plan','amount','created_at','effective_at','payment_id']);
        return $rows;
    }

    public static function download(string $format,SaasFinanceRange $range,array $data): void
    {
        $rows=self::rows($range,$data);
        if($format==='xlsx'){Xlsx::download('kodpazar-saas-finans',$rows);return;}
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="kodpazar-saas-finans.csv"');
        header('Cache-Control: no-store');
        $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");
        foreach($rows as $row)fputcsv($out,array_map(static fn($v)=>is_string($v)?FinancialReports::csvCell($v):$v,$row),';','"','');
        fclose($out);
    }
}
