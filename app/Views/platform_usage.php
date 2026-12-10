<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Domain\SaasMetrics; ?>
<section class="panel workspace-list">
    <h2>Firma bazlı paket kullanımı</h2>
    <p class="small text-secondary">50 firma / sayfa. Mevcut kayıtlar gösterilir; limit azaltıldığında kayıtlar silinmez. Tanımsız paket, sınırsız paket anlamına gelmez.</p>
    <div class="table-responsive"><table class="table" data-saas-usage><thead><tr><th>Firma</th><th>Paket / durum</th><?php foreach(SaasMetrics::LABELS as $label):?><th><?=V::e($label)?></th><?php endforeach;?></tr></thead><tbody>
    <?php foreach($firms as $firm):?><tr>
        <td><?=V::e($firm['name'])?><?php if(!(int)$firm['active']):?> <span class="badge text-bg-secondary">Pasif</span><?php endif;?></td>
        <td><?=V::e($firm['plan']??'Paket yok')?> / <?=V::e($firm['status']??'—')?><?php if($firm['plan_id']!==null&&!(int)$firm['plan_active']):?> · Paket pasif<?php endif;?></td>
        <?php foreach(SaasMetrics::resources($firm) as $r):?><td class="text-nowrap"><?=V::e($r['used'])?> / <?=V::e($firm['plan_id']===null?'—':($r['limit']??'Sınırsız'))?><?php if($r['over']):?> <span class="badge text-bg-danger">Aşıldı</span><?php elseif($r['full']):?> <span class="badge text-bg-warning">Dolu</span><?php endif;?></td><?php endforeach;?>
    </tr><?php endforeach;?></tbody></table></div>
    <?php if(!$firms):?><div class="empty-state">Firma bulunamadı.</div><?php endif;?>
    <div class="d-flex gap-2"><?php if(!empty($_GET['after'])):?><a class="btn btn-outline-secondary" href="<?=V::e(V::url('platform'))?>">İlk sayfa</a><?php endif;?>
    <?php if(count($firms)===50):?><a class="btn btn-outline-primary" href="<?=V::e(V::url('platform',['after'=>$firms[49]['id']]))?>">Sonraki firmalar</a><?php endif;?></div>
</section>
