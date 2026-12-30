<?php
if(!defined('KP_ROOT')){http_response_code(404);exit;}
use KodPazar\Http\View as V; use KodPazar\Domain\FinancialReports as F;
$chartSets=[
    ['title'=>'Günlük ödenmiş sipariş','key'=>'orders','unit'=>'adet','precision'=>0],
    ['title'=>'Günlük iade tutarı','key'=>'refund','unit'=>'TL','precision'=>2],
];
?>
<div class="row g-3 mb-4" data-report-charts>
<?php foreach($chartSets as $chart):
    $key=$chart['key'];$sum=F::sumAmounts(array_column($dailyDetails,$key));
    $max=max(1,...array_map(static fn($r)=>(float)$r[$key],$dailyDetails));?>
    <div class="col-lg-6"><section class="panel h-100">
        <h2><?=V::e($chart['title'])?></h2>
        <p class="text-secondary small">Dönem toplamı: <strong><?=F::formatNumber($sum,$chart['precision'],',','.')?> <?=V::e($chart['unit'])?></strong></p>
        <?php if($sum<=0):?><div class="empty-state">Bu dönemde kayıt yok.</div>
        <?php else:
            $step=740/max(1,count($dailyDetails));$bar=max(0.8,min(24,$step*0.8));?>
            <svg class="sales-chart text-primary" viewBox="0 0 800 240" role="img" aria-label="<?=V::e($chart['title'])?>">
                <?php foreach([40,100,160,220] as $y):?><path class="grid-line" d="M20 <?=$y?> H780"/><?php endforeach;?>
                <?php foreach($dailyDetails as $index=>$r):$height=180*(float)$r[$key]/$max;?>
                    <rect fill="currentColor" x="<?=V::e(20+$step*$index+($step-$bar)/2)?>" y="<?=V::e(220-$height)?>" width="<?=V::e($bar)?>" height="<?=V::e($height)?>"><title><?=V::e($r['day'].' · '.$r[$key].' '.$chart['unit'])?></title></rect>
                <?php endforeach;?>
            </svg>
            <div class="d-flex justify-content-between small text-secondary"><span><?=V::e($dailyDetails[0]['day'])?></span><span><?=V::e($dailyDetails[count($dailyDetails)-1]['day'])?></span></div>
        <?php endif;?>
    </section></div>
<?php endforeach;?>
</div>
<section class="panel mb-4">
    <h2>Günlük satış ve iade dökümü</h2>
    <p class="small text-secondary">Satışlar ödeme, iadeler kayıt tarihine göre gösterilir. Sıfır hareketli günler dahil edilir.</p>
    <details><summary class="fw-semibold">Günlük değerleri göster</summary>
        <div class="table-responsive mt-3"><table class="table" data-report-daily><thead><tr><th>Tarih</th><th>Ciro (TL)</th><th>Sipariş</th><th>İade (TL)</th><th>İade adedi</th></tr></thead><tbody>
        <?php foreach($dailyDetails as $row):?><tr><?php foreach(['day','total','orders','refund','returned_quantity'] as $key):?><td><?=V::e($row[$key])?></td><?php endforeach;?></tr><?php endforeach;?>
        </tbody></table></div>
    </details>
</section>

<?php if(!empty($dailyComparison))require __DIR__.'/report_comparison.php';?>
