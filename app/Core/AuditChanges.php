<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class AuditChanges
{
    // Explicit field allowlist; sensitive or long text values are never copied to history.
    private const FIELDS=[
        'product'=>['name','category_id','brand_id','cost','price','active'],
        'variant'=>['sku','price','variant_cost'],
        'attribute'=>['name'],
        'attribute_value'=>['name'],
        'category'=>['name','parent_id'],
        'warehouse'=>['name','priority'],
        'company'=>[],
        'role'=>['permissions'],
        'staff_role'=>['role_id'],
        'brand'=>['name'],
        'customer'=>['active'],
        'customer_address'=>['active'],
        'inventory_policy'=>['minimum_stock','safety_stock'],
        'stock_count'=>['quantity'],
        'stock_adjustment'=>['quantity'],
        'stock_transfer'=>['quantity'],
        'stock_reservation'=>['reserved'],
        'timed_reservation'=>['quantity','active','expires_at'],
        'timed_reservation_expiry'=>['active'],
        'damage_quarantine'=>['damaged_quantity'],
        'damage_recover'=>['damaged_quantity'],
        'damage_writeoff'=>['damaged_quantity'],
        'damage_sellable'=>['quantity'],
        'return_request'=>['status','quantity','reason','restock','resolution_id'],
        'order_stage'=>['stage'],
        'order_payment'=>['status','origin','total'],
        'order_refund'=>['quantity','refund_amount','vat_adjustment','recovered_cost','restocked'],
        'damage_return'=>['damaged_quantity'],
        'return_restock'=>['quantity'],
        'channel_price_rule'=>['fixed_cost','commission','margin'],
        'channel_stock_cap'=>['maximum'],
        'channel_stock_allocation'=>['quantity'],
        'inbound_product_policy'=>['policy'],
        'inbound_order_policy'=>['policy','warehouse_id'],
        'api_token'=>['active','scopes'],
        'outbound_webhook'=>['active','events'],
        'connection'=>['active','module_id'],
        'staff_account'=>['active'],
    ];
    private const REDACTED=[
        'product'=>['description'],
        'variant'=>['barcode','attributes'],
        'attribute'=>[],
        'attribute_value'=>[],
        'category'=>[],
        'warehouse'=>['address','city','district','postcode','phone'],
        'company'=>['name','legal_name','tax_number','tax_office','email','phone','address','city','district','postcode','country'],
        'role'=>['name'],
        'staff_role'=>[],
        'brand'=>[],
        'customer'=>['customer_name','customer_email','customer_phone','tax_number','tax_office'],
        'customer_address'=>['label','billing_address','shipping_address','shipping_city','shipping_district','shipping_postcode','shipping_country'],
        'inventory_policy'=>[],
        'stock_count'=>[],
        'stock_adjustment'=>[],
        'stock_transfer'=>[],
        'stock_reservation'=>[],
        'timed_reservation'=>[],
        'timed_reservation_expiry'=>[],
        'damage_quarantine'=>[],
        'damage_recover'=>[],
        'damage_writeoff'=>[],
        'damage_sellable'=>[],
        'return_request'=>[],
        'order_stage'=>[],
        'order_payment'=>[],
        'order_refund'=>[],
        'damage_return'=>[],
        'return_restock'=>[],
        'channel_price_rule'=>[],
        'channel_stock_cap'=>[],
        'channel_stock_allocation'=>[],
        'inbound_product_policy'=>[],
        'inbound_order_policy'=>[],
        'api_token'=>['name'],
        'outbound_webhook'=>['name','endpoint'],
        'connection'=>['name','credentials'],
        'staff_account'=>[],
    ];

    public static function diff(string $entity,array $before,array $after): array
    {
        if(!isset(self::FIELDS[$entity]))throw new \InvalidArgumentException('Unknown audit entity.');
        $result=[];
        foreach(array_merge(self::FIELDS[$entity],self::REDACTED[$entity]) as $field){
            $old=$before[$field]??null;$new=$after[$field]??null;
            $old=$old===null?null:(string)$old;
            $new=$new===null?null:(string)$new;
            if($old===$new)continue;
            if(in_array($field,self::REDACTED[$entity],true))$result[$field]=['redacted'=>true];
            else $result[$field]=['before'=>$old,'after'=>$new];
        }
        return $result;
    }

    public static function record(Database $db,int $tenant,?int $user,string $entity,int $id,array $before,array $after,array $context=[]): void
    {
        if(!$db->pdo->inTransaction())throw new \LogicException('Audit changes require transaction.');
        $changes=self::diff($entity,$before,$after);
        if(!$changes)return;
        // Actor IDs are accepted only from trusted callers and must belong to the tenant.
        if($user!==null&&!$db->one('SELECT id FROM account_identities WHERE tenant_id=? AND id=?',[$tenant,$user]))throw new \LogicException('Invalid audit actor.');
        $contextFields=['inventory_policy'=>['warehouse_id'],'stock_count'=>['warehouse_id'],'stock_adjustment'=>['warehouse_id'],'stock_transfer'=>['warehouse_id'],'stock_reservation'=>['warehouse_id'],'timed_reservation'=>['variant_id','warehouse_id'],'timed_reservation_expiry'=>['variant_id','warehouse_id'],'damage_quarantine'=>['warehouse_id'],'damage_recover'=>['warehouse_id'],'damage_writeoff'=>['warehouse_id'],'damage_sellable'=>['warehouse_id'],'return_request'=>['order_id','item_id'],'order_refund'=>['order_id','item_id'],'damage_return'=>['warehouse_id'],'return_restock'=>['warehouse_id'],'channel_price_rule'=>['connection_id'],'channel_stock_cap'=>['connection_id'],'channel_stock_allocation'=>['warehouse_id','connection_id']];
        if(array_keys($context)!==($contextFields[$entity]??[]))throw new \LogicException('Invalid audit context.');
        $detail=(string)$id;
        foreach($context as $field=>$value){
            if(!is_int($value)||$value<1)throw new \LogicException('Invalid audit context identifier.');
            $detail.=' / '.$field.'='.$value;
        }
        Audit::record($db,['tenant_id'=>$tenant,'id'=>$user],'change.'.$entity,$detail);
        $audit=$db->id();
        $db->execute('INSERT INTO audit_changes(audit_id,entity,entity_id,changes) VALUES(?,?,?,?)',
            [$audit,$entity,$id,json_encode($changes,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
        if($user===null)ApiAudit::attach($db,$tenant,$audit);
    }
}
