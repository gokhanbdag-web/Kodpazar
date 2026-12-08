<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; 
$activeIds=array_map('intval',array_column($connections,'id'));
$chargeCandidates=[];
foreach(['full'=>$fulfillmentRows,'partial'=>$partialRows,'return'=>$returnShippingRows] as $kind=>$records)foreach($records as $record)if($record['external_id']&&in_array((int)$record['connection_id'],$activeIds,true))$chargeCandidates[]=['kind'=>$kind]+$record;
?>
<section class="panel mt-4" data-shipping-charges>
<h2>Belgelenmiş kargo maliyetleri</h2><p class="small text-secondary">Faturadan doğrulanmış, paket başına toplam KDV dahil TL maliyetini kaydedin. Aynı pakete ikinci kayıt açılmaz. Bu kayıt sipariş maliyetini, ödemeyi veya stoku değiştirmez. Düzeltme ve geçersiz işaretleme ilk kaydı silmeden revizyon oluşturur.</p>
<?php $existing=[];foreach($shippingCharges as $charge)$existing[$charge['connection_id'].'/'.$charge['record_kind'].'/'.$charge['record_id']]=true;?>
<?php foreach($chargeCandidates as $candidate):if(isset($existing[$candidate['connection_id'].'/'.$candidate['kind'].'/'.$candidate['id']]))continue;?><details class="border rounded p-2 mb-2"><summary><?=V::e($candidate['kind'].' #'.$candidate['id'].' · '.$candidate['order_number'].' · '.$candidate['account'])?></summary><form method="post" class="mt-2"><?=V::csrf()?><input type="hidden" name="action" value="shipping-charge-record"><input type="hidden" name="record_kind" value="<?=V::e($candidate['kind'])?>"><input type="hidden" name="record_id" value="<?=V::e($candidate['id'])?>"><?=V::field('gross_amount','KDV dahil paket maliyeti (TL)')?><?=V::field('invoice_reference','Fatura referansı')?><?=V::field('billed_on','Belge tarihi','date',date('Y-m-d'))?><label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> Belge ve paket tutarını doğruladım.</label><button class="btn btn-primary btn-sm">Maliyeti kaydet</button></form></details><?php endforeach;?>
<?php if($shippingCharges):?><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Bağlantı</th><th>Paket</th><th>Belge</th><th>Tarih</th><th>TL</th></tr></thead><tbody><?php foreach($shippingCharges as $charge):?><tr><?php foreach(['account','record_kind','record_id','invoice_reference','billed_on','gross_amount'] as $key):if($key==='record_kind'){?><td><?=V::e($charge[$key].' #'.$charge['record_id'])?></td><?php }elseif($key!=='record_id'){?><td><?=V::e($charge[$key])?></td><?php }endforeach;?></tr><?php endforeach;?></tbody></table></div><?php endif;?>

<?php foreach($shippingCharges as $charge):?>
<details class="border rounded p-3 mb-2" data-shipping-charge-revision>
    <summary><?=V::e($charge['account'].' · '.$charge['record_kind'].' #'.$charge['record_id'].' · '.($charge['revision_action']==='void'?'Geçersiz':$charge['gross_amount'].' TL'))?></summary>
    <a class="btn btn-outline-secondary btn-sm mt-2" href="<?=V::e(V::url('integration:'.$module['id'],['charge_history'=>$charge['record_id'],'charge_kind'=>$charge['record_kind'],'charge_connection'=>$charge['connection_id']]))?>">Revizyon geçmişi</a>
    <form method="post" class="mt-3"><?=V::csrf()?><input type="hidden" name="action" value="shipping-charge-revise">
        <?php foreach(['connection_id','record_kind','record_id','revision_id'] as $field):?><input type="hidden" name="<?=V::e($field)?>" value="<?=V::e($charge[$field])?>"><?php endforeach;?>
        <?=V::field('gross_amount','KDV dahil paket maliyeti (TL)','text',$charge['gross_amount'])?>
        <?=V::field('invoice_reference','Fatura referansı','text',$charge['invoice_reference'])?>
        <?=V::field('billed_on','Belge tarihi','date',$charge['billed_on'])?>
        <label class="form-label">Gerekçe</label><select name="reason" class="form-select mb-2" required><?php foreach(\KodPazar\Domain\ShippingCharges::REASONS as $reason=>$label):?><option value="<?=V::e($reason)?>"><?=V::e($label)?></option><?php endforeach;?></select>
        <label class="form-check mb-2"><input type="checkbox" class="form-check-input" name="confirmed" value="1" required> Revizyonu doğruladım.</label>
        <button class="btn btn-primary btn-sm" name="revision_action" value="correct"><?=$charge['revision_action']==='void'?'Yeniden geçerli kaydet':'Düzelt'?></button>
        <?php if($charge['revision_action']!=='void'):?><button class="btn btn-outline-danger btn-sm" name="revision_action" value="void">Geçersiz işaretle</button><?php endif;?>
    </form>
</details>
<?php endforeach;?>
<?php if($chargeHistory):?><div class="border rounded p-3 mt-3" data-shipping-charge-history><h3 class="h5">Maliyet revizyon geçmişi</h3><p class="small text-secondary">Son 200 revizyon ve ilk kayıt. Geçersiz kayıtlar toplamda kullanılmaz.</p><div class="table-responsive"><table class="table"><thead><tr><th>İşlem</th><th>Gerekçe</th><th>Belge</th><th>Belge tarihi</th><th>TL</th><th>Personel ID</th><th>Kayıt zamanı</th></tr></thead><tbody><?php foreach($chargeHistory as $row):?><tr><?php foreach(['action','reason','invoice_reference','billed_on','gross_amount','recorded_by','recorded_at'] as $field):?><td><?=V::e($field==='reason'?(\KodPazar\Domain\ShippingCharges::REASONS[$row[$field]]??'—'):$row[$field])?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table></div></div><?php endif;?>
</section>
