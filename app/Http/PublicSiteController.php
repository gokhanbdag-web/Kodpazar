<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\{Auth,Config,Database,HttpError};
use KodPazar\Domain\{PublicSite,PublicSiteEditor,PublicPlans,PublicPlanProfile,PublicSiteMarketing,PublicSiteMedia,PublicSiteInput};

final class PublicSiteController
{
    public static function render(Database $db,string $template,array $data=[],bool $wide=false): void
    {
        $site=new PublicSite($db,Config::read()??[]);
        View::render($template,$data+['site'=>$site->publicData(),'siteWide'=>$wide]);
    }

    public static function show(Database $db,array $config,string $route,bool $post,bool $signedIn=false): void
    {
        if($post)throw new HttpError(405,'İşlem desteklenmiyor.');
        $site=new PublicSite($db,$config);
        $slug=$_GET['slug']??'';
        if(!is_string($slug))throw new HttpError(404,'Sayfa bulunamadı.');
        $data=$db->transaction(function()use($site,$slug,$route){
            $homeId=(int)$site->navigation()['homepage_id'];
            $page=$route==='site-home'?$site->pageById($homeId):$site->page($slug);
            $home=(int)$page['id']===$homeId;
            return ['title'=>$page['title'],'page'=>$page,'home'=>$home,'seoTitle'=>$page['seo_title'],'seoDescription'=>$page['seo_description'],'site'=>$site->publicData($home||!empty($page['layout'])),'siteWide'=>true];
        });
        if(!empty($data['page']['redirect'])){header('Location: '.View::url($data['home']?'site-home':'site-page',$data['home']?[]:['slug'=>$data['page']['slug']]),true,301);return;}
        View::render('site_page',$data+['signedInVisitor'=>$signedIn]);
    }

    public static function manage(Database $db,array $config,array $user,array $menu,bool $post): void
    {
        Auth::requireRole($user,['platform_admin']);
        $site=new PublicSite($db,$config);
        if($post){
            if(($_POST['action']??'')==='plan-presentation'){
                if(($_POST['audience']??null)!==$site->audience())throw new HttpError(409,'Site modu değişti.');
                (new PublicPlanProfile($db))->save($user,$_POST);
            }else (new PublicSiteEditor($db,$site,$user))->save($_POST,$_FILES);
            $_SESSION['flash']='Site değişikliği kaydedildi.';View::redirect('site-manage');
        }
        if(isset($_GET['media'])){(new PublicSiteMedia($db,$site))->send(PublicSiteInput::integer($_GET,'media',1),true);return;}
        if(isset($_GET['preview'])||isset($_GET['preview_id'])){
            if(isset($_GET['preview_id']))$page=$site->pageById(PublicSiteInput::integer($_GET,'preview_id',1),true);
            else{
            if(!is_string($_GET['preview']))throw new HttpError(404,'Sayfa bulunamadı.');
            $page=$site->page($_GET['preview'],true);
            }
            $size=$_GET['size']??'desktop';if(!in_array($size,['desktop','tablet','mobile'],true))throw new HttpError(422,'Geçersiz önizleme boyutu.');
            $home=(int)$page['id']===(int)$site->navigation()['homepage_id'];
            $data=['title'=>'Sayfa önizleme','page'=>$page,'site'=>$site->publicData(true),'home'=>$home,'preview'=>true,'previewSize'=>$size,'siteWide'=>true,'signedInVisitor'=>true];
            if(($_GET['frame']??'')==='1'){
                header('X-Frame-Options: SAMEORIGIN');
                header("Content-Security-Policy: default-src 'self'; style-src 'self'; script-src 'self'; img-src 'self' data:; base-uri 'none'; frame-ancestors 'self'; form-action 'self'");
                View::render('site_page',$data);return;
            }
            View::render('site_preview',$data,$menu,$user);return;
        }
        $marketing=new PublicSiteMarketing($db,$site);
        View::render('site_manage',['title'=>'Web sitesi yönetimi','siteSettings'=>$site->settings(),'siteNavigation'=>$site->navigation(),'siteMenus'=>$site->menus(),'siteHistory'=>$site->history(),'siteMedia'=>(new PublicSiteMedia($db,$site))->rows(),'marketingSections'=>$marketing->sections(false),'marketingBrands'=>$marketing->brands(false),'marketingModules'=>$marketing->modules(),'pages'=>$site->pages(),'links'=>$site->links(),'targets'=>$site->targets(),'planProfiles'=>$site->audience()==='paid'?(new PublicPlanProfile($db))->rows():[]],$menu,$user);
    }

    public static function plans(Database $db,bool $signedIn=false): void
    {
        self::render($db,'public_plans',['title'=>'Abonelik paketleri','plans'=>(new PublicPlans($db))->rows(),'signedInVisitor'=>$signedIn],true);
    }

    public static function link(string $target): string
    {
        if($target==='home')return View::url('site-home');
        if(str_starts_with($target,'page:'))return View::url('site-page',['slug'=>substr($target,5)]);
        return View::url($target);
    }
}
