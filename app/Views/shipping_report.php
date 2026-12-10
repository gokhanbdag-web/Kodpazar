<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="panel mb-4" data-shipping-report>
    <h2>Kayıtlı kargo maliyeti</h2>
    <p class="small text-secondary">Ödeme tarihi bazında siparişe kaydedilen maliyet. Sağlayıcı faturası veya tarife değildir; paket sayısıyla çarpılmaz.</p>
    <div class="row g-3">
        <?php foreach(['orders'=>'Ödenmiş sipariş','cost_orders'=>'Pozitif maliyetli sipariş','cost'=>'Kayıtlı maliyet (TL)','desi'=>'Sipariş desisi'] as $key=>$label):?>
            <div class="col-6 col-xl-3"><div class="border rounded p-3"><div class="small text-secondary"><?=V::e($label)?></div><strong><?=number_format((float)$shippingReport['cost'][$key],in_array($key,['cost','desi'],true)?2:0,',','.')?></strong></div></div>
        <?php endforeach;?>
    </div>
</section>
<?php if($shippingReport['accounts']):?><section class="panel mb-4" data-shipping-performance>
    <h2>Etkin kargo bağlantılarının gönderi performansı</h2>
    <p class="small text-secondary">Dönemde oluşturulan tam ve parçalı gönderilerin güncel durumu. Teslim oranı, teslim edilen paket / tüm kayıtlı paket sayısıdır. İade gönderileri ayrı raporlanır. Sağlayıcı ücretleri dahil değildir. Gözlenen teslim süresi aşağıda ayrı gösterilir.</p>
    <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Bağlantı</th><th>Toplam</th><th>Tam</th><th>Parçalı</th><th>Teslim</th><th>İptal / ret / geri dönüş</th><th>Sonuçlanmamış</th><th>Teslim oranı</th></tr></thead><tbody>
        <?php foreach($shippingReport['accounts'] as $row):?><tr><?php foreach(['name','packages','full_packages','partial_packages','delivered','unsuccessful','unresolved'] as $key):?><td><?=V::e($row[$key])?></td><?php endforeach;?><td><?=number_format($row['delivered_percent'],2,',','.')?>%</td></tr><?php endforeach;?>
    </tbody></table></div>
</section><?php endif;?>

<?php if(!empty($shippingReport['return_accounts'])):?>
<section class="panel mb-4" data-return-shipping-performance>
    <h2>İade kargosu performansı</h2>
    <p class="small text-secondary">Seçilen dönemde oluşturulan iade gönderilerinin güncel taşıyıcı durumu. Taşıyıcı teslimi, depoda fiziksel kabul veya müşteriye para iadesi anlamına gelmez. Teslim oranı teslim edilen iade paketlerinin tüm iade paketlerine oranıdır.</p>
    <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Bağlantı</th><th>İade paketi</th><th>Teslim</th><th>İptal / ret / geri dönüş</th><th>Sonuçlanmamış</th><th>Teslim oranı</th></tr></thead><tbody>
    <?php foreach($shippingReport['return_accounts'] as $row):?><tr><?php foreach(['name','packages','delivered','unsuccessful','unresolved'] as $key):?><td><?=V::e($row[$key])?></td><?php endforeach;?><td><?=number_format($row['delivered_percent'],2,',','.')?>%</td></tr><?php endforeach;?>
    </tbody></table></div>
</section><?php endif;?>

<?php foreach(['accounts'=>'Normal gönderiler','return_accounts'=>'İade gönderileri'] as $key=>$label):if(empty($shippingReport[$key]))continue;?>
<section class="panel mb-4" data-shipping-timing="<?=V::e($key)?>">
    <h2><?=V::e($label)?> – gözlenen teslim süresi</h2>
    <p class="small text-secondary">Gönderi kaydının oluşturulmasından ilk doğrulanmış teslim gözlemine kadar geçen süre. Gerçek taşıma süresi değildir; sorgulama gecikmesi dahil olabilir. Eski ölçümsüz kayıtlar hariç tutulur.</p>
    <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Bağlantı</th><th>Ölçülen / teslim</th><th>Ortalama (saat)</th><th>En kısa (saat)</th><th>En uzun (saat)</th></tr></thead><tbody>
    <?php foreach($shippingReport[$key] as $row):?><tr><td><?=V::e($row['name'])?></td><td><?=V::e($row['timed_packages'].' / '.$row['delivered'])?></td><?php foreach(['average_hours','minimum_hours','maximum_hours'] as $metric):?><td><?=$row[$metric]===null?'Veri yok':number_format($row[$metric],2,',','.')?></td><?php endforeach;?></tr><?php endforeach;?>
    </tbody></table></div>
