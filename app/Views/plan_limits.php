<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<form method="post" class="border-top pt-3 mb-3"><?=V::csrf()?><input type="hidden" name="action" value="limits"><input type="hidden" name="plan_id" value="<?=V::e($r['id'])?>">
<div class="row g-2"><?php foreach(\KodPazar\Core\PlanLimits::LABELS as $key=>$label):$value='';foreach($limits as $limit)if((int)$limit['plan_id']===(int)$r['id']&&$limit['resource']===$key)$value=$limit['maximum'];?>
<div class="col-md-6"><?=V::field('limits['.$key.']',$label.' limiti (boş: sınırsız)','number',$value,false)?></div><?php endforeach;?></div>
<button class="btn btn-outline-primary btn-sm">Kaynak limitlerini kaydet</button></form>
