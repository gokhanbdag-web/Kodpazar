<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Http\WorkspacePresentation as W; ?>
<?=W::intro('plug','Entegrasyon yönetimi','Firma modülleri','Yalnızca kurulu ve firmanız için kullanılabilir modülleri etkinleştirin veya pasifleştirin.')?>
<section class="panel workspace-list" data-workspace-list>
    <div class="workspace-list-heading"><h2>Firma için kullanılabilir modüller</h2><span class="workspace-count"><?=count($modules)?> modül</span></div>
    <?php if(!$modules):?><div class="empty-state">Kullanılabilir modül yok.</div><?php endif;?>
    <div class="row g-3">
    <?php foreach($modules as $m):[$moduleIcon,$moduleLabel]=W::moduleType($m['type']??'');?>
        <div class="col-12 col-xl-6"><div class="workspace-module-card h-100">
            <div class="workspace-record-heading"><span class="metric-icon"><?=\KodPazar\Http\MenuPresentation::icon($moduleIcon)?></span><div class="me-auto"><strong><?=V::e($m['name'])?></strong><div class="small text-secondary"><?=V::e($moduleLabel)?> · Sürüm <?=V::e($m['version'])?></div></div><?=W::status($m['tenant_active']?'Aktif':'Pasif')?></div>
            <form method="post" class="mt-3"><?=V::csrf()?><input type="hidden" name="module_id" value="<?=V::e($m['id'])?>"><button class="btn btn-sm btn-outline-primary" name="action" value="<?=$m['tenant_active']?'deactivate':'activate'?>"><?=$m['tenant_active']?'Pasifleştir':'Aktifleştir'?></button></form>
        </div></div>
    <?php endforeach;?>
    </div>
</section>
