<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="panel mfa-onboarding" data-mfa-onboarding>
    <p class="eyebrow text-primary">Platform güvenliği · İlk giriş</p>
    <h2 class="h3">Yönetim hesabınızı güvenceye alın</h2>
    <p class="text-secondary">Firma ve abonelik verilerine erişen platform yöneticileri için iki adımlı doğrulama zorunludur. Kurulum tamamlanana kadar yönetim menüsü kapalıdır.</p>
    <ol class="list-group list-group-numbered mb-4">
        <li class="list-group-item">Telefonunuzda bir kimlik doğrulama uygulaması açın.</li>
        <li class="list-group-item">KodPazar hesabını aşağıdaki zaman tabanlı anahtarla ekleyin.</li>
        <li class="list-group-item">Parolanız ve uygulamadaki altı haneli kod ile doğrulayın. Kurtarma kodlarını güvenli bir yerde saklayın.</li>
    </ol>
    <?php if($mfaSetup):?>
        <p class="small fw-semibold mb-1">Kurulum anahtarı · 30 saniye / 6 hane / SHA-1</p>
        <code class="mfa-key mb-3"><?=V::e($mfaSetup)?></code>
        <form method="post">
            <?=V::csrf()?><input type="hidden" name="action" value="mfa-enable">
            <?=V::field('current_password','Mevcut parola','password')?>
            <?=V::field('mfa_code','Uygulamadaki altı haneli kod')?>
            <button class="btn btn-primary">Etkinleştir</button>
        </form>
        <form method="post" class="mt-3"><?=V::csrf()?><input type="hidden" name="action" value="mfa-start"><button class="btn btn-outline-secondary btn-sm">Yeni kurulum anahtarı oluştur</button></form>
    <?php else:?>
        <form method="post"><?=V::csrf()?><input type="hidden" name="action" value="mfa-start"><button class="btn btn-primary">Kurulumu başlat</button></form>
    <?php endif;?>
    <p class="small text-secondary mt-3 mb-0">Doğrulama etkinleştiğinde kurtarma kodları gösterilir ve yeniden güvenli giriş yapmanız istenir.</p>
</section>
