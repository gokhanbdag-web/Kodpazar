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

    public static function record(Database $db,int $tenant,?int $user,string $entity,int $id,array $before,array $after): void
    {
        if(!$db->pdo->inTransaction())throw new \LogicException('Audit changes require transaction.');
        $changes=self::diff($entity,$before,$after);
        if(!$changes)return;
        // Actor IDs are accepted only from trusted callers and must belong to the tenant.
        if($user!==null&&!$db->one('SELECT id FROM users WHERE tenant_id=? AND id=?',[$tenant,$user]))throw new \LogicException('Invalid audit actor.');
        Audit::record($db,['tenant_id'=>$tenant,'id'=>$user],'change.'.$entity,(string)$id);
        $audit=$db->id();
        $db->execute('INSERT INTO audit_changes(audit_id,entity,entity_id,changes) VALUES(?,?,?,?)',
            [$audit,$entity,$id,json_encode($changes,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
    }
}
