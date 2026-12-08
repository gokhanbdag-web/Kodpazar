<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V;?>
<?php if(!$paid):?><p class="text-secondary" data-free-platform>Ücretsiz SaaS · Firma ve entegrasyon yönetimi etkin; ücretli üyelik yok.</p><?php endif;?>
<div class="row g-3" data-platform-dashboard>
<?php foreach($items as $item):$id=$item['id'];if(in_array($id,$preferences['hidden']??[],true))continue;$width=$preferences['widths'][$id]??$item['width'];if(!in_array($width,['4','6','12'],true))$width=$item['width'];?>
<div class="col-12 col-xl-<?=$width?>" data-dashboard-component="<?=V::e($id)?>">
<?php if($id==='platform:firms'):$total=(int)$overview['firms'];$active=(int)$overview['active_firms'];$pct=$total?100*$active/$total:0;?>
<section class="panel h-100"><h2>Firma durumu</h2><div class="row g-3"><div class="col-6"><div class="metric-label">Firmalar</div><strong><?=V::e($total)?></strong></div><div class="col-6"><div class="metric-label">Etkin firmalar</div><strong><?=V::e($active)?></strong></div></div>
<p class="mt-3 mb-1 small">Etkin / pasif firma dağılımı</p><svg viewBox="0 0 100 8" width="100%" role="img" aria-label="Etkin firma oranı"><rect fill="#d8dce4" width="100" height="8" rx="2"/><rect class="text-primary" fill="currentColor" width="<?=V::e($pct)?>" height="8" rx="2"/></svg><p class="small text-secondary mb-0"><?=V::e($total-$active)?> pasif firma</p></section>
<?php elseif($id==='platform:modules'):?><section class="panel h-100"><h2>Kurulu modüller</h2><strong class="h3"><?=V::e($installedModules)?></strong><p class="small text-secondary">Platformda kurulu paketler; firma etkinlik ve paket izinleri ayrıca değerlendirilir.</p><a class="btn btn-outline-primary" href="<?=V::e(V::url('packages'))?>">Modülleri yönet</a></section>
<?php elseif($paid&&$id==='platform:subscriptions'):?><section class="panel"><h2>Abonelik durumu</h2><div class="row g-3"><?php foreach(['active_subscriptions'=>'Aktif abonelikler','trials'=>'Eski deneme abonelikleri','expired'=>'Süresi dolanlar','suspended'=>'Askıya alınan abonelikler','cancelled'=>'İptal edilen abonelikler'] as $key=>$label):?><div class="col-6 col-xl"><div class="metric-label"><?=V::e($label)?></div><strong><?=V::e($overview[$key])?></strong></div><?php endforeach;?></div></section>
<?php elseif($paid&&$id==='platform:finance'):require __DIR__.'/platform_finance.php';?>
<?php elseif($paid&&$id==='platform:collections'):require __DIR__.'/platform_collections.php';?>
<?php elseif($paid&&$id==='platform:usage'):require __DIR__.'/platform_usage.php';?>
<?php endif;?></div><?php endforeach;?></div>
<?php $layoutItems=$items;$platformDashboard=true;require __DIR__.'/dashboard_preferences.php';?>
