<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\{Auth,Database,HttpError};
use KodPazar\Domain\GlobalCatalogRequests;

final class GlobalCatalogRequestController
{
    public static function handle(Database $db,array $user,array $menu,bool $post,bool $platform): void
    {
        Auth::requireRole($user,$platform?['platform_admin']:['owner']);
        $requests=new GlobalCatalogRequests($db);
        if($post){
            if($platform){
                if(($_POST['action']??'')!=='review')throw new HttpError(405,'İşlem desteklenmiyor.');
                $requests->review($user,ApiInput::integer($_POST['id']??null,'id'),$_POST['status']??null,$_POST['note']??null);
            }else{
                if(($_POST['action']??'')!=='submit')throw new HttpError(405,'İşlem desteklenmiyor.');
                $requests->submit($user,$_POST['kind']??null,$_POST['label']??null,$_POST['context']??null);
            }
            $_SESSION['flash']='Katalog talebi kaydedildi.';
            View::redirect('global-catalog-requests');
        }
        $before=ApiInput::integer($_GET['before']??'0','before',0);
        View::render('global_catalog_requests',['title'=>'Merkezi katalog talepleri','platform'=>$platform,'kinds'=>GlobalCatalogRequests::KINDS]+$requests->rows($user,$before),$menu,$user);
    }
}
