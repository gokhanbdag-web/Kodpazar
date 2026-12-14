<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Core\Permissions; ?>
<?=\KodPazar\Http\WorkspacePresentation::intro('cart','Sipariş operasyonları','Sipariş merkeziniz','Siparişleri filtreleyin, ödeme ve operasyon durumlarını takip edin.',(Permissions::allows($user,'orders',true)&&$variants&&$warehouses)?['#new-order'=>'+ Yeni sipariş']:[])?>


<section class="panel order-history workspace-list" data-workspace-list>
    <div class="mb-3"><p class="eyebrow">Operasyon</p><h2 class="mb-1">Sipariş geçmişi</h2><p class="text-secondary mb-0">Siparişleri filtreleyin, durumlarını izleyin ve ayrıntılarına ulaşın.</p></div>
    <?php if($bulkResult):?><div class="border rounded p-3 mb-3"><strong><?=V::e($bulkResult['updated'])?> sipariş hedef durumda.</strong><?php foreach($bulkResult['errors'] as $error):?><div class="small text-danger"><?=V::e('Sipariş #'.$error['order'].': '.$error['message'])?></div><?php endforeach;?></div><?php endif;?>
    <form method="get" class="row g-2 align-items-end mb-3"><input type="hidden" name="r" value="orders"><div class="col-md-4"><?=V::field('q','Numara veya müşteri','text',$_GET['q']??'',false)?></div><div class="col-md-3"><?=V::options('status','Ödeme',[['id'=>'pending','name'=>'Bekliyor'],['id'=>'paid','name'=>'Ödendi'],['id'=>'cancelled','name'=>'İptal']],$_GET['status']??null,true)?></div><div class="col-md-3"><?=V::options('stage','Operasyon',array_map(fn($k,$v)=>['id'=>$k,'name'=>$v],array_keys(\KodPazar\Domain\OrderOperations::STAGES),array_values(\KodPazar\Domain\OrderOperations::STAGES)),$_GET['stage']??null,true)?></div><div class="col-md-2 mb-3"><button class="btn btn-outline-primary">Filtrele</button></div></form>
    <a class="btn btn-outline-secondary btn-sm mb-3" href="<?=V::e(V::url('orders',['export'=>'xlsx','q'=>$_GET['q']??'','status'=>$_GET['status']??'','stage'=>$_GET['stage']??'','before'=>$_GET['before']??'']))?>">Bu sayfayı Excel olarak indir</a>
    <div class="table-responsive" data-order-scroll tabindex="0" role="region" aria-label="Sipariş tablosu, yatay kaydırılabilir"><table class="table order-data-table">
        <thead><tr><?php if(Permissions::allows($user,'orders',true)):?><th>Seç</th><?php endif;?><th>Numara</th><th>Kaynak</th><th>Durum</th><th>Operasyon</th><th>Tutar</th><th>Tarih</th><th>İşlem</th></tr></thead>
        <tbody><?php foreach($rows as $r):?>
        <tr>
            <?php if(Permissions::allows($user,'orders',true)):?><td><?php if($r['status']==='paid'):?><input type="checkbox" class="form-check-input" form="bulk-order-form" name="ids[]" value="<?=V::e($r['id'])?>" aria-label="<?=V::e($r['external_id'].' seç')?>"><?php endif;?></td><?php endif;?>
            <?php foreach(['external_id','source','status','stage','total','created_at'] as $key):?><td><?=in_array($key,['status','stage'],true)?\KodPazar\Http\WorkspacePresentation::status($r[$key]):V::e($r[$key])?></td><?php endforeach;?>
            <td><a class="btn btn-outline-secondary btn-sm mb-2" href="<?=V::e(V::url('order-detail',['id'=>$r['id']]))?>">Detay</a><?php if(Permissions::allows($user,'orders',true)&&in_array($r['status'],['pending','paid'],true)):?>
                <form method="post" class="d-flex gap-2">
                    <?=V::csrf()?><input type="hidden" name="id" value="<?=V::e($r['id'])?>">
                    <?php if($r['status']==='pending'):?><button class="btn btn-sm btn-outline-primary" name="action" value="pay">Ödeme alındı</button><?php endif;?>
                    <?php if($r['status']==='paid'):?><label class="form-check small"><input type="checkbox" class="form-check-input" name="confirmed" value="1"> Dış ödeme iadesi ve stok dönüşü doğrulandı</label><?php endif;?><button class="btn btn-sm btn-outline-danger" name="action" value="cancel">İptal et</button>
                </form>
            <?php endif;?></td>
        </tr>
        <?php endforeach;?></tbody>
    </table></div>
