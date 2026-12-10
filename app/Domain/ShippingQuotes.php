<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError,ModuleActorRevision};
use KodPazar\Modules\Registry;

final class ShippingQuotes
{
    public function __construct(private Database $db,private Registry $registry) {}

    public function queue(array $actor,string $module,int $connection,array $input): int
    {
        $tenant=(int)($actor['tenant_id']??0);
        if(($actor['role']??null)!=='owner')throw new HttpError(403,'Firma sahibi gerekli.');
        $payload=[];
        foreach(['origin_city','origin_district','destination_city','destination_district'] as $field){
            $value=$input[$field]??null;
            if(!is_string($value)||trim($value)===''||strlen($value)>100||preg_match('/[\x00-\x1f\x7f]/',$value))throw new HttpError(422,'Geçerli il ve ilçe gerekli.');
            $payload[$field]=trim($value);
        }
        $payload['desi']=ShippingTariffs::desi((string)($input['desi']??''));
        $weight=$input['weight']??'0';
        if(!is_string($weight)||!preg_match('/^\d{1,7}(\.\d{1,3})?$/D',$weight))throw new HttpError(422,'Geçersiz ağırlık.');
        $payload['weight']=$weight;
        return $this->db->transaction(function()use($tenant,$actor,$module,$connection,$payload){
            $revisions=new ModuleActorRevision($this->db);
            $identity=$revisions->lock($tenant,(int)$actor['id']);
            if(!$identity['active']||$identity['role']!=='owner')throw new HttpError(403,'Firma sahibi etkin değil.');
            $allowed=false;
            foreach($this->registry->connections($tenant,'shipping') as $account)if((int)$account['id']===$connection&&$account['module_id']===$module&&in_array('shipping_quote',$account['capabilities'],true))$allowed=true;
            if(!$allowed)throw new HttpError(404,'Fiyat sorgulama yeteneği bulunamadı.');
            $manifest=json_decode($this->registry->require($tenant,$module)['manifest'],true,512,JSON_THROW_ON_ERROR);
            $key=hash('sha256','shipping_quote|'.$tenant.'|'.$connection.'|'.bin2hex(random_bytes(24)));
            $this->db->execute('INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,?,?,?)',[$tenant,$connection,'shipping_quote',json_encode($payload,JSON_THROW_ON_ERROR),$key]);
            $job=$this->db->id();
            $this->db->execute('INSERT INTO module_job_authorizations(job_id,tenant_id,actor_id,module_id,page_id,module_version) VALUES(?,?,?,?,?,?)',[$job,$tenant,(int)$actor['id'],$module,'@integration',$manifest['version']]);
            $this->db->execute('INSERT INTO module_job_grants(job_id,actor_revision) VALUES(?,?)',[$job,$revisions->current((int)$actor['id'])]);
            return $job;
        });
    }

    public function apply(array $job,array $result): void
    {
        if($job['operation']!=='shipping_quote')return;
        $quote=$result['quote']??null;
        if(!$this->db->pdo->inTransaction()||($result['status']??null)!=='completed'||!is_array($quote)||array_diff(array_keys($quote),['reference','gross_amount','currency','valid_until'])||($quote['currency']??null)!=='TRY'||!is_string($quote['gross_amount']??null))throw new \RuntimeException('Invalid carrier quote.');
        $reference=IncomingDocuments::reference($quote['reference']??null);
        $gross=Money::decimal(Money::minor($quote['gross_amount']));
        $raw=$quote['valid_until']??null;
        if(!is_string($raw)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(Z|[+-]\d{2}:\d{2})$/D',$raw))throw new \RuntimeException('Invalid quote validity.');
        $until=new \DateTimeImmutable($raw);$errors=\DateTimeImmutable::getLastErrors();
        if(($errors&&($errors['warning_count']||$errors['error_count']))||$until->getTimestamp()<=time()||$until->getTimestamp()>time()+2592000)throw new \RuntimeException('Expired or invalid quote.');
        $request=json_decode($job['payload'],true,512,JSON_THROW_ON_ERROR);
        $data=['Referans'=>$reference,'KDV dahil tahmin (TL)'=>$gross,'Geçerlilik (UTC)'=>$until->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),'Güzergah'=>$request['origin_city'].' / '.$request['origin_district'].' → '.$request['destination_city'].' / '.$request['destination_district'],'Desi'=>$request['desi'],'Ağırlık'=>$request['weight']];
        $this->db->execute('INSERT INTO job_results(job_id,tenant_id,connection_id,result_json) VALUES(?,?,?,?)',[$job['id'],$job['tenant_id'],$job['connection_id'],json_encode($data,JSON_THROW_ON_ERROR)]);
    }
}
