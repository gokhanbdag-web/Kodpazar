<?php
declare(strict_types=1);
namespace KodPazar\Http;
use KodPazar\Core\{Database,Auth,Mode,HttpError,Audit};
use KodPazar\Domain\{SubscriptionBilling,SupportTickets};

final class SaasController
{
    public static function handle(Database $db,array $config,array $user,array $menu,string $route,bool $post): void
    {
        if(!Mode::saas($config)||($route==='billing'&&!Mode::packages($config)))throw new HttpError(404,'Sayfa bulunamadı.');
        Auth::requireRole($user,['owner','platform_admin']);
        $platform=$user['role']==='platform_admin';
        $tenant=$platform?null:Auth::tenant($user);
        $action=(string)($_POST['action']??'');
        $id=(int)($_POST['id']??0);
        if($route==='billing'){
            $billing=new SubscriptionBilling($db);
            $invoices=new \KodPazar\Domain\SubscriptionInvoices($db);
            if(!$post&&isset($_GET['invoice_id'])){$invoices->download($tenant,(int)$_GET['invoice_id']);return;}
            if($post){
                if($platform&&$action==='invoice-attach'){
                    $file=$_FILES['invoice']??[];
                    if(($file['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name']))throw new HttpError(422,'PDF dosyası seçiniz.');
                    $invoices->attach($id,(string)$_POST['invoice_number'],(string)$_POST['issue_date'],$file['tmp_name']);
                }
                elseif($platform&&$action==='coupon-create')(new \KodPazar\Domain\Coupons($db))->create((string)$_POST['code'],(int)$_POST['percent'],trim((string)($_POST['max_uses']??''))===''?null:(int)$_POST['max_uses'],trim((string)($_POST['expiry']??''))?:null);
                elseif($platform&&$action==='coupon-toggle')(new \KodPazar\Domain\Coupons($db))->toggle($id);
                elseif($platform&&$action==='confirm'){
                    $row=$db->one('SELECT amount FROM subscription_payments WHERE id=?',[$id]);
                    if(!$row||($_POST['confirmed']??'')!=='1'||\KodPazar\Domain\Money::minor((string)($_POST['verified_amount']??''))!==\KodPazar\Domain\Money::minor($row['amount']))throw new HttpError(422,'Bağımsız ödeme tutarı ve alındı doğrulaması gerekli.');
                    $billing->confirm($id,(string)($_POST['reference']??''));
                }
                elseif(!$platform&&$action==='downgrade')(new \KodPazar\Domain\SubscriptionLifecycle($db))->scheduleDowngrade($tenant,(int)($_POST['plan_id']??0),(int)($_POST['months']??0));
                elseif(!$platform&&$action==='clear-downgrade')(new \KodPazar\Domain\SubscriptionLifecycle($db))->clearDowngrade($tenant);
                elseif(!$platform&&in_array($action,['cancel-subscription','resume-subscription'],true))(new \KodPazar\Domain\SubscriptionLifecycle($db))->cancellation($tenant,$action==='cancel-subscription');
                elseif(!$platform&&$action==='request')$billing->request($tenant,(int)($_POST['plan_id']??0),(string)($_POST['coupon']??''),(int)($_POST['months']??1));
                elseif(!$platform&&$action==='cancel')$billing->cancel($tenant,$id);
                else throw new HttpError(405,'İşlem desteklenmiyor.');
                Audit::record($db,$user,'billing.'.$action);
                $_SESSION['flash']='Ödeme kaydı güncellendi.';
                View::redirect('billing');
            }
            View::render('billing',['title'=>'Abonelik ödemeleri','platform'=>$platform,'coupons'=>$platform?(new \KodPazar\Domain\Coupons($db))->rows():[],'rows'=>$billing->rows($tenant),'plans'=>$platform?[]:(new \KodPazar\Domain\PlanTerms($db))->options(),'policy'=>$platform?null:(new \KodPazar\Domain\SubscriptionLifecycle($db))->policy($tenant),'checkoutReady'=>\KodPazar\Domain\HostedCheckout::enabled()],$menu,$user);
            return;
        }
        if($route==='announcements'){
            $announcements=new \KodPazar\Domain\Announcements($db);
            if($post){
                if(!$platform)throw new HttpError(403,'Yetkisiz işlem.');
                if($action==='publish')$announcements->publish((string)($_POST['title']??''),(string)($_POST['body']??''));
                elseif($action==='toggle')$announcements->toggle($id);
                else throw new HttpError(405,'İşlem desteklenmiyor.');
                Audit::record($db,$user,'announcement.'.$action);
                View::redirect('announcements');
            }
            View::render('announcements',['title'=>'Duyurular','platform'=>$platform,'rows'=>$announcements->rows($platform)],$menu,$user);return;
        }
        $support=new SupportTickets($db);
        if($post){
            if(!$platform&&$action==='open')$id=$support->open($tenant,(string)($_POST['subject']??''),(string)($_POST['body']??''));
            elseif($action==='reply')$support->reply($tenant,$id,(string)($_POST['body']??''));
            elseif($action==='close')$support->close($tenant,$id);
            elseif($platform&&$action==='priority')$support->prioritize($id,(int)($_POST['priority']??-1));
            else throw new HttpError(405,'İşlem desteklenmiyor.');
            Audit::record($db,$user,'support.'.$action);
            View::redirect('support',['id'=>$id]);
        }
        $id=(int)($_GET['id']??0);
        View::render('support',['title'=>'Destek merkezi','platform'=>$platform,'rows'=>$support->rows($tenant),'detail'=>$id?$support->detail($tenant,$id):null],$menu,$user);
    }
}
