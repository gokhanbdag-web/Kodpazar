<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Domain\SaasMetrics; ?>
<div class="row g-3 mb-4">
    <?php foreach(['firms'=>'Firmalar','active_firms'=>'Etkin firmalar','active_subscriptions'=>'Aktif abonelikler','trials'=>'Deneme abonelikleri','expired'=>'Süresi dolanlar','suspended'=>'Askıya alınan abonelikler','cancelled'=>'İptal edilen abonelikler'] as $key=>$label):?>
        <div class="col-6 col-xl-3"><section class="panel metric"><div class="metric-label"><?=V::e($label)?></div><strong><?=V::e($overview[$key])?></strong></section></div>
    <?php endforeach;?>
    <div class="col-6 col-xl-3"><section class="panel metric"><div class="metric-label">Kurulu modüller</div><strong><?=V::e($installedModules)?></strong></section></div>
</div>
<section class="panel mb-4"><h2>SaaS finans ve gelir analizleri</h2><p>Ödenmiş sözleşme dönemleri, gerçek tahsilat, MRR, ARR, müşteri kaybı ve yenileme oranlarını inceleyin.</p><a class="btn btn-primary" href="<?=V::e(V::url('saas-finance'))?>">Finans raporlarını aç</a></section>
<section class="panel mb-4">
    <h2>Aktif paketlerin aylık liste fiyatı toplamı</h2>
    <p class="h4"><?=number_format((float)$overview['list_price_monthly'],2,',','.')?> TL</p>
    <p class="small text-secondary mb-0">Güncel liste fiyatları üzerinden hesaplanır. Denemeler hariçtir; yıllık indirim, kupon, manuel abonelik ve gerçek tahsilat farklarını içermez. MRR veya ARR değildir.</p>
</section>
<section class="panel mb-4">
    <h2>Onaylı abonelik tahsilatları</h2>
    <p class="small text-secondary">Son 12 takvim ayı; doğrulanmış ödeme tarihine göre (aktivasyon bekleyen ödemeler dahil). Sipariş cirosu değildir. İçinde bulunulan ay henüz tamamlanmamıştır.</p>
    <div class="table-responsive"><table class="table" data-saas-collections><thead><tr><th>Ay</th><th>Onaylı ödeme</th><th>Tutar (TL)</th></tr></thead><tbody>
    <?php foreach($collections as $r):?><tr><td><?=V::e($r['month_key'])?></td><td><?=V::e($r['payments'])?></td><td><?=number_format((float)$r['amount'],2,',','.')?></td></tr><?php endforeach;?>
    </tbody></table></div>
</section>
<section class="panel">
    <h2>Firma bazlı paket kullanımı</h2>
    <p class="small text-secondary">50 firma / sayfa. Mevcut kayıtlar gösterilir; limit azaltıldığında kayıtlar silinmez. Tanımsız paket, sınırsız paket anlamına gelmez.</p>
    <div class="table-responsive"><table class="table" data-saas-usage><thead><tr><th>Firma</th><th>Paket / durum</th><?php foreach(SaasMetrics::LABELS as $label):?><th><?=V::e($label)?></th><?php endforeach;?></tr></thead><tbody>
    <?php foreach($firms as $firm):?><tr>
        <td><?=V::e($firm['name'])?><?php if(!(int)$firm['active']):?> <span class="badge text-bg-secondary">Pasif</span><?php endif;?></td>
        <td><?=V::e($firm['plan']??'Paket yok')?> / <?=V::e($firm['status']??'—')?><?php if($firm['plan_id']!==null&&!(int)$firm['plan_active']):?> · Paket pasif<?php endif;?></td>
        <?php foreach(SaasMetrics::resources($firm) as $r):?><td class="text-nowrap"><?=V::e($r['used'])?> / <?=V::e($firm['plan_id']===null?'—':($r['limit']??'Sınırsız'))?><?php if($r['over']):?> <span class="badge text-bg-danger">Aşıldı</span><?php elseif($r['full']):?> <span class="badge text-bg-warning">Dolu</span><?php endif;?></td><?php endforeach;?>
    </tr><?php endforeach;?></tbody></table></div>
    <?php if(!$firms):?><div class="empty-state">Firma bulunamadı.</div><?php endif;?>
    <div class="d-flex gap-2"><?php if(!empty($_GET['after'])):?><a class="btn btn-outline-secondary" href="<?=V::e(V::url('platform'))?>">İlk sayfa</a><?php endif;?>
    <?php if(count($firms)===50):?><a class="btn btn-outline-primary" href="<?=V::e(V::url('platform',['after'=>$firms[49]['id']]))?>">Sonraki firmalar</a><?php endif;?></div>
</section>
