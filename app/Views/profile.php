<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<?php if($user['role']==='platform_admin'&&!$mfaEnabled):require __DIR__.'/mfa_onboarding.php';return;endif;?>
<?php if($user['role']==='platform_admin'):?><?=\KodPazar\Http\WorkspacePresentation::intro('shield','Yönetici hesabı','Hesap ve güvenlik','Profil, parola, zorunlu iki adımlı doğrulama ve etkin oturumlar.')?><?php endif;?>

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
<?php if($mfaEnabled&&$user['role']==='platform_admin'):?><p>Etkin. Platform yöneticisinde iki adımlı doğrulama zorunludur.</p><?php elseif($mfaEnabled):?><p>Etkin. Devre dışı bırakmak için mevcut parola ve yeni kod gereklidir.</p><form method="post"><?=V::csrf()?><input type="hidden" name="action" value="mfa-disable"><?=V::field('current_password','Mevcut parola','password')?><?=V::field('mfa_code','Doğrulama veya kurtarma kodu')?><button class="btn btn-outline-danger">Devre dışı bırak</button></form>
<?php elseif($mfaSetup):?><p>Kimlik doğrulama uygulamanıza zaman tabanlı bir hesap ekleyin.</p><?php require __DIR__.'/mfa_qr.php';?><form method="post"><?=V::csrf()?><input type="hidden" name="action" value="mfa-enable"><?=V::field('current_password','Mevcut parola','password')?><?=V::field('mfa_code','Uygulamadaki altı haneli kod')?><button class="btn btn-primary">Etkinleştir</button></form>
<?php else:?><p>Girişte parolanızın yanında tek kullanımlık kod kullanın.</p><form method="post"><?=V::csrf()?><input type="hidden" name="action" value="mfa-start"><button class="btn btn-primary">Kurulumu başlat</button></form><?php endif;?></section>

<section class="panel mt-4"><h2>Aktif oturumlar</h2><p class="small text-secondary">Oturumlar 12 saat kullanılmadığında veya girişten 7 gün sonra sona erer.</p>
<?php foreach($sessions as $session):?><div class="d-flex flex-wrap align-items-center gap-2 border-bottom py-3"><div class="me-auto"><strong><?=$session['current_session']?'Mevcut oturum':'Diğer oturum'?></strong><div class="small text-secondary"><?=V::e($session['device'])?></div><div class="small text-secondary"><?=V::e('Son işlem: '.$session['last_seen'])?></div></div><form method="post"><?=V::csrf()?><input type="hidden" name="action" value="session-revoke"><input type="hidden" name="session_id" value="<?=V::e($session['id'])?>"><button class="btn btn-outline-danger btn-sm">Oturumu sonlandır</button></form></div><?php endforeach;?></section>

<section class="panel mt-4"><h2>Kişisel hesap verileri</h2><p class="text-secondary">Hesap, profil ve oturum bilgilerini dışa aktarır; parola, doğrulama sırrı ve oturum anahtarları dahil değildir.</p><a class="btn btn-outline-primary" href="<?=V::e(V::url('profile',['privacy_export'=>1]))?>">Hesap verilerimi indir (JSON)</a></section>
