<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\{Auth,HttpError,StaffPrivacy,PrivacyConfirmation};
use KodPazar\Domain\{CustomerPrivacy,OrderPrivacy};

final class PrivacyController extends TenantContext
{
    public function dispatch(bool $post): void
    {
        Auth::requireRole($this->user,['owner']);
        $tenant=$this->tenant;$actor=(int)$this->user['id'];
        $kind=$post?($_POST['kind']??''):($_GET['kind']??'');
        if($post||isset($_GET['export'])){
            if(!in_array($kind,['customer','order','staff'],true))throw new HttpError(422,'Geçersiz veri türü.');
            $id=ApiInput::integer(($post?$_POST:$_GET)['id']??null,'id');
            $service=match($kind){'customer'=>new CustomerPrivacy($this->db),'order'=>new OrderPrivacy($this->db),'staff'=>new StaffPrivacy($this->db)};
            if($post){
                if(($_POST['confirm']??'')!=='ERASE')throw new HttpError(422,'Silme onayı gerekli.');
                $result=(new PrivacyConfirmation($this->db,$this->config['key']))->run($this->user,(string)($_POST['current_password']??''),(string)($_POST['mfa_code']??''),fn()=>$service->erase($tenant,$actor,$id));
                $_SESSION['privacy_result']=$result;
                View::redirect('privacy');
            }
            self::download($kind.'-'.$id,$service->export($tenant,$actor,$id));
            return;
        }
        $result=$_SESSION['privacy_result']??null;unset($_SESSION['privacy_result']);
        $this->render('privacy',['title'=>'Kişisel veri işlemleri','result'=>$result]);
    }

    public static function download(string $name,array $data): void
    {
        $body=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('Content-Disposition: attachment; filename="'.$name.'.json"');
        echo $body;
    }
}
