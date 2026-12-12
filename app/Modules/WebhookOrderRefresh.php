<?php
declare(strict_types=1);
namespace KodPazar\Modules;

use KodPazar\Core\Database;

final class WebhookOrderRefresh
{
    public function __construct(private Database $db,private Registry $registry) {}

    public function enqueue(array $job,array $manifest,array $result): void
    {
        if($job['operation']!=='webhook_event'||!($manifest['webhook_order_refresh']??false))return;
        if(($result['status']??null)!=='completed')throw new \RuntimeException('Webhook processing not confirmed.');
        if(isset($result['refresh_orders'])&&!is_bool($result['refresh_orders']))throw new \RuntimeException('Invalid webhook refresh decision.');
        if(!($result['refresh_orders']??false))return;
        $cursor=ImportPagination::cursor($result['order_cursor']??'');
        if(!$this->db->one('SELECT job_id FROM webhook_receipts WHERE tenant_id=? AND connection_id=? AND job_id=?',[$job['tenant_id'],$job['connection_id'],$job['id']]))throw new \RuntimeException('Verified webhook receipt missing.');
        $tenant=(int)$job['tenant_id'];$connection=(int)$job['connection_id'];
        $this->registry->lockEntitlements($tenant,$manifest['id']);
        (new \KodPazar\Domain\ChannelRecords($this->db,$this->registry))->account($tenant,$manifest['id'],$connection,'import_orders');
        // A notification is only a trigger. The adapter must retrieve current authoritative orders.
        // Existing import policy, SKU checks, order deduplication and stock transitions remain in force.
        $key=hash('sha256','webhook-order-refresh|'.$tenant.'|'.$connection.'|'.$job['id']);
        if(!$this->db->one('SELECT id FROM jobs WHERE tenant_id=? AND dedupe_key=?',[$tenant,$key])){
            $this->db->execute('INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,?,?,?)',[$tenant,$connection,'import_orders',json_encode(['cursor'=>$cursor],JSON_THROW_ON_ERROR),$key]);
        }
    }
}
