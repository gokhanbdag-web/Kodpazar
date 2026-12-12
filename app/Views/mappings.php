<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="panel mt-4">
    <h2>Kategori, marka, nitelik ve lojistik eşleştirmeleri</h2>
    <?php foreach(['category'=>['Kategori',$categories],'brand'=>['Marka',$brands],'attribute'=>['Nitelik',$attributeMappings],'attribute_value'=>['Nitelik değeri',$valueMappings],'warehouse'=>['Depo',$warehouses],'carrier'=>['Kargo bağlantısı',$carrierMappings??[]]] as $kind=>[$label,$items]): ?>
    <?php if(!$items||(!empty($centralLocked)&&in_array($kind,['category','brand','attribute','attribute_value'],true))) continue; ?>
    <form method="post" class="border-bottom pb-3 mb-3">
        <?=V::csrf()?>
        <input type="hidden" name="action" value="mapping-save">
        <input type="hidden" name="kind" value="<?=V::e($kind)?>">
        <?=V::options('connection_id','Mağaza',$connections)?>
        <?=V::options('local_id',$label,$items)?>
        <?=V::field('external_id','Pazaryerindeki '.$label.' kimliği')?>
        <button class="btn btn-primary">Eşleştir / güncelle</button>
    </form>
    <?php endforeach; ?>
    <?php foreach($mappings as $mapping): ?>
        <div class="d-flex justify-content-between align-items-center border-bottom py-2">
            <span><?=V::e($mapping['account'].' · '.$mapping['kind'].' #'.$mapping['local_id'].' → '.$mapping['external_id'])?></span>
            <?php if(empty($centralLocked)||!in_array($mapping['kind'],['category','brand','attribute','attribute_value'],true)):?><form method="post"><?=V::csrf()?>
                <input type="hidden" name="action" value="mapping-remove">
                <input type="hidden" name="connection_id" value="<?=V::e($mapping['connection_id'])?>">
                <input type="hidden" name="mapping_id" value="<?=V::e($mapping['id'])?>">
                <button class="btn btn-outline-danger btn-sm">Kaldır</button>
            </form><?php endif;?>
        </div>
    <?php endforeach; ?>
</section>
