<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Config,Database,HttpError};
use KodPazar\Modules\Registry;

final class FulfillmentRules
{
    public function __construct(private Database $db,private Registry $registry) {}

    private function account(int $tenant,int $connection,string $kind): array
    {
        $type=$kind==='shipment'?'shipping':'invoice';
        if(!in_array($kind,['shipment','invoice_review','e_dispatch'],true))throw new HttpError(422,'Geçersiz otomasyon türü.');
        foreach($this->registry->connections($tenant,$type) as $account){
            if((int)$account['id']===$connection&&in_array($type==='shipping'?'create_shipment':'create_document',$account['capabilities'],true))return $account;
        }
        throw new HttpError(404,'Etkin sağlayıcı bağlantısı bulunamadı.');
    }

    public function sources(int $tenant): array
    {
        $rows=[['id'=>'*','name'=>'Varsayılan (özel kural yoksa)'],['id'=>'manual','name'=>'Manuel sipariş'],['id'=>'api','name'=>'REST API']];
        foreach($this->registry->connections($tenant,'marketplace') as $a)$rows[]=['id'=>'connection:'.$a['id'],'name'=>$a['module_name'].' / '.$a['name']];
        return $rows;
    }

    public function save(int $tenant,string $source,int $connection,string $kind,bool $enabled): void
    {
        $automatic=$kind==='invoice_auto';
        if($automatic)$kind='invoice_review';
        $account=$this->account($tenant,$connection,$kind);
        if($automatic&&!in_array('taxpayer_lookup',$account['capabilities'],true))throw new HttpError(422,'Mükellef sorgulama yeteneği gerekli.');
        if(!in_array($source,array_column($this->sources($tenant),'id'),true))throw new HttpError(422,'Sipariş kaynağı geçersiz.');
        $this->db->transaction(function()use($tenant,$source,$connection,$kind,$enabled,$automatic){
            $this->db->execute('INSERT INTO fulfillment_rules(tenant_id,source_key,connection_id,kind,enabled) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE connection_id=VALUES(connection_id),enabled=VALUES(enabled)',[$tenant,$source,$connection,$kind,(int)$enabled]);
            $id=$this->db->one('SELECT id FROM fulfillment_rules WHERE tenant_id=? AND source_key=? AND kind=?',[$tenant,$source,$kind])['id'];
            if($automatic)$this->db->execute('INSERT IGNORE INTO invoice_lookup_rules(rule_id) VALUES(?)',[$id]);
            else $this->db->execute('DELETE FROM invoice_lookup_rules WHERE rule_id=?',[$id]);
        });
    }

    public function onPaid(int $tenant,int $order): void
    {
        $row=$this->db->one('SELECT source FROM orders WHERE tenant_id=? AND id=? AND status=?',[$tenant,$order,'paid']);
        if(!$row)return;
        $rules=$this->db->all("SELECT * FROM fulfillment_rules WHERE tenant_id=? AND source_key IN ('*',?) ORDER BY source_key='*' ASC,id",[$tenant,$row['source']]);
        $seen=[];
        foreach($rules as $rule){
            $kind=$rule['kind'];
            if(isset($seen[$kind]))continue;
            $seen[$kind]=true;
            if(!$rule['enabled'])continue;
            try{$account=$this->account($tenant,(int)$rule['connection_id'],$kind);}catch(HttpError $e){continue;}
            $this->db->execute('INSERT IGNORE INTO fulfillment_tasks(tenant_id,order_id,connection_id,kind) VALUES(?,?,?,?)',[$tenant,$order,$account['id'],$kind]);
            $task=$this->db->one('SELECT id,status FROM fulfillment_tasks WHERE tenant_id=? AND order_id=? AND kind=?',[$tenant,$order,$kind]);
            if($task['status']!=='pending')continue;
            if($kind==='invoice_review'&&!$this->db->one('SELECT rule_id FROM invoice_lookup_rules WHERE rule_id=?',[$rule['id']]))continue;
            // Legal invoice type is never inferred from tax number alone. Only shipment
            // and explicitly configured dispatch instructions are automatically queued.
            try{
                if($kind==='invoice_review')(new TaxpayerChecks($this->db,$this->registry))->queue($tenant,$account['module_id'],(int)$task['id'],true);
                else $this->queueTask($tenant,(int)$task['id'],$kind);
            }
            catch(HttpError|\InvalidArgumentException $e){
                $this->db->execute("UPDATE fulfillment_tasks SET status='review',reason=? WHERE tenant_id=? AND id=?",[$e->getMessage(),$tenant,$task['id']]);
                (new Events($this->db))->emit($tenant,'fulfillment.review',['order_id'=>$order,'task_id'=>(int)$task['id']]);
            }
        }
    }

    public function queueTask(int $tenant,int $id,string $kind,?string $module=null): void
    {
        $this->db->transaction(function()use($tenant,$id,$kind,$module){
            $task=$this->db->one("SELECT * FROM fulfillment_tasks WHERE tenant_id=? AND id=? AND status IN ('pending','review') FOR UPDATE",[$tenant,$id]);
            if(!$task)throw new HttpError(404,'Bekleyen işlem bulunamadı.');
            if($task['kind']==='invoice_review'?!in_array($kind,['e_invoice','e_archive'],true):$task['kind']!==$kind)throw new HttpError(422,'İşlem türü eşleşmiyor.');
            if($task['kind']==='invoice_review'){
                $required=(new TaxpayerChecks($this->db,$this->registry))->requiredKind($tenant,$id);
                if($required!==null&&$required!==$kind)throw new HttpError(422,'Belge türü sağlayıcı doğrulamasıyla eşleşmiyor.');
            }
            $a=$this->account($tenant,(int)$task['connection_id'],$task['kind']);
            if($module!==null&&$a['module_id']!==$module)throw new HttpError(404,'İşlem bu modüle ait değil.');
            (new Fulfillment($this->db,$this->registry))->enqueue($tenant,$a['module_id'],(int)$a['id'],(int)$task['order_id'],$kind);
            $this->db->execute("UPDATE fulfillment_tasks SET status='queued',reason='' WHERE tenant_id=? AND id=?",[$tenant,$id]);
        });
    }

    public function rows(int $tenant,string $module,string $table): array
    {
        $this->registry->require($tenant,$module);
        if(!in_array($table,['fulfillment_rules','fulfillment_tasks'],true))throw new \InvalidArgumentException('Invalid rule table.');
        $auto=$table==='fulfillment_rules'?',EXISTS(SELECT 1 FROM invoice_lookup_rules a WHERE a.rule_id=r.id) automatic_lookup':'';
        return $this->db->all("SELECT r.*,c.name account$auto FROM $table r JOIN connections c ON c.tenant_id=r.tenant_id AND c.id=r.connection_id WHERE r.tenant_id=? AND c.module_id=? AND c.active=1 ORDER BY r.id DESC LIMIT 200",[$tenant,$module]);
    }

    public function bulk(int $tenant,string $module,int $connection,array $orders,string $kind): array
    {
        $orders=BulkCatalog::ids($orders);
        $queued=0;$errors=[];
        foreach($orders as $id){
            try{(new Fulfillment($this->db,$this->registry))->enqueue($tenant,$module,$connection,$id,$kind);$queued++;}
            catch(HttpError|\InvalidArgumentException $e){$errors[]=['order'=>$id,'message'=>$e->getMessage()];}
        }
        return ['queued'=>$queued,'errors'=>$errors];
    }

    public static function paid(Database $db,int $tenant,int $order): void
    {
        $config=Config::read();
        if($config)(new self($db,new Registry($db,$config)))->onPaid($tenant,$order);
    }
}
