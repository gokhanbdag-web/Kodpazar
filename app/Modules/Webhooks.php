<?php
declare(strict_types=1);
namespace KodPazar\Modules;

use KodPazar\Core\{Database,HttpError,Security};

final class Webhooks
{
    public function __construct(private Database $db,private array $config,private Registry $registry) {}

    public function receive(int $connection,array $headers,string $body): int
    {
        if($connection<1||strlen($body)>1048576)throw new HttpError(400,'Geçersiz webhook.');
        $account=$this->db->one('SELECT c.* FROM connections c JOIN tenants t ON t.id=c.tenant_id AND t.active=1 WHERE c.id=? AND c.active=1',[$connection]);
        if(!$account)throw new HttpError(404,'Bağlantı bulunamadı.');
        $tenant=(int)$account['tenant_id'];
        $module=$this->registry->require($tenant,$account['module_id']);
        $manifest=json_decode($module['manifest'],true,512,JSON_THROW_ON_ERROR);
        if(!in_array('webhook_event',$manifest['capabilities'],true))throw new HttpError(404,'Webhook desteklenmiyor.');
        $adapter=require PackageManager::location($module['id'],$module['version']).'/adapter.php';
        if(!$adapter instanceof WebhookAdapter)throw new HttpError(404,'Webhook desteklenmiyor.');
        $credentials=json_decode(Security::decrypt($account['credentials'],$this->config['key']),true,512,JSON_THROW_ON_ERROR);
        $event=$adapter->verifyWebhook($credentials,$headers,$body);
        if(!$event||!is_string($event['event_id']??null)||trim($event['event_id'])===''||strlen($event['event_id'])>250||!is_array($event['payload']??null))throw new HttpError(401,'Webhook doğrulanamadı.');
        $payload=json_encode($event['payload'],JSON_THROW_ON_ERROR);
        if(strlen($payload)>1048576)throw new HttpError(422,'Webhook verisi çok büyük.');
        $hash=hash('sha256',$event['event_id']);
        return $this->db->transaction(function()use($tenant,$connection,$payload,$hash){
            $this->db->one('SELECT id FROM connections WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$connection]);
            $receipt=$this->db->one('SELECT job_id FROM webhook_receipts WHERE tenant_id=? AND connection_id=? AND event_hash=?',[$tenant,$connection,$hash]);
            if($receipt)return (int)$receipt['job_id'];
            $dedupe=hash('sha256','webhook|'.$tenant.'|'.$connection.'|'.$hash);
            $this->db->execute('INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,?,?,?)',[$tenant,$connection,'webhook_event',$payload,$dedupe]);
            $id=$this->db->id();
            $this->db->execute('INSERT INTO webhook_receipts(tenant_id,connection_id,event_hash,job_id) VALUES(?,?,?,?)',[$tenant,$connection,$hash,$id]);
            return $id;
        });
    }
}
