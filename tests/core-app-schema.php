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
        $db->execute("INSERT INTO tenants(name) VALUES('CI app schema tenant A')");$tenantA=$db->id();
        $db->execute("INSERT INTO tenants(name) VALUES('CI app schema tenant B')");$tenantB=$db->id();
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
}
