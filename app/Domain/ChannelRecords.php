<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\{Registry,IntegrationJobGrants};

final class ChannelRecords
{
    public function __construct(private Database $db,private Registry $registry) {}

    public function account(int $tenant,string $module,int $connection,?string $operation=null): array
    {
        foreach($this->registry->connections($tenant,'marketplace') as $a)
            if((int)$a['id']===$connection&&$a['module_id']===$module&&($operation===null||in_array($operation,$a['capabilities'],true)))return $a;
        throw new HttpError(404,'Etkin mağaza veya işlem bulunamadı.');
    }

    public function queue(int $tenant,string $module,int $connection,string $operation,string $cursor='',?array $actor=null): int
    {
        if(!isset(ChannelRecordData::OPERATIONS[$operation])||strlen($cursor)>500)throw new HttpError(422,'Geçersiz uzak sorgu.');
        try{$cursor=\KodPazar\Modules\ImportPagination::cursor($cursor);}
        catch(\RuntimeException $e){throw new HttpError(422,'Geçersiz uzak sayfa anahtarı.');}
        return $this->db->transaction(function()use($tenant,$module,$connection,$operation,$cursor,$actor){
            $grants=new IntegrationJobGrants($this->db,$this->registry);
            $revision=$actor===null?null:$grants->owner($tenant,$actor);
            $this->account($tenant,$module,$connection,$operation);
            $job=$this->insert($tenant,$connection,$operation,['cursor'=>$cursor]);
            if($actor!==null)$grants->attach($tenant,$module,$job,$actor,$revision);
            return $job;
        });
    }

    private function insert(int $tenant,int $connection,string $operation,array $payload): int
    {
        $key=hash('sha256',$tenant.'|'.$connection.'|'.$operation.'|'.bin2hex(random_bytes(24)));
        $this->db->execute('INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,?,?,?)',[$tenant,$connection,$operation,json_encode($payload,JSON_THROW_ON_ERROR),$key]);
        return $this->db->id();
    }

    public function stage(array $job,array $result): void
    {
        $kind=ChannelRecordData::OPERATIONS[$job['operation']]??null;
        if(!$kind)return;
        if(($result['status']??null)!=='completed'||!is_array($result['records']??null)||count($result['records'])>100)throw new \RuntimeException('Invalid channel result.');
        $seen=[];
        foreach($result['records'] as $row){
            $data=ChannelRecordData::normalize($kind,$row);
            if(isset($seen[$data['external_id']]))throw new \RuntimeException('Duplicate remote record.');
            $seen[$data['external_id']]=true;
            $this->db->execute('INSERT INTO channel_records(tenant_id,connection_id,kind,external_id,payload) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload),refreshed_at=NOW()',[$job['tenant_id'],$job['connection_id'],$kind,$data['external_id'],json_encode($data,JSON_THROW_ON_ERROR)]);
            if($kind==='settlement')(new ProviderSettlementReconciliation($this->db))->record($job,$data);
            if(in_array($kind,['category','brand'],true)){
                // Refresh the display link from persisted mappings, not from stale discovery state.
                $existing=$this->db->one('SELECT local_id FROM channel_records WHERE tenant_id=? AND connection_id=? AND kind=? AND external_id=?',[$job['tenant_id'],$job['connection_id'],$kind,$data['external_id']]);
                $mapped=$this->db->one('SELECT local_id FROM mappings WHERE tenant_id=? AND connection_id=? AND kind=? AND external_id=? ORDER BY (local_id=?) DESC,local_id LIMIT 1',[$job['tenant_id'],$job['connection_id'],$kind,$data['external_id'],$existing['local_id']??0]);
                $this->db->execute('UPDATE channel_records SET local_id=? WHERE tenant_id=? AND connection_id=? AND kind=? AND external_id=?',[$mapped['local_id']??null,$job['tenant_id'],$job['connection_id'],$kind,$data['external_id']]);
            }
        }
        $cursor=\KodPazar\Modules\ImportPagination::cursor($result['next_cursor']??'');
        $this->db->execute('INSERT INTO job_results(job_id,tenant_id,connection_id,result_json) VALUES(?,?,?,?)',[$job['id'],$job['tenant_id'],$job['connection_id'],json_encode(['Kayıt sayısı'=>count($result['records']),'Sonraki sayfa'=>$cursor],JSON_THROW_ON_ERROR)]);
    }

