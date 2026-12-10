<?php
declare(strict_types=1);
namespace KodPazar\Http;

/** Presentation only. Controllers and Navigation remain the authority for authorization. */
final class WorkspacePresentation
{
    public static function intro(string $icon,string $kicker,string $title,string $description,array $actions=[]): string
    {
        $html='<section class="workspace-intro mb-4" data-workspace-intro><div class="workspace-intro-icon">'.MenuPresentation::icon($icon).'</div><div class="workspace-intro-copy"><p class="workspace-kicker">'.View::e($kicker).'</p><h2>'.View::e($title).'</h2><p>'.View::e($description).'</p></div>';
        if($actions){
            $html.='<div class="workspace-intro-actions">';
            foreach($actions as $href=>$label)$html.='<a class="btn btn-light btn-sm" href="'.View::e($href).'">'.View::e($label).'</a>';
            $html.='</div>';
        }
        return $html.'</section>';
    }

    public static function quickLinks(array $menu): array
    {
        $allowed=[];
        foreach($menu as $links)foreach($links as $route=>$label)$allowed[$route]=$label;
        $out=[];
        foreach(['products','orders','inventory','reports'] as $route)if(isset($allowed[$route]))$out[View::url($route)]=$allowed[$route];
        return $out;
    }

    public static function metricIcon(string $label): string
    {
        return MenuPresentation::icon(['Ürünler'=>'box','Siparişler'=>'cart','Ciro (TL)'=>'chart','Kullanılabilir stok'=>'warehouse'][$label]??'chart');
    }

    public static function status(string $status): string
    {
        $tone=match($status){
            'paid','delivered','completed','success','succeeded','active','Aktif'=>'positive',
            'cancelled','failed','error','rejected','void','Pasif'=>'negative',
            'pending','queued','review','processing','preparing','packed','requested','approved'=>'pending',
            'shipped','running','in_progress'=>'progress',
            default=>'neutral',
        };
        return '<span class="workspace-status workspace-status--'.$tone.'" data-workspace-status="'.View::e($status).'">'.View::e($status).'</span>';
    }

    public static function moduleType(string $type): array
    {
        return match($type){
            'marketplace'=>['store','Pazaryeri entegrasyonu','Mağaza bağlantıları, ürün eşleştirmeleri ve izinli sipariş aktarım işlemleri.'],
            'shipping'=>['truck','Kargo entegrasyonu','Taşıyıcı bağlantıları, gönderi kayıtları ve etkin modülün izinli taşıma işlemleri.'],
            'invoice'=>['file','E-Fatura entegrasyonu','E-belge bağlantıları, faturalandırma işlemleri ve belge geçmişi.'],
            default=>['plug','Entegrasyon','Etkin modülün bağlantıları ve izinli işlemleri.'],
        };
    }
}
