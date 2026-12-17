<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Database,HttpError,Auth,AccountCredentials};

/** Internal Hub admission boundary. All signed operations are bound to exact payload bytes. */
final class HubDelegation
{
    public function __construct(private Database $db,private HubServiceIdentity $identity){}

    private static function scope(string $scope): void
    {
        if(!in_array($scope,['credential.write','credential.refresh','credential.revoke','connection.read','connection.authenticate','category.manage','stock.write','projection.write'],true))throw new HttpError(403,'Delegasyon kapsamı geçersiz.');
    }

    private function connection(int $app,int $binding,int $tenant,int $sector,int $connection): array
    {
        $a=$this->db->one('SELECT revision FROM hub_applications WHERE id=? FOR UPDATE',[$app]);
        $b=$this->db->one('SELECT revision FROM hub_tenant_bindings WHERE app_id=? AND id=? AND tenant_id=? FOR UPDATE',[$app,$binding,$tenant]);
        if(!$a||!$b)throw new HttpError(403,'Delegasyon kapsamı geçersiz.');
        (new CoreApplicationConnections($this->db))->requireConnection($app,$binding,$tenant,$sector,$connection,(int)$a['revision'],(int)$b['revision']);
        return [(int)$a['revision'],(int)$b['revision']];
    }

    /** Existing tenants approve via authenticated local owner session, never a caller-supplied actor. */
    public function approve(int $app,int $binding,int $sector,int $connection,string $subject,string $scope,int $ttl=300): string
    {
        self::scope($scope);
        if($ttl<1||$ttl>300||!preg_match('/\A[a-zA-Z0-9._:-]{1,190}\z/D',$subject))throw new HttpError(422,'Geçersiz delegasyon.');
        return $this->db->transaction(function()use($app,$binding,$sector,$connection,$subject,$scope,$ttl){
            $owner=(new Auth($this->db))->user();
            if(!$owner||$owner['role']!=='owner')throw new HttpError(403,'Etkin firma sahibi gerekli.');
            $tenant=(int)$owner['tenant_id'];
            [$ar,$br]=$this->connection($app,$binding,$tenant,$sector,$connection);
            return $this->insert($app,$binding,$tenant,$sector,$connection,(int)$owner['id'],$subject,$scope,$ttl,$ar,$br,hash('sha256',(string)$_SESSION['session_token']),(string)$_SESSION['credential_stamp']);
        });
    }

    /** Service-owned tenant: only the signed, previously bound owner subject can delegate. */
    public function approveService(array $assertion,string $signature,int $binding,int $sector,int $connection,string $subject,string $scope,int $ttl=300): string
    {
        self::scope($scope);
        if($ttl<1||$ttl>300||!preg_match('/\A[a-zA-Z0-9._:-]{1,190}\z/D',$subject))throw new HttpError(422,'Geçersiz delegasyon.');
        $payload=json_encode([$binding,$sector,$connection,$subject,$scope,$ttl],JSON_THROW_ON_ERROR);
        return $this->db->transaction(function()use($assertion,$signature,$binding,$sector,$connection,$subject,$scope,$ttl,$payload){
            $app=$this->identity->consume($assertion,$signature,'delegate',$payload);
            $row=$this->db->one('SELECT m.tenant_id,m.owner_subject_sha256 FROM hub_service_tenants m JOIN hub_tenant_bindings b ON b.id=m.binding_id WHERE b.app_id=? AND b.id=? FOR UPDATE',[$app,$binding]);
            if(!$row||!hash_equals($row['owner_subject_sha256'],hash('sha256',$subject)))throw new HttpError(403,'Delegasyon sahibi geçersiz.');
            $tenant=(int)$row['tenant_id'];
            [$ar,$br]=$this->connection($app,$binding,$tenant,$sector,$connection);
            return $this->insert($app,$binding,$tenant,$sector,$connection,null,$subject,$scope,$ttl,$ar,$br);
        });
    }

    private function insert(int $app,int $binding,int $tenant,int $sector,int $connection,?int $owner,string $subject,string $scope,int $ttl,int $ar,int $br,?string $sessionHash=null,?string $stamp=null): string
    {
        $id=bin2hex(random_bytes(16));
        $this->db->execute('INSERT INTO hub_delegations(id,app_id,binding_id,tenant_id,sector_id,connection_id,owner_id,owner_session_hash,owner_stamp,subject_hash,scope_name,app_revision,binding_revision,expires_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? SECOND))',[$id,$app,$binding,$tenant,$sector,$connection,$owner,$sessionHash,$stamp,hash('sha256',$subject),$scope,$ar,$br,$ttl]);
        Audit::record($this->db,['id'=>$owner,'tenant_id'=>$tenant],'hub.delegation.issue','app='.$app.'; connection='.$connection.'; grant='.$id);
        return $id;
    }

