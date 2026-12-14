<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
require dirname(__DIR__).'/app/bootstrap.php';

use KodPazar\Domain\{FinancialReports,ReportExport,ReportPeriod,SaasFinanceExport,SaasFinanceRange,Xlsx};

function financialCheck(bool $ok,string $message): void
{
    if(!$ok)throw new RuntimeException($message);
    fwrite(STDOUT,"PASS financial precision: $message\n");
}

$large='100999999999998.99'; // 101 valid orders at the existing 999999999999.99 limit.
$negative='-100999999999998.99';
$period=ReportPeriod::fromQuery(['from'=>'2001-01-01','to'=>'2001-01-31']);
$finance=array_fill_keys(['orders','gross','vat','cost','commission','shipping','other','refund','return_vat','recovered_cost','contribution','excluded'],'0.00');
$finance['orders']=101;$finance['gross']=$large;$finance['contribution']=$negative;
$data=[
    'daily'=>[['day'=>'2001-01-01','total'=>$large,'orders'=>101,'refund'=>'0.01','returned_quantity'=>1]],
    'comparison'=>['current'=>['gross'=>$large,'orders'=>101],'previous'=>['gross'=>'1999999999999.98','orders'=>2]],
    'finance'=>$finance,
    'breakdowns'=>['Ürün'=>[['label'=>'=1+1','quantity'=>101,'gross'=>$large,'line_contribution'=>$negative,'unallocated'=>0]]],
    'stockReport'=>[['label'=>'Precision warehouse','quantity'=>101,'reserved'=>0,'valuation'=>$large]],
    'returnReport'=>[['label'=>'SKU','quantity'=>1,'refund'=>'0.01']],
    'storeFinance'=>[['name'=>'Precision store','orders'=>101,'gross'=>$large,'refund'=>'0.01','contribution'=>$negative]],
    'vatReport'=>[['rate'=>'20.00','gross'=>$large,'vat'=>'12.50','refund'=>'0.01','return_vat'=>'0.00','net_vat'=>'12.50']],
    'expenseTotals'=>[], 'unsold'=>[],
    'shippingReport'=>['cost'=>['orders'=>101,'cost_orders'=>2,'cost'=>$large,'desi'=>'12.50'],'accounts'=>[]],
];
$find=static function(array $rows,string $label): array {
    foreach($rows as $row)if(($row[0]??null)===$label)return $row;
    throw new RuntimeException('Missing report row: '.$label);
};
$oldPrecision=ini_get('precision');
$file=tempnam(sys_get_temp_dir(),'kp-financial-precision-');
try{
    ini_set('precision','14');
    $rows=ReportExport::rows($period,$data);
    financialCheck($find($rows,'Tahmini katkı')[1]===$negative,'large signed contribution remains exact text');
    financialCheck($find($rows,'Ciro')[1]===$large&&$find($rows,'Ciro')[2]==='1999999999999.98','comparison preserves Excel and PHP serialization boundaries');
    financialCheck($find($rows,'Precision store')[4]===$negative&&$find($rows,'Precision warehouse')[3]===$large,'store and inventory totals retain exact decimals');
    financialCheck(FinancialReports::exportNumber('12.50')===12.5&&FinancialReports::exportNumber('-9.99')===-9.99,'ordinary signed decimals remain numeric');
    financialCheck(FinancialReports::exportNumber('0.00')===0.0&&FinancialReports::exportNumber('101')===101.0,'zero and normal counts remain numeric');
    financialCheck(FinancialReports::exportNumber('1999999999999.98')==='1999999999999.98','PHP precision cannot truncate a nominally Excel-safe value');
    financialCheck(FinancialReports::exportNumber('=1+1')==='=1+1','non-numeric text is not coerced to zero');
    ini_set('precision','17');
    financialCheck(FinancialReports::exportNumber($large)===$large,'Excel significant-digit limit is independent of PHP precision');
    ini_set('precision','14');
    Xlsx::write($file,$rows);
    $read=Xlsx::read($file);
    financialCheck($find($read,'Tahmini katkı')[1]===$negative&&$find($read,'Ciro')[2]==='1999999999999.98','real XLSX round-trip preserves large and negative amounts');
    $zip=new ZipArchive();financialCheck($zip->open($file)===true,'real XLSX opens');
    $xml=$zip->getFromName('xl/worksheets/sheet1.xml');$zip->close();
    $doc=new DOMDocument();financialCheck($doc->loadXML($xml,LIBXML_NONET),'real XLSX worksheet parses');
    $xpath=new DOMXPath($doc);$xpath->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    financialCheck($xpath->query('//s:c[@t="inlineStr"][s:is/s:t="'.$negative.'"]')->length>=2,'unsafe signed totals are literal XLSX strings');
    financialCheck($xpath->query('//s:c[@t="n"][s:v="0.01"]')->length>=1,'small currency remains a numeric XLSX cell');
    financialCheck($xpath->query('//s:f')->length===0,'user formula-shaped label is never an XLSX formula');
    ob_start();ReportExport::download('csv',$period,$data);$csv=ob_get_clean();
    financialCheck(str_contains($csv,$large)&&str_contains($csv,'1999999999999.98'),'actual CSV download retains every cent');
    financialCheck(str_contains($csv,"'=1+1"),'actual CSV download preserves formula protection');
    $saasRange=new SaasFinanceRange('2001-01-01','2001-01-31',$period->start,$period->end,'2000-12-01 00:00:00',0,0,'all',1);
    $saasData=['legacy'=>0,'current'=>['mrr'=>$large,'amount'=>'1999999999999.98'],'previous'=>[],'monthly'=>[],'byPlan'=>[],'payments'=>[],'changes'=>[]];
    $saasRows=SaasFinanceExport::rows($saasRange,$saasData,true);
    financialCheck($find($saasRows,'MRR (TL)')[1]===$large&&$find($saasRows,'Doğrulanmış tahsilat (TL)')[1]==='1999999999999.98','SaaS export preserves both precision boundaries');
    Xlsx::write($file,$saasRows);$saasRead=Xlsx::read($file);
    financialCheck($find($saasRead,'MRR (TL)')[1]===$large&&$find($saasRead,'Doğrulanmış tahsilat (TL)')[1]==='1999999999999.98','SaaS real XLSX round-trip preserves contract and cash totals');
    financialCheck(FinancialReports::formatNumber($large)==='100.999.999.999.998,99'&&FinancialReports::formatNumber($negative)==='-100.999.999.999.998,99','large signed display preserves exact cents');
    financialCheck(FinancialReports::formatNumber('12.50')==='12,50'&&FinancialReports::formatNumber('-0.005')==='-0,01'&&FinancialReports::formatNumber('-0.001')==='0,00','ordinary display and half-up rounding remain compatible');
    financialCheck(FinancialReports::formatNumber('9999999999999999.995')==='10.000.000.000.000.000,00','decimal rounding carries without float overflow');
    financialCheck(FinancialReports::sumAmounts(['999999999999999999999999.99','0.01'])==='1000000000000000000000000.00','chart sum is exact beyond integer capacity');
    financialCheck(FinancialReports::sumAmounts([$large,$negative,'-0.01'])==='-0.01','signed chart sum and cancellation retain one cent');
    $render=static function(string $view,array $variables): string {
        extract($variables,EXTR_SKIP);ob_start();
        try{require KP_ROOT.'/app/Views/'.$view.'.php';return ob_get_clean();}
        catch(Throwable $e){ob_end_clean();throw $e;}
    };
    $_SESSION=[];$finance['commission']='12.50';
    $series=[['day'=>'2001-01-01','total'=>'100999999999998.98','refund'=>'100999999999998.98','orders'=>100,'returned_quantity'=>100],['day'=>'2001-01-02','total'=>'0.01','refund'=>'0.01','orders'=>1,'returned_quantity'=>1]];
    $viewData=['user'=>['role'=>'owner','tenant_id'=>1,'id'=>1],'menu'=>[],'route'=>'dashboard','days'=>30,'period'=>$period,'finance'=>$finance,'metrics'=>['Ciro (TL)'=>$large,'Ürünler'=>101],'comparison'=>$data['comparison'],'series'=>$series,'modules'=>[],'preferences'=>[]];
    $html=$render('finance',$viewData);
    financialCheck(str_contains($html,'100.999.999.999.998,99 TL')&&str_contains($html,'-100.999.999.999.998,99 TL')&&str_contains($html,'12,50 TL'),'actual finance view retains large negative and normal values');
    $html=$render('dashboard',$viewData);
    financialCheck(str_contains($html,'100.999.999.999.998,99')&&str_contains($html,'1.999.999.999.999,98'),'actual dashboard summary and comparison retain exact amounts');
    $items=[['id'=>'core:summary','name'=>'Özet','width'=>'12'],['id'=>'core:comparison','name'=>'Karşılaştırma','width'=>'12'],['id'=>'core:sales','name'=>'Satış','width'=>'12']];
    $html=$render('dashboard_custom',$viewData+['items'=>$items]);
    financialCheck(str_contains($html,'100.999.999.999.998,99')&&str_contains($html,'data-chart-total="total">100999999999998.99</strong>'),'actual custom dashboard preserves its card and exact chart total');
    $html=$render('dashboard_chart',['key'=>'total','chartRows'=>$series,'unit'=>'TL','item'=>['name'=>'Satış']]);
    financialCheck(str_contains($html,'data-chart-total="total">100999999999998.99</strong>'),'actual chart total sums decimal rows exactly');
    $html=$render('report_charts',['dailyDetails'=>$series]);
    financialCheck(str_contains($html,'<strong>100.999.999.999.998,99 TL</strong>')&&str_contains($html,'<strong>101 adet</strong>'),'actual report chart retains money and count totals');
    $html=$render('platform_finance',['overview'=>['list_price_monthly'=>$large]]);
    financialCheck(str_contains($html,'100.999.999.999.998,99 TL'),'actual platform list-price metric retains cents');
}finally{
    if(ob_get_level()>0)ob_end_clean();
    ini_set('precision',(string)$oldPrecision);
    if(is_file($file))unlink($file);
}
