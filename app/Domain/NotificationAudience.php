<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Config,Database,HttpError,Roles,StaffResourceScope};
use KodPazar\Modules\Registry;

final class NotificationAudience
{
    public function __construct(private Database $db) {}

    public function actor(int $tenant,int $id,bool $lock=false): ?array
    {
        $user=$this->db->one("SELECT u.id,u.tenant_id,u.role,u.email FROM account_identities u JOIN tenants t ON t.id=u.tenant_id WHERE u.id=? AND u.tenant_id=? AND u.active=1 AND t.active=1 AND u.role IN ('owner','staff')".($lock?' FOR UPDATE':''),[$id,$tenant]);
        if(!$user)return null;
        if($user['role']==='staff'){
            $user['permissions']=(new Roles($this->db))->grants($tenant,$id)??[];
            $config=Config::read();
            if(!$config)return null;
            $user=(new StaffResourceScope($this->db,new Registry($this->db,$config)))->apply($user);
            // Resource-scoped staff cannot receive tenant-wide events.
            if(!StaffResourceScope::route($user,'notifications',false))return null;
        }
        return $user;
    }

    public function require(int $tenant,array $user): array
    {
        if(isset($user['tenant_id'])&&(int)$user['tenant_id']!==$tenant)throw new HttpError(404,'Bildirim bulunamadı.');
        $actor=$this->actor($tenant,(int)$user['id']);
        if(!$actor||$actor['role']!==$user['role'])throw new HttpError(404,'Bildirim bulunamadı.');
        return $actor;
    }

    /** SQL for visibility before counting, filtering and pagination. */
    public function predicate(int $tenant,array $types): array
    {
        if(!$types)return ['1=0',[]];
        $marks=static fn(array $items)=>implode(',',array_fill(0,count($items),'?'));
        $args=$types;$sql='e.event_type IN ('.$marks($types).')';
        if(!array_intersect($types,['job.review','connection.health','module.version_changed']))return [$sql,$args];
        $config=Config::read();$registry=$config?new Registry($this->db,$config):null;
        $connections=$registry?array_map('strval',array_column($registry->connections($tenant),'id')):[];
        $modules=$registry?array_column($registry->available($tenant),'id'):[];
        $visible=["e.event_type NOT IN ('job.review','connection.health','module.version_changed')"];
        if($connections){$visible[]="(e.event_type IN ('job.review','connection.health') AND JSON_UNQUOTE(JSON_EXTRACT(e.payload,'$.connection_id')) IN (".$marks($connections)."))";array_push($args,...$connections);}
        if($modules){$visible[]="(e.event_type='module.version_changed' AND JSON_UNQUOTE(JSON_EXTRACT(e.payload,'$.module_id')) IN (".$marks($modules)."))";array_push($args,...$modules);}
        return [$sql.' AND ('.implode(' OR ',$visible).')',$args];
    }
}
