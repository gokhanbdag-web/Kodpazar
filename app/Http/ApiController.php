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
        echo json_encode($body,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }

    public function dispatch(string $route,string $method): void
    {
        try{
            if((new Migrations($this->db,$this->config['mode']))->pending())throw new HttpError(503,'Veritabanı güncellemesi gerekli.');
            if($route==='billing-webhook'){
                if(!Mode::saas($this->config)||!\KodPazar\Domain\BillingWebhook::enabled())throw new HttpError(404,'API adresi bulunamadı.');
                if($method!=='POST')throw new HttpError(405,'POST gerekli.');
                (new \KodPazar\Domain\BillingWebhook($this->db,(string)getenv('KODPAZAR_BILLING_WEBHOOK_KEY')))->receive((string)($_SERVER['HTTP_X_KP_TIMESTAMP']??''),(string)($_SERVER['HTTP_X_KP_SIGNATURE']??''),$this->body());
                $this->response(['accepted'=>true]);
                return;
            }
            if($route==='webhook'){
                if($method!=='POST')throw new HttpError(405,'POST gerekli.');
                $headers=[];
                foreach($_SERVER as $key=>$value)if(str_starts_with($key,'HTTP_'))$headers[strtolower(str_replace('_','-',substr($key,5)))]=(string)$value;
                $job=(new Webhooks($this->db,$this->config,new Registry($this->db,$this->config)))->receive((int)($_GET['connection_id']??0),$headers,$this->body());
                $this->response(['accepted'=>true,'job_id'=>$job],202);
                return;
            }
            $resource=['api/v1/products'=>'products','api/v1/orders'=>'orders','api/v1/stock'=>'stock'][$route]??null;
            if(!$resource)throw new HttpError(404,'API adresi bulunamadı.');
            if(!in_array($method,['GET','POST'],true)||($resource==='stock'&&$method==='POST'))throw new HttpError(405,'Yöntem desteklenmiyor.');
            $token=(new ApiTokens($this->db))->authenticate((string)($_SERVER['HTTP_AUTHORIZATION']??''),$resource.'.'.($method==='POST'?'write':'read'));
            $tenant=(int)$token['tenant_id'];
            if($method==='POST'){
                if(Mode::saas($this->config)&&!$this->db->one("SELECT s.tenant_id FROM subscriptions s JOIN plans p ON p.id=s.plan_id AND p.active=1 WHERE s.tenant_id=? AND s.status IN ('active','trial') AND (s.ends_at IS NULL OR s.ends_at>NOW())",[$tenant]))throw new HttpError(403,'Aktif abonelik gerekli.');
                $input=json_decode($this->body(),true,512,JSON_THROW_ON_ERROR);
                if(!is_array($input))throw new HttpError(422,'Geçersiz JSON.');
                if($resource==='products')$id=(new Catalog($this->db,$this->config))->create($tenant,$input);
                else $id=(new Orders($this->db))->recordMany($tenant,'api',(string)($input['external_id']??''),$input['lines']??[],$input,(string)($input['status']??'pending'));
                $this->db->execute('INSERT INTO audit_log(tenant_id,user_id,action,detail) VALUES(?,NULL,?,?)',[$tenant,'api.'.$resource.'.create',(string)$id]);
                $this->response(['id'=>$id],201);
                return;
            }
            $after=max(0,(int)($_GET['after']??0));
            if($resource==='products')$rows=$this->db->all('SELECT id,sku,name,description,price,active FROM products WHERE tenant_id=? AND id>? ORDER BY id LIMIT 100',[$tenant,$after]);
            elseif($resource==='orders')$rows=$this->db->all('SELECT id,source,external_id,status,total,created_at FROM orders WHERE tenant_id=? AND id>? ORDER BY id LIMIT 100',[$tenant,$after]);
            else {
                $rows=$this->db->all('SELECT v.id,v.sku,COALESCE(SUM(i.quantity-i.reserved),0) available FROM variants v LEFT JOIN inventory i ON i.tenant_id=v.tenant_id AND i.variant_id=v.id WHERE v.tenant_id=? AND v.id>? GROUP BY v.id,v.sku ORDER BY v.id LIMIT 100',[$tenant,$after]);
            }
            $this->response(['data'=>$rows,'next_after'=>$rows?(int)end($rows)['id']:null]);
        }catch(HttpError $e){$this->response(['error'=>$e->getMessage()],$e->status);}
        catch(\InvalidArgumentException|\JsonException $e){$this->response(['error'=>$e->getMessage()],422);}
        catch(\Throwable $e){error_log('KodPazar API: '.get_class($e));$this->response(['error'=>'İşlem tamamlanamadı.'],500);}
    }
}
