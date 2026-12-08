<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\Registry;

final class ChannelPolicies
{
    public function __construct(private Database $db,private Registry $registry) {}

    private function check(int $tenant,int $product,int $connection): void
    {
        $allowed=array_map('intval',array_column($this->registry->connections($tenant,'marketplace'),'id'));
        if(!in_array($connection,$allowed,true)||!$this->db->one('SELECT id FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$product]))throw new HttpError(404,'Etkin mağaza veya ürün bulunamadı.');
    }

    public function read(int $tenant,int $product,int $connection): array
    {
        return ['price_rule'=>$this->db->one('SELECT fixed_cost,commission,margin FROM channel_price_rules WHERE tenant_id=? AND product_id=? AND connection_id=?',[$tenant,$product,$connection]),
            'stock_caps'=>array_column($this->db->all('SELECT s.variant_id,s.maximum FROM channel_stock_caps s JOIN variants v ON v.tenant_id=s.tenant_id AND v.id=s.variant_id WHERE s.tenant_id=? AND v.product_id=? AND s.connection_id=?',[$tenant,$product,$connection]),'maximum','variant_id')];
    }

    public function savePrice(int $tenant,int $product,int $connection,bool $enabled,array $input,?int $actor=null): void
    {
        $this->db->transaction(function()use($tenant,$product,$connection,$enabled,$input,$actor){
            $this->check($tenant,$product,$connection);
            $before=$this->db->one('SELECT fixed_cost,commission,margin FROM channel_price_rules WHERE tenant_id=? AND product_id=? AND connection_id=? FOR UPDATE',[$tenant,$product,$connection])??[];
            $rule=[];
            if(!$enabled)$this->db->execute('DELETE FROM channel_price_rules WHERE tenant_id=? AND product_id=? AND connection_id=?',[$tenant,$product,$connection]);
            else{
                $fixed=Money::decimal(Money::minor($input['fixed']??'0'));
                $commission=Money::decimal(Money::minor($input['commission']??'0'));
                $margin=Money::decimal(Money::minor($input['margin']??'0'));
                $rule=['fixed_cost'=>$fixed,'commission'=>$commission,'margin'=>$margin];
                $this->prices($tenant,$product,$rule);
                $this->db->execute('INSERT INTO channel_price_rules(tenant_id,product_id,connection_id,fixed_cost,commission,margin) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE fixed_cost=VALUES(fixed_cost),commission=VALUES(commission),margin=VALUES(margin)',[$tenant,$product,$connection,$fixed,$commission,$margin]);
            }
            \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'channel_price_rule',$product,$before,$rule,['connection_id'=>$connection]);
            (new SyncQueue($this->db))->forProduct($tenant,$product,'sync_price',$connection);
        });
    }

    public function prices(int $tenant,int $product,array $rule): array
    {
        $rows=$this->db->all('SELECT v.id,COALESCE(vc.cost,p.cost) cost,COALESCE(s.vat_rate,0) vat FROM variants v JOIN products p ON p.tenant_id=v.tenant_id AND p.id=v.product_id LEFT JOIN variant_costs vc ON vc.tenant_id=v.tenant_id AND vc.variant_id=v.id LEFT JOIN product_specs s ON s.tenant_id=p.tenant_id AND s.product_id=p.id WHERE v.tenant_id=? AND v.product_id=?',[$tenant,$product]);
        $prices=[];
        foreach($rows as $row)$prices[(int)$row['id']]=ChannelPricing::calculate($row['cost'],$rule['fixed_cost'],$row['vat'],$rule['commission'],$rule['margin']);
        return $prices;
    }

    public function saveStock(int $tenant,int $product,int $connection,array $caps,?int $actor=null): void
    {
        $this->db->transaction(function()use($tenant,$product,$connection,$caps,$actor){
            $this->check($tenant,$product,$connection);
            foreach($caps as $variant=>$value){
                if(!$this->db->one('SELECT id FROM variants WHERE tenant_id=? AND product_id=? AND id=?',[$tenant,$product,$variant]))throw new HttpError(404,'Varyasyon bulunamadı.');
                $before=$this->db->one('SELECT maximum FROM channel_stock_caps WHERE tenant_id=? AND variant_id=? AND connection_id=? FOR UPDATE',[$tenant,$variant,$connection])??[];
                $after=[];
                if($value==='')$this->db->execute('DELETE FROM channel_stock_caps WHERE tenant_id=? AND variant_id=? AND connection_id=?',[$tenant,$variant,$connection]);
                else{
                    $maximum=WarehouseOperations::quantity($value);
                    $this->db->execute('INSERT INTO channel_stock_caps(tenant_id,variant_id,connection_id,maximum) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE maximum=VALUES(maximum)',[$tenant,$variant,$connection,$maximum]);
                    $after=['maximum'=>$maximum];
                }
                \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'channel_stock_cap',(int)$variant,$before,$after,['connection_id'=>$connection]);
            }
            (new SyncQueue($this->db))->forProduct($tenant,$product,'sync_stock',$connection);
        });
    }

    public function apply(int $tenant,int $product,int $connection,array $payload,string $operation): array
    {
        $policy=$this->read($tenant,$product,$connection);
        foreach($payload['variants'] as &$variant){
            $id=(int)$variant['id'];
            $variant['available']=(new StockAllocations($this->db))->published($tenant,$id,$connection,(int)$variant['available']);
            if(isset($policy['stock_caps'][$id]))$variant['available']=min((int)$variant['available'],(int)$policy['stock_caps'][$id]);
        }
        unset($variant);
        if($policy['price_rule']&&$operation!=='sync_stock'){
            $payload['channel_overrides']['variant_prices']=$this->prices($tenant,$product,$policy['price_rule']);
            $payload['price_override']=null;
        }
        return $payload;
    }
}
