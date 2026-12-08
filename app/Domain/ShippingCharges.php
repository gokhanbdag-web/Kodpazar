<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Auth,Audit,Database,HttpError};
use KodPazar\Modules\Registry;

final class ShippingCharges
{
    private const TABLES=['full'=>'shipments','partial'=>'partial_shipments','return'=>'return_shipments'];
    public function __construct(private Database $db,private Registry $registry) {}

    private function accounts(int $tenant,string $module): array
    {
        return array_values(array_filter($this->registry->connections($tenant,'shipping'),static fn($c)=>$c['module_id']===$module));
    }

    public function record(array $actor,string $module,string $kind,int $id,string $amount,string $reference,string $date): void
    {
        Auth::requireRole($actor,['owner']);$tenant=Auth::tenant($actor);
        $table=self::TABLES[$kind]??null;
        $reference=trim($reference);$date=Settlements::date($date);
        if(!$table||$id<1||$reference===''||strlen($reference)>190||preg_match('/[\x00-\x1f\x7f]/',$reference)||$date>date('Y-m-d'))throw new \InvalidArgumentException('Geçersiz kargo maliyet kaydı.');
        $gross=Money::decimal(Money::minor($amount));
        $this->db->transaction(function()use($actor,$tenant,$module,$kind,$id,$table,$gross,$reference,$date){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $shipment=$this->db->one("SELECT connection_id,external_id FROM $table WHERE tenant_id=? AND id=? FOR UPDATE",[$tenant,$id]);
            if(!$shipment||!$shipment['external_id']||!in_array((int)$shipment['connection_id'],array_map('intval',array_column($this->accounts($tenant,$module),'id')),true))throw new HttpError(404,'Doğrulanmış etkin gönderi bulunamadı.');
            $connection=(int)$shipment['connection_id'];
            $old=$this->db->one('SELECT gross_amount,invoice_reference,billed_on FROM shipping_charge_records WHERE tenant_id=? AND connection_id=? AND record_kind=? AND record_id=? FOR UPDATE',[$tenant,$connection,$kind,$id]);
            if($old&&$old['gross_amount']===$gross&&$old['invoice_reference']===$reference&&$old['billed_on']===$date)return;
            if($old)throw new HttpError(409,'Maliyet kaydı mevcut; düzeltme iş akışı gereklidir.');
            $this->db->execute('INSERT INTO shipping_charge_records(tenant_id,connection_id,record_kind,record_id,gross_amount,invoice_reference,billed_on,recorded_by) VALUES(?,?,?,?,?,?,?,?)',[$tenant,$connection,$kind,$id,$gross,$reference,$date,$actor['id']]);
            Audit::record($this->db,$actor,'shipping.charge.record',$kind.' #'.$id.' / '.$gross.' TL');
        });
    }

    public function rows(int $tenant,string $module): array
    {
        $out=[];
        foreach($this->accounts($tenant,$module) as $account){
            foreach($this->db->all('SELECT record_kind,record_id,gross_amount,invoice_reference,billed_on FROM shipping_charge_records WHERE tenant_id=? AND connection_id=? ORDER BY billed_on DESC,record_id DESC LIMIT 200',[$tenant,$account['id']]) as $row)$out[]=['account'=>$account['name']]+$row;
        }
        return $out;
    }

    public function summary(int $tenant,string $start,string $end): array
    {
        $out=[];
        foreach($this->registry->connections($tenant,'shipping') as $account){
            $rows=$this->db->all('SELECT record_kind,COUNT(*) packages,SUM(gross_amount) gross_amount FROM shipping_charge_records WHERE tenant_id=? AND connection_id=? AND billed_on>=? AND billed_on<? GROUP BY record_kind ORDER BY record_kind',[$tenant,$account['id'],$start,$end]);
            foreach($rows as $row)$out[]=['name'=>$account['module_name'].' / '.$account['name']]+$row;
        }
        return $out;
    }
}
