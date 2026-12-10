<?php
declare(strict_types=1);
namespace KodPazar\Http;

/** Platform presentation helpers. The authorized menu and existing financial reports supply the data. */
final class PlatformPresentation
{
    public static function links(array $menu,array $routes): array
    {
        $allowed=[];
        foreach($menu as $group)foreach($group as $route=>$label)$allowed[$route]=$label;
        $links=[];
        foreach($routes as $route)if(isset($allowed[$route]))$links[View::url($route)]=$allowed[$route];
        return $links;
    }

    public static function metric(string $label,$value,string $icon): string
    {
        return '<div class="workspace-financial-metric border rounded p-3 h-100"><div class="metric-top"><span class="metric-label">'.View::e($label).'</span><span class="metric-icon">'.MenuPresentation::icon($icon).'</span></div><strong class="d-block mt-2">'.View::e($value).'</strong></div>';
    }

    public static function status(string $code,string $label): string
    {
        $tone=match($code){
            'active','approved','confirmed','paid','activated','open'=>'positive',
            'cancelled','rejected','failed','expired','suspended'=>'negative',
            'pending','trial','paid_unactivated'=>'pending',
            default=>'neutral',
        };
        return '<span class="workspace-status workspace-status--'.$tone.'" data-platform-state="'.View::e($code).'">'.View::e($label).'</span>';
    }

    public static function trend(array $rows): string
    {
        if(!$rows)return '<p class="empty-state">Seçilen dönemde aylık kayıt yok.</p>';
        $max=max(1,...array_map(static fn($row)=>max(0,(float)$row['mrr'],(float)$row['amount']),$rows));
        $html='<div data-platform-finance-trend class="mb-3"><p class="small text-secondary mb-2">Aylık MRR ve doğrulanmış tahsilat (TL); ortak ölçek. Ayrıntılı değerler aşağıdaki tabloda.</p>';
        foreach($rows as $row){
            $html.='<div class="row g-2 align-items-center border-bottom py-2"><div class="col-12 col-sm-3 fw-semibold small">'.View::e($row['month']).'</div><div class="col-12 col-sm-9">';
            foreach(['mrr'=>'MRR','amount'=>'Tahsilat'] as $key=>$label){
                $value=$row[$key];
                $width=$value===null?0:100*max(0,(float)$value)/$max;
                $html.='<div class="small d-flex flex-wrap justify-content-between gap-1"><span>'.View::e($label).'</span><strong>'.View::e($value??'—').'</strong></div><div class="progress mb-2" style="height:6px" aria-hidden="true"><div class="progress-bar '.($key==='mrr'?'bg-primary':'bg-success').'" style="width:'.View::e(number_format($width,4,'.','')).'%"></div></div>';
            }
            $html.='</div></div>';
        }
        return $html.'</div>';
    }
}
