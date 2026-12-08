<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\Registry;

final class InboundPolicies
{
    public const POLICIES=['product'=>['review','match','create_or_match'],'order'=>['review','auto']];
    public function __construct(private Database $db,private array $config,private Registry $registry) {}

    public function save(int $tenant,string $module,int $connection,string $kind,string $policy,int $warehouse,?int $actor=null): void
    {
        if(!isset(self::POLICIES[$kind])||!in_array($policy,self::POLICIES[$kind],true))throw new HttpError(422,'Geçersiz aktarım politikası.');
        $operation=$kind==='product'?'import_products':'import_orders';
        (new ChannelRecords($this->db,$this->registry))->account($tenant,$module,$connection,$operation);
        if($kind==='order'&&$policy==='auto'){
            if(!$this->db->one('SELECT id FROM warehouses WHERE tenant_id=? AND id=?',[$tenant,$warehouse]))throw new HttpError(422,'Otomatik sipariş aktarımı için depo seçin.');
        }else $warehouse=null;
        $this->db->transaction(function()use($tenant,$connection,$kind,$policy,$warehouse,$actor,$module,$operation){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            (new ChannelRecords($this->db,$this->registry))->account($tenant,$module,$connection,$operation);
            $before=$this->db->one('SELECT policy,warehouse_id FROM inbound_policies WHERE tenant_id=? AND connection_id=? AND kind=? FOR UPDATE',[$tenant,$connection,$kind])??[];
            $this->db->execute('INSERT INTO inbound_policies(tenant_id,connection_id,kind,policy,warehouse_id) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE policy=VALUES(policy),warehouse_id=VALUES(warehouse_id)',[$tenant,$connection,$kind,$policy,$warehouse]);
            \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'inbound_'.$kind.'_policy',$connection,$before,['policy'=>$policy,'warehouse_id'=>$warehouse]);
        });
    }

    public function rows(int $tenant,string $module): array
    {
        $this->registry->require($tenant,$module);
        return $this->db->all('SELECT p.*,c.name account FROM inbound_policies p JOIN connections c ON c.tenant_id=p.tenant_id AND c.id=p.connection_id WHERE p.tenant_id=? AND c.module_id=? AND c.active=1 ORDER BY c.name,p.kind',[$tenant,$module]);
    }

    /** Called inside the ingestion transaction; only explicit, current policy permits mutation. */
    public function attempt(int $tenant,int $connection,string $kind,string $external): void
    {
        $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
        $rule=$this->db->one('SELECT p.*,c.module_id FROM inbound_policies p JOIN connections c ON c.tenant_id=p.tenant_id AND c.id=p.connection_id AND c.active=1 WHERE p.tenant_id=? AND p.connection_id=? AND p.kind=? FOR UPDATE',[$tenant,$connection,$kind]);
        if(!$rule||$rule['policy']==='review')return;
        $row=$this->db->one("SELECT * FROM inbound_records WHERE tenant_id=? AND connection_id=? AND kind=? AND external_id=? AND status='pending' FOR UPDATE",[$tenant,$connection,$kind,$external]);
        if(!$row)return;
        try{
            (new ChannelRecords($this->db,$this->registry))->account($tenant,$rule['module_id'],$connection,$kind==='product'?'import_products':'import_orders');
            $data=json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);
            $product=0;
            if($kind==='product'){
                $sku=trim((string)($data['sku']??''));
                $existing=$this->db->one('SELECT id FROM products WHERE tenant_id=? AND sku=?',[$tenant,$sku]);
                $product=(int)($existing['id']??0);
                if(!$product&&$rule['policy']!=='create_or_match')throw new HttpError(422,'SKU eşleşmesi bulunamadı.');
            }
            (new Inbound($this->db,$this->config,$this->registry))->apply($tenant,$rule['module_id'],(int)$row['id'],(int)$rule['warehouse_id'],$product);
            $this->db->execute('DELETE FROM inbound_policy_errors WHERE record_id=?',[$row['id']]);
        }catch(HttpError|\InvalidArgumentException $e){
            $this->db->execute('INSERT INTO inbound_policy_errors(record_id,reason) VALUES(?,?) ON DUPLICATE KEY UPDATE reason=VALUES(reason)',[$row['id'],substr($e->getMessage(),0,500)]);
        }
    }
}