<?php if(Permissions::allows($user,'orders',true)&&$rows):?><form id="bulk-order-form" method="post" class="border rounded p-3 mb-3"><?=V::csrf()?><input type="hidden" name="action" value="bulk-stage"><?=V::options('stage','Seçilen ödenmiş siparişlerin hedef durumu',[['id'=>'preparing','name'=>'Hazırlanıyor'],['id'=>'packed','name'=>'Paketlendi'],['id'=>'shipped','name'=>'Kargolandı'],['id'=>'delivered','name'=>'Teslim edildi']])?><button class="btn btn-primary">Toplu durum güncelle</button><p class="small text-secondary mt-2 mb-0">Geçersiz durum atlamaları engellenir. Ödeme ve iptal işlemleri burada yapılmaz.</p></form><?php endif;?>
<?php if(count($rows)===50):?><a class="btn btn-outline-secondary" href="<?=V::e(V::url('orders',['before'=>$rows[49]['id'],'q'=>$_GET['q']??'','status'=>$_GET['status']??'','stage'=>$_GET['stage']??'']))?>">Sonraki 50 sipariş</a><?php endif;?>
</section>


<?php if(Permissions::allows($user,'orders',true)&&$variants&&$warehouses):?>
<section id="new-order" data-workspace-create class="panel order-entry mb-4 mt-4">
    <div class="mb-3"><p class="eyebrow">Sipariş işlemleri</p><h2 class="mb-1">Yeni sipariş</h2><p class="text-secondary mb-0">Ürün kalemlerini, ödeme durumunu ve teslimat bilgilerini kaydedin.</p></div>
    <form method="post" data-order-form>
        <?=V::csrf()?><input type="hidden" name="action" value="create">
        <div class="row g-3">
            <div class="col-md-6"><?=V::field('external_id','Sipariş numarası')?></div>
            <div class="col-md-6"><?=V::options('status','Ödeme durumu',[['id'=>'pending','name'=>'Bekliyor / stok rezerve et'],['id'=>'paid','name'=>'Ödendi / stok düş']])?></div><div class="col-md-6"><?=V::field('reservation_minutes','Rezervasyon süresi (dakika, isteğe bağlı)','number','',false)?><p class="small text-secondary">Yalnız bekleyen siparişler, 5–10080 dakika. Süre dolduğunda çalışan worker yerel siparişi iptal eder. Boş bırakılırsa süresiz.</p></div>
        </div>
        <h3 class="h6 mt-3 mb-2">Sipariş kalemleri</h3><div class="order-lines" data-order-lines><?php $lineIndex=0;require __DIR__.'/order_line.php';?></div>
        <template data-line-template><?php $lineIndex='__INDEX__';require __DIR__.'/order_line.php';?></template>
        <button type="button" class="btn btn-outline-primary btn-sm my-3" data-add-line>Kalem ekle</button>
        <details class="order-section border rounded p-3 mb-3" open>
            <summary>Müşteri ve fatura bilgileri</summary>
            <?php if($customerOptions):?><div class="mt-3"><?=V::options('customer_address_id','Kayıtlı müşteri / adres',$customerOptions,null,true)?><p class="small text-secondary">Seçildiğinde defterdeki müşteri ve adres bilgileri aşağıdaki elle girilen bilgilerin yerine kullanılır.</p></div><?php endif;?>
            <div class="row g-2 mt-2">
                <?php foreach(['customer_name'=>'Müşteri adı / unvan','customer_email'=>'E-posta','customer_phone'=>'Telefon','tax_number'=>'Vergi / kimlik numarası','tax_office'=>'Vergi dairesi','billing_address'=>'Fatura adresi'] as $key=>$label):?>
                <div class="col-md-6"><?=V::field($key,$label,'text','',false)?></div>
                <?php endforeach;?>
            </div>
        </details>
        <details class="order-section border rounded p-3 mb-3">
            <summary>Gönderi ve maliyet bilgileri</summary>
            <div class="row g-2 mt-2">
                <?php foreach(['shipping_address'=>'Teslimat adresi','shipping_city'=>'İl','shipping_district'=>'İlçe','shipping_postcode'=>'Posta kodu','shipping_country'=>'Ülke kodu','shipping_desi'=>'Desi','shipping_weight'=>'Ağırlık (kg)','discount'=>'Sipariş indirimi (KDV dahil TL)','commission'=>'Komisyon (TL)','shipping_cost'=>'Kargo maliyeti (TL)','other_cost'=>'Diğer maliyet (TL)'] as $key=>$label):if(in_array($key,['commission','shipping_cost','other_cost'],true)&&!Permissions::cost($user))continue;?>
                <div class="col-md-4"><?=V::field($key,$label,'text',$key==='shipping_country'?'TR':(in_array($key,['shipping_desi','shipping_weight','discount','commission','shipping_cost','other_cost'],true)?'0':''),false)?></div>
                <?php endforeach;?>
            </div>
        </details>
        <button class="btn btn-primary">Siparişi kaydet</button>
    </form>
</section>
<?php endif;?>
<?php require __DIR__.'/order_returns.php';?>
