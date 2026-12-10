<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="panel mt-4" data-connection-health>
<h2>Bağlantı işlem sağlığı</h2>
<p class="small text-secondary">Yalnız etkin bağlantıların yerel işlem kayıtları. 15 dakikadan eski çalışan işler ve inceleme bekleyen işler dikkat gerektirir. Bu ekran canlı sağlayıcı erişilebilirlik testi değildir. Ertelenmiş işler henüz çalışma zamanına ulaşmamıştır; tamamlanan sayısı geçmiş kayıtları kapsar.</p>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Bağlantı</th><th>Durum</th><th>Hazır</th><th>Ertelenmiş</th><th>Çalışıyor</th><th>Uzun süren</th><th>İnceleme</th><th>Tamamlanan</th><th>En eski hazır iş</th></tr></thead><tbody>
<?php foreach($connectionHealth as $row):?><tr><td><?=V::e($row['name'])?></td><td><?=V::e($row['attention']?'İnceleyin':'Kayıtlı uyarı yok')?></td><?php foreach(['ready','deferred','running','stale','review_count','completed'] as $key):?><td><?=V::e($row[$key])?></td><?php endforeach;?><td><?=V::e($row['oldest_ready']??'—')?></td></tr><?php endforeach;?>
</tbody></table></div></section>