    public function rows(int $tenant,string $module): array
    {
        $this->registry->require($tenant,$module);
        return $this->db->all("SELECT r.*,c.name account,s.state reconciliation_state,s.local_net reconciliation_local_net,s.remote_received reconciliation_received,s.difference reconciliation_difference FROM channel_records r JOIN connections c ON c.tenant_id=r.tenant_id AND c.id=r.connection_id LEFT JOIN provider_settlement_checks s ON r.kind='settlement' AND s.tenant_id=r.tenant_id AND s.connection_id=r.connection_id AND s.external_id=r.external_id WHERE r.tenant_id=? AND c.module_id=? AND c.active=1 ORDER BY r.refreshed_at DESC,r.id DESC LIMIT 300",[$tenant,$module]);
    }

    public function locked(int $tenant,string $module,int $id,?string $kind=null): array
    {
        $row=$this->db->one('SELECT * FROM channel_records WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$id]);
        if(!$row||($kind!==null&&$row['kind']!==$kind))throw new HttpError(404,'Uzak kayıt bulunamadı.');
        $this->account($tenant,$module,(int)$row['connection_id']);
        return $row;
    }

    public function answer(int $tenant,string $module,int $id,string $answer,array $actor): int
    {
        $answer=trim($answer);
        if($answer===''||strlen($answer)>3000)throw new HttpError(422,'Yanıt metni gerekli.');
        return $this->db->transaction(function()use($tenant,$module,$id,$answer,$actor){
            $grants=new IntegrationJobGrants($this->db,$this->registry);
            $revision=$grants->owner($tenant,$actor);
            $row=$this->locked($tenant,$module,$id,'question');$this->account($tenant,$module,(int)$row['connection_id'],'answer_question');
            if(json_decode($row['payload'],true)['status']!=='open')throw new HttpError(409,'Soru açık değil.');
            if($this->db->one("SELECT id FROM jobs WHERE tenant_id=? AND connection_id=? AND operation='answer_question' AND status IN ('queued','running','review') AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.record_id'))=? LIMIT 1",[$tenant,$row['connection_id'],(string)$id]))throw new HttpError(409,'Önceki yanıt işlemi sonuçlanmadı.');
            $job=$this->insert($tenant,(int)$row['connection_id'],'answer_question',['record_id'=>$id,'external_id'=>$row['external_id'],'answer'=>$answer]);
            $grants->attach($tenant,$module,$job,$actor,$revision);
            return $job;
        });
    }

    public function applyAnswer(array $job,array $payload,array $result): void
    {
        if($job['operation']!=='answer_question')return;
        if(($result['status']??null)!=='completed'||($result['question_status']??null)!=='answered'||($result['external_id']??null)!==$payload['external_id'])throw new \RuntimeException('Question answer unconfirmed.');
        $row=$this->db->one("SELECT * FROM channel_records WHERE tenant_id=? AND connection_id=? AND id=? AND kind='question' FOR UPDATE",[$job['tenant_id'],$job['connection_id'],$payload['record_id']]);
        if(!$row||$row['external_id']!==$payload['external_id'])throw new \RuntimeException('Question identity changed.');
        $data=json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);
        if($data['status']==='closed')throw new \RuntimeException('Question already closed.');
        $data['status']='answered';$data['answer']=$payload['answer'];
        $this->db->execute('UPDATE channel_records SET payload=?,refreshed_at=NOW() WHERE tenant_id=? AND id=?',[json_encode($data,JSON_THROW_ON_ERROR),$job['tenant_id'],$row['id']]);
    }
}
