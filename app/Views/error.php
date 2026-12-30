<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="panel">
    <div class="d-flex align-items-center gap-3 mb-3">
        <span class="badge text-bg-secondary fs-6" data-error-status><?=V::e($status??http_response_code())?></span>
        <h2 class="h5 mb-0"><?=V::e($title??'İşlem tamamlanamadı')?></h2>
    </div>
    <div class="alert alert-warning" role="alert"><?=V::e($message)?></div>
    <?php if(($status??0)===503&&str_starts_with($message,'Veritabanı güncellemesi gerekli.')&&\KodPazar\Http\SchemaUpdateController::enabled()):?>
        <a class="btn btn-outline-primary mb-3" href="/index.php?r=schema-update">Güvenli veritabanı güncellemesi</a>
    <?php endif;?>
    <?php if(!empty($reference)):?>
        <p class="small text-secondary">Hata referansı: <code><?=V::e($reference)?></code></p>
    <?php endif;?>
    <a class="btn btn-primary" href="<?=V::e(V::url($returnRoute??'dashboard'))?>"><?=($returnRoute??'dashboard')==='login'?'Giriş sayfasına dön':'Ana sayfaya dön'?></a>
</section>
