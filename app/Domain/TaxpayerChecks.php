<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\Registry;

final class TaxpayerChecks
{
    public function __construct(private Database $db,private Registry $registry) {}

    public function queue(int $tenant,string $module,int $task,bool $automatic=false): int
    {
        return $this->db->transaction(function()use($tenant,$module,$task,$automatic){
            $row=$this->db->one("SELECT t.*,d.tax_number FROM fulfillment_tasks t JOIN order_details d ON d.tenant_id=t.tenant_id AND d.order_id=t.order_id JOIN orders o ON o.tenant_id=t.tenant_id AND o.id=t.order_id WHERE t.tenant_id=? AND t.id=? AND t.kind='invoice_review' AND t.status IN ('pending','review') AND o.status='paid' FOR UPDATE",[$tenant,$task]);
            if(!$row)throw new HttpError(404,'Bekleyen fatura doğrulama görevi bulunamadı.');
            $allowed=false;
            foreach($this->registry->connections($tenant,'invoice') as $a)if((int)$a['id']===(int)$row['connection_id']&&$a['module_id']===$module&&in_array('taxpayer_lookup',$a['capabilities'],true))$allowed=true;
            if(!$allowed)throw new HttpError(403,'Mükellef sorgulama yeteneği yok.');
            if(!preg_match('/^\d{10,11}$/D',$row['tax_number']))throw new HttpError(422,'Mükellef sorgusu için geçerli 10 veya 11 haneli kimlik gerekli.');
            if($this->db->one("SELECT x.id FROM taxpayer_checks x JOIN jobs j ON j.id=x.job_id WHERE x.tenant_id=? AND x.task_id=? AND j.status IN ('queued','running','review')",[$tenant,$task]))throw new HttpError(409,'Mevcut mükellef sorgusu sonuçlanmadı.');
            $payload=json_encode(['task_id'=>$task,'order_id'=>(int)$row['order_id'],'tax_number'=>$row['tax_number']],JSON_THROW_ON_ERROR);
            $key=hash('sha256',$tenant.'|taxpayer_lookup|'.$task.'|'.bin2hex(random_bytes(24)));
            $this->db->execute('INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,?,?,?)',[$tenant,$row['connection_id'],'taxpayer_lookup',$payload,$key]);
            $job=$this->db->id();
            $this->db->execute('INSERT INTO taxpayer_checks(tenant_id,task_id,job_id,connection_id,automatic) VALUES(?,?,?,?,?)',[$tenant,$task,$job,$row['connection_id'],(int)$automatic]);
            $this->db->execute("UPDATE fulfillment_tasks SET status='lookup_queued',reason='' WHERE tenant_id=? AND id=?",[$tenant,$task]);
            return $job;
        });
    }

    private function automaticStillAllowed(int $tenant,int $order,int $connection): bool
    {
        $row=$this->db->one("SELECT r.connection_id,r.enabled,a.rule_id FROM orders o JOIN fulfillment_rules r ON r.tenant_id=o.tenant_id AND r.source_key IN ('*',o.source) AND r.kind='invoice_review' LEFT JOIN invoice_lookup_rules a ON a.rule_id=r.id WHERE o.tenant_id=? AND o.id=? AND o.status='paid' ORDER BY r.source_key='*' ASC LIMIT 1",[$tenant,$order]);
        return $row&&$row['enabled']&&$row['rule_id']!==null&&(int)$row['connection_id']===$connection;
    }

    public function apply(array $job,array $payload,array $result): void
    {
        if($job['operation']!=='taxpayer_lookup')return;
        $tenant=(int)$job['tenant_id'];
        $check=$this->db->one('SELECT * FROM taxpayer_checks WHERE tenant_id=? AND connection_id=? AND job_id=? FOR UPDATE',[$tenant,$job['connection_id'],$job['id']]);
        $state=$result['taxpayer_status']??null;$reference=$result['reference']??null;
        if(!$check||($result['status']??null)!=='completed'||!in_array($state,['registered','not_registered','unknown'],true)||!is_string($reference)||strlen($reference)>190||($state!=='unknown'&&trim($reference)===''))throw new \RuntimeException('Unverified taxpayer response.');
        $task=$this->db->one('SELECT t.*,d.tax_number FROM fulfillment_tasks t JOIN order_details d ON d.tenant_id=t.tenant_id AND d.order_id=t.order_id WHERE t.tenant_id=? AND t.id=? FOR UPDATE',[$tenant,$check['task_id']]);
        if(!$task||$task['status']!=='lookup_queued'||$task['tax_number']!==$payload['tax_number'])throw new \RuntimeException('Taxpayer task changed.');
        $this->db->execute('UPDATE taxpayer_checks SET status=?,provider_reference=?,checked_at=NOW() WHERE id=?',[$state,$reference,$check['id']]);
        $kind=['registered'=>'e_invoice','not_registered'=>'e_archive'][$state]??null;
        $reason=$kind?'Sağlayıcı doğrulaması: '.$kind:'Mükellef durumu belirsiz; otomatik fatura oluşturulmadı.';
        $this->db->execute("UPDATE fulfillment_tasks SET status='review',reason=? WHERE tenant_id=? AND id=?",[$reason,$tenant,$task['id']]);
        if($kind&&$check['automatic']&&$this->automaticStillAllowed($tenant,(int)$task['order_id'],(int)$task['connection_id'])){
            try{(new FulfillmentRules($this->db,$this->registry))->queueTask($tenant,(int)$task['id'],$kind);}
            catch(HttpError|\InvalidArgumentException $e){$this->db->execute('UPDATE fulfillment_tasks SET reason=? WHERE tenant_id=? AND id=?',[$e->getMessage(),$tenant,$task['id']]);}
        }
    }

    public function requiredKind(int $tenant,int $task): ?string
    {
        $row=$this->db->one('SELECT status FROM taxpayer_checks WHERE tenant_id=? AND task_id=? ORDER BY id DESC LIMIT 1',[$tenant,$task]);
        return ['registered'=>'e_invoice','not_registered'=>'e_archive'][$row['status']??'']??null;
    }

    public function fail(array $job): void
    {
        if($job['operation']!=='taxpayer_lookup')return;
        $this->db->execute("UPDATE taxpayer_checks SET status='review' WHERE tenant_id=? AND job_id=?",[$job['tenant_id'],$job['id']]);
        $this->db->execute("UPDATE fulfillment_tasks t JOIN taxpayer_checks x ON x.tenant_id=t.tenant_id AND x.task_id=t.id SET t.status='review',t.reason='Mükellef sorgusu doğrulanamadı.' WHERE x.tenant_id=? AND x.job_id=? AND t.status='lookup_queued'",[$job['tenant_id'],$job['id']]);
    }
}
