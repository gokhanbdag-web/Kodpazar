<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<div class="alert alert-info">Yalnız platform yöneticisi için önizleme · <?=$page['published']?'Yayında':'Taslak'?></div>
<a class="btn btn-outline-secondary mb-3" href="<?=V::e(V::url('site-manage'))?>">Yönetime dön</a>
<?php require __DIR__.'/site_page.php';?>
