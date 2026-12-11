<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V;?>
<?php if(($user['role']??'')==='owner'&&!empty($providerForms)):?>
<section class="panel mt-4"><h2>Entegrasyona özel ürün alanları</h2><p class="small text-secondary">Bu değerler yalnızca seçilen mağazada kullanılır. Kaydetmek merkezi kataloğu veya uzak ilanı değiştirmez.</p>
<?php foreach($providerForms as $provider):?>
<details class="border rounded p-3 mb-3"><summary><?=V::e($provider['connection']['name'].' · '.$provider['connection']['module_name'])?></summary>
<?php if(isset($provider['error'])):?><p class="alert alert-warning mt-3"><?=V::e($provider['error'])?></p></details><?php continue;endif;?>
<?php $scopes=[];if($provider['product_fields'])$scopes[]=[0,'Ürün',$provider['product_fields'],$provider['values']['product']??[]];if($provider['variant_fields'])foreach($variants as $variant)$scopes[]=[(int)$variant['id'],$variant['sku'],$provider['variant_fields'],$provider['values']['variants'][$variant['id']]??[]];?>
<?php foreach($scopes as [$variantId,$label,$fields,$values]):?>
<form method="post" class="border-top pt-3 mt-3"><?=V::csrf()?><input type="hidden" name="action" value="provider-fields"><input type="hidden" name="id" value="<?=V::e($product['id'])?>"><input type="hidden" name="connection_id" value="<?=V::e($provider['connection']['id'])?>"><input type="hidden" name="schema_hash" value="<?=V::e($provider['schema_hash']??'')?>"><input type="hidden" name="variant_id" value="<?=V::e($variantId)?>"><h3 class="h6"><?=V::e($label)?></h3>
<?php foreach($fields as $key=>$field):$type=$field['type']??'text';$value=$values[$key]??'';$name='provider_values['.$key.']';?>
<label class="d-block mb-2"><?=V::e($field['label'])?>
<?php if(in_array($type,['select','multiselect'],true)):?>
<select class="form-select" name="<?=V::e($name.($type==='multiselect'?'[]':''))?>" <?=$type==='multiselect'?'multiple':''?> <?=($field['required']??true)?'required':''?>>
<?php if($type==='select'):?><option value="">Seçiniz</option><?php endif;?>
<?php foreach($field['options'] as $option=>$caption):?><option value="<?=V::e((string)$option)?>" <?=in_array((string)$option,(array)$value,true)?'selected':''?>><?=V::e($caption)?></option><?php endforeach;?></select>
<?php elseif($type==='textarea'):?><textarea class="form-control" name="<?=V::e($name)?>" <?=($field['required']??true)?'required':''?>><?=V::e($value)?></textarea>
<?php else:?><input class="form-control" type="<?=V::e($type)?>" name="<?=V::e($name)?>" value="<?=V::e($value)?>" <?=$type==='number'?'step="any"':''?> <?=($field['required']??true)?'required':''?>>
<?php endif;?></label><?php endforeach;?><button class="btn btn-outline-primary">Kaydet</button></form>
<?php endforeach;?></details><?php endforeach;?></section><?php endif;?>
