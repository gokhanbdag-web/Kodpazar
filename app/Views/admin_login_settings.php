<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V;?>
<?=\KodPazar\Http\WorkspacePresentation::intro('shield','Güvenlik yönetimi','Yönetici giriş güvenliği','Özel giriş adresini mevcut parola ve ikinci doğrulama ile güvenli biçimde güncelleyin.',[])?>

<section class="panel"><h2>Özel yönetici giriş yolu</h2><p class="text-secondary">Eski giriş yolu kapatılır. Yeni adresi güvenli yerde saklayın. Yeni adres doğrudan alan adının altında çalışır. Özel adresi değiştirince eski adresler kapatılır.</p><p><code><?=V::e($loginUrl)?></code></p>
<form method="post"><?=V::csrf()?><input type="hidden" name="expected" value="<?=V::e($path)?>"><?=V::field('path','Giriş yolu','text',$path)?><?=V::field('password','Mevcut parola','password')?><?=V::field('mfa_code','Doğrulama veya kurtarma kodu')?><button class="btn btn-primary">Giriş yolunu değiştir</button></form></section>
