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
            if(!\KodPazar\Core\AccountMail::enabled())throw new HttpError(503,'Başvuru için e-posta teslimatı yapılandırılmalıdır.');
            $email=(string)($_POST['email']??'');
            $password=(string)($_POST['password']??'');
            $ip=(string)($_SERVER['REMOTE_ADDR']??'');
            if(($_POST['action']??'')==='verify'){
                $registration->verify($email,trim((string)($_POST['code']??'')),$password,$ip);
                $_SESSION['flash']='E-posta doğrulandı. Başvurunuz yönetici onayından sonra etkinleşecektir.';
                View::redirect('login');
            }
            $code=$registration->request((string)($_POST['company']??''),$email,$password,$ip);
            if($code!==null&&!\KodPazar\Core\AccountMail::send($email,'KodPazar registration verification',"KodPazar başvuru kodunuz:\n".$code."\n30 dakika geçerlidir."))error_log('KodPazar registration mail delivery failed');
            $_SESSION['flash']='Başvuru uygunsa doğrulama kodu gönderilecektir. Başvuruda belirlediğiniz parola ile kodu doğrulayın.';
            View::redirect('register');
        }
        View::render('register',['title'=>'KodPazar başvurusu','settings'=>$registration->settings(),'packagesEnabled'=>\KodPazar\Core\Mode::packages(\KodPazar\Core\Config::read()??[]),'mailReady'=>\KodPazar\Core\AccountMail::enabled()]);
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
        View::render('registrations',['title'=>'Firma başvuruları','settings'=>$registration->settings(),'rows'=>$registration->rows(),'packagesEnabled'=>\KodPazar\Core\Mode::packages(\KodPazar\Core\Config::read()??[]),'plans'=>\KodPazar\Core\Mode::packages(\KodPazar\Core\Config::read()??[])?$db->all('SELECT id,name FROM plans WHERE active=1 ORDER BY id'):[]],$menu,$user);
    }
}
