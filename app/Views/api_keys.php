<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Core\ApiTokens; ?>
<?php if($issued):?><section class="alert alert-warning"><strong>Yeni API anahtarınız (yalnız bu ekranda gösterilir)</strong><div class="text-break mt-2"><code><?=V::e($issued)?></code></div></section><?php endif;?>
<section class="panel mb-4">
    <h2>API anahtarı oluştur</h2>
    <p class="text-secondary">Anahtarları yalnız HTTPS üzerinden Authorization: Bearer başlığı ile kullanın.</p>
    <form method="post">
        <?=V::csrf()?><input type="hidden" name="action" value="issue"><?=V::field('name','Anahtar adı')?>
        <?php foreach(ApiTokens::SCOPES as $scope):?><label class="form-check mb-2"><input type="checkbox" class="form-check-input" name="scopes[]" value="<?=V::e($scope)?>"> <?=V::e($scope)?></label><?php endforeach;?>
        <button class="btn btn-primary">Oluştur</button>
    </form>
</section>
<section class="panel">
    <h2>API anahtarları</h2>
    <?php foreach($rows as $row):?><div class="border-bottom py-3 d-flex align-items-center gap-2">
        <div class="me-auto"><strong><?=V::e($row['name'])?></strong><div class="small text-secondary"><?=V::e(implode(', ',json_decode($row['scopes'],true)))?></div></div>
        <?php if(!$row['revoked_at']):?><form method="post"><?=V::csrf()?><input type="hidden" name="action" value="revoke"><input type="hidden" name="id" value="<?=V::e($row['id'])?>"><button class="btn btn-outline-danger btn-sm">İptal et</button></form><?php else:?><span class="text-secondary">İptal edildi</span><?php endif;?>
    </div><?php endforeach;?>
</section>

<?php require __DIR__.'/outbound_webhooks.php';?>
