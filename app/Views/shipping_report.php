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
    <p class="small text-secondary">Dönemde oluşturulan tam ve parçalı gönderilerin güncel durumu. Teslim oranı, teslim edilen paket / tüm kayıtlı paket sayısıdır. İade gönderileri ayrı raporlanır. Teslim süresi ve sağlayıcı ücretleri dahil değildir.</p>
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
