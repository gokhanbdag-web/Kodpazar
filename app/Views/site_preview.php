<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<div class="alert alert-info">Yalnız platform yöneticisi için önizleme · <?=$page['published']?'Yayında':'Taslak'?></div>
<a class="btn btn-outline-secondary mb-3" href="<?=V::e(V::url('site-manage'))?>">Yönetime dön</a>
<article class="panel site-copy"><h2><?=V::e($page['title'])?></h2><p class="lead"><?=V::e($page['summary'])?></p><?=$page['body']?></article>
