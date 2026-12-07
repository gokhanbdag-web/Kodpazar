<?php
declare(strict_types=1);
namespace KodPazar\Http;
use KodPazar\Core\{Database,HttpError,Audit};
use KodPazar\Domain\Registration;

final class RegistrationController
{
    public static function publicPage(Database $db,bool $post): void
    {
        $registration=new Registration($db);
        if(!$registration->enabled())throw new HttpError(404,'Sayfa bulunamadı.');
        if($post){
            $registration->request((string)($_POST['company']??''),(string)($_POST['email']??''),(string)($_POST['password']??''),(string)($_SERVER['REMOTE_ADDR']??''));
            $_SESSION['flash']='Başvurunuz alındı. Yönetici onayından sonra giriş yapabilirsiniz.';
            View::redirect('login');
        }
        View::render('register',['title'=>'KodPazar başvurusu','settings'=>$registration->settings()]);
    }

    public static function platformPage(Database $db,array $user,array $menu,bool $post): void
    {
        $registration=new Registration($db);
        if($post){
            $action=(string)($_POST['action']??'');
            if($action==='configure')$registration->configure(($_POST['enabled']??'')==='1',(int)($_POST['plan_id']??0)?:null,(int)($_POST['trial_days']??14));
            elseif($action==='approve')$registration->approve((int)$_POST['id']);
            elseif($action==='reject')$registration->reject((int)$_POST['id']);
            else throw new HttpError(405,'İşlem desteklenmiyor.');
            Audit::record($db,$user,'registration.'.$action);
            View::redirect('registrations');
        }
        View::render('registrations',['title'=>'Firma başvuruları','settings'=>$registration->settings(),'rows'=>$registration->rows(),'plans'=>$db->all('SELECT id,name FROM plans WHERE active=1 ORDER BY id')],$menu,$user);
    }
}
