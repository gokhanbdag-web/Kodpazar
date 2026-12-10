<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Domain\CompanyProfile; ?>
<?=\KodPazar\Http\WorkspacePresentation::intro('store','Firma ayarları','Firma profili','Ticari kimlik, adres ve iletişim bilgilerini güncelleyin.')?>

<section class="panel">
    <h2>Firma kimliği ve iletişim bilgileri</h2>
    <form method="post">
        <?=V::csrf()?>
        <div class="row g-3">
            <div class="col-md-6"><?=V::field('name','Firma adı','text',$company['name'])?></div>
            <?php foreach(CompanyProfile::FIELDS as $key=>[$label,$limit]):?>
            <div class="<?=$key==='address'?'col-12':'col-md-6'?>"><?=V::field($key,$label,$key==='email'?'email':'text',$company[$key]??'',$key==='country')?></div>
            <?php endforeach;?>
        </div>
        <button class="btn btn-primary">Kaydet</button>
    </form>
</section>
