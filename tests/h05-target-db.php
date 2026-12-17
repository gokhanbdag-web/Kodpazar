<?php
declare(strict_types=1);
// Included only by the CLI-only KP_BROWSER_FIXTURE runner. Two physically separate schemas and restricted SQL accounts.
use KodPazar\Core\Database;

function h05TargetDbCreate(Database $root,array $config,int $app): array
{
    $name='kp_h05_'.bin2hex(random_bytes(6));$user='h05_'.bin2hex(random_bytes(6));$password=bin2hex(random_bytes(24));
    // All identifiers and account credentials are locally generated ASCII hex, never request data.
    $root->pdo->exec('CREATE DATABASE '.$name.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $root->pdo->exec("CREATE TABLE ".$name.".listing (ref CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY, revision INT UNSIGNED NOT NULL, digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, quantity INT UNSIGNED NOT NULL, active TINYINT NOT NULL, payload_json MEDIUMTEXT NOT NULL) ENGINE=InnoDB");
    $root->pdo->exec("CREATE USER '".$user."'@'%' IDENTIFIED BY '".$password."'");
    $root->pdo->exec("GRANT SELECT,INSERT,UPDATE,DELETE ON ".$name.".* TO '".$user."'@'%'");
    $target=array_replace($config,['database'=>$name,'username'=>$user,'password'=>$password]);
    // Do not copy private Core config or encryption keys into the target fixture credential record.
    $target=array_intersect_key($target,array_fill_keys(['database','username','password','host','port'],true));
    $db=new Database($target);
    try{$db->one('SELECT id FROM '.$config['database'].'.tenants LIMIT 1');}
    catch(PDOException $e){if((string)$e->getCode()!=='42000')throw $e;return ['db'=>$target,'app'=>$app];}
    throw new RuntimeException('H05 independent target SQL account can access Core schema');
}

function h05TargetDbApply(array $target,array $response): array
{
    $p=$response['projection']??null;$digest=$response['digest']??'';
    if(!is_array($p)||!is_string($digest)||!hash_equals(hash('sha256',json_encode($p,JSON_THROW_ON_ERROR)),$digest)||($p['policy']['target_app_id']??null)!==$target['app'])throw new RuntimeException('H05 target contract digest or identity mismatch');
    $db=new Database($target['db']);
    return $db->transaction(function()use($db,$p,$digest){
        $old=$db->one('SELECT revision,digest,active FROM listing WHERE ref=? FOR UPDATE',[$p['ref']]);
        if($old&&(int)$old['revision']>=$p['revision']){
            if((int)$old['revision']!==$p['revision']||!hash_equals($old['digest'],$digest)||(int)$old['active']!==1)throw new RuntimeException('H05 target stale or conflicting projection');
        }else{
            $db->execute('INSERT INTO listing(ref,revision,digest,quantity,active,payload_json) VALUES(?,?,?,?,1,?) ON DUPLICATE KEY UPDATE revision=VALUES(revision),digest=VALUES(digest),quantity=VALUES(quantity),active=1,payload_json=VALUES(payload_json)',[$p['ref'],$p['revision'],$digest,$p['quantity'],json_encode($p,JSON_THROW_ON_ERROR)]);
        }
        $row=$db->one('SELECT quantity,active,payload_json FROM listing WHERE ref=?',[$p['ref']]);
        return ['active'=>(int)$row['active']===1,'quantity'=>(int)$row['quantity'],'stored'=>json_decode($row['payload_json'],true,32,JSON_THROW_ON_ERROR)];
    });
}

function h05TargetDbClose(array $target,array $ref): array
{
    $db=new Database($target['db']);
    return $db->transaction(function()use($db,$ref){
        $row=$db->one('SELECT revision,digest FROM listing WHERE ref=? FOR UPDATE',[$ref['ref']]);
        if(!$row||(int)$row['revision']!==$ref['revision']||!hash_equals($row['digest'],$ref['digest']))throw new RuntimeException('H05 target cannot confirm unknown remote listing version');
        $db->execute('UPDATE listing SET active=0,quantity=0 WHERE ref=?',[$ref['ref']]);
        $row=$db->one('SELECT active,quantity FROM listing WHERE ref=?',[$ref['ref']]);
        if((int)$row['active']!==0||(int)$row['quantity']!==0)throw new RuntimeException('H05 target closure not persisted');
        return ['closed'=>true,'quantity'=>0];
    });
}

function h05TargetDbClean(Database $root,array $target): void
{
    $name=$target['db']['database'];$user=$target['db']['username'];
    if(!preg_match('/^kp_h05_[a-f0-9]{12}$/D',$name)||!preg_match('/^h05_[a-f0-9]{12}$/D',$user))throw new RuntimeException('H05 fixture cleanup identity');
    $root->pdo->exec('DROP DATABASE IF EXISTS '.$name);
    $root->pdo->exec("DROP USER IF EXISTS '".$user."'@'%'");
}
