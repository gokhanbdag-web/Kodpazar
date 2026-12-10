<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V;?>
<form method="post"><?=V::csrf()?><?=V::field('email','Davet e-posta adresi','email')?><?=V::field('code','Davet kodu')?><?=V::field('password','Yeni parola','password')?><?=V::field('confirmation','Yeni parola tekrar','password')?><button class="btn btn-primary w-100">Hesabı etkinleştir</button></form>
