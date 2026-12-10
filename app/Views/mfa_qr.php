<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<div class="mfa-qr mb-3" data-mfa-qr data-mfa-account="<?=V::e($user['email'])?>">
    <img data-mfa-image hidden class="img-fluid mfa-qr-image mb-3" alt="KodPazar kimlik doğrulama QR kodu">
    <p class="small fw-semibold mb-1">QR kodunu tarayın veya anahtarı elle girin · 30 saniye / 6 hane / SHA-1</p>
    <code class="mfa-key" data-mfa-secret><?=V::e($mfaSetup)?></code>
</div>
<script src="<?=V::e(V::asset('vendor/qrcode-generator.js'))?>" defer></script>
<script src="<?=V::e(V::asset('mfa-qr.js'))?>" defer></script>
