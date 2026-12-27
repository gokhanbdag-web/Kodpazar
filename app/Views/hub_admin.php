<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V;
$appOptions=array_map(static fn($a)=>['id'=>$a['id'],'name'=>$a['name'].' (#'.$a['id'].')'],$apps);
$bindingOptions=array_map(static fn($b)=>['id'=>$b['id'],'name'=>'#'.$b['id'].' · uygulama '.$b['app_id'].' · firma '.$b['tenant_id'].' · '.$b['status']],$bindings);
$confirm=static fn()=>'<label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> İşlemi onaylıyorum.</label>';
?>
<section class="panel">
    <h2>Uygulama kaydı</h2>
    <form method="post"><?=V::csrf()?><input type="hidden" name="action" value="register">
        <?=V::field('app_key','Değişmez uygulama anahtarı')?><?=V::field('name','Uygulama adı')?><?=V::field('version','Sözleşme sürümü','text','1')?>
        <?=V::options('source_kind','Kaynak türü',[['id'=>'sector_erp','name'=>'Sektör ERP'],['id'=>'web_panel','name'=>'Web paneli'],['id'=>'external_erp','name'=>'Harici ERP']])?>
        <?=$confirm()?><button class="btn btn-primary">Uygulama kaydet (pasif)</button>
    </form>
</section>
<section class="panel mt-3">
    <h2>Sektör profili</h2>
    <form method="post"><?=V::csrf()?><input type="hidden" name="action" value="sector">
        <?=V::field('namespace','Sektör ad alanı')?><?=V::field('schema_version','Şema sürümü','text','1')?>
        <?=$confirm()?><button class="btn btn-primary">Sektör kaydet</button>
    </form>
</section>
<section class="panel mt-3">
    <h2>Kayıtlı uygulamalar</h2>
    <?php if(!$apps):?><p>Henüz uygulama kaydı yok.</p><?php endif;?>
    <?php foreach($apps as $app):?>
        <div class="border-bottom py-3">
            <h3><?=V::e($app['name'])?></h3><p><?=V::e($app['app_key'].' · '.$app['source_kind'].' · '.$app['status'].' · rev '.$app['revision'])?></p>
            <?php if($app['service_key']):?><p>Servis anahtar kimliği: <code><?=V::e($app['service_key']['key_id'])?></code> · UTC bitiş: <?=V::e($app['service_key']['expires_at'])?></p><?php endif;?>
            <?php if($app['status']!=='revoked'):?><form method="post"><?=V::csrf()?>
                <input type="hidden" name="action" value="status"><input type="hidden" name="app_id" value="<?=V::e($app['id'])?>"><input type="hidden" name="revision" value="<?=V::e($app['revision'])?>">
                <?=V::options('status','Uygulama durumu',[['id'=>'active','name'=>'Etkin'],['id'=>'disabled','name'=>'Pasif'],['id'=>'revoked','name'=>'Kalıcı iptal']],$app['status'])?>
                <?=$confirm()?><button class="btn btn-outline-primary">Durumu değiştir</button>
            </form><?php endif;?>
        </div>
    <?php endforeach;?>
</section>
<?php if($apps):?>
<section class="panel mt-3">
    <h2>Sektör yetkilendirme</h2>
    <?php if(!$sectors):?><p>Önce sektör profili kaydedin.</p><?php else:?>
    <form method="post"><?=V::csrf()?><input type="hidden" name="action" value="grant">
        <?=V::options('app_id','Uygulama',$appOptions)?><?=V::options('sector_id','Sektör',$sectors)?>
        <?=V::options('enabled','İzin',[['id'=>'1','name'=>'İzin ver'],['id'=>'0','name'=>'İzni kaldır']])?>
        <?=$confirm()?><button class="btn btn-primary">Sektör iznini kaydet</button>
    </form><?php endif;?>
</section>
<section class="panel mt-3">
    <h2>Servis anahtarı</h2>
    <form method="post"><?=V::csrf()?><input type="hidden" name="action" value="key">
        <?=V::options('app_id','Uygulama',$appOptions)?><?=V::field('public_key','Base64 Ed25519 açık anahtarı')?>
        <?=$confirm()?><button class="btn btn-outline-primary">Açık anahtarı kaydet / döndür</button>
    </form>
    <form method="post" class="mt-3"><?=V::csrf()?><input type="hidden" name="action" value="key-revoke">
        <?=V::options('app_id','Anahtarı iptal edilecek uygulama',$appOptions)?>
        <?=$confirm()?><button class="btn btn-outline-danger">Servis anahtarını iptal et</button>
    </form>
