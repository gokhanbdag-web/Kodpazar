<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="panel">
    <h2>Parola değiştir</h2>
    <form method="post">
        <?=V::csrf()?>
        <?=V::field('current_password','Mevcut parola','password')?>
        <?=V::field('new_password','Yeni parola','password')?>
        <?=V::field('confirmation','Yeni parola (tekrar)','password')?>
        <button class="btn btn-primary">Parolayı değiştir</button>
    </form>
</section>

<section class="panel mt-4"><h2>Profil bilgileri</h2><p><?=V::e($user['email'])?></p><form method="post"><?=V::csrf()?><input type="hidden" name="action" value="profile-save"><?=V::field('display_name','Ad soyad','text',$profile['display_name']??'',false)?><?=V::field('phone','Telefon','text',$profile['phone']??'',false)?><button class="btn btn-primary">Kaydet</button></form></section>
<section class="panel mt-4"><h2>İki adımlı doğrulama</h2>
<?php if($mfaEnabled):?><p>Etkin. Devre dışı bırakmak için mevcut parola ve yeni kod gereklidir.</p><form method="post"><?=V::csrf()?><input type="hidden" name="action" value="mfa-disable"><?=V::field('current_password','Mevcut parola','password')?><?=V::field('mfa_code','Doğrulama veya kurtarma kodu')?><button class="btn btn-outline-danger">Devre dışı bırak</button></form>
<?php elseif($mfaSetup):?><p>Kimlik doğrulama uygulamanıza zaman tabanlı (30 saniye, 6 hane, SHA-1) hesap ekleyin. Anahtarı elle girin:</p><p><code><?=V::e($mfaSetup)?></code></p><form method="post"><?=V::csrf()?><input type="hidden" name="action" value="mfa-enable"><?=V::field('current_password','Mevcut parola','password')?><?=V::field('mfa_code','Uygulamadaki altı haneli kod')?><button class="btn btn-primary">Etkinleştir</button></form>
<?php else:?><p>Girişte parolanızın yanında tek kullanımlık kod kullanın.</p><form method="post"><?=V::csrf()?><input type="hidden" name="action" value="mfa-start"><button class="btn btn-primary">Kurulumu başlat</button></form><?php endif;?></section>
