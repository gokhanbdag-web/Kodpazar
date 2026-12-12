<?php
declare(strict_types=1);
use KodPazar\Core\Database;

/** Disposable CI schema evidence; no public application provisioning is enabled. */
function checkCoreApplicationSchema(Database $db): void
{
    foreach(['hub_applications','hub_sector_profiles','hub_application_sectors','hub_tenant_bindings','hub_binding_sectors','hub_provisioning_requests','hub_connection_bindings'] as $table){
        if((int)$db->one('SELECT COUNT(*) n FROM '.$table)['n']!==0)throw new RuntimeException('Unexpected initial app registry data: '.$table);
    }
    $db->pdo->beginTransaction();
    try{
        // Reuse existing fixture tenants: rollback does not reset MySQL auto-increment.
        $tenants=$db->all('SELECT id FROM tenants ORDER BY id LIMIT 2');
        if(!$tenants)throw new RuntimeException('No existing tenant fixture.');
        $tenantA=(int)$tenants[0]['id'];$tenantB=(int)($tenants[1]['id']??$tenantA);
        $apps=[];
        foreach(['fixture-a','fixture-b'] as $key){
            $db->execute("INSERT INTO hub_applications(app_key,name,contract_version) VALUES(?,?,'1')",[$key,$key]);
            $apps[]=$db->id();
        }
        [$a,$b]=$apps;
        if($db->one('SELECT status FROM hub_applications WHERE id=?',[$a])['status']!=='disabled')throw new RuntimeException('Registry not disabled by default');
        $db->execute("INSERT INTO hub_sector_profiles(namespace,schema_version) VALUES('fixture-sector','1')");$sector=$db->id();
        $db->execute('INSERT INTO hub_application_sectors(app_id,sector_id) VALUES(?,?)',[$a,$sector]);
        $db->execute("INSERT INTO hub_tenant_bindings(app_id,external_tenant_id,tenant_id) VALUES(?,'same-external',?)",[$a,$tenantA]);$binding=$db->id();
        $db->execute("INSERT INTO hub_tenant_bindings(app_id,external_tenant_id,tenant_id) VALUES(?,'same-external',?)",[$b,$tenantB]);
        if($db->one('SELECT status FROM hub_tenant_bindings WHERE id=?',[$binding])['status']!=='pending')throw new RuntimeException('Binding not pending by default');
        $db->execute('INSERT INTO hub_binding_sectors(app_id,binding_id,sector_id) VALUES(?,?,?)',[$a,$binding,$sector]);
        foreach([
            ["INSERT INTO hub_tenant_bindings(app_id,external_tenant_id,tenant_id) VALUES(?,'same-external',?)",[$a,$tenantB]],
            ['INSERT INTO hub_binding_sectors(app_id,binding_id,sector_id) VALUES(?,?,?)',[$b,$binding,$sector]],
            ["INSERT INTO hub_provisioning_requests(app_id,request_key,payload_sha256,binding_id,expires_at) VALUES(?,'fixture',?,?,NOW())",[$b,hash('sha256','fixture'),$binding]],
        ] as [$query,$args]){
            try{$db->execute($query,$args);throw new RuntimeException('App identity constraint not enforced');}catch(PDOException $e){if((string)$e->getCode()!=='23000')throw $e;}
        }
    }finally{$db->pdo->rollBack();}
    echo "PASS initial Core app registry schema, default deny and cross-app identity constraints\n";
    checkCoreApplicationServices($db);
}

