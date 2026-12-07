<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<div class="row g-2">
<?php foreach($attributeDefinitions as $definition):if(!$definition['variation'])continue;?>
<div class="col-md-6"><?=V::options('attribute_values['.$definition['id'].']',$definition['name'],$definition['values'],$selection[$definition['id']]??null,true)?></div>
<?php endforeach;?>
</div>
