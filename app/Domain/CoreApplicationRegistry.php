<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Config,Database,HttpError,Mode};

/** Internal operator service. No HTTP route or service credentials in session 01. */
final class CoreApplicationRegistry
{
    public function __construct(private Database $db){}

    public function operator(array $actor): array
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Operator check requires transaction.');
        $config=Config::read()??[];
        $role=Mode::saas($config)?'platform_admin':'owner';
        if(($actor['role']??null)!==$role)throw new HttpError(403,'Uygulama yönetim yetkisi gerekli.');
        $row=$this->db->one('SELECT id,tenant_id,role FROM account_identities WHERE id=? AND role=? AND active=1 FOR UPDATE',[(int)($actor['id']??0),$role]);
        if(!$row||($role==='platform_admin'&&$row['tenant_id']!==null)||($role==='owner'&&((int)$row['tenant_id']!==(int)($actor['tenant_id']??0)||!$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE',[$row['tenant_id']]))))throw new HttpError(403,'Etkin yönetici gerekli.');
        return $row;
    }

    private function key(string $value,int $max=80): string
    {
        if(strlen($value)>$max||!preg_match('/^[a-z0-9][a-z0-9._-]*$/D',$value))throw new HttpError(422,'Geçersiz kayıt kimliği.');
        return $value;
    }

    public function register(array $actor,string $key,string $name,string $version,string $sourceKind='sector_erp'): int
    {
        if(!in_array($sourceKind,['sector_erp','web_panel','external_erp'],true))throw new HttpError(422,'Geçersiz kaynak türü.');
        $key=$this->key($key);$version=$this->key($version,32);$name=trim($name);
        if(!preg_match('/^.{1,180}$/usD',$name)||preg_match('/[\x00-\x1f\x7f]/',$name))throw new HttpError(422,'Geçersiz uygulama adı.');
        return $this->db->transaction(function()use($actor,$key,$name,$version,$sourceKind){
            $admin=$this->operator($actor);
            if($this->db->one('SELECT id FROM hub_applications WHERE app_key=? FOR UPDATE',[$key]))throw new HttpError(409,'Uygulama kimliği kayıtlı.');
            $this->db->execute('INSERT INTO hub_applications(app_key,name,contract_version,source_kind) VALUES(?,?,?,?)',[$key,$name,$version,$sourceKind]);
            $id=$this->db->id();Audit::record($this->db,$admin,'core_app.register','app='.$id);return $id;
        });
    }

    public function status(array $actor,int $app,int $revision,string $status): void
    {
        if(!in_array($status,['active','disabled','revoked'],true))throw new HttpError(422,'Geçersiz uygulama durumu.');
        $this->db->transaction(function()use($actor,$app,$revision,$status){
            $admin=$this->operator($actor);
            if($this->db->execute("UPDATE hub_applications SET status=?,revision=revision+1 WHERE id=? AND revision=? AND status<>'revoked'",[$status,$app,$revision])->rowCount()!==1)throw new HttpError(409,'Uygulama veya sürüm geçersiz.');
            Audit::record($this->db,$admin,'core_app.status','app='.$app.'; status='.$status);
        });
    }

    public function update(array $actor,int $app,int $revision,string $name,string $version): void
    {
        $version=$this->key($version,32);$name=trim($name);
        if(!preg_match('/^.{1,180}$/usD',$name)||preg_match('/[\x00-\x1f\x7f]/',$name))throw new HttpError(422,'Geçersiz uygulama adı.');
        $this->db->transaction(function()use($actor,$app,$revision,$name,$version){
            $admin=$this->operator($actor);
            if($this->db->execute("UPDATE hub_applications SET name=?,contract_version=?,revision=revision+1 WHERE id=? AND revision=? AND status<>'revoked'",[$name,$version,$app,$revision])->rowCount()!==1)throw new HttpError(409,'Uygulama veya sürüm geçersiz.');
            Audit::record($this->db,$admin,'core_app.update','app='.$app.'; revision='.($revision+1));
        });
    }

    /** Metadata only. Actual callback delivery/security is a later session. */
    public function origin(array $actor,int $app,int $revision,string $origin,bool $active): void
    {
        if(strlen($origin)>255||!preg_match('~^https://([a-zA-Z0-9-]+(?:\.[a-zA-Z0-9-]+)+)(?::([1-9][0-9]{0,4}))?$~D',$origin,$parts)||filter_var($parts[1],FILTER_VALIDATE_IP)||!filter_var($parts[1],FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)||(isset($parts[2])&&(int)$parts[2]>65535))throw new HttpError(422,'Geçersiz HTTPS callback origin.');
        $origin=strtolower($origin);
        if(str_ends_with($origin,':443'))$origin=substr($origin,0,-4);
        $this->db->transaction(function()use($actor,$app,$revision,$origin,$active){
            $admin=$this->operator($actor);
            if($this->db->execute("UPDATE hub_applications SET revision=revision+1 WHERE id=? AND revision=? AND status<>'revoked'",[$app,$revision])->rowCount()!==1)throw new HttpError(409,'Uygulama veya sürüm geçersiz.');
            $this->db->execute('INSERT INTO hub_application_origins(app_id,origin,active) VALUES(?,?,?) ON DUPLICATE KEY UPDATE active=VALUES(active)',[$app,$origin,(int)$active]);
            Audit::record($this->db,$admin,'core_app.origin','app='.$app.'; active='.(int)$active.'; revision='.($revision+1));
        });
    }

    public function sector(array $actor,string $namespace,string $version): int
    {
        $namespace=$this->key($namespace);$version=$this->key($version,32);
        return $this->db->transaction(function()use($actor,$namespace,$version){
            $admin=$this->operator($actor);
            if($this->db->one('SELECT id FROM hub_sector_profiles WHERE namespace=? FOR UPDATE',[$namespace]))throw new HttpError(409,'Sektör zaten tanımlı.');
            $this->db->execute('INSERT INTO hub_sector_profiles(namespace,schema_version,active) VALUES(?,?,1)',[$namespace,$version]);
            $id=$this->db->id();Audit::record($this->db,$admin,'core_app.sector','sector='.$id);return $id;
        });
    }

    public function grant(array $actor,int $app,int $sector,bool $active): void
    {
        $this->db->transaction(function()use($actor,$app,$sector,$active){
            $admin=$this->operator($actor);
            if(!$this->db->one("SELECT id FROM hub_applications WHERE id=? AND status<>'revoked' FOR UPDATE",[$app])||!$this->db->one('SELECT id FROM hub_sector_profiles WHERE id=? AND active=1 FOR UPDATE',[$sector]))throw new HttpError(403,'Uygulama veya sektör etkin değil.');
            $this->db->execute('INSERT INTO hub_application_sectors(app_id,sector_id,active) VALUES(?,?,?) ON DUPLICATE KEY UPDATE active=VALUES(active),revision=revision+1',[$app,$sector,(int)$active]);
            if(!$active)$this->db->execute('UPDATE hub_binding_sectors SET active=0,revision=revision+1 WHERE app_id=? AND sector_id=?',[$app,$sector]);
            $this->db->execute('UPDATE hub_applications SET revision=revision+1 WHERE id=?',[$app]);
            Audit::record($this->db,$admin,'core_app.grant','app='.$app.'; sector='.$sector.'; active='.(int)$active);
        });
    }
}
