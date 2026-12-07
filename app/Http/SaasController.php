<?php
declare(strict_types=1);
namespace KodPazar\Http;
use KodPazar\Core\{Database,Auth,Mode,HttpError,Audit};
use KodPazar\Domain\{SubscriptionBilling,SupportTickets};

final class SaasController
{
    public static function handle(Database $db,array $config,array $user,array $menu,string $route,bool $post): void
    {
        if(!Mode::saas($config))throw new HttpError(404,'Sayfa bulunamadı.');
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
                elseif($platform&&$action==='confirm')$billing->confirm($id,(string)($_POST['reference']??''));
                elseif(!$platform&&$action==='request')$billing->request($tenant,(int)($_POST['plan_id']??0),(string)($_POST['coupon']??''));
                elseif(!$platform&&$action==='cancel')$billing->cancel($tenant,$id);
                else throw new HttpError(405,'İşlem desteklenmiyor.');
                Audit::record($db,$user,'billing.'.$action);
                $_SESSION['flash']='Ödeme kaydı güncellendi.';
                View::redirect('billing');
            }
            View::render('billing',['title'=>'Abonelik ödemeleri','platform'=>$platform,'coupons'=>$platform?(new \KodPazar\Domain\Coupons($db))->rows():[],'rows'=>$billing->rows($tenant),'plans'=>$platform?[]:$db->all("SELECT id,CONCAT(name,' - ',monthly_price,' TL') name FROM plans WHERE active=1 ORDER BY id")],$menu,$user);
            return;
        }
        $support=new SupportTickets($db);
        if($post){
            if(!$platform&&$action==='open')$id=$support->open($tenant,(string)($_POST['subject']??''),(string)($_POST['body']??''));
            elseif($action==='reply')$support->reply($tenant,$id,(string)($_POST['body']??''));
            elseif($action==='close')$support->close($tenant,$id);
            else throw new HttpError(405,'İşlem desteklenmiyor.');
            Audit::record($db,$user,'support.'.$action);
            View::redirect('support',['id'=>$id]);
        }
        $id=(int)($_GET['id']??0);
        View::render('support',['title'=>'Destek merkezi','platform'=>$platform,'rows'=>$support->rows($tenant),'detail'=>$id?$support->detail($tenant,$id):null],$menu,$user);
    }
}
