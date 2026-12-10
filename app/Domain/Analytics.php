<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class Analytics
{
    public function __construct(private Database $db) {}

    public function sales(int $tenant,string $since,string $group,string $until='9999-12-31 23:59:59'): array
    {
        $groups=['product'=>'p.name','variant'=>'v.sku','category'=>"COALESCE(c.name,'Kategorisiz')",'brand'=>"COALESCE(b.name,'Markasız')",'source'=>'o.source'];
        if(!isset($groups[$group]))throw new \InvalidArgumentException('Geçersiz rapor grubu.');
        $key=$groups[$group];
        $identity=['product'=>'p.id','variant'=>'v.id','category'=>'c.id','brand'=>'b.id','source'=>'o.source'][$group];
        // Group by identity as well as label, because separate products can share a name.
        // Line-level contribution includes allocated fees but not returns.
        return $this->db->all("SELECT $key label,SUM(i.quantity) quantity,SUM(i.quantity*i.unit_price-COALESCE(a.discount,0)) gross,SUM(i.quantity*i.unit_price-COALESCE(a.discount,0)-d.vat_total-i.quantity*d.unit_cost-COALESCE(a.commission,0)-COALESCE(a.shipping_cost,0)-COALESCE(a.other_cost,0)) line_contribution,SUM(a.item_id IS NULL) unallocated
            FROM order_items i JOIN orders o ON o.tenant_id=i.tenant_id AND o.id=i.order_id JOIN order_details od ON od.tenant_id=o.tenant_id AND od.order_id=o.id
            JOIN order_line_details d ON d.tenant_id=i.tenant_id AND d.order_id=i.order_id AND d.item_id=i.id
            LEFT JOIN order_line_adjustments a ON a.item_id=i.id AND a.tenant_id=i.tenant_id AND a.order_id=i.order_id
            JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id JOIN products p ON p.tenant_id=v.tenant_id AND p.id=v.product_id
            LEFT JOIN categories c ON c.tenant_id=p.tenant_id AND c.id=p.category_id LEFT JOIN brands b ON b.tenant_id=p.tenant_id AND b.id=p.brand_id
            WHERE i.tenant_id=? AND o.status='paid' AND od.paid_at>=? AND od.paid_at<? GROUP BY $identity,$key ORDER BY gross DESC,$identity ASC LIMIT 20",[$tenant,$since,$until]);
    }

    public function stock(int $tenant): array
    {
        return $this->db->all('SELECT w.name label,SUM(i.quantity) quantity,SUM(i.reserved) reserved,SUM(i.quantity*COALESCE(vc.cost,p.cost)) valuation FROM inventory i JOIN warehouses w ON w.tenant_id=i.tenant_id AND w.id=i.warehouse_id JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id JOIN products p ON p.tenant_id=v.tenant_id AND p.id=v.product_id LEFT JOIN variant_costs vc ON vc.tenant_id=v.tenant_id AND vc.variant_id=v.id WHERE i.tenant_id=? GROUP BY w.id,w.name ORDER BY w.name',[$tenant]);
    }

    public function returns(int $tenant,string $since,string $until='9999-12-31 23:59:59'): array
    {
        return $this->db->all('SELECT v.sku label,SUM(r.quantity) quantity,SUM(r.refund_amount) refund FROM order_returns r JOIN order_items i ON i.tenant_id=r.tenant_id AND i.id=r.item_id JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id WHERE r.tenant_id=? AND r.created_at>=? AND r.created_at<? GROUP BY v.sku ORDER BY quantity DESC LIMIT 20',[$tenant,$since,$until]);
    }
}
