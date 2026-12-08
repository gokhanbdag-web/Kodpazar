<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;
use KodPazar\Modules\Registry;

final class ShippingTrackingEvents
{
    private const TABLES=['full'=>'shipments','partial'=>'partial_shipments','return'=>'return_shipments'];
    public function __construct(private Database $db) {}

    public function record(int $tenant,int $connection,string $kind,int $id,array $events): void
    {
        if(!$this->db->pdo->inTransaction()||!isset(self::TABLES[$kind])||count($events)>100)throw new \RuntimeException('Invalid tracking batch.');
        $table=self::TABLES[$kind];
        $bounds=$this->db->one("SELECT UNIX_TIMESTAMP(created_at) created_epoch,UNIX_TIMESTAMP() now_epoch FROM $table WHERE tenant_id=? AND connection_id=? AND id=? FOR UPDATE",[$tenant,$connection,$id]);
        if(!$bounds)throw new \RuntimeException('Tracking shipment missing.');
        foreach($events as $event){
            if(!is_array($event)||array_diff(array_keys($event),['reference','occurred_at','status','description']))throw new \RuntimeException('Invalid tracking event.');
            $reference=IncomingDocuments::reference($event['reference']??null);
            $status=$event['status']??null;
            if(!in_array($status,['submitted','pending','completed','handed_over','in_transit','delivered','returned','cancelled','rejected','exception'],true))throw new \RuntimeException('Unknown tracking state.');
            $raw=$event['occurred_at']??null;
            if(!is_string($raw)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(Z|[+-]\d{2}:\d{2})$/D',$raw))throw new \RuntimeException('Invalid tracking timestamp.');
            $time=new \DateTimeImmutable($raw);$errors=\DateTimeImmutable::getLastErrors();
            if(($errors&&($errors['warning_count']||$errors['error_count']))||$time->getTimestamp()<(int)$bounds['created_epoch']||$time->getTimestamp()>(int)$bounds['now_epoch'])throw new \RuntimeException('Tracking time outside shipment bounds.');
            $date=$time->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $description=$event['description']??'';
            if(!is_string($description)||strlen($description)>500)throw new \RuntimeException('Invalid tracking description.');
            $hash=hash('sha256',json_encode([$date,$status,$description],JSON_THROW_ON_ERROR));
            $key=[$tenant,$connection,$kind,$id,$reference];
            $old=$this->db->one('SELECT fingerprint FROM shipping_tracking_events WHERE tenant_id=? AND connection_id=? AND record_kind=? AND record_id=? AND event_reference=? FOR UPDATE',$key);
            if($old){if(!hash_equals($old['fingerprint'],$hash))throw new \RuntimeException('Tracking event changed; review required.');continue;}
            $this->db->execute('INSERT INTO shipping_tracking_events(tenant_id,connection_id,record_kind,record_id,event_reference,event_at,event_status,description,fingerprint) VALUES(?,?,?,?,?,?,?,?,?)',[...$key,$date,$status,$description,$hash]);
        }
    }

    public function rows(int $tenant,string $module,Registry $registry): array
    {
        $registry->require($tenant,$module);
        return $this->db->all('SELECT e.record_kind,e.record_id,e.event_at,e.event_status,e.description,c.name account FROM shipping_tracking_events e JOIN connections c ON c.tenant_id=e.tenant_id AND c.id=e.connection_id AND c.active=1 WHERE e.tenant_id=? AND c.module_id=? ORDER BY e.event_at DESC,e.id DESC LIMIT 200',[$tenant,$module]);
    }
}
