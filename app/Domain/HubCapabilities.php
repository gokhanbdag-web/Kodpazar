<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Auth,Config,Database,HttpError,Mode};
use KodPazar\Modules\{Registry,SectorSchemas,UniversalRegistry,UniversalSchema};

/** Internal discovery/validation only. The H02 read grant is not a provider mutation or migration grant. */
final class HubCapabilities
{
    public function __construct(private Database $db,private HubDelegation $delegation){}

    public function discover(array $assertion,string $signature,string $grant,string $subject,string $clientVersion): array
    {
        return $this->delegation->run($assertion,$signature,$grant,$subject,'connection.read',
            json_encode(['sdk.discovery',$clientVersion],JSON_THROW_ON_ERROR),
            fn(array $row)=>$this->metadata($row,$clientVersion));
    }

    /** Validates an exact signed envelope. No adapter dispatch or credential access is performed. */
    public function validate(array $assertion,string $signature,string $grant,string $subject,string $clientVersion,string $operation,string $json): array
    {
        return $this->delegation->run($assertion,$signature,$grant,$subject,'connection.read',
            json_encode(['sdk.validate',$clientVersion,$operation,hash('sha256',$json)],JSON_THROW_ON_ERROR),
            function(array $row)use($clientVersion,$operation,$json){
                $metadata=$this->metadata($row,$clientVersion);
                $op=$metadata['operations'][$operation]??null;
                if(!$op)throw new HttpError(403,'SDK capability denied.');
                try{
                    if(strlen($json)>$op['max_bytes'])UniversalSchema::fail();
                    $schemas=new SectorSchemas();
                    $schemas->register($metadata['sector'],$metadata['schema_version'],$metadata['extension_schema']);
                    $envelope=$schemas->envelope($json,$metadata['sector'],$metadata['schema_version'],$op['schema']);
                    if($op['extension_required']&&!$envelope->extensions)UniversalSchema::fail();
                    foreach(['product'=>'products','category'=>'categories','country'=>'countries'] as $field=>$allowed){
                        if(isset($envelope->payload->{$field})&&!in_array($envelope->payload->{$field},$metadata[$allowed],true))throw new HttpError(403,'SDK capability denied.');
                    }
                    return ['validated'=>true,'digest'=>hash('sha256',$json),'operation'=>$operation];
                }catch(\InvalidArgumentException $e){throw new HttpError(422,'SDK contract invalid.');}
            });
    }

    /** Independent local Core owner uses the same registry and policy. No client-provided role/tenant. */
    public function discoverLocal(int $connection,string $sector,string $clientVersion): array
    {
        return $this->db->transaction(function()use($connection,$sector,$clientVersion){
            $owner=(new Auth($this->db))->user();
            if(!$owner||$owner['role']!=='owner')throw new HttpError(403,'SDK capability denied.');
            $tenant=(int)$owner['tenant_id'];
            $row=$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1 FOR SHARE',[$tenant]);
            $s=$this->db->one('SELECT id FROM hub_sector_profiles WHERE namespace=? AND active=1 FOR SHARE',[$sector]);
            if(!$row||!$s||$this->db->one('SELECT connection_id FROM hub_connection_bindings WHERE connection_id=? FOR SHARE',[$connection]))throw new HttpError(403,'SDK capability denied.');
            return $this->metadata(['app_id'=>0,'binding_id'=>0,'tenant_id'=>$tenant,'sector_id'=>(int)$s['id'],'connection_id'=>$connection],$clientVersion);
        });
    }

    /** Management admission for an already bound connection; never the independent-local bypass. */
    public function manageLocal(int $connection,string $clientVersion,callable $operation)
    {
        return $this->db->transaction(function()use($connection,$clientVersion,$operation){
            $owner=(new Auth($this->db))->user();
            if(!$owner||$owner['role']!=='owner')throw new HttpError(403,'Hub yönetim yetkisi yok.');
            $tenant=(int)$owner['tenant_id'];
            $row=$this->db->one('SELECT h.binding_id,h.tenant_id,h.connection_id,h.sector_id,b.app_id,a.revision app_revision,b.revision binding_revision FROM hub_connection_bindings h JOIN hub_tenant_bindings b ON b.id=h.binding_id AND b.tenant_id=h.tenant_id JOIN hub_applications a ON a.id=b.app_id WHERE h.connection_id=? AND h.tenant_id=? AND h.active=1',[$connection,$tenant]);
            if(!$row)throw new HttpError(403,'Hub bağlantısı yetkili değil.');
            (new CoreApplicationConnections($this->db))->requireConnection((int)$row['app_id'],(int)$row['binding_id'],$tenant,(int)$row['sector_id'],$connection,(int)$row['app_revision'],(int)$row['binding_revision']);
            $row['owner_id']=(int)$owner['id'];
            return $operation($row,$this->metadata($row,$clientVersion));
        });
    }