</section>
<?php if($boundConnections&&$bindings&&$sectors):?>
<section class="panel mt-3"><h2>Tek fiziksel stok kaynağı incelemesi</h2>
    <form method="post"><?=V::csrf()?><input type="hidden" name="action" value="source-review">
        <?=V::options('app_id','Kaynak uygulama',$appOptions)?><?=V::options('binding_id','Firma bağlantısı',$bindingOptions)?><?=V::options('sector_id','Sektör',$sectors)?><?=V::options('connection_id','Kaynak bağlantı',$boundConnections)?>
        <?=V::field('pool_ref','Doğrulanmış değişmez fiziksel havuz referansı')?>
        <?=$confirm()?><button class="btn btn-primary">Kaynak kimliğini inceleyip kaydet</button>
    </form>
    <form method="post" class="mt-3"><?=V::csrf()?><input type="hidden" name="action" value="source-recovery-review">
        <?=V::options('app_id','Kaynak uygulama',$appOptions)?><?=V::options('binding_id','Firma bağlantısı',$bindingOptions)?><?=V::options('sector_id','Sektör',$sectors)?><?=V::options('connection_id','Kaynak bağlantı',$boundConnections)?>
        <?=V::field('pool_ref','Kapalı fiziksel havuz referansı')?>
        <p>Tüm tahsislerin kesin hedef kapanışı bulunmalıdır. Kurtarma eski stok sürümlerini etkinleştirmez.</p>
        <?=$confirm()?><button class="btn btn-primary">Kaynak kurtarmasını incele</button>
    </form><p>Firma sahibi ayrıca bu kaynağı onaylar. İkinci kaynak veya sessiz havuz değişimi yapılamaz.</p>
</section>
<?php endif;?>
<?php if($targetApps&&$targetModules):?>
<section class="panel mt-3"><h2>Bağımsız kendi pazaryeri hedefi</h2>
    <form method="post"><?=V::csrf()?><input type="hidden" name="action" value="projection-target">
        <?=V::options('app_id','Doğrulanmış hedef uygulama',array_map(static fn($a)=>['id'=>$a['id'],'name'=>$a['name']],$targetApps))?>
        <?=V::options('module','Hedef modül',$targetModules)?>
        <?=$confirm()?><button class="btn btn-primary">Hedefi onayla</button>
    </form>
</section>
<?php endif;?>
<?php if($recoveryTargets):?>
<section class="panel mt-3"><h2>Hedef karantina ve yeniden yetkilendirme</h2>
    <p>Karantina eski anahtarları, kategori ve katalog teyitlerini iptal eder; tahsisler yalnız hedefin kesin kapanışı ile açılır. Yeni anahtar, yeni kapsam, yeni tarife ve yeni katalog teslimi gerekir.</p>
    <?php foreach($recoveryTargets as $t):?>
    <div class="border-bottom py-3"><p><?=V::e($t['name'].' · sürüm '.$t['revision'].' · '.($t['target_active']?'Etkin':($t['recovery']['state']??'Karantina')))?></p>
    <form method="post"><?=V::csrf()?><input type="hidden" name="action" value="projection-prepare-recovery"><input type="hidden" name="app_id" value="<?=V::e($t['id'])?>"><input type="hidden" name="revision" value="<?=V::e($t['revision'])?>">
        <?=$confirm()?><button class="btn btn-outline-danger">Karantinayı incele ve anahtarları iptal et</button>
    </form>
    <?php if(!$t['target_active']&&($t['recovery']['state']??null)==='prepared'&&$t['service_key']&&(int)$t['revision']>(int)$t['recovery']['barrier_revision']):?>
    <form method="post" class="mt-2"><?=V::csrf()?><input type="hidden" name="action" value="projection-recover"><input type="hidden" name="app_id" value="<?=V::e($t['id'])?>"><input type="hidden" name="revision" value="<?=V::e($t['revision'])?>">
        <?=$confirm()?><button class="btn btn-primary">Hedefi yeniden yetkilendir</button>
    </form><?php endif;?></div><?php endforeach;?>
