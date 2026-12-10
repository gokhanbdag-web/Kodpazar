<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Domain\SaasMetrics; ?>
<section class="panel mb-4 workspace-chart">
    <h2>Onaylı abonelik tahsilatları</h2>
    <p class="small text-secondary">Son 12 takvim ayı; doğrulanmış ödeme tarihine göre (aktivasyon bekleyen ödemeler dahil). Sipariş cirosu değildir. İçinde bulunulan ay henüz tamamlanmamıştır.</p>
    <?php $max=max(1,...array_map(static fn($r)=>(float)$r['amount'],$collections));?>
    <svg class="sales-chart text-primary" data-platform-collections-chart viewBox="0 0 800 240" role="img" aria-label="Son 12 ay doğrulanmış tahsilat grafiği">
    <?php foreach([40,100,160,220] as $y):?><path class="grid-line" d="M20 <?=$y?> H780"/><?php endforeach;?>
    <?php foreach($collections as $i=>$r):$h=180*(float)$r['amount']/$max;?><rect fill="currentColor" x="<?=V::e(30+$i*62)?>" y="<?=V::e(220-$h)?>" width="35" height="<?=V::e($h)?>"><title><?=V::e($r['month_key'].' · '.$r['amount'].' TL')?></title></rect><?php endforeach;?></svg>
    <div class="table-responsive"><table class="table" data-saas-collections><thead><tr><th>Ay</th><th>Onaylı ödeme</th><th>Tutar (TL)</th></tr></thead><tbody>
    <?php foreach($collections as $r):?><tr><td><?=V::e($r['month_key'])?></td><td><?=V::e($r['payments'])?></td><td><?=number_format((float)$r['amount'],2,',','.')?></td></tr><?php endforeach;?>
    </tbody></table></div>
</section>
