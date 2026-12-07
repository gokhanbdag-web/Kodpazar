<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class ApiAudit
{
    // The numeric identity comes only from a successfully authenticated token,
    // never from a request body. Lock it for the duration of the mutation.
    public static function authorize(Database $db,int $tenant,int $token,string $scope): void
    {
        if(!$db->pdo->inTransaction())throw new \LogicException('API audit requires transaction.');
        $row=$db->one('SELECT scopes FROM api_tokens WHERE id=? AND tenant_id=? AND revoked_at IS NULL FOR UPDATE',[$token,$tenant]);
        if(!$row)throw new HttpError(401,'API anahtarı geçersiz.');
        if(!in_array($scope,json_decode($row['scopes'],true,32,JSON_THROW_ON_ERROR),true))throw new HttpError(403,'API kapsamı yetersiz.');
    }

    public static function record(Database $db,int $tenant,?int $token,string $action,int $entity): void
    {
        if(!$db->pdo->inTransaction())throw new \LogicException('API audit requires transaction.');
        Audit::record($db,['tenant_id'=>$tenant,'id'=>null],$action,(string)$entity);
        if($token!==null){
            $audit=$db->id();
            // A historical ID remains useful after revocation; no token material is saved.
            $db->execute('INSERT INTO audit_api_actors(audit_id,token_id) VALUES(?,?)',[$audit,$token]);
        }
    }
}
