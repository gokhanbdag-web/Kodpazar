<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class InboundOrderStatus
{
    public function __construct(private Database $db) {}

    /**
     * The adapter must supply an authoritative current state, not an unverified notification.
     * No incoming status may silently change the original order lines or amounts.
     */
    public function synchronize(int $tenant,int $connection,int $order,array $record): void
    {
        $local=$this->db->one('SELECT id,status,external_id FROM orders WHERE tenant_id=? AND id=? AND source=? FOR UPDATE',[$tenant,$order,'connection:'.$connection]);
        if(!$local||$local['external_id']!==($record['external_id']??null))throw new \RuntimeException('Order identity mismatch.');
        $status=$record['status']??null;
        if(!in_array($status,['pending','paid','cancelled'],true))throw new \RuntimeException('Unsupported remote order state.');
        $discount=Money::minor($record['details']['discount']??'0');
        $localDiscount=Money::minor($this->db->one('SELECT COALESCE(SUM(discount),0) n FROM order_line_adjustments WHERE tenant_id=? AND order_id=?',[$tenant,$order])['n']);
        if($discount!==$localDiscount)throw new \RuntimeException('Remote discount differs from local order.');
        $financial=$this->db->one('SELECT commission,shipping_cost,other_cost FROM order_details WHERE tenant_id=? AND order_id=? FOR UPDATE',[$tenant,$order]);
        foreach(['commission','shipping_cost','other_cost'] as $field)if(isset($record['details'][$field])&&(!$financial||Money::minor($record['details'][$field])!==Money::minor($financial[$field])))throw new \RuntimeException('Remote order financial terms differ from local order.');
        if(($local['status']==='cancelled'&&$status!=='cancelled')||($local['status']==='paid'&&$status==='pending'))throw new \RuntimeException('Remote order state regressed.');
        $remote=$record['lines']??null;
        if(!is_array($remote)||count($remote)<1||count($remote)>100)throw new \RuntimeException('Order lines are required for reconciliation.');
        $expected=[];
        foreach($this->db->all('SELECT v.sku,i.quantity,i.unit_price,d.vat_rate FROM order_items i JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id JOIN order_line_details d ON d.tenant_id=i.tenant_id AND d.item_id=i.id AND d.order_id=i.order_id WHERE i.tenant_id=? AND i.order_id=?',[$tenant,$order]) as $line){
            $key=json_encode([$line['sku'],Money::minor($line['unit_price']),Money::minor($line['vat_rate'])],JSON_THROW_ON_ERROR);
            $expected[$key]=($expected[$key]??0)+(int)$line['quantity'];
        }
        $actual=[];
        foreach($remote as $line){
            if(!is_array($line)||!is_string($line['sku']??null)||!is_numeric($line['quantity']??null)||(int)$line['quantity']<1||(string)(int)$line['quantity']!==(string)$line['quantity'])throw new \RuntimeException('Invalid remote order line.');
            $key=json_encode([$line['sku'],Money::minor($line['price']??''),Money::minor($line['vat_rate']??'0')],JSON_THROW_ON_ERROR);
            $actual[$key]=($actual[$key]??0)+(int)$line['quantity'];
        }
        ksort($expected);ksort($actual);
        if(!$expected||$expected!==$actual)throw new \RuntimeException('Remote order lines differ from the local order.');
        if($local['status']===$status)return;
        // A paid cancellation needs independently confirmed refund and physical stock receipt.
        // Do not automatically restock a paid order on a channel status alone.
        if($local['status']==='paid'&&$status==='cancelled')throw new \RuntimeException('Paid cancellation requires refund and stock review.');
        $orders=new Orders($this->db);
        if($local['status']==='pending'&&$status==='paid')$orders->transition($tenant,$order,'pay',null,'channel');
        elseif($local['status']==='pending'&&$status==='cancelled')$orders->transition($tenant,$order,'cancel',null,'channel');
        else throw new \RuntimeException('Unsupported order transition.');
    }
}