</section><?php endif;?>
<?php if($targetOptions): $targetSelect=array_map(static fn($a)=>['id'=>$a['id'],'name'=>$a['name']],$targetOptions);?>
<section class="panel mt-3"><h2>Merkezi hedef kategori kapsamı</h2>
    <p><a class="btn btn-outline-primary" href="<?=V::e(V::url('hub-admin',['catalog'=>'1']))?>">Toplu kategori seçim ve profil sihirbazı</a></p>
    <form method="post"><?=V::csrf()?><input type="hidden" name="action" value="projection-category">
        <?=V::options('app_id','Hedef',$targetSelect)?><?=V::field('category_id','Merkezi kategori kimliği','number')?><?=V::options('enabled','Durum',[['id'=>'1','name'=>'Hedefe ekle'],['id'=>'0','name'=>'Hedeften kaldır']])?>
        <?=$confirm()?><button class="btn btn-primary">Kategori kapsamını kaydet</button>
    </form>
    <h3>Hedefe özel tarife sürümü</h3>
    <form method="post"><?=V::csrf()?><input type="hidden" name="action" value="projection-tariff">
        <?=V::options('app_id','Hedef',$targetSelect)?><?=V::field('category_id','Merkezi kategori kimliği','number')?>
        <?=V::field('expected_revision','Beklenen mevcut tarife sürümü (ilk kayıt 0)','number','0')?>
        <?=V::field('commission_bps','Komisyon (baz puan; 100 = %1)','number')?>
        <?=V::field('vat_bps','Komisyon KDV (baz puan)','number')?>
        <?=V::options('inherit','Alt kategoriye devir',[['id'=>'0','name'=>'Devretme'],['id'=>'1','name'=>'Açıkça devret']])?>
        <label>Geçerlilik başlangıcı UTC (boş = şimdi)<input type="text" class="form-control" name="effective" placeholder="YYYY-MM-DD HH:MM:SS"></label>
        <?=$confirm()?><button class="btn btn-primary">Yeni tarife sürümünü onayla</button>
    </form><p>Gerçek oran girilmeden fiyat/tarife projeksiyonu etkinleşmez. Onay geçmiş sürümleri değiştirmez.</p>
</section>
<?php endif;?>
<?php if($autoAllowed):?>
<section class="panel mt-3"><h2>Ücretsiz ERP otomatik bağlantı izni</h2>
    <form method="post"><?=V::csrf()?><input type="hidden" name="action" value="auto">
        <?=V::options('app_id','Uygulama',$appOptions)?><?=V::options('enabled','Otomatik firma izni',[['id'=>'1','name'=>'İzin ver'],['id'=>'0','name'=>'İzni kaldır']])?>
        <?=$confirm()?><button class="btn btn-primary">İzni kaydet</button>
    </form>
</section>
<?php endif;?>
<?php if($owners&&$sectors):?>
<section class="panel mt-3"><h2>Mevcut firma bağlantısı</h2>
    <form method="post"><?=V::csrf()?><input type="hidden" name="action" value="bind">
        <?=V::options('app_id','Uygulama',$appOptions)?><?=V::options('sector_id','Sektör',$sectors)?><?=V::options('owner_id','Firma sahibi',$owners)?>
        <?=V::field('external_id','Uygulamadaki işletme referansı')?><?=V::field('request_id','Tekil istek referansı','text',bin2hex(random_bytes(16)))?>
        <?=$confirm()?><button class="btn btn-primary">Firmayı bağla</button>
    </form>
</section>
<?php endif;?>
<?php if($bindings):?>
<section class="panel mt-3"><h2>Firma bağlantıları</h2>
    <?php foreach($bindings as $binding):?>
    <div class="border-bottom py-3">
        <p><?=V::e('#'.$binding['id'].' · '.$binding['external_tenant_id'].' · firma '.$binding['tenant_id'].' · '.$binding['status'])?></p>
        <?php if($binding['status']==='active'):?>
        <form method="post"><?=V::csrf()?><input type="hidden" name="action" value="suspend"><input type="hidden" name="app_id" value="<?=V::e($binding['app_id'])?>"><input type="hidden" name="binding_id" value="<?=V::e($binding['id'])?>"><input type="hidden" name="revision" value="<?=V::e($binding['revision'])?>">
            <?=$confirm()?><button class="btn btn-outline-danger">Firma bağlantısını askıya al</button>
        </form>
        <?php endif;?>
    </div>
    <?php endforeach;?>
</section>
<?php if($modules&&$sectors):?>
<section class="panel mt-3"><h2>Hub mağaza bağlantısı oluştur</h2>
    <form method="post"><?=V::csrf()?><input type="hidden" name="action" value="connection">
        <?=V::options('app_id','Uygulama',$appOptions)?><?=V::options('binding_id','Firma bağlantısı',$bindingOptions)?><?=V::options('sector_id','Sektör',$sectors)?><?=V::options('module','Yetkili modül',$modules)?><?=V::field('name','Bağlantı adı')?>
        <?=$confirm()?><button class="btn btn-primary">Bağlantıyı kaydet</button>
    </form><p>Gizli alanlar yalnız yetkilendirilmiş servis üzerinden kasaya aktarılır.</p>
</section>
<?php endif;?>
<?php endif;?>
<?php endif;?>
