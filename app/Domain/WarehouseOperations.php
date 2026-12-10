<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class WarehouseOperations
{
    public const FIELDS=['address'=>['Adres',1000],'city'=>['İl',120],'district'=>['İlçe',120],'postcode'=>['Posta kodu',20],'phone'=>['Telefon',60]];
    public function __construct(private Database $db) {}

    public function rows(int $tenant): array
    {
        return $this->db->all('SELECT w.*,p.address,p.city,p.district,p.postcode,p.phone,COALESCE(p.priority,100) priority FROM warehouses w LEFT JOIN warehouse_profiles p ON p.tenant_id=w.tenant_id AND p.warehouse_id=w.id WHERE w.tenant_id=? ORDER BY priority,w.id',[$tenant]);
    }

    public function save(int $tenant,int $warehouse,array $input,?int $actor=null): void
    {
        $name=trim((string)($input['name']??''));
        if($name===''||strlen($name)>180)throw new \InvalidArgumentException('Depo adı gerekli.');
        $values=[];
        foreach(self::FIELDS as $key=>[$label,$limit]){
            $value=trim((string)($input[$key]??''));
            if(strlen($value)>$limit)throw new \InvalidArgumentException($label.' çok uzun.');
            $values[]=$value;
        }
        $priority=self::quantity($input['priority']??'100');
        $this->db->transaction(function()use($tenant,$warehouse,$name,$values,$priority,$actor){
            $before=$this->db->one('SELECT name FROM warehouses WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$warehouse]);
            if(!$before)throw new HttpError(404,'Depo bulunamadı.');
            $before+=($this->db->one('SELECT address,city,district,postcode,phone,priority FROM warehouse_profiles WHERE tenant_id=? AND warehouse_id=?',[$tenant,$warehouse])??[]);
            $before+=array_fill_keys(array_keys(self::FIELDS),'')+['priority'=>100];
            $this->db->execute('UPDATE warehouses SET name=? WHERE tenant_id=? AND id=?',[$name,$tenant,$warehouse]);
            $this->db->execute('INSERT INTO warehouse_profiles(tenant_id,warehouse_id,address,city,district,postcode,phone,priority) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE address=VALUES(address),city=VALUES(city),district=VALUES(district),postcode=VALUES(postcode),phone=VALUES(phone),priority=VALUES(priority)',[$tenant,$warehouse,...$values,$priority]);
            $after=['name'=>$name,'priority'=>$priority]+array_combine(array_keys(self::FIELDS),$values);
            \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'warehouse',$warehouse,$before,$after);
        });
    }

    public static function quantity($value): int
    {
        if(!is_scalar($value)||!preg_match('/^\d{1,10}$/D',(string)$value)||(float)$value>2147483647)throw new \InvalidArgumentException('Geçersiz stok miktarı.');
        return (int)$value;
    }

    public function policy(int $tenant,int $variant,int $warehouse,int $minimum,int $safety,?int $actor=null): void
    {
        if($minimum<0||$safety<0)throw new \InvalidArgumentException('Stok sınırı negatif olamaz.');
        $this->db->transaction(function()use($tenant,$variant,$warehouse,$minimum,$safety,$actor){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $stock=$this->db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=? FOR UPDATE',[$tenant,$variant,$warehouse]);
            $before=$this->db->one('SELECT minimum_stock,safety_stock FROM inventory_policies WHERE tenant_id=? AND variant_id=? AND warehouse_id=? FOR UPDATE',[$tenant,$variant,$warehouse])??['minimum_stock'=>0,'safety_stock'=>0];
            $old=(int)$before['minimum_stock'];
            $available=$stock?(int)$stock['quantity']-(int)$stock['reserved']:0;
            $this->db->execute('INSERT INTO inventory_policies(tenant_id,variant_id,warehouse_id,minimum_stock,safety_stock) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE minimum_stock=VALUES(minimum_stock),safety_stock=VALUES(safety_stock)',[$tenant,$variant,$warehouse,$minimum,$safety]);
            \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'inventory_policy',$variant,$before,['minimum_stock'=>$minimum,'safety_stock'=>$safety],['warehouse_id'=>$warehouse]);
            (new StockThresholds($this->db))->crossing($tenant,$variant,$warehouse,$available,$available,$old);
            (new SyncQueue($this->db))->forVariant($tenant,$variant,'sync_stock');
        });
    }

    public function countStock(int $tenant,int $variant,int $warehouse,int $quantity,?int $actor=null): void
    {
        if($quantity<0)throw new \InvalidArgumentException('Stok negatif olamaz.');
        $this->db->transaction(function()use($tenant,$variant,$warehouse,$quantity,$actor){
            (new StockAllocations($this->db))->lock($tenant);
            $params=[$tenant,$variant,$warehouse];
            $this->db->execute('INSERT INTO inventory(tenant_id,variant_id,warehouse_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE quantity=quantity',$params);
            $current=$this->db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=? FOR UPDATE',$params);
            if($quantity<(int)$current['reserved'])throw new HttpError(409,'Sayım miktarı rezerve stoktan az olamaz.');
            $delta=$quantity-(int)$current['quantity'];
            if($delta){
                (new Inventory($this->db))->change($tenant,$variant,$warehouse,$delta,'stock_count');
                \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'stock_count',$variant,['quantity'=>(int)$current['quantity']],['quantity'=>$quantity],['warehouse_id'=>$warehouse]);
            }
        });
    }

    public function select(int $tenant,int $variant,int $quantity): int
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Allocation requires transaction.');
        $allocations=new StockAllocations($this->db);$allocations->lock($tenant);
        $rows=$this->db->all('SELECT i.warehouse_id FROM inventory i LEFT JOIN warehouse_profiles p ON p.tenant_id=i.tenant_id AND p.warehouse_id=i.warehouse_id WHERE i.tenant_id=? AND i.variant_id=? ORDER BY COALESCE(p.priority,100),i.warehouse_id FOR UPDATE',[$tenant,$variant]);
        foreach($rows as $row)if($allocations->available($tenant,$variant,(int)$row['warehouse_id'],null)>=$quantity)return (int)$row['warehouse_id'];
        throw new HttpError(409,'Yeterli stoklu depo bulunamadı.');
    }
}
