<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="panel">
    <h2>Yetkili uygulama delegasyonu</h2>
    <p>Yalnız doğrulanmış servis imzasıyla kullanılabilir; beş dakika sonra sona erer. Yetkili uygulama dışında paylaşmayın.</p>
    <label class="form-label" for="hub-grant">Delegasyon kimliği</label>
    <input class="form-control" id="hub-grant" readonly value="<?=V::e($grant)?>">
    <a class="btn btn-primary mt-3" href="<?=V::e(V::url('hub-management',['connection_id'=>$connection]))?>">Bağlantılara dön</a>
</section>
