<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';

use KodPazar\Core\{BackupDatabase,BackupFiles,Config,CoreRelease,CoreReleaseFiles,Database,HttpError,InstallationBackup,Maintenance,Migrations,Mode};
use KodPazar\Domain\{GlobalCatalogCutover,GlobalCatalogLegacyValues,GlobalCatalogMatcher,GlobalCatalogPolicy,GlobalVariantCatalog};

function verifyRestore(bool $condition,string $message): void
{
    if(!$condition)throw new RuntimeException('C01: '.$message);
    echo "PASS C01 $message\n";
}

// Only synthetic rows in new databases. Never run DDL against the installed test source.
if(getenv('KP_BROWSER_FIXTURE')!=='1'||!($config=Config::read()))throw new RuntimeException('Installed CI fixture required.');
$admin=new Database($config);
$storage=Config::directory();
$root=sys_get_temp_dir().'/kp-restore-'.bin2hex(random_bytes(10));
if(!mkdir($root,0700))throw new RuntimeException('Cannot stage temporary restore.');
$databases=[];
$allocate=static function(string $suffix)use($admin,$root,$config,&$databases):array{
    $name='kp_restore_'.bin2hex(random_bytes(10));
    $admin->pdo->exec('CREATE DATABASE '.$name.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $databases[]=$name;
    putenv('KODPAZAR_STORAGE='.$root.'/'.$suffix);
    Maintenance::set(true);
    return array_replace($config,['database'=>$name,'key'=>base64_encode(random_bytes(32))]);
};

function assertInvalidLedger(Database $db,Migrations $migrations): void
{
    $before=$db->all('SELECT * FROM schema_versions ORDER BY version');
    $tables=$db->all('SHOW TABLES');
    try{$migrations->apply();throw new RuntimeException('Invalid ledger accepted.');}
    catch(HttpError $e){if($e->status!==503)throw $e;}
    verifyRestore($before===$db->all('SELECT * FROM schema_versions ORDER BY version')&&$tables===$db->all('SHOW TABLES'),
        'invalid migration history rejected before schema changes');
}

function legacyBusinessRows(Database $db): array
{
    $rows=[];
    foreach(['products','variants','inventory','stock_movements','orders','order_items','order_history','finance_obligations','finance_payments','audit_log','categories','warehouses'] as $table){
        $sort=$table==='inventory'?'tenant_id,variant_id,warehouse_id':'id';
        $rows[$table]=$db->all("SELECT * FROM $table ORDER BY $sort");
        if(!$rows[$table])throw new RuntimeException('Missing baseline rows: '.$table);
    }
    $rows['totals']=$db->one('SELECT (SELECT SUM(total) FROM orders) sales,
        (SELECT SUM(quantity*unit_price) FROM order_items) line_total,
        (SELECT SUM(amount) FROM finance_obligations) due,
        (SELECT SUM(amount) FROM finance_payments) paid,
        (SELECT SUM(quantity) FROM inventory) stock,
        (SELECT SUM(reserved) FROM inventory) reserved');
    return $rows;
}

function restoreState(Database $db): array
{
    $rows=legacyBusinessRows($db);
    foreach(['schema_versions'=>'version','global_catalog_policy'=>'id','global_catalog_product_categories'=>'product_id','global_catalog_variant_values'=>'variant_id,attribute_id'] as $table=>$sort){
        $rows[$table]=$db->all("SELECT * FROM $table ORDER BY $sort");
    }
    $schema=[];
    foreach(array_keys($rows) as $table){
        if($table==='totals')continue;
        // MySQL may spell out the implicit character set on a round trip.
        // Compare actual per-column charsets/collations and normalize only that redundant DDL spelling.
        $ddl=array_values($db->one('SHOW CREATE TABLE '.$table))[1];
        $schema[$table]=[
            'ddl'=>str_replace(' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',' COLLATE utf8mb4_unicode_ci',$ddl),
            'columns'=>$db->all('SELECT COLUMN_NAME,CHARACTER_SET_NAME,COLLATION_NAME FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',[$table]),
        ];
    }
    return [$schema,$rows];
}

try{
    $source=$allocate('legacy');
    Config::write($source);
    $db=new Database($source);
    foreach(['core.sql',...(Mode::saas($source)?['saas.sql']:[])] as $file){
        foreach(explode(';',(string)file_get_contents(KP_ROOT.'/db/'.$file)) as $sql){
            if(trim($sql)!=='')$db->pdo->exec($sql);
        }
    }
    $migrations=new Migrations($db,$source['mode']);
    assertInvalidLedger($db,$migrations);
    $db->execute("INSERT INTO schema_versions(version) VALUES('1.0.0'),('999.0.0-unknown')");
    assertInvalidLedger($db,$migrations);
    $db->execute("DELETE FROM schema_versions WHERE version='999.0.0-unknown'");
    $db->execute("INSERT INTO tenants(id,name) VALUES(7,'İzmir')");
    $db->execute("INSERT INTO users(id,tenant_id,email,password_hash,role) VALUES(41,7,'owner@c01.invalid',?,'owner')",[password_hash(bin2hex(random_bytes(20)),PASSWORD_DEFAULT)]);

    // Reconstruct the last pre-identity SQL-only schema from the release files.
    foreach($migrations->pending() as $version=>$file){
        if(version_compare(explode('-',$version)[0],'3.40.0','>='))continue;
        foreach(explode(';',(string)file_get_contents($file)) as $sql){
            if(trim($sql)!=='')$db->pdo->exec($sql);
        }
        $db->execute('INSERT INTO schema_versions(version) VALUES(?)',[$version]);
    }
    $db->execute("INSERT INTO warehouses(id,tenant_id,name) VALUES(19,7,'Depo')");
    $db->execute("INSERT INTO categories(id,tenant_id,name) VALUES(11,7,'Kumaş'),(12,7,'Yüzük')");
    $db->execute("INSERT INTO products(id,tenant_id,category_id,sku,name,description,cost,price) VALUES
        (101,7,11,'P101','Kumaş','Satır 1',4.25,10.01),(102,7,12,'P102','Yüzük','İki olası kategori',7,12.35),
        (103,7,NULL,'P103','Özel','Eski kayıtta kategori yok',0,0)");
    $db->execute("INSERT INTO variants(id,tenant_id,product_id,sku,attributes,price) VALUES
        (201,7,101,'K-1',?,10.01),(202,7,101,'K-2',?,10.01),(203,7,102,'Y-1','{}',12.35),(204,7,103,'Ö-1','{}',0)",
        ['{"Renk":"Gümüş"}','{"Renk":"Yeşil"}']);
    $db->execute("INSERT INTO inventory(tenant_id,variant_id,warehouse_id,quantity,reserved) VALUES(7,201,19,9,2),(7,203,19,4,1)");
    $db->execute("INSERT INTO stock_movements(tenant_id,variant_id,warehouse_id,delta,reason) VALUES(7,201,19,10,'initial'),(7,201,19,-1,'sale'),(7,203,19,4,'initial')");
    $db->execute("INSERT INTO orders(id,tenant_id,source,external_id,status,total) VALUES(311,7,'local','001','pending',32.37)");
    $db->execute("INSERT INTO order_items(tenant_id,order_id,variant_id,quantity,unit_price) VALUES(7,311,201,2,10.01),(7,311,203,1,12.35)");
    $db->execute("INSERT INTO order_history(tenant_id,order_id,user_id,event_type,body) VALUES(7,311,41,'created','İlk kayıt'),(7,311,41,'note','Kısmi tahsilat')");
    $db->execute("INSERT INTO finance_obligations(id,tenant_id,direction,reference,counterparty,amount,due_on,description)
        VALUES(83,7,'receivable','R311','Test',32.37,'2026-11-30','Fatura')");
    $db->execute("INSERT INTO finance_payments(tenant_id,obligation_id,reference,amount,paid_on,method)
        VALUES(7,83,'C1',10.01,'2026-11-10','cash'),(7,83,'B1',5.09,'2026-11-11','bank')");
    $db->execute("INSERT INTO audit_log(tenant_id,user_id,action,detail) VALUES(7,41,'fixture.created','C01')");
    $before=legacyBusinessRows($db);
    verifyRestore(array_map('strval',$before['totals'])===['sales'=>'32.37','line_total'=>'32.37','due'=>'32.37','paid'=>'15.10','stock'=>'13','reserved'=>'3'],
        'fixture sales 32.37 / receivables 32.37 / paid 15.10 / stock 13 / reserved 3');
    $pending=array_keys($migrations->pending());

    // A separate trusted-source copy simulates an incomplete deployment, never
    // modifies the checked-out source and never touches the installed CI DB.
    $brokenRoot=$root.'/broken-source';
    CoreReleaseFiles::snapshot(KP_ROOT,$brokenRoot,CoreRelease::inventory(KP_ROOT));
    $missing='3.83.0-core';
    verifyRestore(in_array($missing,$pending,true),'late missing-file scenario is pending');
    $path=$brokenRoot.'/db/migrations/'.$missing.'.sql';
    $bytes=file_get_contents($path);
    if($bytes===false||!unlink($path))throw new RuntimeException('Cannot stage missing migration fixture.');
    $ledgerBefore=$db->all('SELECT * FROM schema_versions ORDER BY version');
    $tablesBefore=$db->all('SHOW TABLES');
    $command=escapeshellarg(PHP_BINARY).' '.escapeshellarg($brokenRoot.'/bin/migrate.php').' 2>&1';
    $out=[];$exit=0;exec($command,$out,$exit);
    verifyRestore($exit!==0&&str_contains(implode("\n",$out),'Migration file unavailable or empty: '.$missing)
        &&$ledgerBefore===$db->all('SELECT * FROM schema_versions ORDER BY version')
        &&$tablesBefore===$db->all('SHOW TABLES')&&$before===legacyBusinessRows($db),
        'missing late migration denied before any DDL or legacy data mutation');
    file_put_contents($path," \n;\n");
    $out=[];$exit=0;exec($command,$out,$exit);
    verifyRestore($exit!==0&&str_contains(implode("\n",$out),'Migration file unavailable or empty: '.$missing)
        &&$ledgerBefore===$db->all('SELECT * FROM schema_versions ORDER BY version')
        &&$tablesBefore===$db->all('SHOW TABLES')&&$before===legacyBusinessRows($db),
        'empty late migration denied before any DDL or legacy data mutation');
    BackupFiles::clean($brokenRoot);
    verifyRestore(in_array('3.42.0-core',$pending,true)&&in_array('3.82.0-core',$pending,true)&&$migrations->apply()===$pending,
        'historical installation upgraded through identity and central catalog migrations');
    verifyRestore($migrations->apply()===[]&&$before===legacyBusinessRows($db),
        'replay preserves exact IDs, rows, history, amounts, stock and reservations');

    // The same Turkish label denotes two distinct categories and two pending enum values.
    $db->execute("INSERT INTO global_catalog_releases(id,source,source_version,locale,content_sha256,status)
        VALUES(1,'fixture','1','tr',?,'approved')",[hash('sha256','C01')]);
    $db->execute("INSERT INTO global_catalog_categories(id,source,source_key,name,active,selectable,release_id) VALUES
        (21,'fixture','c1','Kumaş',1,1,1),(22,'fixture','c2','Yüzük',1,1,1),(23,'fixture','c3','Yüzük',1,1,1)");
    $db->execute("INSERT INTO global_catalog_attributes(id,source,source_key,name,data_type,active,release_id) VALUES(25,'fixture','a1','Renk','enum',1,1)");
    $db->execute("INSERT INTO global_catalog_category_attributes(category_id,attribute_id,required,variation,active) VALUES(21,25,1,1,1)");
    $db->execute("INSERT INTO global_catalog_values(id,attribute_id,source_key,name,active,release_id) VALUES
        (31,25,'v1','Gümüş',1,1),(32,25,'v2','Yeşil',1,1),(33,25,'v3','Yeşil',1,1)");
    $matcher=new GlobalCatalogMatcher($db);
    $matches=$matcher->legacy(7,true);
    verifyRestore($matches['matched']===1&&$matches['ambiguous']===1&&$matches['unmatched']===1&&$matcher->legacy(7,true)['matched']===0,
        'exact category matched once, ambiguous and missing paths left unresolved');
    $values=new GlobalCatalogLegacyValues($db);
    $variants=new GlobalVariantCatalog($db);
    verifyRestore(!$values->reconcile(7,101,true)['ready']&&$variants->selections(7,101)===[],
        'ambiguous variant value blocks all partial writes');
    $db->execute('UPDATE global_catalog_values SET active=0 WHERE id=33');
    verifyRestore($values->reconcile(7,101,true)['ready']&&$values->reconcile(7,101,true)['pending_writes']===0
        &&$variants->selections(7,101)===[201=>[25=>31],202=>[25=>32]],'resolved enum replay keeps both exact variant selections');
    $lock=Maintenance::exclusive();
    try{
        $outcome=(new GlobalCatalogCutover($db))->activate();
        verifyRestore(!$outcome['activated']&&$outcome['products_blocked']===2&&!(new GlobalCatalogPolicy($db))->locked(),
            'unresolved products block activation even in maintenance');
    }finally{fclose($lock);}
    verifyRestore($before===legacyBusinessRows($db),'mixed catalog reconciliation preserved every legacy row');
    // H07: backup history is preserved, while restoring any snapshot quarantines every saved profile version.
    $profileJson='[]';$profileDigest=hash('sha256',$profileJson);
    foreach([['h07-stale-profile','H07 stale profile'],['h07-cancelled-profile','H07 cancelled profile']] as [$profileKey,$profileName]){
        $db->execute('INSERT INTO hub_catalog_selection_profiles(owner_scope,profile_key,revision,name,category_ids_json) VALUES(0,?,1,?,?)',[$profileKey,$profileName,$profileJson]);
        $db->execute("INSERT INTO hub_catalog_selection_profile_events(owner_scope,profile_key,revision,event_no,event_type,content_sha256,created_at) VALUES(0,?,1,1,'created',?,UTC_TIMESTAMP())",[$profileKey,$profileDigest]);
    }
    $db->execute("INSERT INTO hub_catalog_selection_profile_events(owner_scope,profile_key,revision,event_no,event_type,content_sha256,created_at) VALUES(0,'h07-cancelled-profile',1,2,'cancelled',?,UTC_TIMESTAMP())",[$profileDigest]);
    $snapshot=restoreState($db);
    // Include synthetic private files, not actual provider credentials or media.
    $privateRoot=Config::directory();
    mkdir($privateRoot.'/product-images',0700);
    $private=['product-images/c01-fixture.bin'=>random_bytes(257),
        'module-public.key'=>base64_encode(random_bytes(32)),
        'core-release-public.key'=>base64_encode(random_bytes(32))];
    foreach($private as $name=>$bytes)file_put_contents($privateRoot.'/'.$name,$bytes);
    $backup=new InstallationBackup();
    $key=bin2hex(random_bytes(32));
    $archive=$backup->create('pre-change',$key);
    // Cancellation happened after this backup. Restoring the stale archive must still fail closed.
    $db->execute("INSERT INTO hub_catalog_selection_profile_events(owner_scope,profile_key,revision,event_no,event_type,content_sha256,created_at) VALUES(0,'h07-stale-profile',1,2,'cancelled',?,UTC_TIMESTAMP())",[$profileDigest]);
    $db->execute("UPDATE orders SET total=99.99 WHERE id=311");
    $db->execute("UPDATE inventory SET quantity=20 WHERE variant_id=201");
    verifyRestore($snapshot!==restoreState($db),'post-snapshot changes detectable');
    $target=$allocate('rejected-restore');
    $empty=new Database($target);
    $corrupt=$root.'/corrupt.kpb';
    $bytes=file_get_contents($archive);
    if($bytes===false||strlen($bytes)<80)throw new RuntimeException('Invalid fixture archive.');
    $bytes[64]=chr(ord($bytes[64])^1);
    file_put_contents($corrupt,$bytes);
    foreach([[$archive,bin2hex(random_bytes(32))],[$corrupt,$key]] as [$badArchive,$badKey]){
        try{$backup->restore($badArchive,$target,$badKey);throw new LogicException('Unauthenticated restore accepted.');}
        catch(RuntimeException $expected){
            verifyRestore($empty->all('SHOW FULL TABLES')===[]&&Config::read()===null
                &&!is_file(Config::directory().'/restore-incomplete.flag')&&Maintenance::enabled(),
                'wrong key or changed ciphertext leaves fresh target empty and closed');
        }
    }
    $target=$allocate('restore');
    $backup->restore($archive,$target,$key);
    $actual=Config::read();
    $copy=new Database($actual);
    $staleEvents=$copy->all("SELECT event_type FROM hub_catalog_selection_profile_events WHERE owner_scope=0 AND profile_key='h07-stale-profile' AND revision=1 ORDER BY event_no");
    $cancelledEvents=$copy->all("SELECT event_type FROM hub_catalog_selection_profile_events WHERE owner_scope=0 AND profile_key='h07-cancelled-profile' AND revision=1 ORDER BY event_no");
    verifyRestore(array_column($staleEvents,'event_type')===['created','restore_quarantine']&&array_column($cancelledEvents,'event_type')===['created','cancelled','restore_quarantine']
        &&(int)$copy->one("SELECT COUNT(*) n FROM hub_catalog_selection_profiles WHERE owner_scope=0 AND profile_key IN ('h07-stale-profile','h07-cancelled-profile')")['n']===2,
        'restore preserves immutable profile versions and cancellation history while quarantining stale backups');
    verifyRestore(Maintenance::enabled()&&$actual['database']===$target['database']&&$actual['mode']===$source['mode']
        &&Mode::packages($actual)===Mode::packages($source),'fresh restore retains mode and maintenance');
    (new BackupDatabase($copy))->verifyReferences();
    foreach($private as $name=>$bytes){
        verifyRestore(file_get_contents(Config::directory().'/'.$name)===$bytes,'encrypted private file preserved: '.$name);
    }
    verifyRestore((new Migrations($copy,$actual['mode']))->apply()===[]&&$snapshot===restoreState($copy),
        'encrypted rollback restored '.count($snapshot[0]).' exact table definitions and complete selected records');
    Maintenance::set(false);
    $request=Maintenance::enter();
    fclose($request);
    echo "PASS C01 recovery released explicitly after reconciliation\n";
}finally{
    putenv('KODPAZAR_STORAGE='.$storage);
    foreach($databases as $database)$admin->pdo->exec('DROP DATABASE '.$database);
    BackupFiles::clean($root);
}
