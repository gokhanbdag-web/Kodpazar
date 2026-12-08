<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="panel mt-4">
    <h2>Dashboard düzeni</h2>
    <p class="small text-secondary">Sıralama oklarını kullanın veya kartı sürükleyin. <?=!empty($platformDashboard)?'Yalnız geçerli kurulum modelinin kartları gösterilir.':'Yeni etkin modüller otomatik olarak eklenir.'?></p>
    <form method="post" data-dashboard-layout>
        <?=V::csrf()?><input type="hidden" name="action" value="dashboard-layout">
        <div data-layout-list>
        <?php foreach($layoutItems??$modules as $m):?>
        <div class="d-flex flex-wrap align-items-center gap-2 border rounded p-2 mb-2" draggable="true" data-layout-item>
            <input type="hidden" name="order[]" value="<?=V::e($m['id'])?>">
            <strong class="me-auto"><?=V::e($m['name'])?></strong>
            <label class="form-check"><input type="checkbox" name="hidden[]" class="form-check-input" value="<?=V::e($m['id'])?>" <?=in_array($m['id'],$preferences['hidden']??[],true)?'checked':''?>> Gizle</label>
            <select name="widths[<?=V::e($m['id'])?>]" class="form-select form-select-sm w-auto" aria-label="Kart genişliği"><?php foreach(['4'=>'Üçte bir','6'=>'Yarım','12'=>'Tam'] as $width=>$label):?><option value="<?=$width?>" <?=((string)($preferences['widths'][$m['id']]??($m['width']??'4'))===(string)$width)?'selected':''?>><?=V::e($label)?></option><?php endforeach;?></select>
            <button type="button" class="btn btn-outline-secondary btn-sm" data-layout-up aria-label="Yukarı">↑</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" data-layout-down aria-label="Aşağı">↓</button>
        </div>
        <?php endforeach;?>
        </div>
        <button class="btn btn-primary">Düzeni kaydet</button>
    </form><form method="post" class="mt-2"><?=V::csrf()?><button class="btn btn-outline-secondary" name="action" value="dashboard-reset">Varsayılan düzeni geri yükle</button></form>
</section>
