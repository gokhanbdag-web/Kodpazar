<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="panel mt-4" data-staff-module-access><h2>Modül sayfası yetkileri</h2>
<p class="small text-secondary">Yalnız etkin modüllerin tanımlı operasyon sayfaları için izin verilir. Entegrasyon ayarları ve API bilgileri firma sahibine özeldir.</p>
<?php foreach($rows as $person):if($person['role']!=='staff')continue;$grants=$moduleAccess->grants((int)$user['tenant_id'],(int)$person['id']);?>
<details class="border rounded p-3 mb-2"><summary><?=V::e($person['email'])?></summary>
<?php foreach($staffModules as $module):$access=array_key_exists($module['id'],$grants)?((int)$grants[$module['id']]===1?'execute':'read'):'none';?>
<form method="post" class="mt-3"><?=V::csrf()?><input type="hidden" name="action" value="module-page-access"><input type="hidden" name="user_id" value="<?=V::e($person['id'])?>"><input type="hidden" name="module_id" value="<?=V::e($module['id'])?>"><?=V::options('access',$module['name'],[['id'=>'none','name'=>'Erişim yok'],['id'=>'read','name'=>'Görüntüle'],['id'=>'execute','name'=>'Görüntüle ve işlem yap']],$access)?><button class="btn btn-outline-primary btn-sm">Yetkiyi kaydet</button></form>
<?php endforeach;?></details><?php endforeach;?></section>
