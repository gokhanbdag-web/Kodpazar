<?php
declare(strict_types=1);
namespace KodPazar\Modules;

use KodPazar\Core\{Database,HttpError};

final class Actions
{
    private const RESERVED=['publish_product','sync_stock','sync_price','create_document','create_shipment','webhook_event','test_connection','import_products','import_orders','document_status','cancel_document','shipment_status','cancel_shipment','domain_event','listing_status','update_product','unpublish_product','republish_product','create_return_shipment','return_shipment_status','cancel_return_shipment','taxpayer_lookup','create_partial_shipment','partial_shipment_status','cancel_partial_shipment','discover_categories','discover_brands','import_questions','import_campaigns','import_returns','import_settlements','answer_question','import_documents','dispute_document','create_return_document','deliver_invoice','document_exchange_status','shipping_quote'];

    public function __construct(private Database $db,private Registry $registry) {}

    public static function systemOperation(string $operation): bool
    {
        return in_array($operation,self::RESERVED,true);
    }

    public static function validate($actions,array $capabilities): array
    {
        if(!is_array($actions)||count($actions)>40)throw new \InvalidArgumentException('Geçersiz modül işlemleri.');
        $keys=[];
        foreach($actions as $action){
            $operation=$action['operation']??null;
            if(!is_array($action)||!is_string($operation)||isset($keys[$operation])||!in_array($operation,$capabilities,true)||in_array($operation,self::RESERVED,true)||!is_string($action['label']??null)||trim($action['label'])===''||strlen($action['label'])>120)throw new \InvalidArgumentException('Geçersiz modül işlem tanımı.');
            $fields=$action['fields']??[];
            WarehouseActionScope::validate($action);
            if(!is_array($fields)||count($fields)>20)throw new \InvalidArgumentException('Geçersiz işlem alanı.');
            foreach($fields as $key=>$field){
                if(!is_string($key)||!preg_match('/^[a-z][a-z0-9_]{1,39}$/D',$key)||!is_array($field)||!is_string($field['label']??null)||strlen($field['label'])>120||!in_array($field['type']??'text',['text','number','date'],true))throw new \InvalidArgumentException('Geçersiz işlem alanı.');
            }
            $keys[$operation]=true;
        }
        return array_values($actions);
    }

    public function queue(int $tenant,string $module,int $connection,string $operation,array $values,?array $scope=null,?array $actor=null,?string $page=null): int
    {
        $manifest=json_decode($this->registry->require($tenant,$module)['manifest'],true,512,JSON_THROW_ON_ERROR);
        $allowed=false;
        foreach($this->registry->connections($tenant) as $row)if((int)$row['id']===$connection&&$row['module_id']===$module&&in_array($operation,$row['capabilities'],true))$allowed=true;
        if(!$allowed)throw new HttpError(403,'Bağlantı veya işlem yetkisi bulunamadı.');
        $definition=null;
        if($operation==='test_connection')$definition=['fields'=>[]];
        else foreach($manifest['actions']??[] as $action)if($action['operation']===$operation)$definition=$action;
        if($definition===null)throw new HttpError(404,'Modül işlemi bulunamadı.');
        WarehouseActionScope::enforce($this->db,$tenant,$definition,$values,$scope);
        $payload=[];
        foreach($definition['fields']??[] as $key=>$field){
            $value=trim((string)($values[$key]??''));
            if((($field['required']??true)&&$value==='')||strlen($value)>4096)throw new \InvalidArgumentException('Geçersiz işlem alanı: '.$field['label']);
            if($value!==''&&($field['type']??'text')==='number'&&!preg_match('/^-?\d{1,12}(\.\d{1,4})?$/D',$value))throw new \InvalidArgumentException('Geçersiz sayı.');
            if($value!==''&&($field['type']??'text')==='date'){
                $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$value);
                if(!$date||$date->format('Y-m-d')!==$value)throw new \InvalidArgumentException('Geçersiz tarih.');
            }
            $payload[$key]=$value;
        }
        $key=hash('sha256',$tenant.'|'.$connection.'|'.$operation.'|'.bin2hex(random_bytes(32)));
        return $this->db->transaction(function()use($tenant,$module,$connection,$operation,$payload,$key,$actor,$page,$manifest){
            if(($actor===null)!==($page===null)||($actor===null&&$operation!=='test_connection'))throw new HttpError(403,'Etkileşimli işlem için hesap yetkisi gerekli.');
            $revision=null;
            if($actor!==null){
                $epochs=new \KodPazar\Core\ModuleActorRevision($this->db);
                $principal=$epochs->lock($tenant,(int)$actor['id']);
                if(!$principal['active']||$principal['role']!==($actor['role']??null))throw new HttpError(403,'İşlem kullanıcısı etkin değil.');
                $revision=$epochs->current((int)$actor['id']);
            }
            $this->db->execute('INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,?,?,?)',[$tenant,$connection,$operation,json_encode($payload,JSON_THROW_ON_ERROR),$key]);
            $id=$this->db->id();
            if($actor!==null){
                $this->db->execute('INSERT INTO module_job_authorizations(job_id,tenant_id,actor_id,module_id,page_id,module_version) VALUES(?,?,?,?,?,?)',[$id,$tenant,(int)$actor['id'],$module,$page,$manifest['version']]);
                $this->db->execute('INSERT INTO module_job_grants(job_id,actor_revision) VALUES(?,?)',[$id,$revision]);
                (new JobAuthorization($this->db,$this->registry))->enforce(['id'=>$id,'tenant_id'=>$tenant,'connection_id'=>$connection,'operation'=>$operation],$module,$manifest,$payload);
            }
            return $id;
        });
    }

    public static function resultData(array $result): array
    {
        $data=$result['data']??[];
        if(!is_array($data)||count($data)>50)throw new \InvalidArgumentException('Geçersiz işlem sonucu.');
        foreach($data as $key=>$value){
            if(!is_string($key)||strlen($key)>100||(!is_string($value)&&!is_int($value)&&!is_bool($value)&&$value!==null)||strlen((string)$value)>2000)throw new \InvalidArgumentException('Geçersiz sonuç alanı.');
        }
        return $data;
    }

    public function record(array $job,array $manifest,array $result): void
    {
        $operations=array_column($manifest['actions']??[],'operation');
        if($job['operation']!=='test_connection'&&!in_array($job['operation'],$operations,true))return;
        if(($result['status']??null)!=='completed')throw new \RuntimeException('Modül işlemi doğrulanmadı.');
        $data=self::resultData($result);
        $this->db->execute('INSERT INTO job_results(job_id,tenant_id,connection_id,result_json) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE result_json=VALUES(result_json)',[$job['id'],$job['tenant_id'],$job['connection_id'],json_encode($data,JSON_THROW_ON_ERROR)]);
    }
}
