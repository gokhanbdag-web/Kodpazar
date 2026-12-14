<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V;?>
<fieldset class="site-builder mb-4" data-site-builder><legend class="fs-5">Satır ve sütun düzeni</legend><p class="small text-secondary">İçeriğin altına bileşenler ekleyin. Telefonlarda sütunlar alt alta görünür. Mevcut tanıtım bölümleri korunur.</p>
<input type="hidden" name="layout" value="<?=V::e(json_encode($record['layout']??[],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))?>" data-site-layout>
<div data-site-rows></div><button class="btn btn-outline-primary" type="button" data-site-add-row>Satır ekle</button><p class="small mt-2" role="status" aria-live="polite" data-site-builder-status></p>
<template data-site-block-template><details class="site-builder-block border rounded-3 p-3 mb-2" open><summary>Bileşen</summary><div class="mt-3" data-site-block-fields>
<label class="form-label">Bileşen türü<select class="form-select" data-block-field="type"><?php foreach(\KodPazar\Domain\PublicSiteLayout::TYPES as $type=>$label):if($type==='plans'&&$siteSettings['audience']!=='paid')continue;?><option value="<?=V::e($type)?>"><?=V::e($label)?></option><?php endforeach;?></select></label>
<label class="form-label">Başlık<input class="form-control" data-block-field="title" maxlength="180"></label>
<label class="form-label">Metin<textarea class="form-control" data-block-field="body" rows="4" maxlength="12000"></textarea></label>
<label class="form-label">Görsel<select class="form-select" data-block-field="image_id"><option value="0">Görsel yok</option><?php foreach($siteMedia as $media):?><option value="<?=V::e($media['id'])?>"><?=V::e($media['name'])?></option><?php endforeach;?></select></label>
<label class="form-label">Görsel açıklaması<input class="form-control" data-block-field="alt" maxlength="180"></label>
<label class="form-label">Düğme etiketi<input class="form-control" data-block-field="label" maxlength="80"></label>
<label class="form-label">Bağlantı<input class="form-control" data-block-field="url" maxlength="1000" placeholder="https:// veya /page?slug=hakkimizda"></label>
<label class="form-label">Bağlantıyı aç<select class="form-select" data-block-field="new_tab"><option value="0">Aynı sekmede</option><option value="1">Yeni sekmede</option></select></label>
<label class="form-label">Entegrasyon kategorisi<select class="form-select" data-block-field="category"><?php foreach(\KodPazar\Domain\PublicSiteMarketing::TYPES as $type=>$label):?><option value="<?=V::e($type)?>"><?=V::e($label)?></option><?php endforeach;?></select></label>
</div><div class="d-flex flex-wrap gap-2 mt-2"><button class="btn btn-outline-secondary btn-sm" type="button" data-block-up>Yukarı taşı</button><button class="btn btn-outline-secondary btn-sm" type="button" data-block-down>Aşağı taşı</button><button class="btn btn-outline-danger btn-sm" type="button" data-block-remove>Bileşeni kaldır</button></div></details></template>
<noscript><p class="alert alert-info">Bileşen düzenleyicisi için tarayıcınızda JavaScript'i etkinleştirin. Mevcut bileşenler diğer alanları kaydederken korunur.</p></noscript>
</fieldset>
