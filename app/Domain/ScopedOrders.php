<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class ScopedOrders
{
    public function __construct(private Database $db) {}

    // All lines must have a known, allowed warehouse; an order is never partially exposed.
    public static function condition(?array $scope): array
    {
        if($scope===null)return ['',[]];
        if($scope['mode']!=='combined'||!$scope['ids']||(empty($scope['store_ids'])&&empty($scope['local_orders'])))return [' AND 1=0',[]];
        $stores=array_map(static fn($id)=>'connection:'.$id,$scope['store_ids']??[]);
        if(!empty($scope['local_orders']))$stores[]='manual';
        $storeSlots=implode(',',array_fill(0,count($stores),'?'));
        $warehouseSlots=implode(',',array_fill(0,count($scope['ids']),'?'));
        return [" AND o.source IN ($storeSlots)
            AND EXISTS (SELECT 1 FROM order_items i WHERE i.tenant_id=o.tenant_id AND i.order_id=o.id)
            AND NOT EXISTS (SELECT 1 FROM order_items i LEFT JOIN order_line_details x ON x.tenant_id=i.tenant_id AND x.order_id=i.order_id AND x.item_id=i.id WHERE i.tenant_id=o.tenant_id AND i.order_id=o.id AND (x.warehouse_id IS NULL OR x.warehouse_id NOT IN ($warehouseSlots)))",array_merge($stores,$scope['ids'])];
    }

    public function requireOrder(int $tenant,array $scope,int $id): void
    {
        [$where,$args]=self::condition($scope);
        if(!$this->db->one('SELECT o.id FROM orders o WHERE o.tenant_id=? AND o.id=?'.$where,[$tenant,$id,...$args]))throw new HttpError(403,'Sipariş kapsamı dışında.');
    }

    public function requireRelated(int $tenant,array $scope,string $table,int $id): void
    {
        if(!in_array($table,['order_items','return_requests','order_returns'],true))throw new \LogicException('Invalid order relation.');
        $row=$this->db->one('SELECT order_id FROM '.$table.' WHERE tenant_id=? AND id=?',[$tenant,$id]);
        if(!$row)throw new HttpError(403,'Sipariş kapsamı dışında.');
        $this->requireOrder($tenant,$scope,(int)$row['order_id']);
    }

    public function localVariants(int $tenant,array $scope): array
    {
        if($scope['mode']!=='combined'||empty($scope['local_orders'])||!$scope['ids'])return [];
        $marks=implode(',',array_fill(0,count($scope['ids']),'?'));
        return $this->db->all('SELECT DISTINCT v.id,v.sku name FROM variants v JOIN inventory i ON i.tenant_id=v.tenant_id AND i.variant_id=v.id JOIN products p ON p.tenant_id=v.tenant_id AND p.id=v.product_id WHERE v.tenant_id=? AND i.warehouse_id IN ('.$marks.') AND p.active=1 ORDER BY v.sku',[$tenant,...$scope['ids']]);
    }

    public function validateLocalCreation(int $tenant,array $scope,array $input): void
    {
        if($scope['mode']!=='combined'||empty($scope['local_orders'])||!empty($input['customer_address_id']))throw new HttpError(403,'Yerel sipariş yetkisi yok.');
        $lines=$input['lines']??[];
        if(!is_array($lines)||!$lines||count($lines)>100)throw new HttpError(422,'Sipariş kalemleri gerekli.');
        $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
        foreach($lines as $line){
            if(!is_array($line))throw new HttpError(422,'Geçersiz kalem.');
            $warehouse=OrderCreation::integer($line['warehouse_id']??null,1,PHP_INT_MAX);
            $variant=OrderCreation::integer($line['variant_id']??null,1,PHP_INT_MAX);
            if(!in_array($warehouse,$scope['ids'],true)||!$this->db->one('SELECT i.variant_id FROM inventory i JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id JOIN products p ON p.tenant_id=v.tenant_id AND p.id=v.product_id AND p.active=1 WHERE i.tenant_id=? AND i.warehouse_id=? AND i.variant_id=? FOR UPDATE',[$tenant,$warehouse,$variant]))throw new HttpError(403,'Depo veya ürün yetkisi yok.');
        }
        $existing=$this->db->one("SELECT id FROM orders WHERE tenant_id=? AND source='manual' AND external_id=?",[$tenant,trim((string)($input['external_id']??''))]);
        if($existing)$this->requireOrder($tenant,$scope,(int)$existing['id']);
    }

    public function search(int $tenant,array $scope,array $filters): array
    {
        [$where,$args]=self::condition($scope);
        $sql="SELECT o.id,o.external_id,o.source,o.status,o.total,o.created_at,COALESCE(op.stage,'new') stage FROM orders o LEFT JOIN order_operations op ON op.tenant_id=o.tenant_id AND op.order_id=o.id WHERE o.tenant_id=?".$where;
        $params=[$tenant,...$args];
        $q=trim((string)($filters['q']??''));
        if($q!==''){$sql.=" AND o.external_id LIKE ? ESCAPE '!'";$params[]='%'.strtr(substr($q,0,150),['!'=>'!!','%'=>'!%','_'=>'!_']).'%';}
        if(in_array($filters['status']??'',['paid','pending','cancelled'],true)){$sql.=' AND o.status=?';$params[]=$filters['status'];}
        if((int)($filters['before']??0)>0){$sql.=' AND o.id<?';$params[]=(int)$filters['before'];}
        return $this->db->all($sql.' ORDER BY o.id DESC LIMIT 50',$params);
    }

    public function daily(int $tenant,?array $scope,ReportPeriod $period): array
    {
        [$where,$args]=self::condition($scope);
        return $this->db->all("SELECT DATE(d.paid_at) day,COUNT(*) orders,SUM(o.total) total FROM orders o JOIN order_details d ON d.tenant_id=o.tenant_id AND d.order_id=o.id WHERE o.tenant_id=? AND o.status='paid' AND d.paid_at>=? AND d.paid_at<?".$where.' GROUP BY DATE(d.paid_at) ORDER BY day',[$tenant,$period->start,$period->end,...$args]);
    }

    public function export(int $tenant,array $scope,array $filters): void
    {
        $rows=[['Sipariş','Kaynak','Ödeme','Operasyon','Tutar (TL)','Tarih']];
        foreach($this->search($tenant,$scope,$filters) as $r)$rows[]=[$r['external_id'],$r['source'],$r['status'],OrderOperations::STAGES[$r['stage']],(float)$r['total'],$r['created_at']];
        Xlsx::download('kodpazar-yetkili-siparisler',$rows);
    }

    public function exportReport(int $tenant,?array $scope,ReportPeriod $period,string $format): void
    {
        $rows=[['Tarih','Ödenmiş sipariş','Brüt satış (TL)']];
        foreach($this->daily($tenant,$scope,$period) as $r)$rows[]=[$r['day'],(int)$r['orders'],FinancialReports::exportNumber($r['total'])];
        if($format==='xlsx'){Xlsx::download('kodpazar-yetkili-satis',$rows);return;}
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="kodpazar-yetkili-satis.csv"');
        $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");
        foreach($rows as $row)fputcsv($out,$row,';','"','');
        fclose($out);
    }
}
