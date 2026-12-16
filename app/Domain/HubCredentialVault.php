<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Database,HttpError};

/** Dedicated keyring is supplied by the trusted vault process, never by an app or tenant.
 * Public-facing methods return metadata only; provider execution is a later package.
 */
final class HubCredentialVault
{
    private array $keys=[];
    public function __construct(private Database $db,private HubDelegation $delegation,array $keys,private string $currentVersion)
    {
        foreach($keys as $version=>$key){
            if(!is_string($version)||!preg_match('/\A[a-zA-Z0-9._-]{1,32}\z/D',$version)||!is_string($key)||strlen($key)!==SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES)throw new \InvalidArgumentException('Invalid vault keyring.');
            $this->keys[$version]=$key;
        }
        if(!isset($this->keys[$currentVersion]))throw new \InvalidArgumentException('Missing active vault key.');
    }

    /** Server-side environment only; do not persist the keyring in config or database backups. */
    public static function fromEnvironment(Database $db,HubDelegation $delegation): self
    {
        $raw=getenv('KODPAZAR_HUB_VAULT_KEYS');
        $version=getenv('KODPAZAR_HUB_VAULT_VERSION');
        if($raw===false||$version===false)throw new \RuntimeException('Vault keyring unavailable.');
        try{$encoded=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new \RuntimeException('Vault keyring invalid.');}
        if(!is_array($encoded))throw new \RuntimeException('Vault keyring invalid.');
        $keys=[];
        foreach($encoded as $id=>$value){
            $decoded=is_string($value)?base64_decode($value,true):false;
            if($decoded===false)throw new \RuntimeException('Vault keyring invalid.');
            $keys[$id]=$decoded;
        }
        return new self($db,$delegation,$keys,$version);
    }

    private function aad(array $row,string $kind,string $version,int $revision): string
    {
        return "kodpazar/h02/vault/v1\n".json_encode([(int)$row['binding_id'],(int)$row['tenant_id'],(int)$row['sector_id'],(int)$row['connection_id'],$kind,$version,$revision],JSON_THROW_ON_ERROR);
    }

