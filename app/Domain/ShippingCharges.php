<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Auth,Audit,Database,HttpError};
use KodPazar\Modules\Registry;

final class ShippingCharges
{
    public const REASONS=['entry_error'=>'Kayıt hatası','replacement'=>'Belge değişikliği','external_cancel'=>'Dış belge iptali','other'=>'Diğer muhasebe düzeltmesi'];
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
            if(!$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND active=1 AND role='owner'",[$tenant,$actor['id']]))throw new HttpError(403,'Etkin firma sahibi gerekli.');
            $shipment=$this->db->one("SELECT connection_id,external_id FROM $table WHERE tenant_id=? AND id=? FOR UPDATE",[$tenant,$id]);
            if(!$shipment||!$shipment['external_id']||!in_array((int)$shipment['connection_id'],array_map('intval',array_column($this->accounts($tenant,$module),'id')),true))throw new HttpError(404,'Doğrulanmış etkin gönderi bulunamadı.');
            $connection=(int)$shipment['connection_id'];
            $old=$this->db->one('SELECT gross_amount,invoice_reference,billed_on FROM shipping_charge_records WHERE tenant_id=? AND connection_id=? AND record_kind=? AND record_id=? FOR UPDATE',[$tenant,$connection,$kind,$id]);
            if($old&&$this->db->one('SELECT id FROM shipping_charge_revisions WHERE tenant_id=? AND connection_id=? AND record_kind=? AND record_id=? LIMIT 1',[$tenant,$connection,$kind,$id]))throw new HttpError(409,'Revizyon geçmişi mevcut; düzeltme iş akışını kullanın.');
            if($old&&$old['gross_amount']===$gross&&$old['invoice_reference']===$reference&&$old['billed_on']===$date)return;
            if($old)throw new HttpError(409,'Maliyet kaydı mevcut; düzeltme iş akışı gereklidir.');
            $this->db->execute('INSERT INTO shipping_charge_records(tenant_id,connection_id,record_kind,record_id,gross_amount,invoice_reference,billed_on,recorded_by) VALUES(?,?,?,?,?,?,?,?)',[$tenant,$connection,$kind,$id,$gross,$reference,$date,$actor['id']]);
            Audit::record($this->db,$actor,'shipping.charge.record',$kind.' #'.$id.' / '.$gross.' TL');
        });
    }

    public function revise(array $actor,string $module,int $connection,string $kind,int $id,int $expected,string $action,string $reason,array $input): void
    {
        Auth::requireRole($actor,['owner']);$tenant=Auth::tenant($actor);
        if(!isset(self::TABLES[$kind],self::REASONS[$reason])||!in_array($action,['correct','void'],true)||$id<1||$expected<0)throw new \InvalidArgumentException('Geçersiz maliyet revizyonu.');
        $this->db->transaction(function()use($actor,$tenant,$module,$connection,$kind,$id,$expected,$action,$reason,$input){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            if(!$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND active=1 AND role='owner'",[$tenant,$actor['id']]))throw new HttpError(403,'Yalnız etkin firma sahibi düzeltme yapabilir.');
            if(!in_array($connection,array_map('intval',array_column($this->accounts($tenant,$module),'id')),true))throw new HttpError(404,'Etkin kargo bağlantısı bulunamadı.');
            $key=[$tenant,$connection,$kind,$id];
            $initial=$this->db->one('SELECT * FROM shipping_charge_records WHERE tenant_id=? AND connection_id=? AND record_kind=? AND record_id=? FOR UPDATE',$key);
            if(!$initial)throw new HttpError(404,'Maliyet kaydı bulunamadı.');
            $latest=$this->db->one('SELECT * FROM shipping_charge_revisions WHERE tenant_id=? AND connection_id=? AND record_kind=? AND record_id=? ORDER BY id DESC LIMIT 1',$key);
            if((int)($latest['id']??0)!==$expected)throw new HttpError(409,'Kayıt değişti; sayfayı yenileyin.');
            $current=$latest??$initial;
            $gross=$current['gross_amount'];$reference=$current['invoice_reference'];$date=$current['billed_on'];
            if($action==='void'){
                if(($latest['action']??'')==='void')return;
            }else{
                foreach(['gross_amount','invoice_reference','billed_on'] as $field)if(!is_string($input[$field]??null))throw new \InvalidArgumentException('Geçersiz maliyet bilgisi.');
                $gross=Money::decimal(Money::minor($input['gross_amount']));
                $reference=trim($input['invoice_reference']);$date=Settlements::date($input['billed_on']);
                if($reference===''||strlen($reference)>190||preg_match('/[\x00-\x1f\x7f]/',$reference)||$date>date('Y-m-d'))throw new \InvalidArgumentException('Geçersiz belge bilgisi.');
                if(($latest['action']??'')!=='void'&&$gross===$current['gross_amount']&&$reference===$current['invoice_reference']&&$date===$current['billed_on'])return;
            }
            $this->db->execute('INSERT INTO shipping_charge_revisions(tenant_id,connection_id,record_kind,record_id,action,reason,gross_amount,invoice_reference,billed_on,recorded_by) VALUES(?,?,?,?,?,?,?,?,?,?)',[...$key,$action,$reason,$gross,$reference,$date,$actor['id']]);
            Audit::record($this->db,$actor,'shipping.charge.'.$action,$kind.' #'.$id.' / '.self::REASONS[$reason]);
        });
    }

    private static function currentJoin(): string
    {
        return ' FROM shipping_charge_records c LEFT JOIN shipping_charge_revisions r ON r.id=(SELECT MAX(x.id) FROM shipping_charge_revisions x WHERE x.tenant_id=c.tenant_id AND x.connection_id=c.connection_id AND x.record_kind=c.record_kind AND x.record_id=c.record_id)';
    }

    public function history(int $tenant,string $module,int $connection,string $kind,int $id): array
    {
        if(!isset(self::TABLES[$kind])||!in_array($connection,array_map('intval',array_column($this->accounts($tenant,$module),'id')),true))throw new HttpError(404,'Maliyet kaydı bulunamadı.');
        $key=[$tenant,$connection,$kind,$id];
        $initial=$this->db->one("SELECT 0 id,'record' action,'' reason,gross_amount,invoice_reference,billed_on,recorded_by,recorded_at FROM shipping_charge_records WHERE tenant_id=? AND connection_id=? AND record_kind=? AND record_id=?",$key);
        if(!$initial)throw new HttpError(404,'Maliyet kaydı bulunamadı.');
        return array_merge($this->db->all('SELECT id,action,reason,gross_amount,invoice_reference,billed_on,recorded_by,recorded_at FROM shipping_charge_revisions WHERE tenant_id=? AND connection_id=? AND record_kind=? AND record_id=? ORDER BY id DESC LIMIT 200',$key),[$initial]);
    }

    public function rows(int $tenant,string $module): array
    {
        $out=[];
        foreach($this->accounts($tenant,$module) as $account){
            foreach($this->db->all("SELECT c.connection_id,c.record_kind,c.record_id,COALESCE(r.gross_amount,c.gross_amount) gross_amount,COALESCE(r.invoice_reference,c.invoice_reference) invoice_reference,COALESCE(r.billed_on,c.billed_on) billed_on,COALESCE(r.id,0) revision_id,COALESCE(r.action,'record') revision_action".self::currentJoin().' WHERE c.tenant_id=? AND c.connection_id=? ORDER BY billed_on DESC,c.record_id DESC LIMIT 200',[$tenant,$account['id']]) as $row)$out[]=['account'=>$account['name']]+$row;
        }
        return $out;
    }

    public function summary(int $tenant,string $start,string $end): array
    {
        $out=[];
        foreach($this->registry->connections($tenant,'shipping') as $account){
            $rows=$this->db->all("SELECT c.record_kind,COUNT(*) packages,SUM(COALESCE(r.gross_amount,c.gross_amount)) gross_amount".self::currentJoin()." WHERE c.tenant_id=? AND c.connection_id=? AND COALESCE(r.action,'record')<>'void' AND COALESCE(r.billed_on,c.billed_on)>=? AND COALESCE(r.billed_on,c.billed_on)<? GROUP BY c.record_kind ORDER BY c.record_kind",[$tenant,$account['id'],$start,$end]);
            foreach($rows as $row)$out[]=['name'=>$account['module_name'].' / '.$account['name']]+$row;
        }
        return $out;
    }
}
