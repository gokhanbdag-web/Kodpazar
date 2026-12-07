<?php
declare(strict_types=1);
namespace KodPazar\Modules;

use KodPazar\Core\{Database,HttpError};

final class Schedules
{
    public const OPERATIONS=['test_connection','import_products','import_orders','discover_categories','discover_brands','import_questions','import_campaigns','import_returns','import_settlements'];
    public function __construct(private Database $db,private Registry $registry) {}

    public function save(int $tenant,string $module,int $connection,string $operation,int $interval,bool $enabled): void
    {
        $this->registry->require($tenant,$module);
        if(!in_array($operation,self::OPERATIONS,true)||$interval<5||$interval>10080)throw new \InvalidArgumentException('Zamanlama 5–10080 dakika olmalıdır.');
        $allowed=false;
        foreach($this->registry->connections($tenant) as $c)if((int)$c['id']===$connection&&$c['module_id']===$module&&in_array($operation,$c['capabilities'],true))$allowed=true;
        if(!$allowed)throw new HttpError(404,'Bağlantı veya yetenek bulunamadı.');
        $this->db->execute("INSERT INTO module_schedules(tenant_id,connection_id,operation,interval_minutes,enabled,next_run) VALUES(?,?,?,?,?,DATE_ADD(NOW(),INTERVAL $interval MINUTE)) ON DUPLICATE KEY UPDATE interval_minutes=VALUES(interval_minutes),enabled=VALUES(enabled),next_run=VALUES(next_run)",[$tenant,$connection,$operation,$interval,(int)$enabled]);
    }

    public function rows(int $tenant,string $module): array
    {
        $this->registry->require($tenant,$module);
        return $this->db->all('SELECT s.*,c.name account FROM module_schedules s JOIN connections c ON c.tenant_id=s.tenant_id AND c.id=s.connection_id WHERE s.tenant_id=? AND c.module_id=? AND c.active=1 ORDER BY s.id',[$tenant,$module]);
    }

    /** Run from the locked CLI worker. Inactive or unentitled connections never enqueue. */
    public function tick(): int
    {
        $due=$this->db->all('SELECT id,tenant_id FROM module_schedules WHERE enabled=1 AND next_run<=NOW() ORDER BY next_run LIMIT 500');
        $count=0;
        foreach($due as $candidate)$count+=$this->db->transaction(function()use($candidate){
            $row=$this->db->one('SELECT * FROM module_schedules WHERE id=? AND enabled=1 AND next_run<=NOW() FOR UPDATE',[$candidate['id']]);
            if(!$row)return 0;
            $tenant=(int)$row['tenant_id'];$connection=(int)$row['connection_id'];$operation=$row['operation'];$interval=(int)$row['interval_minutes'];
            $allowed=false;
            if($this->db->one('SELECT id FROM tenants WHERE id=? AND active=1',[$tenant]))foreach($this->registry->connections($tenant) as $c)if((int)$c['id']===$connection&&in_array($operation,$c['capabilities'],true)&&in_array($operation,self::OPERATIONS,true))$allowed=true;
            $this->db->execute("UPDATE module_schedules SET next_run=DATE_ADD(NOW(),INTERVAL $interval MINUTE) WHERE id=?",[$row['id']]);
            if(!$allowed)return 0;
            if($this->db->one("SELECT id FROM jobs WHERE tenant_id=? AND connection_id=? AND operation=? AND status IN ('queued','running','review') LIMIT 1",[$tenant,$connection,$operation]))return 0;
            $payload=$operation==='test_connection'?'{}':'{"cursor":""}';
            $key=hash('sha256','schedule|'.$row['id'].'|'.$row['next_run']);
            $this->db->execute('INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,?,?,?)',[$tenant,$connection,$operation,$payload,$key]);
            $this->db->execute('UPDATE module_schedules SET last_enqueued=NOW() WHERE id=?',[$row['id']]);
            return 1;
        });
        return $count;
    }
}
