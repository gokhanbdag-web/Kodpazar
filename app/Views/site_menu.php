<?php
if(!defined('KP_ROOT')){http_response_code(404);exit;}
use KodPazar\Http\View as V;
use KodPazar\Http\PublicSiteController as Site;
$renderMenu=function(array $items,bool $nested=false)use(&$renderMenu,$menuPlacement):void{
    echo '<ul class="'.($nested?'site-submenu':($menuPlacement==='header'?'navbar-nav site-nav-links':'site-footer-links')).'">';
    foreach($items as $item){
        $href=!empty($item['custom'])?$item['target']:Site::link($item['target']);
        echo '<li class="'.($menuPlacement==='header'?'nav-item':'site-footer-item').'"><a class="'.($menuPlacement==='header'?'nav-link':'site-footer-link').'" href="'.V::e($href).'"'.(!empty($item['new_tab'])?' target="_blank" rel="noopener noreferrer"':'').'>'.V::e($item['label']).(!empty($item['new_tab'])?'<span class="visually-hidden"> (yeni sekmede)</span>':'').'</a>';
        if($item['children']){echo '<details class="site-nav-branch"><summary aria-label="'.V::e($item['label'].' alt menüsü').'">⌄</summary>';$renderMenu($item['children'],true);echo '</details>';}
        echo '</li>';
    }
    echo '</ul>';
};
$renderMenu($menuLinks);
?>
