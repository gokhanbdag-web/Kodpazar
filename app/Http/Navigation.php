<?php
declare(strict_types=1);
namespace KodPazar\Http;
final class Navigation {
    public static function build(array $user,bool $saas,array $modules=[],bool $packages=true): array {
        if($user['role']==='platform_admin'){ $menu=$saas?['Platform'=>['platform'=>'Genel bakış','firms'=>'Firmalar','registrations'=>'Firma başvuruları','plans'=>'Abonelik paketleri','subscriptions'=>'Abonelikler','billing'=>'Abonelik ödemeleri','support'=>'Destek talepleri','announcements'=>'Duyurular','packages'=>'Modül yönetimi','package-upload'=>'Modül yükle','audit'=>'İşlem kayıtları','profile'=>'Profilim','package-mode'=>'Paket yönetimi modu','platform-health'=>'Sistem durumu','admin-login-settings'=>'Yönetici giriş güvenliği','site-manage'=>'Web sitesi yönetimi','global-catalog'=>'Merkezi katalog','global-catalog-requests'=>'Katalog talepleri','hub-admin'=>'Universal Hub yönetimi']]:[];if(!$packages&&$saas)foreach(['plans','subscriptions','billing'] as $route)unset($menu['Platform'][$route]);if($packages&&$saas){unset($menu['Platform']['registrations']);$menu['Platform']['purchases']='Paket satın almaları';$menu['Platform']['saas-finance']='Finans ve gelir analizleri';}return $menu;}
        $menu=['Genel'=>['dashboard'=>'Genel bakış','notifications'=>'Bildirimler'],'Katalog'=>['products'=>'Ürünler','categories'=>'Kategoriler','brands'=>'Markalar','attributes'=>'Ürün nitelikleri'],'Operasyon'=>['orders'=>'Siparişler','customers'=>'Müşteri ve adres defteri','returns'=>'İade talepleri','warehouses'=>'Depolar','inventory'=>'Stok hareketleri'],'Analiz'=>['reports'=>'Raporlar'],'Hesap'=>['profile'=>'Profilim']];
        if($user['role']==='owner'){$menu['Analiz']['finance']='Finans ve hakediş';$menu['Yönetim']=['staff'=>'Personel','company'=>'Firma bilgileri','api-keys'=>'API erişimi','audit'=>'İşlem kayıtları','system-health'=>'Sistem durumu','privacy'=>'Kişisel veri işlemleri','modules'=>'Entegrasyon yönetimi','hub-management'=>'Universal Hub bağlantıları'];if(!$saas){$menu['Katalog']['global-catalog']='Merkezi katalog';$menu['Yönetim']['hub-admin']='Universal Hub yönetimi';$menu['Yönetim']['packages']='Modül yönetimi';$menu['Yönetim']['package-upload']='Modül yükle';}if($saas)$menu['Hesabım']=['subscription'=>'Aboneliğim','billing'=>'Abonelik ödemeleri','support'=>'Destek merkezi','announcements'=>'Duyurular'];}
        if($saas&&$user['role']==='owner')$menu['Katalog']['global-catalog-requests']='Katalog talepleri';
        if($saas&&!$packages&&isset($menu['Hesabım']))unset($menu['Hesabım']['subscription'],$menu['Hesabım']['billing']);
        if(in_array($user['role'],['owner','staff'],true))foreach($modules as $m){$group=['marketplace'=>'Pazaryerleri','invoice'=>'E-Fatura','shipping'=>'Kargo'][$m['type']]??'Entegrasyonlar';if($user['role']==='owner')$menu[$group]['integration:'.$m['id']]=$m['name'];foreach(json_decode($m['manifest']??'{}',true)['pages']??[] as $page)$menu[$group]['module-page:'.$m['id'].':'.$page['id']]=$m['name'].' / '.$page['label'];}
        if($user['role']==='staff'){
            foreach($menu as $group=>$links){
                $menu[$group]=array_filter($links,static fn($route)=>\KodPazar\Core\Permissions::allows($user,$route),ARRAY_FILTER_USE_KEY);
                if(!$menu[$group])unset($menu[$group]);
            }
        }
        return $menu;
    }
}
