<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('KP_BROWSER_FIXTURE')!=='1'){http_response_code(404);exit(2);}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\{Config,Database,Maintenance,Migrations};
$config=Config::read();
$db=new Database($config);
$root=Config::directory();
$marker=$root.'/schema-update-incomplete.flag';
$phase=$argv[1]??'';
if($phase==='pending'){
    if(is_file($marker)|| (new Migrations($db,$config['mode']))->pending())throw new RuntimeException('Unexpected schema state');
    // Simulate a new trusted release by invalidating the prior version/mode completion stamp.
    $stamp=$root.'/schema-auto-checked.json';
    if(is_file($stamp)&&!unlink($stamp))throw new RuntimeException('Cannot reset automatic schema fixture stamp');
    $db->execute("DELETE FROM schema_versions WHERE version='3.83.0-core'");
}elseif($phase==='hold'){
    $lock=Maintenance::enter();
    echo "ready\n";fflush(STDOUT);fgets(STDIN);fclose($lock);
}elseif($phase==='db-hold'){
    $db->pdo->exec('LOCK TABLES schema_versions WRITE');
    echo "ready\n";fflush(STDOUT);fgets(STDIN);$db->pdo->exec('UNLOCK TABLES');
}elseif($phase==='backup-failure'){
    $db->pdo->exec('CREATE VIEW kp_schema_http_failure AS SELECT 1 AS n');
}elseif($phase==='recover-fixture'){
    if(array_keys((new Migrations($db,$config['mode']))->pending())!==['3.83.0-core']||!is_file($marker))throw new RuntimeException('Fixture must remain fail-closed without schema changes');
    $db->pdo->exec('DROP VIEW kp_schema_http_failure');
    // Only the disposable CI fixture may clear this marker: no DDL has run.
    unlink($marker);
}elseif($phase==='state'){
    echo json_encode(['pending'=>array_keys((new Migrations($db,$config['mode']))->pending()),'marker'=>is_file($marker),'audit'=>(int)$db->one("SELECT COUNT(*) n FROM audit_log WHERE action='system.schema_update'")['n'],'accounts'=>(int)$db->one('SELECT COUNT(*) n FROM account_identities')['n'],'archives'=>count(glob($root.'/backups/schema-*.kpb')?:[])],JSON_THROW_ON_ERROR);
}else throw new RuntimeException('Invalid fixture phase');
