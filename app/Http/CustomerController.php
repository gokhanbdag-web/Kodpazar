<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\HttpError;
use KodPazar\Domain\CustomerBook;

final class CustomerController extends TenantContext
{
    public function read(string $route): void
    {
        if(($_GET['privacy_export']??'')==='1'){
            \KodPazar\Core\Auth::requireRole($this->user,['owner']);
            $id=\KodPazar\Http\ApiInput::integer($_GET['id']??null,'id');
            $data=(new \KodPazar\Domain\CustomerPrivacy($this->db))->export($this->tenant,(int)$this->user['id'],$id);
            header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
            header('Content-Disposition: attachment; filename="customer-'.$id.'.json"');
            echo json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);return;
        }
        $book=new CustomerBook($this->db);
        $rows=$book->rows($this->tenant,(string)($_GET['q']??''));
        foreach($rows as &$row)$row['addresses']=$book->addresses($this->tenant,(int)$row['id']);
        unset($row);
        $this->render('customers',['title'=>'Müşteri ve adres defteri','rows'=>$rows]);
    }

    public function mutate(string $route): array
    {
        $p=$_POST;$book=new CustomerBook($this->db);$actor=(int)$this->user['id'];
        switch($p['action']??''){
            case 'privacy-erase':
                \KodPazar\Core\Auth::requireRole($this->user,['owner']);
                if(($p['confirm']??'')!=='ERASE')throw new HttpError(422,'Silme onayı gerekli.');
                (new \KodPazar\Core\PrivacyConfirmation($this->db,$this->config['key']))->run($this->user,(string)($p['current_password']??''),(string)($p['mfa_code']??''),fn()=>(new \KodPazar\Domain\CustomerPrivacy($this->db))->erase($this->tenant,$actor,\KodPazar\Http\ApiInput::integer($p['id']??null,'id')));
                break;
            case 'save':$book->save($this->tenant,(int)($p['id']??0),$p,$actor);break;
            case 'address':$book->address($this->tenant,(int)$p['customer_id'],(int)($p['id']??0),$p,$actor);break;
            case 'toggle':$book->toggle($this->tenant,(string)$p['kind'],(int)$p['id'],$actor);break;
            default:throw new HttpError(405,'İşlem desteklenmiyor.');
        }
        return [];
    }
}
