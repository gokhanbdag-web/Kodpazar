<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Domain\SaasMetrics; ?>
<section class="panel mb-4">
    <?php if($subscription['plan_id']===null):?><p>Henüz abonelik tanımlanmamış.</p><?php else:?>
        <h2><?=V::e($subscription['plan'])?></h2>
        <p>Durum: <?=V::e($subscription['status'])?><?php if(!(int)$subscription['plan_active']):?> · Paket pasif<?php endif;?></p>
        <p>Bitiş: <?=V::e($subscription['ends_at']??'Belirsiz')?></p>
    <?php endif;?>
</section>
<section class="panel" data-subscription-usage>
    <h2>Paket kullanımım</h2>
    <div class="row g-3">
    <?php foreach(SaasMetrics::resources($subscription) as $r):?>
        <div class="col-6 col-lg-4"><div class="border rounded p-3">
            <div class="text-secondary small"><?=V::e($r['label'])?></div>
            <strong><?=V::e($r['used'])?> / <?=V::e($subscription['plan_id']===null?'—':($r['limit']??'Sınırsız'))?></strong>
            <?php if($r['over']):?><div class="text-danger small">Limit aşıldı</div><?php elseif($r['full']):?><div class="text-warning-emphasis small">Limit doldu</div><?php endif;?>
        </div></div>
    <?php endforeach;?>
    </div>
</section>
