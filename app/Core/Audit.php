<?php
declare(strict_types=1);
namespace KodPazar\Core;
final class Audit {
    public static function record(Database $db,array $user,string $action,string $detail=''): void { $db->execute('INSERT INTO audit_log(tenant_id,user_id,action,detail) VALUES(?,?,?,?)',[$user['tenant_id'],$user['id'],$action,substr($detail,0,500)]); }
}
