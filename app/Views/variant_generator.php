<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Core\Permissions; if(!empty($centralLocked))return; ?>
<?php $axes=array_values(array_filter($attributeDefinitions,fn($a)=>$a['variation']&&$a['values']));if($axes&&Permissions::allows($user,'product',true)):?>
<section class="panel mb-4">
    <h2>Otomatik varyasyon oluştur</h2>
    <p class="text-secondary small">Seçilen değerlerin tüm kombinasyonları oluşturulur. Mevcut kombinasyonlar tekrar eklenmez; stok ve sipariş geçmişi korunur. Tek işlemde en fazla 100 varyasyon.</p>
    <form method="post" data-variant-generator><?=V::csrf()?><input type="hidden" name="id" value="<?=V::e($product['id'])?>"><input type="hidden" name="action" value="variant-generate">
    <?php foreach($axes as $axis):?><fieldset class="border rounded p-3 mb-3" data-variant-axis><legend class="float-none w-auto px-2 fs-6"><?=V::e($axis['name'])?></legend><div class="d-flex flex-wrap gap-3">
        <?php foreach($axis['values'] as $value):?><label class="form-check"><input class="form-check-input" type="checkbox" name="axes[<?=V::e($axis['id'])?>][]" value="<?=V::e($value['id'])?>"> <?=V::e($value['name'])?></label><?php endforeach;?>
    </div></fieldset><?php endforeach;?>
    <div class="d-flex align-items-center gap-3"><button class="btn btn-primary">Varyasyonları oluştur</button><output data-variant-count aria-live="polite">0 kombinasyon</output></div></form>
</section>
<?php endif;?>
