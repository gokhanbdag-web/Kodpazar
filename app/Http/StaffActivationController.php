<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\{Database,StaffInvitations};

final class StaffActivationController
{
    public static function handle(Database $db,bool $post): void
    {
        if($post){
            $password=(string)($_POST['password']??'');
            if($password!==(string)($_POST['confirmation']??''))throw new \InvalidArgumentException('Parolalar eşleşmiyor.');
            (new StaffInvitations($db))->activate((string)($_POST['email']??''),(string)($_POST['code']??''),$password,(string)($_SERVER['REMOTE_ADDR']??''));
            $_SESSION['flash']='Personel hesabınız etkinleştirildi.';
            View::redirect('personnel-login');
        }
        View::render('staff_activation',['title'=>'Personel davetini etkinleştir']);
    }
}
