<?php
declare(strict_types=1);
namespace KodPazar\Domain;

final class ReportExport
{
    private const FINANCE=[
        'orders'=>'Hesaba alınan sipariş','gross'=>'KDV dahil satış','vat'=>'Satış KDV',
        'cost'=>'Ürün maliyeti','commission'=>'Komisyon','shipping'=>'Kargo maliyeti',
        'other'=>'Diğer maliyet','refund'=>'İadeler','return_vat'=>'İade KDV düzeltmesi',
        'recovered_cost'=>'Stoğa dönen maliyet','contribution'=>'Tahmini katkı',
        'excluded'=>'Eksik maliyet/vergi kaydı olan sipariş',
    ];

    private static function section(array &$rows,string $title,array $headers,array $data,array $keys,array $numbers): void
    {
        $rows[]=[];$rows[]=[$title];$rows[]=$headers;
        foreach($data as $row){
            $line=[];
            foreach($keys as $key){
                $value=$row[$key]??'';
                $line[]=in_array($key,$numbers,true)?FinancialReports::exportNumber($value):(string)$value;
            }
            $rows[]=$line;
        }
    }

    public static function rows(ReportPeriod $period,array $data): array
    {
        $rows=[['KodPazar – Gelişmiş rapor'],['Başlangıç (dahil)',$period->start],['Bitiş (hariç)',$period->end],
            ['Stok ve katalog ölçümleri anlıktır; tutarlar TL. Katkı muhasebe net kârı değildir.'],
            ['Katalog kırılımları: ciroya göre ilk 20; iadeler: adede göre ilk 20; satılmayan ürünler: en fazla 100.']];
        self::section($rows,'Günlük satış ve iade',['Tarih','Ciro','Sipariş','İade tutarı','İade adedi'],
            $data['daily'],['day','total','orders','refund','returned_quantity'],['total','orders','refund','returned_quantity']);
        if(isset($data['dailyComparison']))self::section($rows,'Günlük dönem karşılaştırması',['Seçilen gün','Önceki dönem günü','Ciro (TL)','Önceki ciro (TL)','Sipariş','Önceki sipariş','İade tutarı (TL)','Önceki iade tutarı (TL)','İade adedi','Önceki iade adedi'],$data['dailyComparison'],['day','previous_day','gross','previous_gross','orders','previous_orders','refund','previous_refund','returned_quantity','previous_returned_quantity'],['gross','previous_gross','orders','previous_orders','refund','previous_refund','returned_quantity','previous_returned_quantity']);
        $comparison=$data['comparison'];
        $rows[]=[];$rows[]=['Dönem karşılaştırması','Seçilen dönem','Önceki dönem'];
        foreach(['gross'=>'Ciro','orders'=>'Ödenmiş sipariş'] as $key=>$label){
            $rows[]=[$label,FinancialReports::exportNumber($comparison['current'][$key]),FinancialReports::exportNumber($comparison['previous'][$key])];
        }
        $rows[]=[];$rows[]=['Finansal özet','Değer'];
        foreach(self::FINANCE as $key=>$label)$rows[]=[$label,FinancialReports::exportNumber($data['finance'][$key])];
        foreach($data['breakdowns'] as $label=>$records){
            self::section($rows,$label.' performansı',[$label,'Adet','Ciro','Satır katkısı','Dağıtılmamış eski satır'],
                $records,['label','quantity','gross','line_contribution','unallocated'],['quantity','gross','line_contribution','unallocated']);
        }
        self::section($rows,'Depo stok değerlemesi',['Depo','Adet','Rezerve','Değer'],
            $data['stockReport'],['label','quantity','reserved','valuation'],['quantity','reserved','valuation']);
        self::section($rows,'İade performansı',['SKU','Adet','İade'],
            $data['returnReport'],['label','quantity','refund'],['quantity','refund']);
        self::section($rows,'Etkin mağaza performansı',['Mağaza','Sipariş','Ciro','İade','Katkı'],
            $data['storeFinance'],['name','orders','gross','refund','contribution'],['orders','gross','refund','contribution']);
        self::section($rows,'KDV oranına göre satış ve iade',['Oran (%)','Satış','Satış KDV','İade','İade KDV','Net KDV'],
            $data['vatReport'],['rate','gross','vat','refund','return_vat','net_vat'],['rate','gross','vat','refund','return_vat','net_vat']);
        $expenses=array_map(static fn($row)=>['category'=>Expenses::CATEGORIES[$row['category']]??$row['category'],'total'=>$row['total']],$data['expenseTotals']);
        self::section($rows,'İşletme giderleri',['Kategori','Tutar'],$expenses,['category','total'],['total']);
        self::section($rows,'Satılmayan aktif ürünler',['SKU','Ürün'],$data['unsold'],['sku','name'],[]);
        $shipping=$data['shippingReport']??null;
        if($shipping!==null){
            $rows[]=[];$rows[]=['Sipariş bazında kayıtlı kargo maliyeti'];
            $rows[]=['Ödenmiş sipariş','Pozitif maliyetli sipariş','Kayıtlı maliyet (TL)','Sipariş desisi'];
            $rows[]=array_map(static fn($key)=>FinancialReports::exportNumber($shipping['cost'][$key]),['orders','cost_orders','cost','desi']);
            if($shipping['accounts'])self::section($rows,'Etkin kargo bağlantılarının gönderi durumu',['Bağlantı','Paket','Tam','Parçalı','Teslim','İptal / ret / geri dönüş','Sonuçlanmamış','Teslim oranı (%)'],$shipping['accounts'],['name','packages','full_packages','partial_packages','delivered','unsuccessful','unresolved','delivered_percent'],['packages','full_packages','partial_packages','delivered','unsuccessful','unresolved','delivered_percent']);
            $rows[]=['Maliyet ödeme tarihine, normal gönderiler oluşturma tarihine göre seçilir; durumlar güncel kayıttır. İade kargoları ayrı raporlanır. Sağlayıcı tarifeleri dahil değildir.'];
            if(!empty($shipping['charges'])){
                self::section($rows,'Belgelenmiş paket maliyetleri',['Bağlantı','Paket türü','Kayıtlı paket','KDV dahil tutar (TL)'],$shipping['charges'],['name','record_kind','packages','gross_amount'],['packages','gross_amount']);
                $rows[]=['Son geçerli revizyonun belge tarihi bazında manuel kayıtlar; geçersiz kayıtlar hariç. Sipariş maliyetlerine eklenmez ve otomatik finans işlemi oluşturmaz.'];
            }
            self::deliveryTiming($rows,$shipping['accounts'],'Normal gönderilerde gözlenen teslim süresi');
            self::carrierTiming($rows,$shipping['accounts'],'Normal gönderilerde taşıyıcı bildirimli teslim süresi');
            self::transitTiming($rows,$shipping['accounts'],'Normal gönderilerde doğrulanmış taşıma süresi');
            if(!empty($shipping['return_accounts'])){
                self::section($rows,'Etkin kargo bağlantılarının iade gönderileri',['Bağlantı','İade paketi','Teslim','İptal / ret / geri dönüş','Sonuçlanmamış','Teslim oranı (%)'],$shipping['return_accounts'],['name','packages','delivered','unsuccessful','unresolved','delivered_percent'],['packages','delivered','unsuccessful','unresolved','delivered_percent']);
                $rows[]=['İade gönderisi oluşturma tarihi ve güncel taşıyıcı durumu. Taşıyıcı teslimi fiziksel depo kabulü veya para iadesi değildir.'];
                self::deliveryTiming($rows,$shipping['return_accounts'],'İade gönderilerinde gözlenen teslim süresi');
                self::carrierTiming($rows,$shipping['return_accounts'],'İade gönderilerinde taşıyıcı bildirimli teslim süresi');
                self::transitTiming($rows,$shipping['return_accounts'],'İade gönderilerinde doğrulanmış taşıma süresi');
            }
        }
        if(count($rows)>10001)throw new \InvalidArgumentException('Rapor en fazla 10000 veri satırı içerebilir.');
        return $rows;
    }

