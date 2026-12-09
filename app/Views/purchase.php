<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V;?>
<p class="text-secondary">Paketinizi ve ödeme dönemini seçin. Firma, müşteri hesabı veya abonelik yalnız ödeme doğrulandıktan ve hesabınız etkinleştirildikten sonra oluşturulur.</p>
<ol class="site-steps list-unstyled d-flex flex-wrap gap-2 mb-4" aria-label="Satın alma adımları"><li aria-current="step">1. Paket</li><li>2. Ödeme</li><li>3. Etkinleştirme</li></ol>
<?php if(!$ready):?><p class="alert alert-warning">Ödeme ve e-posta hizmetleri henüz yapılandırılmadı.</p>
<?php elseif(!$plans):?><p class="empty-state">Şu anda satışa açık paket bulunmuyor.</p>
<?php else:?>
<form method="post" data-purchase-form><?=V::csrf()?>
<div class="mb-3"><label class="form-label" for="plan_id">Paket</label><select class="form-select" id="plan_id" name="plan_id" required data-purchase-plan>
<?php foreach($plans as $plan):?><option value="<?=V::e($plan['id'])?>" data-monthly="<?=V::e($plan['monthly_price'])?>" data-annual="<?=V::e($plan['annual_price']??'')?>" <?=(int)$plan['id']===$selected?'selected':''?>><?=V::e($plan['name'])?> · <?php if((float)$plan['monthly_price']>0):?><?=V::e($plan['monthly_price'])?> TL/ay <?php endif;?><?php if((float)$plan['annual_price']>0):?><?=V::e($plan['annual_price'])?> TL/yıl<?php endif;?></option><?php endforeach;?>
</select></div>
<?=V::options('months','Dönem',[['id'=>1,'name'=>'Aylık'],['id'=>12,'name'=>'Yıllık (tanımlıysa)']],$months)?>
<div class="panel mb-3" aria-live="polite"><span class="small text-secondary">Güncel paket tutarı</span><div class="fs-4 fw-bold" data-purchase-price>Seçilen dönemin fiyatı sunucuda doğrulanır.</div><p class="small text-secondary mb-0">Kesin tutar satın alma kaydı oluşturulduğunda sabitlenir.</p></div>
<?=V::field('company','Firma adı','text','',true,null,'organization')?><?=V::field('email','E-posta','email','',true,null,'email')?><button class="btn btn-primary w-100" data-purchase-submit>Satın alma oluştur</button>
</form><?php endif;?>
<div class="d-flex flex-wrap gap-2 mt-3"><a class="btn btn-link" href="<?=V::e(V::url('purchase-activate'))?>">Ödenmiş paketi etkinleştir</a><a class="btn btn-link" href="<?=V::e(V::url('plans-public'))?>">Paketler</a></div>
