<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\HttpError;
use KodPazar\Domain\CustomerBook;

final class CustomerController extends TenantContext
{
    public function read(string $route): void
    {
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
            case 'save':$book->save($this->tenant,(int)($p['id']??0),$p,$actor);break;
            case 'address':$book->address($this->tenant,(int)$p['customer_id'],(int)($p['id']??0),$p,$actor);break;
            case 'toggle':$book->toggle($this->tenant,(string)$p['kind'],(int)$p['id'],$actor);break;
            default:throw new HttpError(405,'İşlem desteklenmiyor.');
        }
        return [];
    }
}
