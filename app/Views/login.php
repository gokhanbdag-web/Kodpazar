<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?><p class="text-secondary">İşletme hesabınıza güvenli giriş yapın.</p><form method="post" action="<?=V::url('login')?>"><?=V::csrf()?><?=V::field('email','E-posta','email')?><?=V::field('password','Parola','password')?><details class="mb-3"><summary class="small text-secondary">İki adımlı doğrulama kullanıyorsanız</summary><?=V::field('mfa_code','Doğrulama veya kurtarma kodu','text','',false)?></details><button class="btn btn-primary w-100">Giriş yap</button></form>

<?php if(!empty($registrationOpen)):?><a class="btn btn-outline-primary w-100 mt-3" href="<?=V::e(V::url('register'))?>">Firma başvurusu</a><?php endif;?>

<?php if(\KodPazar\Core\AccountMail::enabled()):?><a class="btn btn-link w-100 mt-2" href="<?=V::e(V::url('password-reset'))?>">Parolamı unuttum</a><?php endif;?>

<?php if(!empty($saasPublic)):?><a class="btn btn-link w-100" href="<?=V::e(V::url('plans-public'))?>">Paketleri incele</a><?php endif;?>
