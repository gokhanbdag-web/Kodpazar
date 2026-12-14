<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Domain\FinancialReports as F; ?>
<section class="panel mb-4">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h2 class="mb-0">Finansal performans</h2>
        <?php if(\KodPazar\Core\Permissions::allows($user,'reports')):?>
        <div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-secondary btn-sm" href="<?=V::e(V::url('reports',(isset($period)?$period->query():['days'=>$days])+['export'=>'csv']))?>">CSV indir</a><a class="btn btn-outline-primary btn-sm" href="<?=V::e(V::url('reports',(isset($period)?$period->query():['days'=>$days])+['export'=>'xlsx']))?>">Excel indir</a><button class="btn btn-outline-secondary btn-sm" type="button" data-print-report>Yazdır</button><a class="btn btn-outline-primary btn-sm" data-report-pdf href="<?=V::e(V::url('reports',(isset($period)?$period->query():['days'=>$days])+['export'=>'pdf']))?>">PDF indir</a></div>
        <?php if(($route??'')==='reports'):?><div class="d-flex flex-wrap gap-2 mt-2"><a data-report-detail-csv class="btn btn-outline-secondary btn-sm" href="<?=V::e(V::url('reports',$period->query()+['export'=>'csv','detail'=>'1']))?>">Gelişmiş CSV</a><a data-report-detail-xlsx class="btn btn-outline-primary btn-sm" href="<?=V::e(V::url('reports',$period->query()+['export'=>'xlsx','detail'=>'1']))?>">Gelişmiş Excel</a></div><?php endif;?>
        <?php endif;?>
    </div>
    <p class="text-secondary small">Ödeme tarihi bazında, maliyet ve vergi kaydı bulunan siparişler. İadeler kayıt tarihine göre düşülür. Katkı tutarı muhasebe net kârı değildir.</p>
    <div class="row g-3">
        <?php foreach(['gross'=>'KDV dahil satış','vat'=>'Satış KDV','cost'=>'Ürün maliyeti','commission'=>'Komisyon','shipping'=>'Kargo maliyeti','other'=>'Diğer maliyet','refund'=>'İadeler','return_vat'=>'İade KDV düzeltmesi','recovered_cost'=>'Stoğa dönen maliyet','contribution'=>'Tahmini katkı'] as $key=>$label):?>
        <div class="col-6 col-xl-3"><div class="workspace-financial-metric border rounded p-3 h-100">
            <div class="text-secondary small"><?=V::e($label)?></div>
            <strong><?=F::formatNumber($finance[$key],2,',','.')?> TL</strong>
        </div></div>
        <?php endforeach;?>
    </div>
    <?php if($finance['excluded']):?><p class="alert alert-warning mt-3 mb-0"><?=V::e($finance['excluded'])?> sipariş eksik maliyet/vergi kayıtları nedeniyle hesaplamaya alınmadı.</p><?php endif;?>
</section>