function checkCoreApplicationServices(Database $db): void
{
    $config=\KodPazar\Core\Config::read()??[];
    $saas=\KodPazar\Core\Mode::saas($config);
    $paid=\KodPazar\Core\Mode::packages($config);
    $role=$saas?'platform_admin':'owner';
    $operator=$db->one('SELECT id,tenant_id,role FROM account_identities WHERE role=? AND active=1 ORDER BY id LIMIT 1',[$role]);
    $owner=$saas?$db->one("SELECT u.id,u.tenant_id,u.role FROM account_identities u JOIN tenants t ON t.id=u.tenant_id ".($paid?"JOIN subscriptions s ON s.tenant_id=t.id JOIN plans p ON p.id=s.plan_id AND p.active=1 AND s.status='active' AND (s.ends_at IS NULL OR s.ends_at>NOW()) ":"")."WHERE u.role='owner' AND u.active=1 AND t.active=1 ORDER BY u.id LIMIT 1"):$operator;
    if(!$operator||!$owner)throw new RuntimeException('Missing existing Core actor fixture.');
    $tenant=(int)$owner['tenant_id'];
    $registry=new \KodPazar\Domain\CoreApplicationRegistry($db);
    $bindings=new \KodPazar\Domain\CoreApplicationBindings($db);
    $policy=new \KodPazar\Domain\CoreApplicationPolicy($db);
    $denied=static function(callable $call,int $status): void {
        try{$call();}catch(\KodPazar\Core\HttpError $e){if($e->status===$status)return;throw $e;}
        throw new RuntimeException('Expected Core application denial '.$status);
    };
    $db->pdo->beginTransaction();
    try{
        $denied(fn()=>$registry->register(['id'=>$operator['id'],'role'=>'staff','tenant_id'=>$tenant],'forbidden','Forbidden','1'),403);
        $app=$registry->register($operator,'fixture-service-a','Fixture A','1');
        $other=$registry->register($operator,'fixture-service-b','Fixture B','1');
        $sector=$registry->sector($operator,'fixture-jewelry','1');
        $food=$registry->sector($operator,'fixture-food','1');
        $denied(fn()=>$registry->register($operator,'fixture-service-a','Duplicate','1'),409);
        $denied(fn()=>$bindings->bind($operator,$app,$sector,'external-1',(int)$owner['id'],'request-1'),403);
        $registry->status($operator,$app,1,'active');
        $registry->grant($operator,$app,$sector,true);
        $id=$bindings->bind($operator,$app,$sector,'external-1',(int)$owner['id'],'request-1');
        if($bindings->bind($operator,$app,$sector,'external-1',(int)$owner['id'],'request-1')!==$id)throw new RuntimeException('Binding replay created another identity.');
        $denied(fn()=>$bindings->bind($operator,$app,$sector,'external-2',(int)$owner['id'],'request-1'),409);
        $denied(fn()=>$bindings->bind($operator,$app,$food,'external-1',(int)$owner['id'],'request-2'),403);
        $revision=(int)$db->one('SELECT revision FROM hub_applications WHERE id=?',[$app])['revision'];
        $policy->requireSector($app,$id,$tenant,$sector,$revision,1);
        $denied(fn()=>$policy->requireSector($other,$id,$tenant,$sector,$revision,1),403);
        $denied(fn()=>$policy->requireSector($app,$id,$tenant+100000,$sector,$revision,1),403);
        $denied(fn()=>$policy->requireSector($app,$id,$tenant,$food,$revision,1),403);
        $denied(fn()=>$policy->requireSector($app,$id,$tenant,$sector,$revision-1,1),403);
        $registry->grant($operator,$app,$sector,false);
        $denied(fn()=>$policy->requireSector($app,$id,$tenant,$sector,$revision,1),403);
        $registry->grant($operator,$app,$sector,true);
        $revision=(int)$db->one('SELECT revision FROM hub_applications WHERE id=?',[$app])['revision'];
        $denied(fn()=>$policy->requireSector($app,$id,$tenant,$sector,$revision,1),403);
        $denied(fn()=>$bindings->bind($operator,$app,$sector,'external-1',(int)$owner['id'],'request-1'),409);
        if($bindings->bind($operator,$app,$sector,'external-1',(int)$owner['id'],'request-3')!==$id)throw new RuntimeException('Explicit reauthorization changed binding.');
        $policy->requireSector($app,$id,$tenant,$sector,$revision,1);
        $bindings->suspend($operator,$app,$id,1);
        $denied(fn()=>$policy->requireSector($app,$id,$tenant,$sector,$revision,1),403);
        $denied(fn()=>$bindings->bind($operator,$app,$sector,'external-1',(int)$owner['id'],'request-4'),409);
    }finally{$db->pdo->rollBack();}
    echo "PASS internal app registry, idempotent binding, sector isolation, revision and revocation gates\n";
}
