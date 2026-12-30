<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class StockTransfer
{
    public function __construct(private Database $db) {}

    public function import(int $tenant,string $file,?int $actor=null,?array $warehouses=null): int
    {
        $rows=Xlsx::read($file);
        if(array_shift($rows)!==['sku','warehouse_id','quantity']||!$rows)throw new \InvalidArgumentException('SKU, warehouse_id ve quantity sütunları gerekli.');
        return $this->db->transaction(function()use($tenant,$rows,$actor,$warehouses){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $seen=[];$items=[];
            foreach($rows as $i=>$r){
                if(count($r)!==3)throw new HttpError(422,'Geçersiz satır: '.($i+2));
                // Validate the original XLSX string before conversion or permission lookup.
                // A huge number must never saturate to PHP_INT_MAX or alias a valid ID.
                $warehouse=OrderCreation::integer($r[1],1,PHP_INT_MAX);
                if($warehouses!==null&&!in_array($warehouse,$warehouses,true))throw new HttpError(403,'Depo yetkisi yok; satır '.($i+2));
                $v=$this->db->one('SELECT id FROM variants WHERE tenant_id=? AND sku=?',[$tenant,trim($r[0])]);
                $w=$this->db->one('SELECT id FROM warehouses WHERE tenant_id=? AND id=?',[$tenant,$warehouse]);
                if(!$v||!$w)throw new HttpError(422,'SKU veya depo bulunamadı; satır '.($i+2));
                $key=$v['id'].':'.$w['id'];
                if(isset($seen[$key]))throw new HttpError(422,'Tekrarlanan stok satırı: '.($i+2));
                $seen[$key]=true;$items[$key]=[(int)$v['id'],(int)$w['id'],WarehouseOperations::quantity($r[2])];
            }
            ksort($items);
            $ops=new WarehouseOperations($this->db);
            foreach($items as [$v,$w,$q])$ops->countStock($tenant,$v,$w,$q,$actor);
            return count($items);
        });
    }

    public function export(int $tenant,?array $warehouses=null): void
    {
        $rows=[['sku','warehouse_id','quantity']];
        $sql='SELECT v.sku,i.warehouse_id,i.quantity FROM inventory i JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id WHERE i.tenant_id=?';$args=[$tenant];
        if($warehouses!==null){$sql.=$warehouses?' AND i.warehouse_id IN ('.implode(',',array_fill(0,count($warehouses),'?')).')':' AND 1=0';$args=array_merge($args,$warehouses);}
        foreach($this->db->all($sql.' ORDER BY v.sku,i.warehouse_id LIMIT 10001',$args) as $r)$rows[]=[$r['sku'],(int)$r['warehouse_id'],(int)$r['quantity']];
        Xlsx::download('kodpazar-stok-sayimi',$rows);
    }

    public function movements(int $tenant,array $filters,?array $warehouses=null): array
    {
        $sql='SELECT m.*,v.sku,w.name warehouse FROM stock_movements m JOIN variants v ON v.tenant_id=m.tenant_id AND v.id=m.variant_id JOIN warehouses w ON w.tenant_id=m.tenant_id AND w.id=m.warehouse_id WHERE m.tenant_id=?';
        $params=[$tenant];
        if($warehouses!==null){
            if(!$warehouses)return [];
            $sql.=' AND m.warehouse_id IN ('.implode(',',array_fill(0,count($warehouses),'?')).')';
            $params=array_merge($params,$warehouses);
        }
        foreach(['variant_id','warehouse_id'] as $field)if((int)($filters[$field]??0)>0){$sql.=" AND m.$field=?";$params[]=(int)$filters[$field];}
        if(($filters['date_from']??'')!==''){$sql.=' AND m.created_at>=?';$params[]=Settlements::date($filters['date_from']);}
        if(($filters['date_to']??'')!==''){$sql.=' AND m.created_at<DATE_ADD(?, INTERVAL 1 DAY)';$params[]=Settlements::date($filters['date_to']);}
        if((int)($filters['before']??0)>0){$sql.=' AND m.id<?';$params[]=(int)$filters['before'];}
        return $this->db->all($sql.' ORDER BY m.id DESC LIMIT 100',$params);
    }
}
