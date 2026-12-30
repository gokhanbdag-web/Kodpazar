<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V;?>
<div class="site-components" data-site-components>
<?php foreach($page['layout']??[] as $row):$columnClass='col-md-'.(int)(12/count($row['columns']));?><div class="row g-4 mb-4" data-site-component-row>
<?php foreach($row['columns'] as $column):?><div class="col-12 <?=V::e($columnClass)?>" data-site-component-column>
<?php foreach($column['blocks'] as $block):$type=$block['type'];if($type==='plans'&&!$site['paid'])continue;$url=$block['url']??'';
if($url!==''){try{$url=\KodPazar\Domain\PublicSiteInput::url($url,\KodPazar\Core\Config::read()??[]);}catch(\KodPazar\Core\HttpError $e){$url='';}}
$safeBody=\KodPazar\Domain\DescriptionMarkup::sanitize($block['body']??'');$imageId=(int)($block['image_id']??0);?>
<section class="site-component site-component-<?=V::e($type)?> mb-3" data-site-component="<?=V::e($type)?>">
<?php if($type==='faq'):?><details class="border rounded-3 p-3"><summary class="fw-semibold"><?=V::e($block['title'])?></summary><div class="site-component-copy mt-3"><?=$safeBody?></div></details>
<?php elseif($type==='button'):?><?php if($url!==''):?><a class="btn btn-primary" href="<?=V::e($url)?>" <?=!empty($block['new_tab'])?'target="_blank" rel="noopener noreferrer"':''?>><?=V::e($block['label'])?><?php if(!empty($block['new_tab'])):?><span class="visually-hidden"> (yeni sekmede)</span><?php endif;?></a><?php endif;?>
<?php elseif($type==='plans'):?><?php require __DIR__.'/site_component_plans.php';?>
<?php elseif($type==='integrations'):?><?php require __DIR__.'/site_component_integrations.php';?>
<?php else:?>
<?php if(($block['title']??'')!==''):?><h2><?=V::e($block['title'])?></h2><?php endif;?>
<?php if($imageId):?><img class="img-fluid rounded-3 mb-3" src="<?=V::e(!empty($preview)?V::url('site-manage',['media'=>$imageId]):V::url('site-media',['kind'=>'content','id'=>$imageId]))?>" alt="<?=V::e($block['alt']??'')?>" loading="lazy"><?php endif;?>
<div class="site-component-copy"><?=$safeBody?></div>
<?php if($url!==''&&($block['label']??'')!==''):?><a class="btn btn-outline-primary mt-2" href="<?=V::e($url)?>" <?=!empty($block['new_tab'])?'target="_blank" rel="noopener noreferrer"':''?>><?=V::e($block['label'])?><?php if(!empty($block['new_tab'])):?><span class="visually-hidden"> (yeni sekmede)</span><?php endif;?></a><?php endif;?>
<?php endif;?></section>
<?php endforeach;?></div><?php endforeach;?></div><?php endforeach;?>
</div>
