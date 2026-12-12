<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; if(!empty($centralLocked)):?>
<?php if(!empty($newGlobalVariant)):?><?php foreach($globalCatalog['attributes']??[] as $axis):if(!$axis['variation']||$axis['data_type']!=='enum')continue;?><?=V::options('global_variant_values['.$axis['id'].']',$axis['name'],$axis['values'],null,true)?><?php endforeach;?><?php endif;return;endif;?>
<div class="row g-2">
<?php foreach($attributeDefinitions as $definition):if(!$definition['variation'])continue;?>
<div class="col-md-6"><?=V::options('attribute_values['.$definition['id'].']',$definition['name'],$definition['values'],$selection[$definition['id']]??null,true)?></div>
<?php endforeach;?>
</div>