    private function seal(string $plain,array $row,string $kind,int $revision): string
    {
        $nonce=random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        return $nonce.sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plain,$this->aad($row,$kind,$this->currentVersion,$revision),$nonce,$this->keys[$this->currentVersion]);
    }

    private function open(array $row): string
    {
        $key=$this->keys[$row['key_version']]??null;
        $blob=$row['ciphertext'];
        $n=SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        if($key===null||strlen($blob)<$n+SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_ABYTES)throw new \RuntimeException('Vault credential unavailable.');
        $plain=sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($blob,$n),$this->aad($row,$row['credential_kind'],$row['key_version'],(int)$row['revision']),substr($blob,0,$n),$key);
        if($plain===false)throw new \RuntimeException('Vault credential unavailable.');
        return $plain;
    }

    /** Write-only API key or OAuth token bundle, never returned in responses. */
    public function put(array $assertion,string $signature,string $grant,string $subject,string $kind,array $secret,int $expectedRevision): array
    {
        $fields=$kind==='api_key'?['api_key']:($kind==='oauth'?['access_token','refresh_token']:[]);
        if(!$fields||count($fields)!==count($secret)||$expectedRevision<0)throw new HttpError(422,'Geçersiz kimlik bilgisi.');
        $ordered=[];
        foreach($fields as $field){
            $v=$secret[$field]??null;
            if(!is_string($v)||$v===''||strlen($v)>16384||preg_match('/[\x00-\x1f\x7f]/',$v))throw new HttpError(422,'Geçersiz kimlik bilgisi.');
            $ordered[$field]=$v;
        }
        $plain=json_encode($ordered,JSON_THROW_ON_ERROR);
        $payload=json_encode([$kind,hash('sha256',$plain),$expectedRevision],JSON_THROW_ON_ERROR);
        return $this->delegation->run($assertion,$signature,$grant,$subject,'credential.write',$payload,function(array $row)use($kind,$plain,$expectedRevision){
            $prior=$this->db->one('SELECT revision FROM hub_vault_credentials WHERE connection_id=? FOR UPDATE',[$row['connection_id']]);
            if((int)($prior['revision']??0)!==$expectedRevision)throw new HttpError(409,'Kimlik bilgisi sürümü geçersiz.');
            $revision=$expectedRevision+1;
            $blob=$this->seal($plain,$row,$kind,$revision);
            $this->db->execute('INSERT INTO hub_vault_credentials(connection_id,binding_id,tenant_id,sector_id,credential_kind,key_version,ciphertext,revision) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE credential_kind=VALUES(credential_kind),key_version=VALUES(key_version),ciphertext=VALUES(ciphertext),revision=VALUES(revision)',[$row['connection_id'],$row['binding_id'],$row['tenant_id'],$row['sector_id'],$kind,$this->currentVersion,$blob,$revision]);
            $this->audit($row,'hub.vault.write',$revision);
            return ['configured'=>true,'kind'=>$kind,'revision'=>$revision];
        });
    }

    public function status(array $assertion,string $signature,string $grant,string $subject): array
    {
        return $this->delegation->run($assertion,$signature,$grant,$subject,'connection.read','',function(array $row){
            $stored=$this->db->one('SELECT credential_kind,revision FROM hub_vault_credentials WHERE connection_id=? AND binding_id=? AND tenant_id=? AND sector_id=?',[$row['connection_id'],$row['binding_id'],$row['tenant_id'],$row['sector_id']]);
            return $stored?['configured'=>true,'kind'=>$stored['credential_kind'],'revision'=>(int)$stored['revision']]:['configured'=>false];
        });
    }

    public function revoke(array $assertion,string $signature,string $grant,string $subject,int $expectedRevision): void
    {
        $payload=json_encode([$expectedRevision],JSON_THROW_ON_ERROR);
        $this->delegation->run($assertion,$signature,$grant,$subject,'credential.revoke',$payload,function(array $row)use($expectedRevision){
            if($this->db->execute('DELETE FROM hub_vault_credentials WHERE connection_id=? AND binding_id=? AND tenant_id=? AND sector_id=? AND revision=?',[$row['connection_id'],$row['binding_id'],$row['tenant_id'],$row['sector_id'],$expectedRevision])->rowCount()!==1)throw new HttpError(409,'Kimlik bilgisi sürümü geçersiz.');
            // All old grants on this connection become unusable after revocation.
            $this->db->execute('UPDATE hub_delegations SET revoked=1 WHERE connection_id=?',[$row['connection_id']]);
            $this->audit($row,'hub.vault.revoke',$expectedRevision);
        });
    }

    /** Internal key custody operation; never expose plaintext or accept arbitrary connection claims from HTTP. */
    public function reencrypt(int $connection,int $expectedRevision): void
    {
        $this->db->transaction(function()use($connection,$expectedRevision){
            $row=$this->db->one('SELECT * FROM hub_vault_credentials WHERE connection_id=? FOR UPDATE',[$connection]);
            if(!$row||(int)$row['revision']!==$expectedRevision)throw new HttpError(409,'Kimlik bilgisi sürümü geçersiz.');
            $plain=$this->open($row);
            try{
                $revision=$expectedRevision+1;
                $blob=$this->seal($plain,$row,$row['credential_kind'],$revision);
                $this->db->execute('UPDATE hub_vault_credentials SET key_version=?,ciphertext=?,revision=? WHERE connection_id=?',[$this->currentVersion,$blob,$revision,$connection]);
                $this->audit($row,'hub.vault.reencrypt',$revision);
            }finally{sodium_memzero($plain);}
        });
    }

    private function audit(array $row,string $action,int $revision): void
    {
        Audit::record($this->db,['id'=>null,'tenant_id'=>$row['tenant_id']],$action,'connection='.$row['connection_id'].'; revision='.$revision);
    }
}
