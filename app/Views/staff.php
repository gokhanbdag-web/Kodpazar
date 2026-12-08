<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?><section class="panel mb-4"><h2>Personel ekle</h2><form method="post"><?=V::csrf()?><?=V::field('email','E-posta','email')?><?=V::field('password','Parola','password')?><button class="btn btn-primary">Personel ekle</button></form></section><section class="panel"><h2>Kullanıcılar</h2><?php foreach($rows as $r):?><div class="d-flex align-items-center gap-2 border-bottom py-2"><div class="me-auto"><?=V::e($r['email'])?> <span class="text-secondary small"><?=V::e($r['role'])?></span></div><?php if($r['role']==='staff'):?><form method="post"><?=V::csrf()?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?=V::e($r['id'])?>"><button class="btn btn-sm btn-outline-secondary"><?=$r['active']?'Pasifleştir':'Aktifleştir'?></button></form><?php endif;?></div><?php endforeach;?></section>

<?php require __DIR__.'/roles.php';?>

<section class="panel mt-4"><h2>Personel parola sıfırlama</h2><p class="small text-secondary">Personelin mevcut oturumları sonlandırılır; iki adımlı doğrulaması kaldırılmaz. Yeni parolayı güvenli bir kanaldan iletin.</p>
<?php foreach($rows as $r):if($r['role']!=='staff')continue;?><details class="border rounded p-3 mb-2"><summary><?=V::e($r['email'])?></summary><form method="post" class="mt-3"><?=V::csrf()?><input type="hidden" name="action" value="password-reset"><input type="hidden" name="id" value="<?=V::e($r['id'])?>"><?=V::field('current_password','Yönetici mevcut parolası','password')?><?=V::field('mfa_code','Yönetici doğrulama kodu (etkinse)','text','',false)?><?=V::field('new_password','Personel yeni parolası','password')?><?=V::field('confirmation','Yeni parola tekrar','password')?><button class="btn btn-outline-danger">Parolayı sıfırla</button></form></details><?php endforeach;?></section>

<?php if($staffModules)require __DIR__.'/staff_module_pages.php';?>

<?php require __DIR__.'/staff_resource_scope.php';?>
