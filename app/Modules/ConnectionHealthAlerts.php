<?php
declare(strict_types=1);
namespace KodPazar\Modules;

use KodPazar\Core\Database;
use KodPazar\Domain\NotificationEvents;

final class ConnectionHealthAlerts
{
    public function __construct(private Database $db,private Registry $registry) {}

    // Emit one notification when a connection enters an attention episode.
    // A later healthy observation resets the episode; disabled connections are not inspected.
    public function inspect(int $tenant): int
    {
        return $this->db->transaction(function()use($tenant){
            if(!$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE',[$tenant]))return 0;
            $count=0;
            foreach((new ConnectionHealth($this->db,$this->registry))->rows($tenant) as $health){
                $connection=$health['connection_id'];$attention=(int)$health['attention'];
                $prior=$this->db->one('SELECT attention FROM connection_health_alerts WHERE tenant_id=? AND connection_id=? FOR UPDATE',[$tenant,$connection]);
                if((int)($prior['attention']??0)===$attention)continue;
                $this->db->execute('INSERT INTO connection_health_alerts(tenant_id,connection_id,attention) VALUES(?,?,?) ON DUPLICATE KEY UPDATE attention=VALUES(attention)',[$tenant,$connection,$attention]);
                if($attention){
                    (new NotificationEvents($this->db))->record($tenant,'connection.health',json_encode(['connection_id'=>$connection,'stale'=>$health['stale'],'review_count'=>$health['review_count']],JSON_THROW_ON_ERROR));
                    $count++;
                }
            }
            return $count;
        });
    }

    public function tick(): int
    {
        $count=0;$after=0;
        // Keyset batches avoid loading every tenant at once or starving higher IDs.
        do{
            $tenants=$this->db->all('SELECT id FROM tenants WHERE active=1 AND id>? ORDER BY id LIMIT 100',[$after]);
            foreach($tenants as $tenant){$after=(int)$tenant['id'];$count+=$this->inspect($after);}
        }while(count($tenants)===100);
        return $count;
    }
}
