<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<?=\KodPazar\Http\WorkspacePresentation::intro('settings','Sistem yönetimi','Kurulum modeli yönetimi','Paket yönetimini kontrollü biçimde açın veya kapatın; geçmiş kayıtlar korunur.',[])?>

<section class="panel" data-package-mode><h2>Paket yönetimi</h2><p>Mevcut mod: <strong><?=V::e($packagesEnabled?'Paketli SaaS':'Ücretsiz SaaS')?></strong></p>
<p>Paket yönetimi kapatıldığında abonelik, ödeme ve paket limitleri uygulanmaz. Kurulu etkin modüller tüm firmalara kullanılabilir olur; firma bazlı etkinleştirme ve bağlantı yetkileri korunur. Geçmiş kayıtlar silinmez.</p>
<p class="alert alert-warning">Yeniden açıldığında mevcut abonelik durumları ve paket limitleri tekrar uygulanır. Aboneliği olmayan firmalara yönetici paket atamalıdır. Otomatik borç veya ödeme oluşturulmaz.</p>
<form method="post"><?=V::csrf()?><input type="hidden" name="expected" value="<?=$packagesEnabled?'1':'0'?>"><input type="hidden" name="enabled" value="<?=$packagesEnabled?'0':'1'?>"><label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> Değişikliği onaylıyorum.</label><button class="btn btn-primary"><?=$packagesEnabled?'Paket yönetimini kapat':'Paket yönetimini aç'?></button></form></section>
