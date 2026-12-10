<?php
declare(strict_types=1);
namespace KodPazar\Http;

/** Presentation only: Navigation remains the authority for visible links. */
final class MenuPresentation
{
    private const ICONS=[
        'grid'=>'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'box'=>'<path d="m3 7 9-4 9 4v10l-9 4-9-4V7Z M3 7l9 4 9-4 M12 11v10"/>',
        'cart'=>'<path d="M3 4h2l2 12h13l2-9H6"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/>',
        'chart'=>'<path d="M3 3v18h18 M7 16l5-5 4 3 5-8"/>',
        'user'=>'<circle cx="12" cy="8" r="3"/><path d="M5 21v-3a7 7 0 0 1 14 0v3"/>',
        'settings'=>'<circle cx="12" cy="12" r="3"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3M5 5l2 2m10 10 2 2M5 19l2-2M17 7l2-2"/>',
        'truck'=>'<path d="M3 5h11v13H3zM14 9h4l3 4v5h-7"/><circle cx="7" cy="18" r="2"/><circle cx="18" cy="18" r="2"/>',
        'store'=>'<path d="M3 10l2-6h14l2 6M4 10v11h16V10M9 21v-7h6v7M3 10h18"/>',
        'file'=>'<path d="M6 3h8l4 4v14H6z M14 3v5h4M9 12h6M9 16h6"/>',
        'plug'=>'<path d="M8 3v6m8-6v6M6 9h12v2a6 6 0 0 1-6 6v4"/>',
        'chevron'=>'<path d="m9 6 6 6-6 6"/>',
        'bell'=>'<path d="M5 17h14l-2-3V9a5 5 0 0 0-10 0v5zm5 3h4"/>',
        'external'=>'<path d="M13 5h6v6m0-6-9 9 M19 13v6H5V5h6"/>',
        'menu'=>'<path d="M4 6h16M4 12h16M4 18h16"/>',
        'shield'=>'<path d="m12 3 8 3v6c0 5-4 8-8 9-4-1-8-4-8-9V6z M9 12l2 2 4-4"/>',
        'list'=>'<path d="M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01"/>',
        'warehouse'=>'<path d="m3 9 9-6 9 6v12H3zM7 21V12h10v9M7 16h10"/>',
    ];

    public static function icon(string $name): string
    {
        return '<span class="kp-icon" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" focusable="false">'.(self::ICONS[$name]??self::ICONS['list']).'</svg></span>';
    }

    /** Regroup only existing authorized platform links; never introduce routes here. */
    public static function platformGroups(array $menu): array
    {
        if(!isset($menu['Platform']))return $menu;
        $links=$menu['Platform'];$out=[];
        foreach([
            'Platform'=>['platform','firms','registrations'],
            'Abonelik ve finans'=>['plans','subscriptions','billing','purchases','saas-finance'],
            'Modüller'=>['packages','package-upload'],
            'İletişim ve içerik'=>['support','announcements','site-manage'],
            'Güvenlik ve sistem'=>['audit','admin-login-settings','package-mode','platform-health','profile'],
        ] as $group=>$routes){
            foreach($routes as $route)if(isset($links[$route])){$out[$group][$route]=$links[$route];unset($links[$route]);}
        }
        if($links)$out['Platform']=($out['Platform']??[])+$links;
        return $out;
    }

    public static function groupIcon(string $group): string
    {
        return ['Genel'=>'grid','Platform'=>'grid','Abonelik ve finans'=>'chart','Modüller'=>'plug','İletişim ve içerik'=>'bell','Güvenlik ve sistem'=>'shield','Katalog'=>'box','Operasyon'=>'cart','Analiz'=>'chart','Hesap'=>'user','Hesabım'=>'user','Yönetim'=>'settings','Pazaryerleri'=>'store','E-Fatura'=>'file','Kargo'=>'truck','Entegrasyonlar'=>'plug'][$group]??'list';
    }

    public static function groupLabel(string $group): string
    {
        return ['Pazaryerleri'=>'Pazaryeri entegrasyonları','Kargo'=>'Kargo entegrasyonları','E-Fatura'=>'E-Fatura entegrasyonları'][$group]??$group;
    }

    public static function linkIcon(string $route,string $group): string
    {
        return ['dashboard'=>'grid','platform'=>'grid','notifications'=>'bell','products'=>'box','orders'=>'cart','warehouses'=>'warehouse','inventory'=>'warehouse','reports'=>'chart','finance'=>'chart','profile'=>'user','modules'=>'plug','packages'=>'plug','package-upload'=>'plug','audit'=>'shield','admin-login-settings'=>'shield','site-manage'=>'file','plans'=>'box','subscriptions'=>'file','billing'=>'file','purchases'=>'cart','saas-finance'=>'chart','support'=>'bell','announcements'=>'bell','registrations'=>'user','package-mode'=>'settings','platform-health'=>'settings','staff'=>'user','firms'=>'store','customers'=>'user'][$route]??self::groupIcon($group);
    }

    public static function roleLabel(string $role): string
    {
        return ['platform_admin'=>'Platform yönetimi','owner'=>'Firma yönetimi','staff'=>'Personel çalışma alanı'][$role]??'Yönetim merkezi';
    }
}
