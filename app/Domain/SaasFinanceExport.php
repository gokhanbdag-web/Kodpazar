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
        'renewal_rate'=>'Zamanında yenileme oranı (%)','renewed_by_close'=>'Kapanışa kadar yenilenen dönem','renewal_by_close_rate'=>'Kapanışa kadar yenileme oranı (%)','amount'=>'Doğrulanmış tahsilat (TL)','payments'=>'Tahsilat adedi',
        'unactivated_amount'=>'Aktivasyon bekleyen tahsilat (TL)','unactivated_count'=>'Aktivasyon bekleyen ödeme',
        'upgrade_amount'=>'Oransal yükseltme tahsilatı (TL)'
    ];

    private static function number($value,bool $numeric)
    {
        if($value===null||$value==='')return '';
        // Excel's 15 significant-digit limit: retain exact large decimal values as text.
        if(!$numeric||!preg_match('/^\d+(?:\.\d+)?$/D',(string)$value)||strlen(ltrim(str_replace('.','',(string)$value),'0'))>15)return $value;
        return str_contains((string)$value,'.')?(float)$value:(int)$value;
    }

    public static function rows(SaasFinanceRange $range,array $data,bool $numeric=false): array
    {
        $rows=[['KodPazar SaaS finans raporu'],['Başlangıç (dahil)',$range->start],['Bitiş (hariç)',$range->end],
            ['Önceki dönem başlangıcı',$range->previous],['Paket ID (0=tümü)',$range->plan],['Firma ID (0=tümü)',$range->tenant],
            ['Ödeme geçmişi durum filtresi',$range->paymentState],['Anlık tarihçesiz aktif/deneme firma',$data['legacy']],
            ['MRR/ARR: doğrulanmış ücretli sözleşme dönemi; yıllık tutar aylığa normalize, dönem indirimi dahil, oransal tahsilat hariç.'],
            ['Tahsilat: doğrulanmış ödeme, aktivasyon bekleyen ödeme dahil; muhasebe geliri veya net kâr değildir.'],
            ['Oranlar: boş değer paydanın sıfır olduğunu gösterir. Paket geçişi müşteri kaybı değildir.'],
            [],['Gösterge','Seçilen dönem','Önceki eşit süre']];
        foreach(self::METRICS as $key=>$label)$rows[]=[$label,self::number($data['current'][$key]??null,$numeric),self::number($data['previous'][$key]??null,$numeric)];
        $rows[]=[];$rows[]=['Ay','MRR (TL)','ARR (TL)','Tahsilat (TL)','Ücretli firma','Kayıp (%)','Zamanında yenileme (%)','Kapanışa kadar yenileme (%)'];
        foreach($data['monthly'] as $m)$rows[]=array_merge([$m['month']],array_map(static fn($key)=>self::number($m[$key]??null,$numeric),['mrr','arr','amount','closing_customers','churn_rate','renewal_rate','renewal_by_close_rate']));
        $rows[]=[];$rows[]=['Paket ID','Paket','Ücretli firma','MRR (TL)','ARR (TL)','Tahsilat adedi','Tahsilat (TL)'];
        foreach($data['byPlan'] as $p)$rows[]=array_merge([$p['plan_id'],$p['plan']],array_map(static fn($key)=>self::number($p[$key]??null,$numeric),['customers','mrr','arr','payments','amount']));
        $rows[]=[];$rows[]=['Ödeme kaynağı','Kayıt','Firma ID','Firma','Paket','Dönem (ay)','Tutar (TL)','Durum','İşlem','Referans','Kayıt zamanı','Tahsilat zamanı'];
        foreach($data['payments'] as $p)$rows[]=array_map(static fn($k)=>in_array($k,['months','amount'],true)?self::number($p[$k]??null,$numeric):($p[$k]??''),['source','record_id','tenant_id','company','plan','months','amount','state','kind','reference','event_at','received_at']);
        $rows[]=[];$rows[]=['Abonelik değişiklik ID','Firma ID','Firma','İşlem','Önceki paket','Sonraki paket','Tutar (TL)','Kayıt zamanı','Etkin zaman','Ödeme ID'];
        foreach($data['changes'] as $c)$rows[]=array_map(static fn($k)=>$k==='amount'?self::number($c[$k]??null,$numeric):($c[$k]??''),['id','tenant_id','company','kind','from_plan','to_plan','amount','created_at','effective_at','payment_id']);
        return $rows;
    }

    public static function download(string $format,SaasFinanceRange $range,array $data): void
    {
        $rows=self::rows($range,$data,$format==='xlsx');
        if($format==='xlsx'){Xlsx::download('kodpazar-saas-finans',$rows);return;}
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="kodpazar-saas-finans.csv"');
        header('Cache-Control: no-store');
        $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");
        foreach($rows as $row)fputcsv($out,array_map(static fn($v)=>is_string($v)?FinancialReports::csvCell($v):$v,$row),';','"','');
        fclose($out);
    }
}