</section><?php endforeach;?>

<?php foreach(['accounts'=>'Normal gönderiler','return_accounts'=>'İade gönderileri'] as $key=>$label):if(empty($shippingReport[$key]))continue;?>
<section class="panel mb-4" data-carrier-delivery-timing="<?=V::e($key)?>">
    <h2><?=V::e($label)?> – taşıyıcı bildirimli teslim süresi</h2>
    <p class="small text-secondary">Kayıt oluşturma ile taşıyıcının bildirdiği teslim zamanı arasındaki süre. Taşıyıcıya devir süresi değildir. Eksik veya çelişkili zamanlar ortalamaya katılmaz.</p>
    <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Bağlantı</th><th>Ölçülen / teslim</th><th>Çelişkili</th><th>Ortalama (saat)</th><th>En kısa (saat)</th><th>En uzun (saat)</th></tr></thead><tbody>
    <?php foreach($shippingReport[$key] as $row):?><tr><td><?=V::e($row['name'])?></td><td><?=V::e($row['carrier_timed_packages'].' / '.$row['delivered'])?></td><td><?=V::e($row['carrier_conflicting_packages'])?></td><?php foreach(['carrier_average_hours','carrier_minimum_hours','carrier_maximum_hours'] as $metric):?><td><?=$row[$metric]===null?'Veri yok':number_format($row[$metric],2,',','.')?></td><?php endforeach;?></tr><?php endforeach;?>
    </tbody></table></div>
</section><?php endforeach;?>

<?php foreach(['accounts'=>'Normal gönderiler','return_accounts'=>'İade gönderileri'] as $key=>$label):if(empty($shippingReport[$key]))continue;?>
<section class="panel mb-4" data-carrier-transit-timing="<?=V::e($key)?>">
    <h2><?=V::e($label)?> – doğrulanmış taşıma süresi (SLA ölçümü)</h2>
    <p class="small text-secondary">Taşıyıcıya fiziksel devir ve teslim zamanları arasındaki süre. Her iki zaman da doğrulanmış sağlayıcı kaydından gelir. Eksik veya çelişkili ölçüm için süre hesaplanmaz; sözleşme hedefi tanımlanmadan SLA başarı oranı verilmez.</p>
    <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Bağlantı</th><th>Ölçülen / teslim</th><th>Çelişkili</th><th>Ortalama (saat)</th><th>En kısa (saat)</th><th>En uzun (saat)</th></tr></thead><tbody>
    <?php foreach($shippingReport[$key] as $row):?><tr><td><?=V::e($row['name'])?></td><td><?=V::e($row['transit_timed_packages'].' / '.$row['delivered'])?></td><td><?=V::e($row['transit_conflicting_packages'])?></td><?php foreach(['transit_average_hours','transit_minimum_hours','transit_maximum_hours'] as $metric):?><td><?=$row[$metric]===null?'Veri yok':number_format($row[$metric],2,',','.')?></td><?php endforeach;?></tr><?php endforeach;?>
    </tbody></table></div>
</section><?php endforeach;?>

<?php if(!empty($shippingReport['charges'])):?>
<section class="panel mb-4" data-shipping-charge-report><h2>Belgelenmiş paket maliyetleri</h2><p class="small text-secondary">Son geçerli revizyonun belge tarihine göre manuel doğrulanmış KDV dahil paket tutarları. Geçersiz kayıtlar hariçtir. Sipariş maliyetleriyle toplanmaz; tüm gönderiler için belge kaydı bulunmayabilir.</p>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Bağlantı</th><th>Paket türü</th><th>Kayıtlı paket</th><th>Tutar (TL)</th></tr></thead><tbody><?php foreach($shippingReport['charges'] as $row):?><tr><td><?=V::e($row['name'])?></td><td><?=V::e(['full'=>'Tam','partial'=>'Parçalı','return'=>'İade'][$row['record_kind']]??$row['record_kind'])?></td><td><?=V::e($row['packages'])?></td><td><?=V::e($row['gross_amount'])?></td></tr><?php endforeach;?></tbody></table></div></section>
<?php endif;?>