    /** The caller chooses an allowlisted route; a read grant can never approve a target. */
    public function manageSigned(array $assertion,string $signature,string $grant,string $subject,string $clientVersion,string $action,array $arguments,callable $operation)
    {
        if(!in_array($action,['targets','preview','approve','revoke'],true))throw new HttpError(403,'Hub yönetim işlemi geçersiz.');
        $scope=in_array($action,['approve','revoke'],true)?'category.manage':'connection.read';
        $payload=json_encode(['h04.management',$clientVersion,$action,$arguments],JSON_THROW_ON_ERROR);
        return $this->delegation->run($assertion,$signature,$grant,$subject,$scope,$payload,
            fn(array $row)=>$operation($row,$this->metadata($row,$clientVersion)));
    }

    /** Exact H05 source snapshot scope: cannot be substituted for discovery or H04 category approval. */
    public function stockSigned(array $assertion,string $signature,string $grant,string $subject,string $clientVersion,array $arguments,callable $operation): array
    {
        $payload=json_encode(['h05.stock.snapshot',$clientVersion,$arguments],JSON_THROW_ON_ERROR);
        return $this->delegation->run($assertion,$signature,$grant,$subject,'stock.write',$payload,
            fn(array $row)=>$operation($row,$this->metadata($row,$clientVersion)));
    }

    /** Service-owner enrollment has a distinct, domain-separated signed payload; it cannot replay a snapshot. */
    public function stockEnrollSigned(array $assertion,string $signature,string $grant,string $subject,string $clientVersion,array $arguments,callable $operation): array
    {
        $payload=json_encode(['h05.stock.enroll',$clientVersion,$arguments],JSON_THROW_ON_ERROR);
        return $this->delegation->run($assertion,$signature,$grant,$subject,'stock.write',$payload,
            fn(array $row)=>$operation($row,$this->metadata($row,$clientVersion)));
    }

    /** Service-owner recovery is separate from registration or stock staging. */
    public function stockRecoverSigned(array $assertion,string $signature,string $grant,string $subject,string $clientVersion,array $arguments,callable $operation): array
    {
        $payload=json_encode(['h05.stock.recover',$clientVersion,$arguments],JSON_THROW_ON_ERROR);
        return $this->delegation->run($assertion,$signature,$grant,$subject,'stock.write',$payload,
            fn(array $row)=>$operation($row,$this->metadata($row,$clientVersion)));
    }

    /** H05 allocation and source cutoff are explicit, separate from read and source staging. */
    public function projectionSigned(array $assertion,string $signature,string $grant,string $subject,string $clientVersion,string $action,array $arguments,callable $operation): array
    {
        if(!in_array($action,['projection-stage','source-cutoff','source-reconcile','source-order-list','source-order-confirm','source-order-event'],true))throw new HttpError(403,'Projeksiyon işlemi geçersiz.');
        $payload=json_encode(['h05.projection',$clientVersion,$action,$arguments],JSON_THROW_ON_ERROR);
        return $this->delegation->run($assertion,$signature,$grant,$subject,'projection.write',$payload,
            fn(array $row)=>$operation($row,$this->metadata($row,$clientVersion)));
    }

