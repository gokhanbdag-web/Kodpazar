<?php
declare(strict_types=1);
use KodPazar\Core\Database;

/** Disposable CI schema evidence; no public application provisioning is enabled. */
function checkCoreApplicationSchema(Database $db): void
{
    foreach(['hub_order_events','hub_order_reservations','hub_target_tariff_floors','hub_target_recovery_state','hub_stock_recovery_reviews','hub_stock_recovery_floors','hub_catalog_receipts','hub_catalog_selection_profiles','hub_catalog_selection_profile_events','hub_service_keys','hub_assertion_replay','hub_delegations','hub_vault_credentials','hub_applications','hub_sector_profiles','hub_application_sectors','hub_tenant_bindings','hub_binding_sectors','hub_provisioning_requests','hub_connection_bindings','hub_auto_provisioning','hub_service_tenants','hub_application_origins','hub_category_targets','hub_stock_authorities','hub_stock_snapshots','hub_stock_cutoffs','hub_source_pool_reviews','hub_projection_targets','hub_projection_categories','hub_projection_tariffs','hub_stock_projections','hub_projection_versions','hub_projection_variant_keys'] as $table){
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
        $other=$registry->register($operator,'fixture-service-b','Fixture B','1','external_erp');
        $web=$registry->register($operator,'fixture-web','Fixture Web','1','web_panel');
        $denied(fn()=>$registry->register($operator,'fixture-invalid','Invalid','1','direct_marketplace'),422);
        $registry->status($operator,$web,1,'active');
        $sector=$registry->sector($operator,'fixture-jewelry','1');
        $food=$registry->sector($operator,'fixture-food','1');
        $registry->grant($operator,$web,$sector,true);
        $webBinding=$bindings->bind($operator,$web,$sector,'web-business',(int)$owner['id'],'web-request');
        $webRevision=(int)$db->one('SELECT revision FROM hub_applications WHERE id=?',[$web])['revision'];
        $policy->requireSector($web,$webBinding,$tenant,$sector,$webRevision,1);
        $denied(fn()=>$policy->requireSector($web,$webBinding,$tenant,$food,$webRevision,1),403);
        $denied(fn()=>$registry->register($operator,'fixture-service-a','Duplicate','1'),409);
        $denied(fn()=>$bindings->bind($operator,$app,$sector,'external-1',(int)$owner['id'],'request-1'),403);
        $registry->update($operator,$app,1,'Fixture A revised','2');
        $denied(fn()=>$registry->update($operator,$app,1,'Stale','3'),409);
        $denied(fn()=>$registry->origin($operator,$app,2,'https://user@fixture.invalid/path',true),422);
        $registry->origin($operator,$app,2,'https://fixture.invalid:443',true);
        if(!$db->one("SELECT app_id FROM hub_application_origins WHERE app_id=? AND origin='https://fixture.invalid' AND active=1",[$app]))throw new RuntimeException('Approved callback origin metadata missing.');
        $registry->status($operator,$app,3,'active');
        $registry->grant($operator,$app,$sector,true);
        $id=$bindings->bind($operator,$app,$sector,'external-1',(int)$owner['id'],'request-1');
        if($bindings->bind($operator,$app,$sector,'external-1',(int)$owner['id'],'request-1')!==$id)throw new RuntimeException('Binding replay created another identity.');
        $denied(fn()=>$bindings->bind($operator,$app,$sector,'external-2',(int)$owner['id'],'request-1'),409);
        $denied(fn()=>$bindings->bind($operator,$app,$food,'external-1',(int)$owner['id'],'request-2'),403);
        if($paid){
            $status=$db->one('SELECT status FROM subscriptions WHERE tenant_id=?',[$tenant])['status'];
            $db->execute("UPDATE subscriptions SET status='expired' WHERE tenant_id=?",[$tenant]);
            $denied(fn()=>$bindings->bind($operator,$app,$sector,'unpaid-fixture',(int)$owner['id'],'unpaid-1'),403);
            $db->execute('UPDATE subscriptions SET status=? WHERE tenant_id=?',[$status,$tenant]);
        }
        if(!$db->one("SELECT id FROM audit_log WHERE user_id=? AND action='core_app.bind' AND detail LIKE ? AND created_at IS NOT NULL",[$operator['id'],'%request='.hash('sha256','request-1')]))throw new RuntimeException('Binding audit correlation missing.');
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
        $provision=new \KodPazar\Domain\CoreApplicationProvisioning($db);
        $principal=['app_id'=>$app,'external_tenant_id'=>'automatic-fixture','subject'=>'owner-fixture','role'=>'owner','active'=>true];
        if($saas&&!$paid){
            $denied(fn()=>$provision->provision($principal,$sector,'Automatic fixture','auto-1'),403);
            $denied(fn()=>$provision->approve($operator,$web,true),403);
            $denied(fn()=>$provision->approve($operator,$other,true),403);
            $provision->approve($operator,$app,true);
            $db->execute('UPDATE registration_settings SET enabled=1 WHERE id=1');
            $denied(fn()=>$provision->provision(array_replace($principal,['role'=>'staff']),$sector,'Automatic fixture','auto-1'),403);
            $denied(fn()=>$provision->provision(array_replace($principal,['role'=>'buyer']),$sector,'Automatic fixture','auto-1'),403);
            $denied(fn()=>$provision->provision(array_replace($principal,['active'=>false]),$sector,'Automatic fixture','auto-1'),403);
            $accounts=(int)$db->one('SELECT COUNT(*) n FROM account_identities')['n'];
            $auto=$provision->provision($principal,$sector,'Automatic fixture','auto-1');
            if($provision->provision($principal,$sector,'Automatic fixture','auto-1')!==$auto||$provision->provision($principal,$sector,'Automatic fixture','auto-2')!==$auto)throw new RuntimeException('Automatic tenant replay changed identity.');
            $autoTenant=(int)$db->one('SELECT tenant_id FROM hub_service_tenants WHERE binding_id=?',[$auto])['tenant_id'];
            if((int)$db->one('SELECT COUNT(*) n FROM account_identities')['n']!==$accounts||$autoTenant===$tenant)throw new RuntimeException('Automatic provisioning created interactive account or reused tenant.');
            $denied(fn()=>$provision->provision($principal,$sector,'Different company','auto-1'),409);
            $denied(fn()=>$provision->provision(array_replace($principal,['subject'=>'different-owner']),$sector,'Automatic fixture','different-owner-request'),409);
            $denied(fn()=>$provision->provision(array_replace($principal,['app_id'=>$web]),$sector,'Automatic fixture','wrong-source'),403);
            $db->execute('UPDATE hub_provisioning_requests SET expires_at=DATE_SUB(NOW(),INTERVAL 1 SECOND) WHERE app_id=? AND request_key=?',[$app,'auto-1']);
            $denied(fn()=>$provision->provision($principal,$sector,'Automatic fixture','auto-1'),409);
            $denied(fn()=>$provision->provision(array_replace($principal,['external_tenant_id'=>'external-1']),$sector,'Automatic fixture','auto-3'),409);
            $revision=(int)$db->one('SELECT revision FROM hub_applications WHERE id=?',[$app])['revision'];
            $policy->requireSector($app,$auto,$autoTenant,$sector,$revision,1);
            $provision->approve($operator,$app,false);
            $revision=(int)$db->one('SELECT revision FROM hub_applications WHERE id=?',[$app])['revision'];
            $denied(fn()=>$policy->requireSector($app,$auto,$autoTenant,$sector,$revision,1),403);
        }else{
            $denied(fn()=>$provision->approve($operator,$app,true),403);
            $denied(fn()=>$provision->provision($principal,$sector,'Automatic fixture','auto-1'),403);
        }
        $connections=new \KodPazar\Domain\CoreApplicationConnections($db);
        $denied(fn()=>$connections->attach($operator,$app,$id,$sector,999999999),403);
        $db->execute("INSERT INTO modules(id,name,type,version,manifest,installed,active) VALUES('core-app-test','Fixture','marketplace','1.0.0','{}',1,1)");
        $db->execute("INSERT INTO tenant_modules(tenant_id,module_id,active) VALUES(?,'core-app-test',1)",[$tenant]);
        if($paid){
            $plan=(int)$db->one('SELECT plan_id FROM subscriptions WHERE tenant_id=?',[$tenant])['plan_id'];
            $db->execute("INSERT INTO plan_modules(plan_id,module_id) VALUES(?,'core-app-test')",[$plan]);
        }
        $db->execute("INSERT INTO connections(tenant_id,module_id,name,credentials,active) VALUES(?,'core-app-test','Fixture','',1)",[$tenant]);$connection=$db->id();
        $denied(fn()=>$connections->requireConnection($app,$id,$tenant,$sector,$connection,$revision,1),403);
        $connections->attach($operator,$app,$id,$sector,$connection);
        $connections->requireConnection($app,$id,$tenant,$sector,$connection,$revision,2);
        $denied(fn()=>$connections->requireConnection($app,$id,$tenant,$sector,$connection,$revision,1),403);
        $db->execute('UPDATE connections SET active=0 WHERE id=?',[$connection]);
        $denied(fn()=>$connections->requireConnection($app,$id,$tenant,$sector,$connection,$revision,2),403);
        $db->execute('UPDATE connections SET active=1 WHERE id=?',[$connection]);
        $db->execute("UPDATE tenant_modules SET active=0 WHERE tenant_id=? AND module_id='core-app-test'",[$tenant]);
        $denied(fn()=>$connections->requireConnection($app,$id,$tenant,$sector,$connection,$revision,2),403);
        // S06: both synthetic sectors can use the same existing module only through
        // their own explicit binding and isolated connection. No provider is executed.
        $db->execute("UPDATE tenant_modules SET active=1 WHERE tenant_id=? AND module_id='core-app-test'",[$tenant]);
        $registry->status($operator,$other,1,'active');
        $registry->grant($operator,$other,$food,true);
        $foodBinding=$bindings->bind($operator,$other,$food,'food-business',(int)$owner['id'],'food-request');
        $foodRevision=(int)$db->one('SELECT revision FROM hub_applications WHERE id=?',[$other])['revision'];
        $denied(fn()=>$connections->attach($operator,$other,$foodBinding,$food,$connection),409);
        $db->execute("INSERT INTO connections(tenant_id,module_id,name,credentials,active) VALUES(?,'core-app-test','Food fixture','',1)",[$tenant]);$foodConnection=$db->id();
        $connections->attach($operator,$other,$foodBinding,$food,$foodConnection);
        $connections->requireConnection($other,$foodBinding,$tenant,$food,$foodConnection,$foodRevision,2);
        $connections->requireConnection($app,$id,$tenant,$sector,$connection,$revision,2);
        $denied(fn()=>$connections->requireConnection($other,$foodBinding,$tenant,$sector,$foodConnection,$foodRevision,2),403);
        $denied(fn()=>$connections->requireConnection($app,$id,$tenant,$sector,$foodConnection,$revision,2),403);
        $registry->grant($operator,$app,$food,true);
        $revision=(int)$db->one('SELECT revision FROM hub_applications WHERE id=?',[$app])['revision'];
        $denied(fn()=>$policy->requireSector($app,$id,$tenant,$food,$revision,2),403);
        if($bindings->bind($operator,$app,$food,'external-1',(int)$owner['id'],'explicit-second-sector')!==$id)throw new RuntimeException('Explicit second sector changed binding identity.');
        $policy->requireSector($app,$id,$tenant,$food,$revision,2);
        $denied(fn()=>$connections->requireConnection($app,$id,$tenant,$food,$connection,$revision,2),403);
        $denied(fn()=>$connections->attach($operator,$app,$id,$food,$connection),409);
        $policy->requireSector($app,$id,$tenant,$sector,$revision,2);
        $registry->status($operator,$other,$foodRevision,'revoked');
        $denied(fn()=>$connections->requireConnection($other,$foodBinding,$tenant,$food,$foodConnection,$foodRevision+1,2),403);
        $connections->requireConnection($app,$id,$tenant,$sector,$connection,$revision,2);
        echo "PASS S06 shared module through isolated sector connections and explicit multi-sector grant\n";
        echo "PASS Master 14 three source profiles, explicit web and external binding, no automatic takeover or cross-sector connection reuse\n";
        if(!$saas){
            $db->execute("INSERT INTO tenants(name) VALUES('Foreign personal fixture')");$foreignTenant=$db->id();
            $foreignOwner=(new \KodPazar\Core\AccountCredentials($db))->createOwner($foreignTenant,'core-personal-foreign@example.invalid','FixturePassword123!');
            $denied(fn()=>$bindings->bind($operator,$app,$sector,'foreign-personal',$foreignOwner,'foreign-personal-request'),403);
        }
        require_once __DIR__.'/hub-security.php';
        checkHubSecurity($db,$operator,$owner,$app,$other,$id,$sector,$connection);
        require_once __DIR__.'/h03-policy.php';
        checkH03Policy($db,$operator,$owner);
        require_once __DIR__.'/h04-policy.php';
        checkH04Policy($db,$operator,$owner);
        $bindings->suspend($operator,$app,$id,2);
        $denied(fn()=>$policy->requireSector($app,$id,$tenant,$sector,$revision,3),403);
        $denied(fn()=>$bindings->bind($operator,$app,$sector,'external-1',(int)$owner['id'],'request-4'),409);
    }finally{$db->pdo->rollBack();}
    echo "PASS internal app registry, idempotent binding, sector isolation, revision and revocation gates\n";
}
