<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V;
$observations=$metric['rows'];$unit=$metric['format']==='money'?'TL':'';
?>
<details class="border-top mt-3 pt-2" data-module-chart="<?=V::e($metric['key'])?>"><summary><?=V::e($metric['label'])?> – günlük grafik</summary>
<p class="small text-secondary"><?=V::e($metric['aggregate']==='latest'?'Her gözlenen gün için bağlantı başına son değerlerin toplamı; eksik gün/bağlantı değerleri tahmin edilmez.':'Günlük gözlenen değerlerin toplamı; eksik günlerde veri yok.')?></p>
<?php if(!$observations):?><p class="empty-state">Bu dönemde gözlem yok.</p><?php else:
$values=array_map('floatval',array_column($observations,'value'));$low=min(0,...$values);$high=max(0,...$values);$range=max(1,$high-$low);$zero=220-180*(0-$low)/$range;$step=740/count($observations);$bar=max(.6,min(26,$step*.7));?>
<svg class="sales-chart text-primary" viewBox="0 0 800 240" role="img" aria-label="<?=V::e($metric['label'])?>"><path class="grid-line" d="M20 <?=V::e($zero)?> H780"/>
<?php foreach($observations as $i=>$r):$y=220-180*((float)$r['value']-$low)/$range;?><rect rx="3" fill="currentColor" x="<?=V::e(20+$i*$step+($step-$bar)/2)?>" y="<?=V::e(min($zero,$y))?>" width="<?=V::e($bar)?>" height="<?=V::e(abs($y-$zero))?>"><title><?=V::e($r['day'].' · '.$r['value'].' '.$unit)?></title></rect><?php endforeach;?></svg>
<div class="table-responsive"><table class="table"><thead><tr><th>Tarih</th><th>Değer <?=V::e($unit)?></th></tr></thead><tbody><?php foreach($observations as $r):?><tr><td><?=V::e($r['day'])?></td><td data-module-value><?=V::e($r['value'])?></td></tr><?php endforeach;?></tbody></table></div>
<?php endif;?></details>
