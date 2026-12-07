<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Core\Permissions; ?>
<?php if(Permissions::allows($user,'orders',true)&&$variants&&$warehouses):?>
<section class="panel mb-4">
    <h2>Yeni sipariş</h2>
    <form method="post" data-order-form>
        <?=V::csrf()?><input type="hidden" name="action" value="create">
        <div class="row g-3">
            <div class="col-md-6"><?=V::field('external_id','Sipariş numarası')?></div>
            <div class="col-md-6"><?=V::options('status','Ödeme durumu',[['id'=>'pending','name'=>'Bekliyor / stok rezerve et'],['id'=>'paid','name'=>'Ödendi / stok düş']])?></div>
        </div>
        <div data-order-lines><?php $lineIndex=0;require __DIR__.'/order_line.php';?></div>
        <template data-line-template><?php $lineIndex='__INDEX__';require __DIR__.'/order_line.php';?></template>
        <button type="button" class="btn btn-outline-primary btn-sm my-3" data-add-line>Kalem ekle</button>
        <details class="border rounded p-3 mb-3" open>
            <summary>Müşteri ve fatura bilgileri</summary>
            <div class="row g-2 mt-2">
                <?php foreach(['customer_name'=>'Müşteri adı / unvan','customer_email'=>'E-posta','customer_phone'=>'Telefon','tax_number'=>'Vergi / kimlik numarası','tax_office'=>'Vergi dairesi','billing_address'=>'Fatura adresi'] as $key=>$label):?>
                <div class="col-md-6"><?=V::field($key,$label,'text','',false)?></div>
                <?php endforeach;?>
            </div>
        </details>
        <details class="border rounded p-3 mb-3">
            <summary>Gönderi ve maliyet bilgileri</summary>
            <div class="row g-2 mt-2">
                <?php foreach(['shipping_address'=>'Teslimat adresi','shipping_city'=>'İl','shipping_district'=>'İlçe','shipping_postcode'=>'Posta kodu','shipping_country'=>'Ülke kodu','shipping_desi'=>'Desi','shipping_weight'=>'Ağırlık (kg)','commission'=>'Komisyon (TL)','shipping_cost'=>'Kargo maliyeti (TL)','other_cost'=>'Diğer maliyet (TL)'] as $key=>$label):?>
                <div class="col-md-4"><?=V::field($key,$label,'text',$key==='shipping_country'?'TR':(in_array($key,['shipping_desi','shipping_weight','commission','shipping_cost','other_cost'],true)?'0':''),false)?></div>
                <?php endforeach;?>
            </div>
        </details>
        <button class="btn btn-primary">Siparişi kaydet</button>
    </form>
</section>
<?php endif;?>
<section class="panel">
    <h2>Sipariş geçmişi</h2>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Numara</th><th>Kaynak</th><th>Durum</th><th>Tutar</th><th>Tarih</th><th>İşlem</th></tr></thead>
        <tbody><?php foreach($rows as $r):?>
        <tr>
            <?php foreach(['external_id','source','status','total','created_at'] as $key):?><td><?=V::e($r[$key])?></td><?php endforeach;?>
            <td><?php if(Permissions::allows($user,'orders',true)&&in_array($r['status'],['pending','paid'],true)):?>
                <form method="post" class="d-flex gap-2">
                    <?=V::csrf()?><input type="hidden" name="id" value="<?=V::e($r['id'])?>">
                    <?php if($r['status']==='pending'):?><button class="btn btn-sm btn-outline-primary" name="action" value="pay">Ödeme alındı</button><?php endif;?>
                    <button class="btn btn-sm btn-outline-danger" name="action" value="cancel">İptal et</button>
                </form>
            <?php endif;?></td>
        </tr>
        <?php endforeach;?></tbody>
    </table></div>
</section>

<?php require __DIR__.'/order_returns.php';?>
