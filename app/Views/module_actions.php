<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="panel mt-4">
    <h2>Modül işlemleri</h2>
    <?php foreach($manifest['actions'] as $definition):?>
    <details class="border rounded p-3 mb-3">
        <summary><?=V::e($definition['label'])?></summary>
        <form method="post" enctype="multipart/form-data" class="mt-3">
            <?=V::csrf()?><input type="hidden" name="action" value="module-action">
            <input type="hidden" name="operation" value="<?=V::e($definition['operation'])?>">
            <?=V::options('connection_id','Bağlantı',$connections)?>
            <?php foreach($definition['fields']??[] as $key=>$field):?>
            <?php if(($definition['resource_scope']??'store')==='warehouse'&&$key==='warehouse_id'&&isset($actionWarehouses)):?><?=V::options('values[warehouse_id]',$field['label'],$actionWarehouses)?><?php else:?>
            <label class="form-label d-block"><?=V::e($field['label'])?>
                <?php $type=$field['type']??'text';$required=($field['required']??true)?'required':'';?>
                <?php if($type==='file'):?>
                    <input class="form-control mb-2" type="file" name="action_files[<?=V::e($key)?>]" accept="<?=V::e(implode(',',$field['mimes']))?>" <?=$required?>>
                    <span class="small text-secondary">Toplam en fazla 2 MB.</span>
                <?php elseif(in_array($type,['select','multiselect'],true)):?>
                    <select class="form-select mb-2" name="values[<?=V::e($key)?>]<?=$type==='multiselect'?'[]':''?>" <?=$type==='multiselect'?'multiple':''?> <?=$required?>>
                        <?php if($type==='select'):?><option value="">Seçiniz</option><?php endif;?>
                        <?php foreach($field['options'] as $value=>$label):?><option value="<?=V::e((string)$value)?>"><?=V::e($label)?></option><?php endforeach;?>
                    </select>
                <?php elseif(in_array($type,['textarea','rows'],true)):?>
                    <textarea class="form-control mb-2" name="values[<?=V::e($key)?>]" rows="4" maxlength="<?=$type==='rows'?32768:16384?>" <?=$required?>></textarea>
                    <?php if($type==='rows'):?><span class="small text-secondary">JSON satır dizisi: <?=V::e(implode(', ',array_keys($field['fields'])))?></span><?php endif;?>
                <?php else:?>
                    <input class="form-control mb-2" name="values[<?=V::e($key)?>]" type="<?=V::e($type)?>" <?=$type==='number'?'step="any"':''?> <?=$required?>>
                <?php endif;?>
            </label><?php endif;?>
            <?php endforeach;?>
            <button class="btn btn-primary btn-sm">İşlemi kuyruğa al</button>
        </form>
    </details>
    <?php endforeach;?>
</section>
