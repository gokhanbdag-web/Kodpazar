<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class ApiTokens
{
    public const SCOPES=['products.read','products.write','orders.read','orders.write','stock.read','stock.write','categories.read','categories.write','brands.read','brands.write','attributes.read','attributes.write','variants.read','variants.write','warehouses.read','warehouses.write','returns.read','returns.write','documents.read','documents.write','shipments.read','shipments.write'];

    public function __construct(private Database $db) {}

    public function issue(int $tenant,string $name,array $scopes,?int $actor=null): string
    {
        $name=trim($name);
        if($name===''||strlen($name)>120||!$scopes||array_diff($scopes,self::SCOPES))throw new \InvalidArgumentException('API anahtarı bilgileri geçersiz.');
        $scopes=array_values(array_unique($scopes));sort($scopes,SORT_STRING);
        $token='kp_'.bin2hex(random_bytes(32));
        $this->db->transaction(function()use($tenant,$name,$token,$scopes,$actor){
            if(!$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE',[$tenant]))throw new HttpError(403,'Aktif firma gerekli.');
            (new PlanLimits($this->db))->enforce($tenant,'api_tokens');
            $this->db->execute('INSERT INTO api_tokens(tenant_id,name,token_hash,scopes) VALUES(?,?,?,?)',[$tenant,$name,hash('sha256',$token),json_encode($scopes,JSON_THROW_ON_ERROR)]);
            AuditChanges::record($this->db,$tenant,$actor,'api_token',$this->db->id(),[],['active'=>1,'scopes'=>json_encode($scopes,JSON_THROW_ON_ERROR),'name'=>$name]);
        });
        return $token;
    }

    public function authenticate(string $authorization,?string $scope=null): array
    {
        if(!preg_match('/^Bearer (kp_[a-f0-9]{64})$/D',$authorization,$match))throw new HttpError(401,'API anahtarı gerekli.');
        $row=$this->db->one('SELECT a.id,a.tenant_id,a.scopes FROM api_tokens a JOIN tenants t ON t.id=a.tenant_id AND t.active=1 WHERE a.token_hash=? AND a.revoked_at IS NULL',[hash('sha256',$match[1])]);
        if(!$row)throw new HttpError(401,'API anahtarı geçersiz.');
        if($scope!==null)self::requireScope($row,$scope);
        $this->db->execute('UPDATE api_tokens SET last_used_at=NOW() WHERE id=? AND (last_used_at IS NULL OR last_used_at<DATE_SUB(NOW(),INTERVAL 1 MINUTE))',[$row['id']]);
        return $row;
    }

    public static function requireScope(array $token,string $scope): void
    {
        if(!in_array($scope,json_decode($token['scopes'],true,512,JSON_THROW_ON_ERROR),true))throw new HttpError(403,'API kapsamı yetersiz.');
    }

    public function revoke(int $tenant,int $id,?int $actor=null): void
    {
        $this->db->transaction(function()use($tenant,$id,$actor){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            if($this->db->execute('UPDATE api_tokens SET revoked_at=NOW() WHERE tenant_id=? AND id=? AND revoked_at IS NULL',[$tenant,$id])->rowCount()===1)
                AuditChanges::record($this->db,$tenant,$actor,'api_token',$id,['active'=>1],['active'=>0]);
        });
    }

    public function rows(int $tenant): array
    {
        return $this->db->all('SELECT id,name,scopes,created_at,last_used_at,revoked_at FROM api_tokens WHERE tenant_id=? ORDER BY id DESC',[$tenant]);
    }
}
