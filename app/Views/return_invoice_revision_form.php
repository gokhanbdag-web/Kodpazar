<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<details class="mt-2" data-return-invoice-revision>
    <summary>Referansı düzelt / geçersiz işaretle</summary>
    <form method="post" action="<?=V::e(V::url('orders'))?>" class="mt-2">
        <?=V::csrf()?>
        <input type="hidden" name="action" value="return-invoice-revision">
        <input type="hidden" name="return_id" value="<?=V::e($r['id'])?>">
        <input type="hidden" name="revision_id" value="<?=V::e($r['invoice_revision_id'])?>">
        <label class="form-label">İade faturası<input class="form-control" name="invoice_number" value="<?=V::e($r['invoice_number'])?>" maxlength="190" required></label>
        <label class="form-label">Asıl fatura<input class="form-control" name="original_invoice_number" value="<?=V::e($r['original_invoice_number'])?>" maxlength="190" required></label>
        <label class="form-label">Tarih<input class="form-control" name="issued_on" type="date" value="<?=V::e($r['issued_on'])?>" max="<?=V::e(date('Y-m-d'))?>" required></label>
        <label class="form-label">Gerekçe<select class="form-select" name="reason" required><?php foreach(\KodPazar\Domain\ReturnInvoiceRevisions::REASONS as $key=>$label):?><option value="<?=V::e($key)?>"><?=V::e($label)?></option><?php endforeach;?></select></label>
        <label class="form-check mb-2"><input class="form-check-input" name="confirmed" value="1" type="checkbox" required> Dış belgeye ilişkin kayıt değişikliğini onaylıyorum.</label>
        <p class="small text-secondary">Bu işlem yalnız yerel referansı değiştirir; mali belgeyi iptal etmez veya para iadesi yapmaz. Geçmiş korunur.</p>
        <div class="d-flex flex-wrap gap-2"><button name="revision_action" value="correct" class="btn btn-outline-primary btn-sm">Düzelt / yeniden ilişkilendir</button><button name="revision_action" value="void" class="btn btn-outline-danger btn-sm">Geçersiz işaretle</button></div>
    </form>
</details>
