<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Http\PlatformPresentation as P;?>
<?=\KodPazar\Http\WorkspacePresentation::intro('settings','Platform yönetimi','Sistem durumu','Çalışma ortamının durumunu ve temel bileşenlerini inceleyin. Firma verileri veya gizli yapılandırma gösterilmez.',P::links($menu,['audit','package-mode']))?>
<div class="row g-3 mb-4" data-platform-health>
<?php foreach(['Core sürümü'=>$health['core_version'],'PHP'=>$health['php'],'Veritabanı'=>$health['database'],'Bekleyen migration'=>$health['pending'],'Depolama'=>$health['storage_writable']?'Yazılabilir':'Yazılamıyor','Boş disk (GB)'=>$health['free_bytes']===null?'Bilinmiyor':number_format($health['free_bytes']/1073741824,2,',','.')] as $label=>$value):?>
<div class="col-12 col-sm-6 col-xl-4"><?=P::metric($label,$value,'settings')?></div>
<?php endforeach;?></div>
<section class="panel"><h2>PHP bileşenleri</h2><?php foreach($health['extensions'] as $extension):?><div class="d-flex flex-wrap justify-content-between gap-2 border-bottom py-3"><span><?=V::e($extension['name'])?></span><?=P::status($extension['loaded']?'active':'failed',$extension['loaded']?'Yüklü':'Yüklü değil')?></div><?php endforeach;?></section>
<p class="small text-secondary mt-3">Anlık salt okunur durum. Sunucu bakım veya sürüm yükseltme işlemi başlatmaz.</p>
