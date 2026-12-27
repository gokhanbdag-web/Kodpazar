<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Database,HttpError};

/** Server-side Ed25519 assertion verification. No client-provided role or unsigned claim is trusted. */
final class HubServiceIdentity
{
    public function __construct(private Database $db,private string $audience)
    {
        if(!preg_match('/\A[a-zA-Z0-9._:-]{1,120}\z/D',$audience))throw new \InvalidArgumentException('Invalid audience.');
    }

    public function rotate(array $operator,int $app,string $publicKey,int $ttl=86400): string
    {
        if(strlen($publicKey)!==SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES||$ttl<60||$ttl>2592000)throw new HttpError(422,'Geçersiz servis anahtarı.');
        return $this->db->transaction(function()use($operator,$app,$publicKey,$ttl){
            $actor=(new CoreApplicationRegistry($this->db))->operator($operator);
            $this->lockOperatorApp($actor,$app);
            $id=bin2hex(random_bytes(16));
            $this->db->execute('UPDATE hub_service_keys SET active=0 WHERE app_id=?',[$app]);
            $this->db->execute('UPDATE hub_applications SET revision=revision+1 WHERE id=?',[$app]);
            // The UNIQUE public key constraint is the concurrency-safe authority. Never
            // reuse a published key, even after revocation; rollback also preserves the old active key.
            try{
                $this->db->execute('INSERT INTO hub_service_keys(app_id,key_id,public_key,expires_at) VALUES(?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? SECOND))',[$app,$id,$publicKey,$ttl]);
            }catch(\PDOException $e){
                if((string)$e->getCode()!=='23000'||(int)($e->errorInfo[1]??0)!==1062)throw $e;
                throw new HttpError(409,'Servis anahtarı veya kimliği zaten kayıtlı.');
            }
            Audit::record($this->db,$actor,'hub.key.rotate','app='.$app.'; key='.$id);
            return $id;
        });
    }

    public function revoke(array $operator,int $app): void
    {
        $this->db->transaction(function()use($operator,$app){
            $actor=(new CoreApplicationRegistry($this->db))->operator($operator);
            $this->lockOperatorApp($actor,$app);
            $this->db->execute('UPDATE hub_service_keys SET active=0 WHERE app_id=?',[$app]);
            $this->db->execute('UPDATE hub_applications SET revision=revision+1 WHERE id=?',[$app]);
            Audit::record($this->db,$actor,'hub.key.revoke','app='.$app);
        });
    }

    private function lockOperatorApp(array $actor,int $app): void
    {
        if(!$this->db->one("SELECT id FROM hub_applications WHERE id=? AND status='active' FOR UPDATE",[$app]))throw new HttpError(403,'Uygulama etkin değil.');
        // Personal mode cannot administer an application bound to a different company.
        if($actor['tenant_id']!==null&&$this->db->one('SELECT id FROM hub_tenant_bindings WHERE app_id=? AND tenant_id<>? LIMIT 1 FOR UPDATE',[$app,$actor['tenant_id']]))throw new HttpError(403,'Uygulama kapsamı geçersiz.');
    }

    /** Fixed, unambiguous, domain-separated assertion bytes; payload digest binds the exact operation. */
    public static function message(array $claim): string
    {
        $fields=['issuer','audience','key_id','nonce','issued_at','expires_at','operation','payload_hash'];
        if(count($claim)!==count($fields))throw new HttpError(403,'Servis doğrulaması başarısız.');
        $ordered=[];
        foreach($fields as $field){
            $v=$claim[$field]??null;
            if(in_array($field,['issued_at','expires_at'],true)){
                if(!is_int($v))throw new HttpError(403,'Servis doğrulaması başarısız.');
            }elseif(!is_string($v)||!preg_match('/\A[a-zA-Z0-9._:-]{1,190}\z/D',$v))throw new HttpError(403,'Servis doğrulaması başarısız.');
            $ordered[$field]=$v;
        }
        return "kodpazar/h02/service/v1\n".json_encode($ordered,JSON_THROW_ON_ERROR);
    }

    /** Must run in the same transaction as the authorized operation. */
    public function consume(array $claim,string $signature,string $operation,string $payload): int
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Assertion requires transaction.');
        $message=self::message($claim);
        $now=(int)$this->db->one('SELECT UNIX_TIMESTAMP() n')['n'];
        if($claim['audience']!==$this->audience||$claim['operation']!==$operation||!hash_equals(hash('sha256',$payload),$claim['payload_hash'])||
            !preg_match('/\A[0-9a-f]{32}\z/D',$claim['key_id'])||!preg_match('/\A[0-9a-f]{64}\z/D',$claim['nonce'])||
            $claim['issued_at']>$now+5||$claim['issued_at']<$now-60||$claim['expires_at']<=$now||$claim['expires_at']<=$claim['issued_at']||$claim['expires_at']-$claim['issued_at']>60||
            strlen($signature)!==SODIUM_CRYPTO_SIGN_BYTES)throw new HttpError(403,'Servis doğrulaması başarısız.');
        $row=$this->db->one("SELECT a.id,k.public_key,k.expires_at FROM hub_applications a JOIN hub_service_keys k ON k.app_id=a.id WHERE a.app_key=? AND a.status='active' AND k.key_id=? AND k.active=1 AND k.expires_at>UTC_TIMESTAMP() FOR UPDATE",[$claim['issuer'],$claim['key_id']]);
        if(!$row||!sodium_crypto_sign_verify_detached($signature,$message,$row['public_key']))throw new HttpError(403,'Servis doğrulaması başarısız.');
        // Lock waits must not extend assertion or key validity.
        $now=(int)$this->db->one('SELECT UNIX_TIMESTAMP() n')['n'];
        if($claim['expires_at']<=$now||$claim['issued_at']<$now-60||!$this->db->one('SELECT key_id FROM hub_service_keys WHERE app_id=? AND key_id=? AND active=1 AND expires_at>UTC_TIMESTAMP() FOR UPDATE',[$row['id'],$claim['key_id']]))throw new HttpError(403,'Servis doğrulaması başarısız.');
        $app=(int)$row['id'];
        try{
            $this->db->execute('INSERT INTO hub_assertion_replay(app_id,nonce_hash,expires_at) VALUES(?,?,UTC_TIMESTAMP()+INTERVAL 2 MINUTE)',[$app,hash('sha256',$claim['nonce'])]);
        }catch(\PDOException $e){
            if((string)$e->getCode()!=='23000')throw $e;
            throw new HttpError(409,'Servis isteği tekrar kullanılamaz.');
        }
        return $app;
    }
}
