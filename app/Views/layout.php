<?php
if(!defined('KP_ROOT')){http_response_code(404);exit;}
use KodPazar\Http\View as V;
use KodPazar\Http\MenuPresentation as M;
if(isset($site)&&!$user){require __DIR__.'/site_layout.php';return;}
?>
<!doctype html>
<html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=V::e($title??'KodPazar')?> · KodPazar</title>
<link rel="stylesheet" href="<?=V::e(V::asset('bootstrap.min.css'))?>"><link rel="stylesheet" href="<?=V::e(V::asset('app.css'))?>"></head><body>
<?php if($user):
    $activeRoute=$_GET['r']??'dashboard';
    if($user['role']==='platform_admin'&&$activeRoute==='dashboard')$activeRoute='platform';
    $roleLabel=M::roleLabel($user['role']);
?>
<a class="visually-hidden-focusable btn btn-light skip-link" href="#workspace-main">İçeriğe geç</a>
<div class="app-shell">
<aside class="sidebar" id="main-sidebar">
    <button type="button" class="btn btn-outline-light btn-sm sidebar-close" data-menu-close aria-label="Menüyü kapat">×</button>
    <a class="brand" href="<?=V::url('dashboard')?>"><span class="brand-mark">K</span><span>KodPazar<small>OPERASYON MERKEZİ</small></span></a>
    <div class="sidebar-context"><?=M::icon($user['role']==='platform_admin'?'shield':'store')?> <span><?=V::e($roleLabel)?></span></div>
    <nav aria-label="Ana menü">
    <?php foreach($user['role']==='platform_admin'?M::platformGroups($menu):$menu as $group=>$links):if(!$links)continue;?>
        <details class="nav-group" open>
            <summary class="nav-heading"><?=M::icon(M::groupIcon($group))?><span><?=V::e(M::groupLabel($group))?></span><span class="nav-chevron"><?=M::icon('chevron')?></span></summary>
            <div class="nav-items">
            <?php foreach($links as $link=>$label):?>
                <a class="nav-link <?=$activeRoute===$link?'selected':''?>" <?=$activeRoute===$link?'aria-current="page"':''?> href="<?=V::e(V::url($link))?>"><?=M::icon(M::linkIcon($link,$group))?><span><?=V::e($label)?></span></a>
            <?php endforeach;?>
            </div>
        </details>
    <?php endforeach;?>
    </nav>
</aside>
<main class="workspace" id="workspace-main" tabindex="-1">
    <header class="topbar">
        <button class="btn btn-light mobile-menu" type="button" aria-label="Menü" aria-controls="main-sidebar" aria-expanded="false" data-menu><?=M::icon('menu')?></button>
        <span class="topbar-context"><?=V::e($roleLabel)?></span>
        <div class="topbar-actions ms-auto d-flex align-items-center gap-2 gap-lg-3">
            <?php if($user['role']==='platform_admin'&&isset($menu['Platform']['site-manage'])):?>
                <a class="btn btn-outline-secondary btn-sm" href="/" target="_blank" rel="noopener" aria-label="Siteyi ziyaret et" title="Siteyi ziyaret et" data-visit-site><?=M::icon('external')?> <span class="d-none d-sm-inline">Siteyi ziyaret et</span></a>
            <?php endif;?>
            <?php if(isset($menu['Genel']['notifications'])):?>
                <a class="btn btn-outline-secondary btn-sm" href="<?=V::e(V::url('notifications'))?>" aria-label="Bildirimler"><?=M::icon('bell')?> <span class="d-none d-sm-inline">Bildirimler</span> <?php if(!empty($user['notification_unread'])):?><span class="badge text-bg-primary" data-notification-unread><?=V::e($user['notification_unread'])?></span><?php endif;?></a>
            <?php endif;?>
            <div class="account-chip d-none d-lg-flex"><span class="account-avatar"><?=V::e(mb_strtoupper(mb_substr($user['email'],0,1)))?></span><span class="account-email"><?=V::e($user['email'])?></span></div>
            <form method="post" action="<?=V::url('logout')?>"><?=V::csrf()?><button class="btn btn-outline-secondary btn-sm">Çıkış</button></form>
        </div>
    </header>
    <div class="content"><div class="page-heading"><div class="eyebrow">KodPazar / <?=V::e($roleLabel)?></div><h1><?=V::e($title??'Genel bakış')?></h1></div>
<?php else:?>
<main class="auth-shell"><div class="auth-panel<?=!empty($publicPage)?' public-panel':''?>"><div class="brand auth-brand"><span class="brand-mark">K</span><span>KodPazar<small>OPERASYON MERKEZİ</small></span></div><h1><?=V::e($title??'KodPazar')?></h1>
<?php endif;?>
<?php if($flash):?><div class="alert alert-success" role="status"><?=V::e($flash)?></div><?php endif;?><?=$body?>
<?php if($user):?></div></main></div><?php else:?></div></main><?php endif;?>
<script src="<?=V::e(V::asset('bootstrap.bundle.min.js'))?>" defer></script><script src="<?=V::e(V::asset('app.js'))?>" defer></script></body></html>
