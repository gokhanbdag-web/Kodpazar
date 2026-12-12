<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<div data-central-product-filters>
<?=V::field('global_category_filter','Merkezi kategori (ad veya #ID)','text',$_GET['global_category_filter']??'',false)?>
<?=V::field('global_brand_filter','Merkezi marka (ad veya #ID)','text',$_GET['global_brand_filter']??'',false)?>
<p class="small text-secondary">Son kategori adı veya merkezi katalogdaki # kimliği ile arayın.</p>
</div>
