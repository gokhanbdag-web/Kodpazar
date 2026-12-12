<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Core\Permissions; if(!empty($centralLocked))return; ?>
<section class="panel mb-4">
    <h2>Ürün nitelikleri</h2>
    <?php $definitions=array_values(array_filter($attributeDefinitions,fn($a)=>!$a['variation'])); ?>
    <?php if(!$definitions):?><p class="text-secondary">Bu kategoriye uygun ürün niteliği yok. <a href="<?=V::e(V::url('attributes'))?>">Nitelikleri yönet</a>.</p><?php elseif(!Permissions::allows($user,'product',true)):?>
        <dl class="row mb-0"><?php foreach($definitions as $definition):$names=array_column($definition['values'],'name','id');?>
        <dt class="col-sm-5"><?=V::e($definition['name'])?></dt><dd class="col-sm-7"><?=V::e($names[$productSelection[$definition['id']]??0]??'—')?></dd><?php endforeach;?></dl>
    <?php else:?>
        <form method="post"><?=V::csrf()?><input type="hidden" name="id" value="<?=V::e($product['id'])?>"><input type="hidden" name="action" value="attribute-save">
        <div class="row g-2"><?php foreach($definitions as $definition):?><div class="col-md-6"><?=V::options('attribute_values['.$definition['id'].']',$definition['name'],$definition['values'],$productSelection[$definition['id']]??null,true)?></div><?php endforeach;?></div>
        <?php if(Permissions::allows($user,'product',true)):?><button class="btn btn-primary">Nitelikleri kaydet</button><?php endif;?></form>
    <?php endif;?>
</section>