    private static function deliveryTiming(array &$rows,array $accounts,string $title): void
    {
        if(!$accounts)return;
        $rows[]=[];$rows[]=[$title];$rows[]=['Bağlantı','Ölçülen teslim','Güncel teslim','Ortalama (saat)','En kısa (saat)','En uzun (saat)'];
        foreach($accounts as $a)$rows[]=[(string)$a['name'],(int)($a['timed_packages']??0),(int)$a['delivered'],$a['average_hours']??'',$a['minimum_hours']??'',$a['maximum_hours']??''];
        $rows[]=['Gönderi kaydı oluşturma ile ilk doğrulanmış teslim gözlemi arasındaki süre; gerçek taşıma süresi değildir. Eski ölçümsüz kayıtlar hariç.'];
    }

    private static function carrierTiming(array &$rows,array $accounts,string $title): void
    {
        if(!$accounts)return;
        $rows[]=[];$rows[]=[$title];$rows[]=['Bağlantı','Ölçülen teslim','Güncel teslim','Çelişkili','Ortalama (saat)','En kısa (saat)','En uzun (saat)'];
        foreach($accounts as $a)$rows[]=[(string)$a['name'],(int)($a['carrier_timed_packages']??0),(int)$a['delivered'],(int)($a['carrier_conflicting_packages']??0),$a['carrier_average_hours']??'',$a['carrier_minimum_hours']??'',$a['carrier_maximum_hours']??''];
        $rows[]=['Kayıt oluşturma ile taşıyıcı bildirimli teslim arasındaki süre; eksik ve çelişkili ölçümler hariç.'];
    }

    private static function transitTiming(array &$rows,array $accounts,string $title): void
    {
        if(!$accounts)return;
        $rows[]=[];$rows[]=[$title];$rows[]=['Bağlantı','Ölçülen teslim','Güncel teslim','Çelişkili','Ortalama (saat)','En kısa (saat)','En uzun (saat)'];
        foreach($accounts as $a)$rows[]=[(string)$a['name'],(int)($a['transit_timed_packages']??0),(int)$a['delivered'],(int)($a['transit_conflicting_packages']??0),$a['transit_average_hours']??'',$a['transit_minimum_hours']??'',$a['transit_maximum_hours']??''];
        $rows[]=['Yalnız doğrulanmış fiziksel devir ile teslim arasındaki süre; eksik ve çelişkili ölçümler hariç.'];
    }

    public static function download(string $format,ReportPeriod $period,array $data): void
    {
        $rows=self::rows($period,$data);
        if($format==='xlsx'){
            Xlsx::download('kodpazar-gelismis-rapor',$rows);
            return;
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="kodpazar-gelismis-rapor.csv"');
        header('Cache-Control: no-store');
        $out=fopen('php://output','w');
        fwrite($out,"\xEF\xBB\xBF");
        foreach($rows as $row){
            $safe=array_map(static fn($cell)=>is_string($cell)?FinancialReports::csvCell($cell):$cell,$row);
            fputcsv($out,$safe,';','"','');
        }
        fclose($out);
    }
}
