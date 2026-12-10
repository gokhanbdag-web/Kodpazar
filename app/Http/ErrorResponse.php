<?php
declare(strict_types=1);
namespace KodPazar\Http;

final class ErrorResponse
{
    public static function send(int $status,string $message,array $menu=[],?array $user=null,?string $reference=null): void
    {
        http_response_code($status);
        if($status===503)header('Retry-After: 60');
        $route=$_GET['r']??'';
        if(is_string($route)&&(str_starts_with($route,'api/')||in_array($route,['webhook','billing-webhook'],true))){
            header('Content-Type: application/json; charset=utf-8');
            $body=['error'=>$message];
            if($reference!==null)$body['reference']=$reference;
            echo json_encode($body,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
            return;
        }
        $title=match($status){
            401=>'Oturum açın',
            403=>'Erişim engellendi',
            404=>'Sayfa bulunamadı',
            405=>'İşlem desteklenmiyor',
            409=>'İşlem çakışması',
            422=>'Bilgileri kontrol edin',
            429=>'İstek sınırı doldu',
            503=>'Hizmet geçici olarak kullanılamıyor',
            default=>'İşlem tamamlanamadı',
        };
        View::render('error',['title'=>$title,'message'=>$message,'status'=>$status,'reference'=>$reference,'returnRoute'=>$user?'dashboard':'login'],$menu,$user);
    }
}