    /** An internal same-binding connection check; the request never supplies an authority context. */
    public function relatedMetadata(array $context,int $connection,string $clientVersion): array
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Related SDK context requires transaction.');
        (new CoreApplicationConnections($this->db))->requireConnection((int)$context['app_id'],(int)$context['binding_id'],(int)$context['tenant_id'],(int)$context['sector_id'],$connection,(int)$context['app_revision'],(int)$context['binding_revision']);
        return $this->metadata(array_replace($context,['connection_id'=>$connection]),$clientVersion);
    }

    /** Called only in the signed vault operation transaction. */
    public function credentialAdmission(array $row,string $kind): void
    {
        $meta=$this->metadata($row,'1');
        if($meta['auth']!==$kind)throw new HttpError(403,'Kimlik bilgisi türü yetkili değil.');
    }

    private function metadata(array $row,string $clientVersion): array
    {
        $config=Config::read()??[];
        if(!$this->db->pdo->inTransaction())throw new \LogicException('SDK entitlement lock requires transaction.');
        $denied=static function():void {throw new HttpError(403,'SDK capability denied.');};
        try{
            UniversalSchema::version($clientVersion);
            $tenant=(int)$row['tenant_id'];$connection=(int)$row['connection_id'];
            $c=$this->db->one('SELECT module_id FROM connections WHERE id=? AND tenant_id=? AND active=1 FOR SHARE',[$connection,$tenant]);
            $s=$this->db->one('SELECT namespace,schema_version FROM hub_sector_profiles WHERE id=? AND active=1 FOR SHARE',[$row['sector_id']]);
            if(!$c||!$s)$denied();
            $modules=new Registry($this->db,$config);
            $modules->lockEntitlements($tenant,$c['module_id']);
            $module=$modules->require($tenant,$c['module_id']);
            // Configuration is private server policy, never request data. No implicit wildcard grants.
            $sdk=$config['universal_sdk']??null;
            if(!is_array($sdk)||!is_array($sdk['registry']??null)||!is_array($sdk['grants']??null))$denied();
            $registry=new UniversalRegistry($sdk['registry']);
            $profile=$registry->profile($module);
            $key=implode(':',[$row['app_id'],$row['binding_id'],$tenant,$row['sector_id'],$connection]);
            $policy=$sdk['grants'][$key]??null;
            if(!$profile||!is_array($policy))$denied();
            UniversalSchema::keys($policy,['module','module_version','application','sector','tenant','role','provider','countries','products','categories','mode','quota']);
            $mode=Mode::packages($config)?'saas':(Mode::saas($config)?'saas-free':'personal');
            if($policy['module']!==$module['id']||$policy['module_version']!==$module['version']||$policy['mode']!==$mode||
                ($profile['sectors'][$s['namespace']]??null)!==$s['schema_version']||version_compare($clientVersion,$profile['min_client'],'<'))$denied();
            $schemas=SectorSchemas::standard();
            foreach($sdk['additional_schemas']??[] as $namespace=>$versions){
                foreach($versions as $version=>$schema)$schemas->register($namespace,(string)$version,$schema);
            }
            $extensionSchema=$schemas->get($s['namespace'],$s['schema_version']);
            foreach(['application','sector','tenant','role','provider','countries','products','categories'] as $k)UniversalRegistry::names($policy[$k]);
            if(!is_int($policy['quota'])||$policy['quota']<1)$denied();
            $effective=array_values(array_intersect(array_keys($profile['operations']),$policy['application'],$policy['sector'],$policy['tenant'],$policy['role'],$policy['provider']));
            $countries=array_values(array_intersect($profile['countries'],$policy['countries']));
            $products=array_values(array_intersect($profile['products'],$policy['products']));
            $categories=array_values(array_intersect($profile['categories'],$policy['categories']));
            if(!$effective||!$countries||!$products||!$categories)$denied();
            return ['module'=>$module['id'],'type'=>$profile['type'],'type_version'=>$profile['type_version'],'module_version'=>$module['version'],
                'metadata_version'=>$profile['metadata_version'],'min_client'=>$profile['min_client'],'sector'=>$s['namespace'],'schema_version'=>$s['schema_version'],
                'extension_schema'=>$extensionSchema,'auth'=>$profile['auth'],'fields'=>$profile['fields'],'operations'=>array_intersect_key($profile['operations'],array_fill_keys($effective,true)),
                'countries'=>$countries,'products'=>$products,'categories'=>$categories,'quota'=>min($profile['quota'],$policy['quota']),'health'=>$profile['health']];
        }catch(\InvalidArgumentException|\JsonException|\TypeError $e){throw new HttpError(403,'SDK capability denied.');}
    }
}
