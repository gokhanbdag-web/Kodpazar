<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<p>İki adımlı doğrulama etkin. Bu kodlar yalnızca şimdi gösterilir. Her biri tek kullanımlıktır; güvenli bir yerde saklayın. Mevcut oturumlar kapatıldı.</p>
<div class="row g-2 mb-3"><?php foreach($codes as $code):?><div class="col-12 col-md-6"><code><?=V::e($code)?></code></div><?php endforeach;?></div>
<a class="btn btn-primary" href="<?=V::e($loginUrl??V::url('login'))?>">Yeniden giriş yap</a>
