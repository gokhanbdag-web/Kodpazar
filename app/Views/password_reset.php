<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<h2>Kurtarma kodu iste</h2>
<form method="post"><?=V::csrf()?><input type="hidden" name="action" value="request"><?=V::field('email','E-posta','email')?><button class="btn btn-primary w-100">Kod gönder</button></form>
<hr class="my-4">
<h2>Kod ile yeni parola belirle</h2>
<form method="post"><?=V::csrf()?><input type="hidden" name="action" value="consume">
<?=V::field('email','Hesabın e-postası','email')?><?=V::field('code','E-postadaki kurtarma kodu')?>
<?=V::field('password','Yeni parola','password')?><?=V::field('confirmation','Yeni parola tekrar','password')?>
<button class="btn btn-primary w-100">Parolayı sıfırla</button></form>
<a href="<?=V::e(V::url('login'))?>" class="btn btn-link w-100 mt-3">Girişe dön</a>
