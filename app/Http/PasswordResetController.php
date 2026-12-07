<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\{AccountMail,Database,HttpError,PasswordReset};

final class PasswordResetController
{
    public static function handle(Database $db,bool $post): void
    {
        if(!AccountMail::enabled())throw new HttpError(404,'E-posta kurtarma etkin değil.');
        $service=new PasswordReset($db);
        if($post){
            $ip=(string)($_SERVER['REMOTE_ADDR']??'');
            $email=(string)($_POST['email']??'');
            if(($_POST['action']??'')==='request'){
                $code=$service->issue($email,$ip);
                if($code!==null&&!AccountMail::send($email,'KodPazar password recovery',"KodPazar parola kurtarma kodunuz:\n".$code."\n30 dakika geçerlidir. Kodu kimseyle paylaşmayın."))error_log('KodPazar password recovery mail delivery failed');
                $_SESSION['flash']='Hesap uygunsa kurtarma kodu e-posta adresinize gönderilecektir.';
                View::redirect('password-reset');
            }
            if(($_POST['action']??'')==='consume'){
                $password=(string)($_POST['password']??'');
                if($password!==(string)($_POST['confirmation']??''))throw new \InvalidArgumentException('Parolalar eşleşmiyor.');
                $service->consume($email,trim((string)($_POST['code']??'')),$password,$ip);
                $_SESSION['flash']='Parola değiştirildi. Yeni parolanızla giriş yapın.';
                View::redirect('login');
            }
            throw new HttpError(405,'İşlem desteklenmiyor.');
        }
        View::render('password_reset',['title'=>'Parola kurtarma']);
    }
}
