<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\Registry;

final class ShippingProviderObservations
{
    private const TABLES=['full'=>'shipments','partial'=>'partial_shipments','return'=>'return_shipments'];
    private const OPERATIONS=['create_shipment'=>'full','shipment_status'=>'full','cancel_shipment'=>'full','create_partial_shipment'=>'partial','partial_shipment_status'=>'partial','cancel_partial_shipment'=>'partial','create_return_shipment'=>'return','return_shipment_status'=>'return','cancel_return_shipment'=>'return'];

    public function __construct(private Database $db,private Registry $registry) {}

    public function record(array $job,array $payload,array $result): void
    {
        if(!array_key_exists('shipping_observation',$result))return;
        $kind=self::OPERATIONS[$job['operation']]??null;
        if(!$kind||!$this->db->pdo->inTransaction())throw new \RuntimeException('Unexpected shipping observation.');
        $data=$result['shipping_observation'];
        if(!is_array($data)||array_diff(array_keys($data),['external_id','charge','delivered_at','events']))throw new \RuntimeException('Invalid shipping observation.');
        $table=self::TABLES[$kind];$tenant=(int)$job['tenant_id'];$connection=(int)$job['connection_id'];$id=(int)$payload['record_id'];
        $shipment=$this->db->one("SELECT external_id,status,created_at FROM $table WHERE tenant_id=? AND connection_id=? AND id=? FOR UPDATE",[$tenant,$connection,$id]);
        $external=IncomingDocuments::reference($data['external_id']??null);
        if(!$shipment||$shipment['external_id']!==$external)throw new \RuntimeException('Shipment observation identity mismatch.');
        $chargeKind=$amount=$reference=$date=$delivered=null;
        if(array_key_exists('charge',$data)){
            $charge=$data['charge'];
            if(!is_array($charge)||array_diff(array_keys($charge),['kind','gross_amount','currency','invoice_reference','billed_on'])||!in_array($charge['kind']??null,['estimate','billed'],true)||($charge['currency']??null)!=='TRY'||!is_string($charge['gross_amount']??null))throw new \RuntimeException('Invalid carrier charge.');
            $chargeKind=$charge['kind'];$amount=Money::decimal(Money::minor($charge['gross_amount']));
            if($chargeKind==='billed'){
                $reference=IncomingDocuments::reference($charge['invoice_reference']??null);
                $date=Settlements::date((string)($charge['billed_on']??''));
                if($date>date('Y-m-d'))throw new \RuntimeException('Future carrier invoice date.');
            }elseif(isset($charge['invoice_reference'])||isset($charge['billed_on']))throw new \RuntimeException('Estimate cannot be billed.');
        }
        if(array_key_exists('delivered_at',$data)){
            $raw=$data['delivered_at'];
            if(!is_string($raw)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(Z|[+-]\d{2}:\d{2})$/D',$raw))throw new \RuntimeException('Invalid delivery timestamp.');
            $time=new \DateTimeImmutable($raw);$errors=\DateTimeImmutable::getLastErrors();
            if($errors&&($errors['warning_count']||$errors['error_count']))throw new \RuntimeException('Invalid delivery timestamp.');
            $delivered=$time->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            // Compare against the actual instant represented by the database server timestamp.
            $bounds=$this->db->one("SELECT UNIX_TIMESTAMP(created_at) created_epoch,UNIX_TIMESTAMP() now_epoch FROM $table WHERE tenant_id=? AND connection_id=? AND id=?",[$tenant,$connection,$id]);
            if(!in_array($shipment['status'],['delivered','returned'],true)||$time->getTimestamp()<(int)$bounds['created_epoch']||$time->getTimestamp()>(int)$bounds['now_epoch'])throw new \RuntimeException('Delivery timestamp contradicts shipment.');
        }
        if(array_key_exists('events',$data)){
            if(!is_array($data['events']))throw new \RuntimeException('Invalid tracking events.');
            (new ShippingTrackingEvents($this->db))->record($tenant,$connection,$kind,$id,$data['events']);
        }
        if($chargeKind===null&&$delivered===null){if(!empty($data['events']))return;throw new \RuntimeException('Empty carrier observation.');}
        $hash=hash('sha256',json_encode([$external,$chargeKind,$amount,$reference,$date,$delivered],JSON_THROW_ON_ERROR));
        $old=$this->db->one('SELECT id FROM shipping_provider_observations WHERE tenant_id=? AND connection_id=? AND record_kind=? AND record_id=? AND fingerprint=?',[$tenant,$connection,$kind,$id,$hash]);
        if($old)return;
        $this->db->execute('INSERT INTO shipping_provider_observations(tenant_id,connection_id,record_kind,record_id,job_id,external_id,charge_kind,gross_amount,invoice_reference,billed_on,delivered_at,fingerprint) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',[$tenant,$connection,$kind,$id,$job['id'],$external,$chargeKind,$amount,$reference,$date,$delivered,$hash]);
    }

    public function rows(int $tenant,string $module): array
    {
        $this->registry->require($tenant,$module);
        return $this->db->all("SELECT o.*,c.name account FROM shipping_provider_observations o JOIN connections c ON c.tenant_id=o.tenant_id AND c.id=o.connection_id AND c.active=1 WHERE o.tenant_id=? AND c.module_id=? ORDER BY o.id DESC LIMIT 200",[$tenant,$module]);
    }

    public function accept(array $actor,string $module,int $id): void
    {
        $tenant=(int)($actor['tenant_id']??0);
        $this->db->transaction(function()use($actor,$module,$tenant,$id){
            if(($actor['role']??'')!=='owner'||!$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND role='owner' AND active=1 FOR UPDATE",[$tenant,$actor['id']]))throw new HttpError(403,'Firma sahibi gerekli.');
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $row=$this->db->one("SELECT o.* FROM shipping_provider_observations o JOIN connections c ON c.tenant_id=o.tenant_id AND c.id=o.connection_id AND c.active=1 WHERE o.tenant_id=? AND c.module_id=? AND o.id=? AND o.charge_kind='billed' FOR UPDATE",[$tenant,$module,$id]);
            if(!$row)throw new HttpError(404,'Belgelenmiş sağlayıcı maliyeti bulunamadı.');
            $latest=$this->db->one("SELECT id FROM shipping_provider_observations WHERE tenant_id=? AND connection_id=? AND record_kind=? AND record_id=? AND charge_kind='billed' ORDER BY id DESC LIMIT 1",[$tenant,$row['connection_id'],$row['record_kind'],$row['record_id']]);
            if((int)$latest['id']!==$id)throw new HttpError(409,'Daha yeni maliyet bildirimi var; inceleyin.');
            (new ShippingCharges($this->db,$this->registry))->record($actor,$module,$row['record_kind'],(int)$row['record_id'],$row['gross_amount'],$row['invoice_reference'],$row['billed_on']);
        });
    }
}
