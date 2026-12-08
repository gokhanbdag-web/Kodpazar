<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Core\StaffResourceScope;?>
<section class="panel mt-4"><h2>Personel kaynak yetkileri</h2>
<p class="text-secondary">Depo kapsamı stok ekranlarına, mağaza kapsamı ayrıca yetkilendirilmiş pazaryeri modül sayfalarına erişim verir. Kapsamlı olmayan ortak ekranlar kapatılır. Boş seçim hiçbir kaynağa erişim vermez.</p>
<?php foreach($rows as $r):if($r['role']!=='staff')continue;$saved=$resourceScope->read((int)$user['tenant_id'],(int)$r['id']);?>
<details class="border rounded p-3 mb-2"><summary><?=V::e($r['email'])?></summary>
<form method="post" class="mt-3"><?=V::csrf()?><input type="hidden" name="action" value="resource-scope"><input type="hidden" name="user_id" value="<?=V::e($r['id'])?>">
<?=V::options('scope_mode','Erişim kapsamı',[['id'=>'all','name'=>'Rolün izin verdiği tüm kaynaklar'],['id'=>'warehouse','name'=>'Seçili depolar'],['id'=>'store','name'=>'Seçili mağazalar']],$saved['mode']??'all')?>
<?php foreach(['warehouses'=>'Depolar','stores'=>'Mağazalar'] as $kind=>$label):?><fieldset class="mb-3"><legend class="h6"><?=V::e($label)?></legend>
<?php foreach($resourceChoices[$kind] as $choice):?><label class="form-check"><input class="form-check-input" type="checkbox" name="<?=$kind==='warehouses'?'warehouse_ids':'store_ids'?>[]" value="<?=V::e($choice['id'])?>" <?=($saved['mode']??'')===($kind==='warehouses'?'warehouse':'store')&&in_array((int)$choice['id'],$saved['ids'],true)?'checked':''?>> <span class="form-check-label"><?=V::e($choice['name'])?></span></label><?php endforeach;?></fieldset><?php endforeach;?>
<fieldset class="mb-3"><legend class="h6">İzin verilen depo işlemleri</legend><?php foreach(StaffResourceScope::OPERATIONS as $op=>$label):?><label class="form-check"><input class="form-check-input" type="checkbox" name="stock_operations[]" value="<?=V::e($op)?>" <?=in_array($op,$saved['operations']??[],true)?'checked':''?>> <span class="form-check-label"><?=V::e($label)?></span></label><?php endforeach;?></fieldset>
<button class="btn btn-primary">Kaynak yetkilerini kaydet</button></form></details><?php endforeach;?></section>
