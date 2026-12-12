<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as CV; ?>
<div class="mb-3"><p class="small text-secondary">Merkezi katalogdan ürün kategorisi seçmek için önce arayın. Eski kategori alanı geçiş sürecinde korunmaktadır.</p>
<?=CV::options('global_category_id','Merkezi son kategori',$globalCreateChoices??[],null,empty($centralLocked))?><?=CV::options('global_brand_id','Merkezi marka',$globalBrandChoices??[],null,true)?></div>
