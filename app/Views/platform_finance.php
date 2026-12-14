<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Domain\FinancialReports as F; use KodPazar\Domain\SaasMetrics; ?>
<section class="panel mb-4"><h2>SaaS finans ve gelir analizleri</h2><p>Ödenmiş sözleşme dönemleri, gerçek tahsilat, MRR, ARR, müşteri kaybı ve yenileme oranlarını inceleyin.</p><a class="btn btn-primary" href="<?=V::e(V::url('saas-finance'))?>">Finans raporlarını aç</a></section>
<section class="panel mb-4">
    <h2>Aktif paketlerin aylık liste fiyatı toplamı</h2>
    <?=\KodPazar\Http\PlatformPresentation::metric('Aylık liste fiyatı toplamı',F::formatNumber($overview['list_price_monthly'],2,',','.').' TL','chart',false)?>
    <p class="small text-secondary mb-0">Güncel liste fiyatları üzerinden hesaplanır. Denemeler hariçtir; yıllık indirim, kupon, manuel abonelik ve gerçek tahsilat farklarını içermez. MRR veya ARR değildir.</p>
</section>
