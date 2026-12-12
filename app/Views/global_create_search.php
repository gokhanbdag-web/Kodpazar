<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as SV; ?>
<form method="get" action="/panel/" class="mb-3"><input type="hidden" name="r" value="products"><?=SV::field('global_q','Merkezi kategori ara (ürün oluşturmadan önce)','text',$globalCreateQuery??'',false)?><button class="btn btn-outline-primary">Kategorileri ara</button></form>
