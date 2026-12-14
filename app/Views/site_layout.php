<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Http\PublicSiteController as Site; $brand=$site['settings']['brand']; ?>
<!doctype html>
<html lang="tr"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=V::e(($seoTitle??'')!==''?$seoTitle:($title??$brand).' · '.$brand)?></title>
<?php if(!empty($seoDescription)):?><meta name="description" content="<?=V::e($seoDescription)?>"><?php endif;?>
<link rel="stylesheet" href="<?=V::e(V::asset('bootstrap.min.css'))?>"><link rel="stylesheet" href="<?=V::e(V::asset('app.css'))?>">
</head><body class="site-shell">
<a class="visually-hidden-focusable btn btn-light" href="#site-main">İçeriğe geç</a>
<header class="site-header">
<nav class="navbar container site-navigation" aria-label="Site menüsü">
<a class="brand site-brand" href="<?=V::e(V::url('site-home'))?>"><?php if(!empty($site['settings']['logo_media_id'])):?><img class="site-brand-image" src="<?=V::e(V::url('site-media',['kind'=>'content','id'=>$site['settings']['logo_media_id']]))?>" alt=""><?php else:?><span class="site-brand-symbol" aria-hidden="true"><svg width="30" height="30" viewBox="0 0 32 32" fill="none"><path d="M5 6h10v10H5zM17 6h10v10H17zM5 18h10v9H5z" fill="currentColor"/><path d="M17 18h10v9H17z" fill="currentColor" opacity=".45"/></svg></span><?php endif;?><span><?=V::e($brand)?><small><?=V::e($site['settings']['tagline'])?></small></span></a>
<button class="site-menu-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#site-nav" aria-controls="site-nav" aria-expanded="false" aria-label="Site menüsünü aç"><span class="site-menu-lines" aria-hidden="true"><span></span><span></span></span></button>
<div class="collapse navbar-collapse" id="site-nav">
<?php $menuPlacement='header';$menuLinks=$site['menu']['header'];require __DIR__.'/site_menu.php';?>
<div class="d-flex flex-wrap gap-2 site-nav-actions"><?php if(!empty($signedInVisitor)):?><a class="btn btn-outline-primary" href="<?=V::e(V::url('dashboard'))?>">Yönetim paneline dön</a><?php else:?><a class="site-nav-login" href="<?=V::e(V::url('login'))?>">Müşteri girişi <span aria-hidden="true">→</span></a><?php endif;?>
<?php if($site['paid']):?><a class="btn btn-primary" href="<?=V::e(V::url('plans-public'))?>">Paketleri incele</a><?php elseif($site['registrationOpen']&&empty($signedInVisitor)):?><a class="btn btn-primary" href="<?=V::e(V::url('register'))?>">Başvur</a><?php endif;?></div>
</div></nav></header>
<main id="site-main" class="<?=!empty($siteWide)?'container site-wide':'container site-form-wrap'?>">
<?php if($flash):?><div class="alert alert-success" role="status"><?=V::e($flash)?></div><?php endif;?>
<?php if(empty($siteWide)):?><div class="auth-panel site-form"><h1><?=V::e($title??$brand)?></h1><?php endif;?>
<?=$body?>
<?php if(empty($siteWide)):?></div><?php endif;?>
</main>
<footer class="site-footer mt-auto"><div class="container site-footer-inner"><div class="row g-4 align-items-start"><div class="col-lg-7"><strong class="site-footer-brand"><?=V::e($brand)?></strong><p class="text-secondary mt-2 mb-0"><?=V::e($site['settings']['footer_text'])?></p></div><div class="col-lg-5"><nav aria-label="Alt menü" class="d-flex flex-wrap gap-3 justify-content-lg-end"><?php $menuPlacement='footer';$menuLinks=$site['menu']['footer'];require __DIR__.'/site_menu.php';?><?php if(empty($signedInVisitor)):?><a href="<?=V::e(V::url('personnel-login'))?>">Personel girişi</a><?php endif;?></nav></div></div></div></footer>
<script src="<?=V::e(V::asset('bootstrap.bundle.min.js'))?>" defer></script><script src="<?=V::e(V::asset('app.js'))?>" defer></script></body></html>
