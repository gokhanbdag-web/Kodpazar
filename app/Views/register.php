<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<p class="text-secondary"><?php if($packagesEnabled):?><?=V::e($settings['plan_name'])?> paketi ile <?=V::e($settings['trial_days'])?> günlük deneme başvurusu.<?php else:?>Ücretsiz üyelik başvurusu.<?php endif;?> E-posta doğrulaması ve yönetici onayı gerekir.</p>
<?php if(!$mailReady):?><p class="alert alert-warning">E-posta teslimatı henüz yapılandırılmadı. Yeni başvurular şu anda alınamıyor.</p>
<?php else:?>
<form method="post"><?=V::csrf()?><input type="hidden" name="action" value="request"><?=V::field('company','Firma adı')?><?=V::field('email','E-posta','email')?><?=V::field('password','Parola (en az 12 karakter)','password')?><button class="btn btn-primary w-100">Başvuruyu gönder</button></form>
<hr class="my-4"><h2>E-posta doğrulama</h2>
<form method="post"><?=V::csrf()?><input type="hidden" name="action" value="verify"><?=V::field('email','Başvuru e-postası','email')?><?=V::field('password','Başvuruda belirlenen parola','password')?><?=V::field('code','E-posta doğrulama kodu')?><button class="btn btn-primary w-100">Doğrula</button></form>
<?php endif;?><a class="btn btn-link w-100 mt-2" href="<?=V::e(V::url('login'))?>">Girişe dön</a>