    /** Verify assertion and grant before executing an operation inside the same transaction. */
    public function run(array $assertion,string $signature,string $grant,string $subject,string $scope,string $payload,callable $operation)
    {
        self::scope($scope);
        $result=$this->db->transaction(function()use($assertion,$signature,$grant,$subject,$scope,$payload,$operation){
            $app=$this->identity->consume($assertion,$signature,$scope,json_encode([$grant,$subject,hash('sha256',$payload)],JSON_THROW_ON_ERROR));
            // A verified nonce remains spent even when an admitted operation fails.
            // Roll back only the business operation, then commit the nonce before returning the error.
            try{
                return $this->db->transaction(function()use($app,$grant,$subject,$scope,$operation){
            $row=$this->db->one('SELECT * FROM hub_delegations WHERE id=? AND app_id=? AND scope_name=? AND revoked=0 AND expires_at>UTC_TIMESTAMP() FOR UPDATE',[$grant,$app,$scope]);
            if(!$row||!hash_equals($row['subject_hash'],hash('sha256',$subject)))throw new HttpError(403,'Delegasyon geçersiz.');
            $tenant=(int)$row['tenant_id'];
            if($row['owner_id']!==null){
                if(!$this->db->one("SELECT id FROM account_identities WHERE id=? AND tenant_id=? AND role='owner' AND active=1 FOR UPDATE",[$row['owner_id'],$tenant]))throw new HttpError(403,'Delegasyon sahibi etkin değil.');
                $ownerId=(int)$row['owner_id'];
                $stamp=hash('sha256',(new AccountCredentials($this->db))->hash($ownerId));
                if(!is_string($row['owner_stamp'])||!hash_equals($row['owner_stamp'],$stamp)||
                    !$this->db->one("SELECT id FROM user_sessions WHERE user_id=? AND token_hash=? AND credential_stamp=? AND revoked_at IS NULL AND last_seen>DATE_SUB(NOW(),INTERVAL 12 HOUR) AND created_at>DATE_SUB(NOW(),INTERVAL 7 DAY) FOR UPDATE",[$ownerId,$row['owner_session_hash'],$stamp]))throw new HttpError(403,'Delegasyon oturumu geçersiz.');
            }else{
                $owner=$this->db->one('SELECT owner_subject_sha256 FROM hub_service_tenants WHERE binding_id=? AND tenant_id=? FOR UPDATE',[$row['binding_id'],$tenant]);
                if(!$owner||!hash_equals($owner['owner_subject_sha256'],$row['subject_hash']))throw new HttpError(403,'Delegasyon sahibi geçersiz.');
            }
            [$ar,$br]=$this->connection($app,(int)$row['binding_id'],$tenant,(int)$row['sector_id'],(int)$row['connection_id']);
            if($ar!==(int)$row['app_revision']||$br!==(int)$row['binding_revision'])throw new HttpError(403,'Delegasyon sürümü geçersiz.');
            return ['value'=>$operation($row)];
                });
            }catch(HttpError $e){return ['error'=>$e];}
        });
        if(isset($result['error']))throw $result['error'];
        return $result['value'];
    }

    public function revoke(string $grant): void
    {
        $this->db->transaction(function()use($grant){
            $owner=(new Auth($this->db))->user();
            if(!$owner||$owner['role']!=='owner'||$this->db->execute('UPDATE hub_delegations SET revoked=1 WHERE id=? AND owner_id=? AND tenant_id=?',[$grant,$owner['id'],$owner['tenant_id']])->rowCount()!==1)throw new HttpError(403,'Delegasyon yetkisi yok.');
            Audit::record($this->db,$owner,'hub.delegation.revoke','grant='.$grant);
        });
    }

    public function revokeService(array $assertion,string $signature,string $grant,string $subject): void
    {
        $payload=json_encode([$grant,$subject],JSON_THROW_ON_ERROR);
        $this->db->transaction(function()use($assertion,$signature,$grant,$subject,$payload){
            $app=$this->identity->consume($assertion,$signature,'delegate.revoke',$payload);
            $row=$this->db->one('SELECT d.id,d.tenant_id FROM hub_delegations d JOIN hub_service_tenants m ON m.binding_id=d.binding_id AND m.tenant_id=d.tenant_id WHERE d.id=? AND d.app_id=? AND d.owner_id IS NULL AND d.subject_hash=? AND m.owner_subject_sha256=d.subject_hash FOR UPDATE',[$grant,$app,hash('sha256',$subject)]);
            if(!$row)throw new HttpError(403,'Delegasyon yetkisi yok.');
            $this->db->execute('UPDATE hub_delegations SET revoked=1 WHERE id=?',[$grant]);
            Audit::record($this->db,['id'=>null,'tenant_id'=>$row['tenant_id']],'hub.delegation.revoke','grant='.$grant);
        });
    }

    /** Signed first-use provisioning; caller cannot choose another application identity. */
    public function provision(array $assertion,string $signature,int $sector,string $external,string $subject,string $company,string $request): int
    {
        $payload=json_encode([$sector,$external,$subject,$company,$request],JSON_THROW_ON_ERROR);
        return $this->db->transaction(function()use($assertion,$signature,$sector,$external,$subject,$company,$request,$payload){
            $app=$this->identity->consume($assertion,$signature,'provision.owner',$payload);
            return (new CoreApplicationProvisioning($this->db))->provision(['app_id'=>$app,'external_tenant_id'=>$external,'subject'=>$subject,'role'=>'owner','active'=>true],$sector,$company,$request);
        });
    }
}
