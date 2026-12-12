<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<?=\KodPazar\Http\WorkspacePresentation::intro('box','Katalog yönetimi',$title,'Ortak katalog salt okunurdur. Yalnız platform tarafından tanımlanmış etkin kayıtlar görüntülenir.')?>
<section class="panel workspace-list" data-workspace-list data-central-catalog-browse>
<?php if($selected):?><a class="btn btn-outline-secondary btn-sm mb-3" href="<?=V::e(V::url('attributes'))?>">Niteliklere dön</a><h2><?=V::e($selected['name'])?> — değerler</h2><?php else:?><h2><?=V::e($title)?></h2><?php endif;?>
<form method="get" action="/panel/" class="mb-3"><input type="hidden" name="r" value="<?=V::e($route)?>"><?php if($selected):?><input type="hidden" name="attribute_id" value="<?=V::e($selected['id'])?>"><?php endif;?><?=V::field('q','Kayıt adı','text',$query,false)?><button class="btn btn-primary">Ara</button></form>
<?php if(!$rows):?><div class="empty-state">Etkin kayıt bulunamadı.</div><?php endif;?>
<?php foreach($rows as $row):?><div class="border-bottom py-3" data-readonly-catalog>
<?php if($route==='attributes'&&!$selected):?><a href="<?=V::e(V::url('attributes',['attribute_id'=>$row['id']]))?>"><?=V::e($row['name'])?></a><?php elseif($route==='brands'||($route==='categories'&&!empty($row['selectable']))):?><a href="<?=V::e(V::url('products',[($route==='brands'?'global_brand_filter':'global_category_filter')=>'#'.$row['id']]))?>"><?=V::e($row['name'])?></a><?php else:?><?=V::e($row['name'])?><?php endif;?>
<div class="small text-secondary">#<?=V::e($row['id'])?><?php if($route==='categories'):?> · <?=V::e($row['parent_name']??'Ana kategori')?> · <?=$row['selectable']?'Son kategori':'Üst kategori'?><?php elseif(isset($row['data_type'])):?> · <?=$row['data_type']==='enum'?'Tanımlı değer':'Metin'?><?php endif;?></div></div><?php endforeach;?>
<?php if($next!==null):?><a class="btn btn-outline-primary mt-3" href="<?=V::e(V::url($route,['q'=>$query,'after'=>$next,'attribute_id'=>$selected['id']??0]))?>">Sonraki sayfa</a><?php endif;?>
</section>
