<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Config,Database,HttpError};

/** Dedicated keyring is supplied by the trusted vault process, never by an app or tenant.
 * Public-facing methods return metadata only; provider execution is a later package.
 */
final class HubCredentialVault
{
    private array $keys=[];
    public function __construct(private Database $db,private HubDelegation $delegation,#[\SensitiveParameter] array $keys,private string $currentVersion)
    {
        foreach($keys as $version=>$key){
            if(!is_string($version)||!preg_match('/\A[a-zA-Z0-9._-]{1,32}\z/D',$version)||!is_string($key)||strlen($key)!==SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES)throw new \InvalidArgumentException('Invalid vault keyring.');
            $core=Config::read()['key']??null;
            if(is_string($core)&&hash_equals(base64_encode($key),$core))throw new \InvalidArgumentException('Vault key must differ from Core key.');
            $this->keys[$version]=$key;
        }
        if(!isset($this->keys[$currentVersion]))throw new \InvalidArgumentException('Missing active vault key.');
    }

    public function __debugInfo(): array { return ['vault'=>'redacted']; }
    public function __serialize(): array { throw new \LogicException('Vault serialization forbidden.'); }

    /** Server-side environment only; do not persist the keyring in config or database backups. */
    public static function fromEnvironment(Database $db,HubDelegation $delegation): self
    {
        $raw=getenv('KODPAZAR_HUB_VAULT_KEYS');
        $version=getenv('KODPAZAR_HUB_VAULT_VERSION');
        if($raw===false||$version===false)throw new \RuntimeException('Vault keyring unavailable.');
        $encoded=[];$keys=[];
        try{
            try{$encoded=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new \RuntimeException('Vault keyring invalid.');}
            if(!is_array($encoded))throw new \RuntimeException('Vault keyring invalid.');
            foreach($encoded as $id=>$value){
                $decoded=is_string($value)?base64_decode($value,true):false;
                if($decoded===false)throw new \RuntimeException('Vault keyring invalid.');
                $keys[$id]=$decoded;
            }
            return new self($db,$delegation,$keys,$version);
        }finally{
            sodium_memzero($raw);
            self::wipeStrings($encoded);
            self::wipeStrings($keys);
        }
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
    public function put(array $assertion,string $signature,string $grant,string $subject,string $kind,#[\SensitiveParameter] array $secret,int $expectedRevision,?callable $admission=null): array
    {
        $ordered=[];
        $plain=null;
        try{
            $fields=$kind==='api_key'?['api_key']:($kind==='oauth'?['access_token','refresh_token']:[]);
            if(!$fields||count($fields)!==count($secret)||$expectedRevision<0)throw new HttpError(422,'Geçersiz kimlik bilgisi.');
            foreach($fields as $field){
                $v=$secret[$field]??null;
                if(!is_string($v)||$v===''||strlen($v)>16384||!preg_match('//u',$v)||preg_match('/[\\x00-\\x1f\\x7f]/',$v))throw new HttpError(422,'Geçersiz kimlik bilgisi.');
                $ordered[$field]=$v;
            }
            $plain=json_encode($ordered,JSON_THROW_ON_ERROR);
            $payload=json_encode([$kind,hash('sha256',$plain),$expectedRevision],JSON_THROW_ON_ERROR);
            return $this->delegation->run($assertion,$signature,$grant,$subject,'credential.write',$payload,function(array $row)use($kind,&$plain,$expectedRevision,$admission){
                if($admission!==null)$admission($row,$kind);
                $prior=$this->db->one('SELECT revision FROM hub_vault_credentials WHERE connection_id=? FOR UPDATE',[$row['connection_id']]);
                if((int)($prior['revision']??0)!==$expectedRevision)throw new HttpError(409,'Kimlik bilgisi sürümü geçersiz.');
                $revision=$expectedRevision+1;
                $blob=$this->seal($plain,$row,$kind,$revision);
                $this->db->execute('INSERT INTO hub_vault_credentials(connection_id,binding_id,tenant_id,sector_id,credential_kind,key_version,ciphertext,revision) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE credential_kind=VALUES(credential_kind),key_version=VALUES(key_version),ciphertext=VALUES(ciphertext),active=1,revision=VALUES(revision)',[$row['connection_id'],$row['binding_id'],$row['tenant_id'],$row['sector_id'],$kind,$this->currentVersion,$blob,$revision]);
                $this->audit($row,'hub.vault.write',$revision);
                return ['configured'=>true,'kind'=>$kind,'revision'=>$revision];
            });
        }finally{
            if(is_string($plain))sodium_memzero($plain);
            self::wipeStrings($ordered);
            self::wipeStrings($secret);
        }
    }

    /** Only trusted local adapter code receives the authentication value, never the caller.
     * The adapter must return a boolean, not a remote response or credential.
     */
    public function authenticate(array $assertion,string $signature,string $grant,string $subject,callable $adapter): array
    {
        return $this->delegation->run($assertion,$signature,$grant,$subject,'connection.authenticate','',function(array $scope)use($adapter){
            $row=$this->db->one('SELECT * FROM hub_vault_credentials WHERE connection_id=? AND binding_id=? AND tenant_id=? AND sector_id=? AND active=1 FOR UPDATE',[$scope['connection_id'],$scope['binding_id'],$scope['tenant_id'],$scope['sector_id']]);
            if(!$row)throw new HttpError(409,'Kimlik bilgisi yapılandırılmamış.');
            $plain=$this->open($row);
            $bundle=[];$value=null;
            try{
                $bundle=json_decode($plain,true,8,JSON_THROW_ON_ERROR);
                $kind=$row['credential_kind'];
                $value=$bundle[$kind==='oauth'?'access_token':'api_key']??null;
                if(!is_string($value)||$value==='')throw new HttpError(502,'Kimlik doğrulaması başarısız.');
                try{$ok=$adapter($kind,$value);}
                catch(\Throwable $e){throw new HttpError(502,'Kimlik doğrulaması başarısız.');}
                if(!is_bool($ok))throw new HttpError(502,'Kimlik doğrulaması başarısız.');
                $this->audit($row,'hub.vault.authenticate',(int)$row['revision']);
                return ['authenticated'=>$ok];
            }finally{
                sodium_memzero($plain);
                if(is_string($value))sodium_memzero($value);
                self::wipeStrings($bundle);
            }
        });
    }

    /** Trusted adapter only: a signed refresh request cannot supply a URL or receive tokens.
     * The provider callback is injected by server code, not selected by the remote app.
     * No real network adapter is activated in H02.
     */
    public function refresh(array $assertion,string $signature,string $grant,string $subject,int $expectedRevision,callable $exchange): array
    {
        $payload=json_encode([$expectedRevision],JSON_THROW_ON_ERROR);
        return $this->delegation->run($assertion,$signature,$grant,$subject,'credential.refresh',$payload,function(array $scope)use($expectedRevision,$exchange){
            $row=$this->db->one("SELECT * FROM hub_vault_credentials WHERE connection_id=? AND binding_id=? AND tenant_id=? AND sector_id=? AND active=1 AND credential_kind='oauth' FOR UPDATE",[$scope['connection_id'],$scope['binding_id'],$scope['tenant_id'],$scope['sector_id']]);
            if(!$row||(int)$row['revision']!==$expectedRevision)throw new HttpError(409,'Kimlik bilgisi sürümü geçersiz.');
            $plain=$this->open($row);
            $old=[];$bundle=[];$result=null;$encoded=null;
            try{
                $old=json_decode($plain,true,8,JSON_THROW_ON_ERROR);
                if(!is_array($old)||count($old)!==2)throw new HttpError(502,'OAuth yenilemesi başarısız.');
                foreach(['access_token','refresh_token'] as $field){
                    $value=$old[$field]??null;
                    if(!is_string($value)||$value===''||strlen($value)>16384||!preg_match('//u',$value)||preg_match('/[\\x00-\\x1f\\x7f]/',$value))throw new HttpError(502,'OAuth yenilemesi başarısız.');
                }
                try{$result=$exchange($old['refresh_token']);}
                catch(\Throwable $e){throw new HttpError(502,'OAuth yenilemesi başarısız.');}
                if(!is_array($result)||count($result)!==2)throw new HttpError(502,'OAuth yenilemesi başarısız.');
                foreach(['access_token','refresh_token'] as $field){
                    $value=$result[$field]??null;
                    if(!is_string($value)||$value===''||strlen($value)>16384||preg_match('/[\\x00-\\x1f\\x7f]/',$value)||!preg_match('//u',$value))throw new HttpError(502,'OAuth yenilemesi başarısız.');
                    $bundle[$field]=$value;
                }
                $revision=$expectedRevision+1;
                $encoded=json_encode($bundle,JSON_THROW_ON_ERROR);
                $blob=$this->seal($encoded,$row,'oauth',$revision);
                $this->db->execute('UPDATE hub_vault_credentials SET ciphertext=?,key_version=?,revision=? WHERE connection_id=? AND revision=?',[$blob,$this->currentVersion,$revision,$row['connection_id'],$expectedRevision]);
                $this->audit($row,'hub.vault.refresh',$revision);
                return ['configured'=>true,'kind'=>'oauth','revision'=>$revision];
            }finally{
                sodium_memzero($plain);
                self::wipeStrings($old);
                self::wipeStrings($bundle);
                if(is_array($result))self::wipeStrings($result);
                if(is_string($encoded))sodium_memzero($encoded);
            }
        });
    }

    public function status(array $assertion,string $signature,string $grant,string $subject): array
    {
        return $this->delegation->run($assertion,$signature,$grant,$subject,'connection.read','',function(array $row){
            $stored=$this->db->one('SELECT credential_kind,revision,active FROM hub_vault_credentials WHERE connection_id=? AND binding_id=? AND tenant_id=? AND sector_id=?',[$row['connection_id'],$row['binding_id'],$row['tenant_id'],$row['sector_id']]);
            return $stored?['configured'=>(bool)$stored['active'],'kind'=>$stored['credential_kind'],'revision'=>(int)$stored['revision']]:['configured'=>false];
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

    /** Recursively clear every temporary string in a decoded or rejected credential structure. */
    private static function wipeStrings(array &$values): void
    {
        foreach($values as &$value){
            if(is_string($value))sodium_memzero($value);
            elseif(is_array($value))self::wipeStrings($value);
        }
        unset($value);
    }

    private function audit(array $row,string $action,int $revision): void
    {
        Audit::record($this->db,['id'=>null,'tenant_id'=>$row['tenant_id']],$action,'connection='.$row['connection_id'].'; revision='.$revision);
    }
}
