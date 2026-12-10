<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\{AccountMail,Database,HttpError};
use KodPazar\Domain\{BillingGuard,HostedCheckout,PurchaseIntents,PublicPlans};

final class PurchaseController
{
    public static function handle(Database $db,string $route,bool $post): void
    {
        BillingGuard::paidMode();$service=new PurchaseIntents($db);
        $ip=(string)($_SERVER['REMOTE_ADDR']??'');
        if($route==='purchase'){
            if($post){
                if(!HostedCheckout::enabled()||!AccountMail::enabled())throw new HttpError(503,'Ödeme ve e-posta hizmeti henüz yapılandırılmadı.');
                $id=$service->create((string)($_POST['company']??''),(string)($_POST['email']??''),ApiInput::integer($_POST['plan_id']??null,'plan_id'),ApiInput::integer($_POST['months']??null,'months'),$ip);
                $_SESSION['purchase_intent']=$id;View::redirect('purchase-status');
            }
            $plans=(new PublicPlans($db))->rows();
            $selected=isset($_GET['plan_id'])?ApiInput::integer($_GET['plan_id'],'plan_id'):0;
            $months=isset($_GET['months'])?ApiInput::integer($_GET['months'],'months'):1;
            if(!in_array($months,[1,12],true))throw new HttpError(422,'Geçersiz ödeme dönemi.');
            if($selected&&!in_array($selected,array_map('intval',array_column($plans,'id')),true))throw new HttpError(404,'Paket bulunamadı.');
            PublicSiteController::render($db,'purchase',['title'=>'Paket satın al','plans'=>$plans,'ready'=>HostedCheckout::enabled()&&AccountMail::enabled(),'selected'=>$selected,'months'=>$months]);return;
        }
        if($route==='purchase-status'){
            if($post)throw new HttpError(405,'Geçersiz yöntem.');
            $intent=$service->read((string)($_SESSION['purchase_intent']??''));
            PublicSiteController::render($db,'purchase_status',['title'=>'Satın alma durumu','intent'=>$intent,'checkout'=>$intent['state']==='pending'&&$intent['valid']&&HostedCheckout::enabled()?HostedCheckout::url($intent):null]);return;
        }
        if($route==='purchase-activate'){
            if($post){
                if(($_POST['action']??'')==='resend'){
                    if(!AccountMail::enabled())throw new HttpError(503,'E-posta yapılandırılmalı.');
                    HostedCheckout::sendActivation($service->resend((string)($_POST['intent_id']??''),(string)($_POST['email']??''),$ip));
                    $_SESSION['flash']='Uygun bir satın alma varsa yeni kod gönderilir.';View::redirect('purchase-activate');
                }
                if(($_POST['password']??'')!==($_POST['confirmation']??''))throw new HttpError(422,'Parolalar eşleşmiyor.');
                $service->activate((string)($_POST['intent_id']??''),(string)($_POST['code']??''),(string)($_POST['password']??''),$ip);
                unset($_SESSION['purchase_intent']);$_SESSION['flash']='Hesabınız etkinleştirildi. Giriş yapabilirsiniz.';View::redirect('login');
            }
            PublicSiteController::render($db,'purchase_activate',['title'=>'Ödenmiş paketi etkinleştir','intentId'=>(string)($_SESSION['purchase_intent']??'')]);return;
        }
        throw new HttpError(404,'Sayfa bulunamadı.');
    }
}
