<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<?php $scheduled=array_values(array_intersect(\KodPazar\Modules\Schedules::OPERATIONS,$manifest['capabilities']));if($scheduled&&$connections):?>
<section class="panel mt-4"><h2>Zamanlanmış sorgular</h2><p class="small text-secondary">İşlerin çalışması için sunucuda CLI worker düzenli çalıştırılmalıdır. Pasif bağlantı ve yetkisiz modül için yeni iş oluşmaz.</p>
<form method="post"><?=V::csrf()?><input type="hidden" name="action" value="schedule"><?=V::options('connection_id','Bağlantı',$connections)?><?=V::options('operation','İşlem',array_map(fn($op)=>['id'=>$op,'name'=>$op],$scheduled))?><?=V::field('interval','Aralık (dakika)','number',60)?>
<label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="enabled" value="1" checked> Etkin</label><button class="btn btn-primary">Zamanlamayı kaydet</button></form>
<?php foreach($schedules as $s):?><div class="border-top mt-3 pt-3"><strong><?=V::e($s['account'].' · '.$s['operation'])?></strong><div class="small text-secondary"><?=V::e($s['interval_minutes'].' dakika · '.($s['enabled']?'Etkin':'Pasif').' · '.$s['next_run'])?></div></div><?php endforeach;?>
</section><?php endif;?>
