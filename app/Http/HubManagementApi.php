<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Domain\{HubCapabilities,HubCatalogExport,HubDelegation,HubEventOutbox,HubManagement,HubServiceIdentity,HubStockAuthority,HubStockProjection};

final class HubManagementApi
{
    public function __construct(private Database $db,private array $config){}

    public function dispatch(string $action,array $input): array
    {
        $audience=$this->config['hub_audience']??null;
        if(!is_string($audience)||$audience==='')throw new HttpError(503,'Hub servis girişi yapılandırılmamış.');
        $identity=new HubServiceIdentity($this->db,$audience);
        $delegation=new HubDelegation($this->db,$identity);
        $hub=new HubCapabilities($this->db,$delegation);
        if(!is_array($input['assertion']??null))throw new HttpError(403,'Servis doğrulaması gerekli.');
        $claim=$input['assertion'];
        $signature=HubManagementInput::signature($input['signature']??null);
        if(in_array($action,['events-pull','events-ack'],true)){
            HubManagementInput::keys($input,['assertion','signature','arguments']);
            if(!is_array($input['arguments']))throw new HttpError(422,'H06 olay alanları gerekli.');
            if($action==='events-pull'){
                HubManagementInput::keys($input['arguments'],['limit']);
                $args=['limit'=>ApiInput::integer($input['arguments']['limit'],'limit',1,1)];
            }else{
                HubManagementInput::keys($input['arguments'],['event_id','sequence','payload_digest','lease_token']);
                $eventId=HubManagementInput::string($input['arguments']['event_id'],32);
                $digest=HubManagementInput::string($input['arguments']['payload_digest'],64);
                $lease=HubManagementInput::string($input['arguments']['lease_token'],32);
                if(!preg_match('/\A[a-f0-9]{32}\z/D',$eventId)||!preg_match('/\A[a-f0-9]{64}\z/D',$digest)||!preg_match('/\A[a-f0-9]{32}\z/D',$lease))
                    throw new HttpError(422,'H06 olay teyit kimliği geçersiz.');
                $args=['event_id'=>$eventId,'sequence'=>ApiInput::integer($input['arguments']['sequence'],'sequence',1),'payload_digest'=>$digest,'lease_token'=>$lease];
            }
            return (new HubEventOutbox($this->db,$this->config,$identity))->signed($claim,$signature,$action,$args);
        }
        if(in_array($action,['catalog-categories','catalog-attributes','catalog-values','catalog-snapshot','catalog-ack','catalog-receipt'],true)){
            HubManagementInput::keys($input,['assertion','signature','arguments']);
            if(!is_array($input['arguments']))throw new HttpError(422,'Katalog işlem alanları gerekli.');
            return (new HubCatalogExport($this->db,$identity))->signed($claim,$signature,$action,HubManagementInput::arguments($action,$input['arguments']));
        }
        if(in_array($action,['projection-fetch','projection-close','order-request','order-status','order-event'],true)){
            HubManagementInput::keys($input,['assertion','signature','arguments']);
            if(!is_array($input['arguments']))throw new HttpError(422,'Hedef işlem alanları gerekli.');
            return (new HubStockProjection($this->db,$hub,$identity))->targetSigned($claim,$signature,$action,HubManagementInput::arguments($action,$input['arguments']));
        }
        $subject=HubManagementInput::string($input['subject']??null);
        switch($action){
            case 'provision':
                HubManagementInput::keys($input,['assertion','signature','subject','sector_id','external_id','company','request_id']);
                return ['binding_id'=>$delegation->provision($claim,$signature,ApiInput::integer($input['sector_id'],'sector_id'),HubManagementInput::string($input['external_id']),$subject,HubManagementInput::string($input['company'],720),HubManagementInput::string($input['request_id']))];
            case 'delegate':
                HubManagementInput::keys($input,['assertion','signature','subject','binding_id','sector_id','connection_id','scope','ttl']);
                return ['grant'=>$delegation->approveService($claim,$signature,ApiInput::integer($input['binding_id'],'binding_id'),ApiInput::integer($input['sector_id'],'sector_id'),ApiInput::integer($input['connection_id'],'connection_id'),$subject,HubManagementInput::string($input['scope'],32),ApiInput::integer($input['ttl'],'ttl',1,300))];
            case 'delegate-revoke':
                HubManagementInput::keys($input,['assertion','signature','subject','grant']);
                $delegation->revokeService($claim,$signature,HubManagementInput::string($input['grant'],32),$subject);
                return ['revoked'=>true];
            case 'credential-put':
                HubManagementInput::keys($input,['assertion','signature','subject','grant','kind','secret','revision']);
                if(!is_array($input['secret']))throw new HttpError(422,'Kimlik bilgisi alanları gerekli.');
                return \KodPazar\Domain\HubCredentialVault::fromEnvironment($this->db,$delegation)->put($claim,$signature,HubManagementInput::string($input['grant'],32),$subject,HubManagementInput::string($input['kind'],16),$input['secret'],ApiInput::integer($input['revision'],'revision',0),[$hub,'credentialAdmission']);
            case 'discover':
                HubManagementInput::keys($input,['assertion','signature','subject','grant','client_version']);
                return $hub->discover($claim,$signature,HubManagementInput::string($input['grant'],32),$subject,HubManagementInput::string($input['client_version'],32));
            case 'projection-stage':case 'source-cutoff':case 'source-reconcile':case 'source-order-list':case 'source-order-confirm':case 'source-order-event':
                HubManagementInput::keys($input,['assertion','signature','subject','grant','client_version','arguments']);
                if(!is_array($input['arguments']))throw new HttpError(422,'Projeksiyon işlem alanları gerekli.');
                return (new HubStockProjection($this->db,$hub,$identity))->signed($claim,$signature,HubManagementInput::string($input['grant'],32),$subject,HubManagementInput::string($input['client_version'],32),$action,HubManagementInput::arguments($action,$input['arguments']));
            case 'source-recover':
                HubManagementInput::keys($input,['assertion','signature','subject','grant','client_version','arguments']);
                if(!is_array($input['arguments']))throw new HttpError(422,'Stok kurtarma alanları gerekli.');
                return (new HubStockAuthority($this->db,$hub))->recoverSigned($claim,$signature,HubManagementInput::string($input['grant'],32),$subject,HubManagementInput::string($input['client_version'],32),HubManagementInput::arguments($action,$input['arguments']));
            case 'source-enroll':
                HubManagementInput::keys($input,['assertion','signature','subject','grant','client_version','arguments']);
                if(!is_array($input['arguments']))throw new HttpError(422,'Stok kaynağı alanları gerekli.');
                return (new HubStockAuthority($this->db,$hub))->registerSigned($claim,$signature,HubManagementInput::string($input['grant'],32),$subject,HubManagementInput::string($input['client_version'],32),HubManagementInput::arguments($action,$input['arguments']));
            case 'authority-snapshot':
                HubManagementInput::keys($input,['assertion','signature','subject','grant','client_version','arguments']);
                if(!is_array($input['arguments']))throw new HttpError(422,'Hub işlem alanları gerekli.');
                $args=HubManagementInput::arguments($action,$input['arguments']);
                return (new HubStockAuthority($this->db,$hub))->signed($claim,$signature,HubManagementInput::string($input['grant'],32),$subject,HubManagementInput::string($input['client_version'],32),$args);
            case 'targets':case 'preview':case 'approve':case 'revoke':
                HubManagementInput::keys($input,['assertion','signature','subject','grant','client_version','arguments']);
                if(!is_array($input['arguments']))throw new HttpError(422,'Hub işlem alanları gerekli.');
                $args=HubManagementInput::arguments($action,$input['arguments']);
                return (new HubManagement($this->db,$hub))->signed($claim,$signature,HubManagementInput::string($input['grant'],32),$subject,HubManagementInput::string($input['client_version'],32),$action,$args);
            default:throw new HttpError(404,'Hub API adresi bulunamadı.');
        }
    }
}
