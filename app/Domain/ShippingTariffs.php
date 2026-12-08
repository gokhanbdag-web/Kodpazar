<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Auth,Audit,Database,HttpError};
use KodPazar\Modules\Registry;

final class ShippingTariffs
{
    public function __construct(private Database $db,private Registry $registry) {}

    public static function desi(string $value): string
    {
        $value=trim($value);
        if(!preg_match('/^\d{1,8}(\.\d{1,2})?$/D',$value)||Money::minor($value)===0)throw new \InvalidArgumentException('Pozitif ve en fazla iki ondalıklı desi giriniz.');
        return Money::decimal(Money::minor($value));
    }

    private function accounts(int $tenant): array
    {
        return array_values(array_filter($this->registry->connections($tenant,'shipping'),static fn($a)=>in_array('create_shipment',$a['capabilities'],true)));
    }

    public function change(array $actor,string $module,int $connection,string $upper,?string $price): void
    {
        Auth::requireRole($actor,['owner']);$tenant=Auth::tenant($actor);
        $upper=self::desi($upper);
        $gross=$price===null?null:Money::decimal(Money::minor($price));
        $this->db->transaction(function()use($actor,$tenant,$module,$connection,$upper,$gross){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            if(!$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND active=1 AND role='owner'",[$tenant,$actor['id']]))throw new HttpError(403,'Etkin firma sahibi gerekli.');
            $account=null;
            foreach($this->accounts($tenant) as $a)if((int)$a['id']===$connection&&$a['module_id']===$module)$account=$a;
            if(!$account)throw new HttpError(404,'Etkin kargo bağlantısı bulunamadı.');
            $before=$this->db->one('SELECT gross_price FROM shipping_tariff_bands WHERE tenant_id=? AND connection_id=? AND upper_desi=? FOR UPDATE',[$tenant,$connection,$upper]);
            if($gross===null){
                if(!$before)return;
                $this->db->execute('DELETE FROM shipping_tariff_bands WHERE tenant_id=? AND connection_id=? AND upper_desi=?',[$tenant,$connection,$upper]);
            }else{
                if($before&&$before['gross_price']===$gross)return;
                if(!$before&&(int)$this->db->one('SELECT COUNT(*) n FROM shipping_tariff_bands WHERE tenant_id=? AND connection_id=?',[$tenant,$connection])['n']>=100)throw new HttpError(422,'Bağlantı başına en fazla 100 desi kademesi.');
                $this->db->execute('INSERT INTO shipping_tariff_bands(tenant_id,connection_id,upper_desi,gross_price) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE gross_price=VALUES(gross_price)',[$tenant,$connection,$upper,$gross]);
            }
            Audit::record($this->db,$actor,'shipping.tariff.change','Bağlantı #'.$connection.' / '.$upper.' desi / '.($before['gross_price']??'yok').' → '.($gross??'yok'));
        });
    }

    public function bands(int $tenant,string $module): array
    {
        $rows=[];
        foreach($this->accounts($tenant) as $account){
            if($account['module_id']!==$module)continue;
            foreach($this->db->all('SELECT upper_desi,gross_price,updated_at FROM shipping_tariff_bands WHERE tenant_id=? AND connection_id=? ORDER BY upper_desi',[$tenant,$account['id']]) as $band){
                $rows[]=['connection_id'=>$account['id'],'account'=>$account['name']]+$band;
            }
        }
        return $rows;
    }

    public function compare(int $tenant,string $desi): array
    {
        $desi=self::desi($desi);$rows=[];
        foreach($this->accounts($tenant) as $account){
            $band=$this->db->one('SELECT upper_desi,gross_price,updated_at FROM shipping_tariff_bands WHERE tenant_id=? AND connection_id=? AND upper_desi>=? ORDER BY upper_desi LIMIT 1',[$tenant,$account['id'],$desi]);
            $rows[]=['name'=>$account['module_name'].' / '.$account['name'],'connection_id'=>$account['id'],'gross_price'=>$band['gross_price']??null,'upper_desi'=>$band['upper_desi']??null,'updated_at'=>$band['updated_at']??null];
        }
        usort($rows,static function($a,$b){
            if($a['gross_price']===null||$b['gross_price']===null)return ($a['gross_price']===null)<=>($b['gross_price']===null)?:($a['connection_id']<=>$b['connection_id']);
            return Money::minor($a['gross_price'])<=>Money::minor($b['gross_price'])?:($a['connection_id']<=>$b['connection_id']);
        });
        return $rows;
    }
}
