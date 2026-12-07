<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class ApiAudit
{
    private static ?\WeakMap $actors=null;

    // The identity comes only from an authenticated token, never the body.
    // The lock and the actor context are bounded by the mutation transaction.
    public static function authorize(Database $db,int $tenant,int $token,string $scope): void
    {
        if(!$db->pdo->inTransaction())throw new \LogicException('API audit requires transaction.');
        $row=$db->one('SELECT scopes FROM api_tokens WHERE id=? AND tenant_id=? AND revoked_at IS NULL FOR UPDATE',[$token,$tenant]);
        if(!$row)throw new HttpError(401,'API anahtarı geçersiz.');
        if(!in_array($scope,json_decode($row['scopes'],true,32,JSON_THROW_ON_ERROR),true))throw new HttpError(403,'API kapsamı yetersiz.');
    }

    public static function within(Database $db,int $tenant,?int $token,string $scope,callable $work)
    {
        if(!$db->pdo->inTransaction())throw new \LogicException('API audit requires transaction.');
        self::$actors??=new \WeakMap();
        if(isset(self::$actors[$db]))throw new \LogicException('Nested API actor context.');
        if($token===null)return $work();
        self::authorize($db,$tenant,$token,$scope);
        self::$actors[$db]=['tenant'=>$tenant,'token'=>$token];
        try{return $work();}
        finally{unset(self::$actors[$db]);}
    }

    public static function attach(Database $db,int $tenant,int $audit): void
    {
        if(!$db->pdo->inTransaction())throw new \LogicException('API audit requires transaction.');
        $actor=self::$actors[$db]??null;
        if($actor===null)return;
        if($actor['tenant']!==$tenant)throw new \LogicException('API audit actor tenant mismatch.');
        // Historical numeric IDs survive revocation; no token material is saved.
        $db->execute('INSERT INTO audit_api_actors(audit_id,token_id) VALUES(?,?)',[$audit,$actor['token']]);
    }

    public static function record(Database $db,int $tenant,string $action,int $entity): void
    {
        if(!$db->pdo->inTransaction())throw new \LogicException('API audit requires transaction.');
        Audit::record($db,['tenant_id'=>$tenant,'id'=>null],$action,(string)$entity);
        self::attach($db,$tenant,$db->id());
    }
}
