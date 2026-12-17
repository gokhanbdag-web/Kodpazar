<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\{ApiTokens,Database,HttpError,Mode,Migrations};
use KodPazar\Domain\{Catalog,Orders};
use KodPazar\Modules\{Registry,Webhooks};

final class ApiController
{
    public function __construct(private Database $db,private array $config) {}

    private function body(): string
    {
        $stream=fopen('php://input','rb');
        $body=stream_get_contents($stream,1048577);
        fclose($stream);
        if(strlen($body)>1048576)throw new HttpError(413,'İstek çok büyük.');
        return $body;
    }

    private function response(array $body,int $status=200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($body,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }

    public function dispatch(string $route,string $method): void
    {
        $token=null;$traffic=null;$resource='';
        try{
            if((new Migrations($this->db,$this->config['mode']))->pending())throw new HttpError(503,'Veritabanı güncellemesi gerekli.');
            if(str_starts_with($route,'api/hub/v1/')){
                if($method!=='POST')throw new HttpError(405,'POST gerekli.');
                if(empty($_SERVER['HTTPS'])||$_SERVER['HTTPS']==='off')throw new HttpError(403,'HTTPS gerekli.');
                $this->response((new HubManagementApi($this->db,$this->config))->dispatch(substr($route,11),ApiInput::object($this->body())));
                return;
            }
            if($route==='provider-media'){
                if($method!=='GET')throw new HttpError(405,'GET gerekli.');
                if(!is_string($_GET['token']??null))throw new HttpError(404,'Görsel bulunamadı.');
                (new \KodPazar\Domain\ProviderProductMedia($this->db,new Registry($this->db,$this->config),$this->config['key']))->send(
                    ApiInput::integer($_GET['tenant']??null,'tenant'),ApiInput::integer($_GET['connection']??null,'connection'),
                    ApiInput::integer($_GET['image']??null,'image'),ApiInput::integer($_GET['expires']??null,'expires'),$_GET['token']);
                return;
            }
            if($route==='billing-webhook'){
                if(!Mode::packages($this->config)||!\KodPazar\Domain\BillingWebhook::enabled())throw new HttpError(404,'API adresi bulunamadı.');
                if($method!=='POST')throw new HttpError(405,'POST gerekli.');
                (new \KodPazar\Domain\BillingWebhook($this->db,(string)getenv('KODPAZAR_BILLING_WEBHOOK_KEY')))->receive((string)($_SERVER['HTTP_X_KP_TIMESTAMP']??''),(string)($_SERVER['HTTP_X_KP_SIGNATURE']??''),$this->body());
                $this->response(['accepted'=>true]);
                return;
            }
            if($route==='webhook'){
                if($method!=='POST')throw new HttpError(405,'POST gerekli.');
                $headers=[];
                foreach($_SERVER as $key=>$value)if(str_starts_with($key,'HTTP_'))$headers[strtolower(str_replace('_','-',substr($key,5)))]=(string)$value;
                $job=(new Webhooks($this->db,$this->config,new Registry($this->db,$this->config)))->receive(ApiInput::integer($_GET['connection_id']??null,'connection_id'),$headers,$this->body());
                $this->response(['accepted'=>true,'job_id'=>$job],202);
                return;
            }
            $resource=substr($route,7);
            if(!str_starts_with($route,'api/v1/')||!isset(ApiResources::METHODS[$resource]))throw new HttpError(404,'API adresi bulunamadı.');
            if(!in_array($method,ApiResources::METHODS[$resource],true))throw new HttpError(405,'Yöntem desteklenmiyor.');
            $token=(new ApiTokens($this->db))->authenticate((string)($_SERVER['HTTP_AUTHORIZATION']??''));
            $tenant=(int)$token['tenant_id'];
            $traffic=new \KodPazar\Core\ApiTraffic($this->db);
            if(!$traffic->allow((int)$token['id'])){
                header('Retry-After: 60');
                throw new HttpError(429,'API istek sınırı doldu.');
            }
            ApiTokens::requireScope($token,$resource.'.'.($method==='GET'?'read':'write'));
            if(Mode::packages($this->config)){
                $access=(new \KodPazar\Domain\SubscriptionLifecycle($this->db))->access($tenant);
                if($access==='blocked'||($access==='grace'&&$method!=='GET'))throw new HttpError(403,'Abonelik yenilemesi gerekli.');
            }
            $service=new ApiResources($this->db,$this->config);
            if($method!=='GET'){
                if(Mode::packages($this->config)&&!$this->db->one("SELECT s.tenant_id FROM subscriptions s JOIN plans p ON p.id=s.plan_id AND p.active=1 WHERE s.tenant_id=? AND s.status IN ('active','trial') AND (s.ends_at IS NULL OR s.ends_at>NOW())",[$tenant]))throw new HttpError(403,'Aktif abonelik gerekli.');
                $input=ApiInput::object($this->body());
                $this->response($service->mutate($tenant,$resource,$method,$input,(int)$token['id']),$method==='POST'?201:200);
                return;
            }
            $rows=$service->readAuthorized($tenant,$resource,ApiInput::integer($_GET['after']??0,'after',0),(int)$token['id']);
            $this->response(['data'=>$rows,'next_after'=>$rows?(int)end($rows)['id']:null]);
        }catch(HttpError $e){$this->response(['error'=>$e->getMessage()],$e->status);}
        catch(\InvalidArgumentException|\JsonException $e){$this->response(['error'=>$e->getMessage()],422);}
        catch(\PDOException $e){
            if((int)($e->errorInfo[1]??0)===1062)$this->response(['error'=>'Benzersiz kayıt zaten mevcut.'],409);
            else{error_log('KodPazar API database error: '.$e->getCode());$this->response(['error'=>'İşlem tamamlanamadı.'],500);}
        }
        catch(\Throwable $e){error_log('KodPazar API: '.get_class($e));$this->response(['error'=>'İşlem tamamlanamadı.'],500);}
        finally{if($traffic&&$token){try{$traffic->record($token,$resource,$method,(int)http_response_code());}catch(\Throwable $e){error_log('KodPazar API traffic: '.get_class($e));}}}
    }
}
