<?php
if(!defined('KP_ROOT')){http_response_code(404);exit;}
use KodPazar\Http\View as V;
?>
<section class="panel mb-4" data-report-comparison>
    <h2>Günlük dönem karşılaştırması</h2>
    <p class="small text-secondary">Satışlar ödeme, iadeler kayıt tarihine göre seçilen dönem ve hemen önceki eşit uzunluktaki dönem için karşılaştırılır. İade adedi iade edilen ürün miktarıdır; iade tutarı kaydedilen tutardır, banka tahsilat/iade doğrulaması değildir. Günler başlangıçtan itibaren aynı sırada eşleştirilir. Hareket olmayan günler sıfırdır; ilk ve son gün kısmi olabilir.</p>
    <div class="d-flex flex-wrap gap-3 mb-3 small"><span class="text-primary"><strong>■</strong> Seçilen dönem</span><span class="text-secondary"><strong>□</strong> Önceki dönem</span></div>
    <div class="row g-3">
    <?php foreach([['gross','previous_gross','Günlük ciro','TL'],['orders','previous_orders','Günlük ödenmiş sipariş','adet'],['refund','previous_refund','Günlük iade tutarı','TL'],['returned_quantity','previous_returned_quantity','Günlük iade adedi','adet']] as [$key,$prior,$label,$unit]):
        $max=max(1,...array_map(static fn($r)=>max((float)$r[$key],(float)$r[$prior]),$dailyComparison));
        $step=740/max(1,count($dailyComparison));$bar=max(0.25,min(14,$step*.37));?>
        <div class="col-lg-6"><div class="border rounded p-3 h-100"><h3 class="h5"><?=V::e($label)?></h3>
            <?php if(array_sum(array_column($dailyComparison,$key))==0&&array_sum(array_column($dailyComparison,$prior))==0):?><div class="empty-state">Her iki dönemde de hareket yok.</div>
            <?php else:?><svg class="sales-chart" viewBox="0 0 800 240" role="img" aria-label="<?=V::e($label.' dönem karşılaştırması')?>">
            <?php foreach([40,100,160,220] as $y):?><path class="grid-line" d="M20 <?=$y?> H780"/><?php endforeach;?>
            <?php foreach($dailyComparison as $i=>$r):$x=20+$i*$step+$step/2;$a=180*(float)$r[$key]/$max;$b=180*(float)$r[$prior]/$max;?>
                <rect class="text-primary" fill="currentColor" x="<?=V::e($x-$bar)?>" y="<?=V::e(220-$a)?>" width="<?=V::e($bar)?>" height="<?=V::e($a)?>"><title><?=V::e($r['day'].' · '.$r[$key].' '.$unit)?></title></rect>
                <rect class="text-secondary" fill="none" stroke="currentColor" x="<?=V::e($x)?>" y="<?=V::e(220-$b)?>" width="<?=V::e($bar)?>" height="<?=V::e($b)?>"><title><?=V::e($r['previous_day'].' · '.$r[$prior].' '.$unit)?></title></rect>
            <?php endforeach;?></svg><?php endif;?>
            <div class="small text-secondary">Seçilen: <?=V::e($dailyComparison[0]['day'].' – '.$dailyComparison[count($dailyComparison)-1]['day'])?></div>
            <div class="small text-secondary">Önceki: <?=V::e($dailyComparison[0]['previous_day'].' – '.$dailyComparison[count($dailyComparison)-1]['previous_day'])?></div>
        </div></div>
    <?php endforeach;?>
    </div>
    <details class="mt-3"><summary class="fw-semibold">Karşılaştırma değerlerini göster</summary><div class="table-responsive mt-3"><table class="table" data-report-comparison-table><thead><tr><th>Seçilen gün</th><th>Önceki gün</th><th>Ciro (TL)</th><th>Önceki ciro (TL)</th><th>Sipariş</th><th>Önceki sipariş</th><th>İade (TL)</th><th>Önceki iade (TL)</th><th>İade adedi</th><th>Önceki iade adedi</th></tr></thead><tbody>
    <?php foreach($dailyComparison as $r):?><tr><?php foreach(['day','previous_day','gross','previous_gross','orders','previous_orders','refund','previous_refund','returned_quantity','previous_returned_quantity'] as $key):?><td><?=V::e($r[$key])?></td><?php endforeach;?></tr><?php endforeach;?>
    </tbody></table></div></details>
</section>
