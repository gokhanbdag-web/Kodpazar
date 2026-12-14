<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<?php if($user['role']==='platform_admin'):?><?=\KodPazar\Http\WorkspacePresentation::intro('shield','Güvenlik ve izlenebilirlik','Platform işlem geçmişi','Platform seviyesindeki kayıtları tarih ve işlem türüne göre inceleyin.',[])?><?php endif;?>

<section class="panel">
    <h2>Denetim geçmişi</h2>
    <form data-audit-filters class="row g-2 align-items-end mb-3" method="get">
        <input type="hidden" name="r" value="audit">
        <div class="col-md-6 col-xxl-3"><?=V::field('action_filter','İşlem ara','text',$_GET['action_filter']??'',false)?></div>
        <div class="col-md-6 col-xxl-3"><?=V::field('api_token_id','API anahtarı numarası','number',$_GET['api_token_id']??'',false)?></div>
        <div class="col-md-4 col-xxl-2"><?=V::field('from','Başlangıç','date',$_GET['from']??'',false)?></div>
        <div class="col-md-4 col-xxl-2"><?=V::field('to','Bitiş','date',$_GET['to']??'',false)?></div>
        <div class="col-md-4 col-xxl-2 mb-3"><button class="btn btn-primary">Filtrele</button></div>
    </form>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Tarih</th><th>İşlemi yapan</th><th>İşlem</th><th>Açıklama / değişiklikler</th></tr></thead>
        <tbody><?php foreach($rows as $r):?><tr>
            <td class="text-nowrap"><?=V::e($r['created_at'])?></td><td><?php if(!empty($r['api_token_id'])):?><span data-audit-api-actor>API anahtarı #<?=V::e($r['api_token_id'])?></span><?php else:?><?=V::e($r['email']??'—')?><?php endif;?></td><td><?=V::e($r['action'])?></td>
            <td><?=V::e($r['detail']??'—')?>
                <?php if(!empty($r['changes'])):$changes=json_decode($r['changes'],true,32,JSON_THROW_ON_ERROR);?>
                    <details class="mt-2" data-audit-changes><summary>Değişen alanlar (<?=count($changes)?>)</summary>
                        <?php foreach($changes as $field=>$change):?>
                            <div class="border-top py-2">
                                <strong><?=V::e(['name'=>'Ad','category_id'=>'Kategori ID','brand_id'=>'Marka ID','cost'=>'Maliyet','price'=>'Fiyat','priority'=>'Depo önceliği','quantity'=>'Fiziksel stok miktarı','reserved'=>'Rezerve stok miktarı','damaged_quantity'=>'Hasarlı stok miktarı','status'=>'Durum','reason'=>'Gerekçe kodu','restock'=>'Satılabilir stok kabulü','restocked'=>'Stoka eklendi (1/0)','resolution_id'=>'Sonuçlanan iade ID','refund_amount'=>'Kaydedilen iade tutarı','vat_adjustment'=>'KDV düzeltmesi','recovered_cost'=>'Geri kazanılan maliyet','expires_at'=>'Rezervasyon bitiş zamanı','minimum_stock'=>'Kritik stok eşiği','safety_stock'=>'Güvenlik stoku','fixed_cost'=>'Sabit gider','commission'=>'Komisyon oranı','margin'=>'Hedef marj','maximum'=>'Mağaza stok üst sınırı','policy'=>'Aktarım politikası','warehouse_id'=>'Aktarım deposu ID','parent_id'=>'Üst kategori ID','description'=>'Açıklama','legal_name'=>'Ticari unvan','tax_number'=>'Vergi numarası','tax_office'=>'Vergi dairesi','email'=>'E-posta','phone'=>'Telefon','address'=>'Adres','city'=>'İl','district'=>'İlçe','postcode'=>'Posta kodu','country'=>'Ülke','active'=>'Etkinlik (1/0)','sku'=>'SKU','variant_cost'=>'Varyasyon maliyeti','barcode'=>'Barkod','attributes'=>'Nitelikler','permissions'=>'Yetki listesi','role_id'=>'Rol ID (0: varsayılan rol)','customer_name'=>'Müşteri adı / unvan','customer_email'=>'Müşteri e-postası','customer_phone'=>'Müşteri telefonu','label'=>'Adres adı','billing_address'=>'Fatura adresi','shipping_address'=>'Teslimat adresi','shipping_city'=>'Teslimat ili','shipping_district'=>'Teslimat ilçesi','shipping_postcode'=>'Teslimat posta kodu','shipping_country'=>'Teslimat ülke kodu'][$field]??$field)?></strong>
                                <?php if(!empty($change['redacted'])):?><div class="small text-secondary">Değiştirildi (içerik saklanmadı).</div>
                                <?php else:?><div class="small text-break">Önceki: <?=V::e($change['before']??'—')?></div><div class="small text-break">Yeni: <?=V::e($change['after']??'—')?></div><?php endif;?>
                            </div>
                        <?php endforeach;?>
                    </details>
                <?php endif;?>
            </td>
        </tr><?php endforeach;?></tbody>
    </table></div>
    <?php if(!$rows):?><div class="empty-state">Kayıt bulunamadı.</div><?php endif;?>
    <?php if(count($rows)===200&&isset($rows[199]['id'])):?><a class="btn btn-outline-secondary" href="<?=V::e(V::url('audit',['before'=>$rows[199]['id'],'action_filter'=>$_GET['action_filter']??'','api_token_id'=>$_GET['api_token_id']??'','from'=>$_GET['from']??'','to'=>$_GET['to']??'']))?>">Önceki kayıtlar</a><?php endif;?>
</section>
