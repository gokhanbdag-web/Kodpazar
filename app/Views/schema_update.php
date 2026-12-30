<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="panel">
    <?php if($result!==null):?>
        <p class="alert alert-success" role="status">Veritabanı güncel. <?=count($result['applied'])?> migration uygulandı.</p>
        <a href="/" class="btn btn-primary">Siteye dön</a>
    <?php else:?>
        <p>Bu işlem yalnız sunucu operatörüne açıktır. Bekleyen şema değişiklikleri önce şifreli olarak yedeklenir. İşlem sırasında erişim durur.</p>
        <form method="post" action="/index.php?r=schema-update">
            <?=V::csrf()?>
            <?=V::field('operator_token','Sunucu güncelleme anahtarı','password','',true,null,'off')?>
            <button type="submit" class="btn btn-primary">Veritabanını güncelle</button>
        </form>
    <?php endif;?>
</section>
