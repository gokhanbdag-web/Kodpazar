<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<div class="row g-2 align-items-end border-bottom py-3" data-order-line>
    <div class="col-12 col-sm-6 col-xl-3">
        <label class="w-100"><span class="form-label">Ürün / SKU</span>
        <select class="form-select" name="lines[<?=V::e($lineIndex)?>][variant_id]" required>
            <?php foreach($variants as $v):?><option value="<?=V::e($v['id'])?>"><?=V::e($v['name'])?></option><?php endforeach;?>
        </select></label>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <label class="w-100"><span class="form-label">Depo</span>
        <select class="form-select" name="lines[<?=V::e($lineIndex)?>][warehouse_id]" required>
            <?php if(empty($explicitWarehouse)):?><option value="0">Otomatik depo seçimi</option><?php endif;?><?php foreach($warehouses as $w):?><option value="<?=V::e($w['id'])?>"><?=V::e($w['name'])?></option><?php endforeach;?>
        </select></label>
    </div>
    <?php foreach(['quantity'=>['Adet','1','1'],'price'=>['Birim fiyat (KDV dahil)','','0.01'],'vat_rate'=>['KDV % (boş: ürün)','', '0.01']] as $key=>[$label,$value,$step]):?>
    <div class="col-12 col-sm-4 col-xl-2">
        <label class="w-100"><span class="form-label"><?=V::e($label)?></span>
        <input class="form-control" type="number" min="<?=$key==='quantity'?1:0?>" step="<?=$step?>" name="lines[<?=V::e($lineIndex)?>][<?=$key?>]" value="<?=V::e($value)?>" <?=$key==='vat_rate'?'':'required'?>></label>
    </div>
    <?php endforeach;?>
    <div class="col-12 text-end"><button type="button" class="btn btn-outline-danger btn-sm" data-remove-line>Satırı kaldır</button></div>
</div>
