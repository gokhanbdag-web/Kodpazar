<?php
declare(strict_types=1);
namespace KodPazar\Core;
final class Audit {
    public static function record(Database $db,array $user,string $action,string $detail=''): void { $db->execute('INSERT INTO audit_log(tenant_id,user_id,action,detail) VALUES(?,?,?,?)',[$user['tenant_id'],$user['id'],$action,substr($detail,0,500)]); }
    public static function search(Database $db,int $tenant,array $filters): array
    {
        $sql='SELECT a.id,a.created_at,a.action,a.detail,u.email,c.entity,c.entity_id,c.changes,aa.token_id api_token_id FROM audit_log a LEFT JOIN audit_changes c ON c.audit_id=a.id LEFT JOIN audit_api_actors aa ON aa.audit_id=a.id LEFT JOIN account_identities u ON u.id=a.user_id AND u.tenant_id=a.tenant_id WHERE a.tenant_id=?';
        $params=[$tenant];
        $action=trim((string)($filters['action_filter']??''));
        if($action!==''){
            $sql.=" AND a.action LIKE ? ESCAPE '!'";
            $params[]='%'.strtr(substr($action,0,100),['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        }
        foreach(['from'=>'>=','to'=>'<'] as $field=>$operator){
            $day=(string)($filters[$field]??'');
            if($day==='')continue;
            $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$day);
            if(!$date||$date->format('Y-m-d')!==$day)throw new \InvalidArgumentException('Geçersiz denetim tarihi.');
            $sql.=" AND a.created_at $operator ?";
            $params[]=($field==='to'?$date->modify('+1 day'):$date)->format('Y-m-d H:i:s');
        }
        $token=$filters['api_token_id']??'';
        if($token!==''){
            if((!is_string($token)&&!is_int($token))||!preg_match('/^[1-9][0-9]*$/D',(string)$token)||filter_var($token,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false)throw new \InvalidArgumentException('Geçersiz API anahtarı numarası.');
            $sql.=' AND aa.token_id=?';$params[]=(int)$token;
        }
        if((int)($filters['before']??0)>0){$sql.=' AND a.id<?';$params[]=(int)$filters['before'];}
        return $db->all($sql.' ORDER BY a.id DESC LIMIT 200',$params);
    }
}
