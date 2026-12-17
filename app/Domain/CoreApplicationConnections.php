<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Config,Database,HttpError};
use KodPazar\Modules\Registry;

/** Internal application-to-connection ownership and entitlement gate. No provider calls. */
final class CoreApplicationConnections
{
    public function __construct(private Database $db){}

    public function attach(array $actor,int $app,int $binding,int $sector,int $connection): void
    {
        $this->db->transaction(function()use($actor,$app,$binding,$sector,$connection){
            $admin=(new CoreApplicationRegistry($this->db))->operator($actor);
            $a=$this->db->one('SELECT revision FROM hub_applications WHERE id=? FOR UPDATE',[$app]);
            $b=$this->db->one('SELECT tenant_id,revision FROM hub_tenant_bindings WHERE app_id=? AND id=? FOR UPDATE',[$app,$binding]);
            if(!$a||!$b||($admin['tenant_id']!==null&&(int)$admin['tenant_id']!==(int)$b['tenant_id']))throw new HttpError(403,'Uygulama bağlantısı yetkili değil.');
            $tenant=(int)$b['tenant_id'];
            (new CoreApplicationPolicy($this->db))->requireSector($app,$binding,$tenant,$sector,(int)$a['revision'],(int)$b['revision']);
            $row=$this->db->one('SELECT module_id FROM connections WHERE tenant_id=? AND id=? AND active=1 FOR UPDATE',[$tenant,$connection]);
            if(!$row)throw new HttpError(403,'Firma bağlantısı yetkili değil.');
            (new Registry($this->db,Config::read()??[]))->lockEntitlements($tenant,$row['module_id']);
            if($this->db->one('SELECT binding_id FROM hub_connection_bindings WHERE connection_id=? AND (binding_id<>? OR sector_id<>?) FOR UPDATE',[$connection,$binding,$sector]))throw new HttpError(409,'Bağlantı başka uygulamaya ait.');
            $this->db->execute('INSERT INTO hub_connection_bindings(binding_id,tenant_id,connection_id,sector_id,active) VALUES(?,?,?,?,1) ON DUPLICATE KEY UPDATE active=1',[$binding,$tenant,$connection,$sector]);
            $this->db->execute('UPDATE hub_tenant_bindings SET revision=revision+1 WHERE id=?',[$binding]);
            Audit::record($this->db,$admin,'core_app.connection_attach','binding='.$binding.'; connection='.$connection);
        });
    }

    /** H04 create a bound, initially credential-free connection. No legacy secret or provider dispatch. */
    public function create(array $actor,int $app,int $binding,int $sector,string $module,string $name): int
    {
        if(!preg_match('/^[a-z][a-z0-9-]{1,79}$/D',$module)||!preg_match('/^.{1,180}$/usD',$name)||preg_match('/[\x00-\x1f\x7f]/',$name))throw new HttpError(422,'Bağlantı bilgileri geçersiz.');
        return $this->db->transaction(function()use($actor,$app,$binding,$sector,$module,$name){
            $admin=(new CoreApplicationRegistry($this->db))->operator($actor);
            $a=$this->db->one('SELECT revision FROM hub_applications WHERE id=? FOR UPDATE',[$app]);
            $b=$this->db->one('SELECT tenant_id,revision FROM hub_tenant_bindings WHERE app_id=? AND id=? FOR UPDATE',[$app,$binding]);
            if(!$a||!$b||($admin['tenant_id']!==null&&(int)$admin['tenant_id']!==(int)$b['tenant_id']))throw new HttpError(403,'Uygulama bağlantısı yetkili değil.');
            $tenant=(int)$b['tenant_id'];$config=Config::read()??[];
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            (new CoreApplicationPolicy($this->db))->requireSector($app,$binding,$tenant,$sector,(int)$a['revision'],(int)$b['revision']);
            (new Registry($this->db,$config))->lockEntitlements($tenant,$module);
            if(\KodPazar\Core\Mode::packages($config)){
                $limit=$this->db->one('SELECT p.connection_limit FROM plans p JOIN subscriptions s ON s.plan_id=p.id WHERE s.tenant_id=?',[$tenant]);
                $count=$this->db->one('SELECT COUNT(*) n FROM connections WHERE tenant_id=? AND active=1',[$tenant]);
                if(!$limit||($limit['connection_limit']!==null&&(int)$count['n']>=(int)$limit['connection_limit']))throw new HttpError(403,'Mağaza bağlantısı limitine ulaşıldı.');
            }
            $this->db->execute("INSERT INTO connections(tenant_id,module_id,name,credentials,active) VALUES(?,?,?,'',1)",[$tenant,$module,$name]);
            $id=$this->db->id();
            $this->attach($actor,$app,$binding,$sector,$id);
            return $id;
        });
    }

    public function requireConnection(int $app,int $binding,int $tenant,int $sector,int $connection,int $appRevision,int $bindingRevision): void
    {
        $this->db->transaction(function()use($app,$binding,$tenant,$sector,$connection,$appRevision,$bindingRevision){
            $this->db->one('SELECT id FROM hub_applications WHERE id=? FOR SHARE',[$app]);
            $this->db->one('SELECT id FROM hub_tenant_bindings WHERE app_id=? AND id=? FOR SHARE',[$app,$binding]);
            (new CoreApplicationPolicy($this->db))->requireSector($app,$binding,$tenant,$sector,$appRevision,$bindingRevision);
            $row=$this->db->one('SELECT c.module_id FROM hub_connection_bindings h JOIN connections c ON c.tenant_id=h.tenant_id AND c.id=h.connection_id WHERE h.binding_id=? AND h.tenant_id=? AND h.connection_id=? AND h.sector_id=? AND h.active=1 AND c.active=1 FOR SHARE',[$binding,$tenant,$connection,$sector]);
            if(!$row)throw new HttpError(403,'Firma bağlantısı yetkili değil.');
            (new Registry($this->db,Config::read()??[]))->lockEntitlements($tenant,$row['module_id']);
        });
    }
}
