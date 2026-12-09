<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; $role=$loginRole??'owner';?>
<?php if($role!=='platform_admin'):?><div class="nav nav-pills nav-fill mb-3" aria-label="Giriş türü"><a class="nav-link <?=$role==='owner'?'active':''?>" href="<?=V::e(V::url('login'))?>">Müşteri</a><a class="nav-link <?=$role==='staff'?'active':''?>" href="<?=V::e(V::url('personnel-login'))?>">Personel</a></div><?php endif;?>
<p class="text-secondary">Hesabınıza güvenli giriş yapın.</p><form method="post" action="<?=V::e($loginAction??V::url('login'))?>"><?=V::csrf()?><?=V::field('email','E-posta','email','',true,null,'username')?><?=V::field('password','Parola','password','',true,null,'current-password')?>
<?php if($role==='platform_admin'):?><?=V::field('mfa_code','Doğrulama veya kurtarma kodu (ilk kurulumda boş bırakın)','text','',false)?><?php else:?><details class="mb-3"><summary class="small text-secondary">İki adımlı doğrulama kullanıyorsanız</summary><?=V::field('mfa_code','Doğrulama veya kurtarma kodu','text','',false)?></details><?php endif;?>
<button class="btn btn-primary w-100">Giriş yap</button></form>
<?php if(!empty($registrationOpen)):?><a class="btn btn-outline-primary w-100 mt-3" href="<?=V::e(V::url('register'))?>">Firma başvurusu</a><?php endif;?>
<?php if($role!=='platform_admin'&&\KodPazar\Core\AccountMail::enabled()):?><a class="btn btn-link w-100 mt-2" href="<?=V::e(V::url('password-reset'))?>">Parolamı unuttum</a><?php endif;?>
<?php if(!empty($saasPublic)):?><a class="btn btn-link w-100" href="<?=V::e(V::url('plans-public'))?>">Paketleri incele</a><a class="btn btn-link w-100" href="<?=V::e(V::url('purchase-activate'))?>">Ödenmiş paketi etkinleştir</a><?php endif;?>

<?php if($role==='staff'):?><a class="btn btn-link w-100" href="<?=V::e(V::url('personnel-activate'))?>">Daveti etkinleştir</a><?php endif;?>
