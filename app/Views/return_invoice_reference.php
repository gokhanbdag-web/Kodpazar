<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<?php if(!empty($r['invoice_number'])):?>
    <div data-return-invoice-reference>
        <div><strong><?=V::e($r['invoice_number'])?></strong></div>
        <div class="small text-secondary">Asıl fatura: <?=V::e($r['original_invoice_number'])?> · <?=V::e($r['issued_on'])?></div>
        <div class="small text-secondary">Operatör tarafından kaydedilen dış belge referansı</div>
        <?php if(($r['invoice_revision_action']??'')==='void'):?><strong class="text-danger" data-reference-void>Referans geçersiz olarak işaretlendi</strong><?php endif;?>
        <?php if($canLink||(!isset($r['resolution_id'])&&\KodPazar\Core\Permissions::allows($user,'orders',true)&&\KodPazar\Core\Permissions::invoice($user,true))):?>
        <a class="btn btn-link btn-sm px-0" href="<?=V::e(V::url('orders',['invoice_history'=>$r['id']]))?>">Referans geçmişi</a>
        <?php if(\KodPazar\Core\Permissions::invoice($user,true)): require __DIR__.'/return_invoice_revision_form.php';endif;?>
        <?php endif;?>
    </div>
<?php elseif($canLink):?>
    <details data-return-invoice-form>
        <summary>Fatura referansı ekle</summary>
        <form method="post" class="mt-2">
            <?=V::csrf()?>
            <input type="hidden" name="action" value="return-invoice-reference">
            <input type="hidden" name="return_id" value="<?=V::e($r['id'])?>">
            <label class="form-label">İade faturası numarası<input class="form-control" name="invoice_number" maxlength="190" required></label>
            <label class="form-label">Asıl fatura numarası<input class="form-control" name="original_invoice_number" maxlength="190" required></label>
            <label class="form-label">Belge tarihi<input class="form-control" type="date" name="issued_on" max="<?=V::e(date('Y-m-d'))?>" required></label>
            <label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> Belgenin dışarıda düzenlendiğini doğruladım.</label>
            <p class="small text-secondary">Yalnız referans kaydeder; fatura düzenlemez, mali geçerliliği doğrulamaz veya para iadesi yapmaz.</p>
            <button class="btn btn-outline-primary btn-sm">Referansı kaydet</button>
        </form>
    </details>
<?php else:?> <span class="text-secondary">Referans yok</span><?php endif;?>
