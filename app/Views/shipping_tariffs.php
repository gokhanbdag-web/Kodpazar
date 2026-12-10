<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; $tariffAccounts=array_values(array_filter($connections,static fn($c)=>in_array('create_shipment',$c['capabilities'],true)));?>
<?php if($tariffAccounts):?>
<section class="panel mt-4" data-shipping-tariffs>
    <h2>Manuel kargo tarifeleri</h2>
    <p class="small text-secondary">KDV dahil TL tutarlarını bağlantı ve üst desi sınırı bazında giriniz. Her kademe önceki sınırın üzerini ve kendi sınırını kapsar. En yüksek sınırın üzerinde fiyat bilinmiyor olarak gösterilir. Bunlar manuel tahminlerdir; canlı sağlayıcı teklifi, bölge, ek hizmet, kapıda ödeme veya gerçek fatura maliyeti değildir.</p>
    <form method="post" class="border rounded p-3"><?=V::csrf()?><input type="hidden" name="action" value="shipping-tariff-save">
        <?=V::options('connection_id','Bağlantı',$tariffAccounts)?>
        <div class="row"><div class="col-md-6"><?=V::field('upper_desi','Üst desi (dahil)')?></div><div class="col-md-6"><?=V::field('gross_price','KDV dahil tutar (TL)')?></div></div>
        <button class="btn btn-primary">Kademe kaydet / güncelle</button>
    </form>
    <?php if($tariffBands):?><div class="table-responsive mt-3"><table class="table align-middle"><thead><tr><th>Bağlantı</th><th>Üst desi</th><th>TL</th><th>Güncelleme</th><th></th></tr></thead><tbody>
    <?php foreach($tariffBands as $band):?><tr><td><?=V::e($band['account'])?></td><td><?=V::e($band['upper_desi'])?></td><td><?=V::e($band['gross_price'])?></td><td><?=V::e($band['updated_at'])?></td><td><form method="post"><?=V::csrf()?><input type="hidden" name="action" value="shipping-tariff-remove"><input type="hidden" name="connection_id" value="<?=V::e($band['connection_id'])?>"><input type="hidden" name="upper_desi" value="<?=V::e($band['upper_desi'])?>"><button class="btn btn-outline-danger btn-sm">Sil</button></form></td></tr><?php endforeach;?>
    </tbody></table></div><?php endif;?>
    <h3 class="h5 mt-4">Etkin kargo bağlantılarını karşılaştır</h3>
    <form method="get"><input type="hidden" name="r" value="<?=V::e('integration:'.$module['id'])?>"><?=V::field('tariff_desi','Faturalandırılacak desi','text',$tariffDesi)?><button class="btn btn-outline-primary">Karşılaştır</button></form>
    <?php if($tariffDesi!==''):?><div class="table-responsive mt-3"><table class="table align-middle" data-shipping-tariff-comparison><thead><tr><th>Bağlantı</th><th>Tarife üst desisi</th><th>Tahmini tutar (TL)</th><th>Güncelleme</th></tr></thead><tbody>
    <?php foreach($tariffComparison as $row):?><tr><td><?=V::e($row['name'])?></td><td><?=V::e($row['upper_desi']??'—')?></td><td><?=V::e($row['gross_price']??'Tarife yok')?></td><td><?=V::e($row['updated_at']??'—')?></td></tr><?php endforeach;?>
    </tbody></table></div><?php endif;?>
</section>
<?php endif;?>
