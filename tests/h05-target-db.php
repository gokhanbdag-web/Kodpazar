<?php
declare(strict_types=1);
// Included only by the CLI-only KP_BROWSER_FIXTURE runner. Two physically separate schemas and restricted SQL accounts.
use KodPazar\Core\Database;
use KodPazar\Modules\HubCatalogSnapshot;

function h05TargetDbCreate(Database $root,array $config,int $app): array
{
    $name='kp_h05_'.bin2hex(random_bytes(6));$user='h05_'.bin2hex(random_bytes(6));$password=bin2hex(random_bytes(24));
    // All identifiers and account credentials are locally generated ASCII hex, never request data.
    $root->pdo->exec('CREATE DATABASE '.$name.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $root->pdo->exec("CREATE TABLE ".$name.".listing (ref CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY, revision INT UNSIGNED NOT NULL, digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, quantity INT UNSIGNED NOT NULL, active TINYINT NOT NULL, payload_json MEDIUMTEXT NOT NULL) ENGINE=InnoDB");
    $root->pdo->exec("CREATE TABLE ".$name.".taxonomy_category (id BIGINT UNSIGNED PRIMARY KEY, parent_id BIGINT UNSIGNED NULL, central_name VARCHAR(255) NOT NULL, selectable TINYINT NOT NULL, release_id BIGINT UNSIGNED NOT NULL, scope_revision INT UNSIGNED NULL, central_active TINYINT NOT NULL DEFAULT 1, local_title VARCHAR(255) NOT NULL DEFAULT '', FOREIGN KEY(parent_id) REFERENCES taxonomy_category(id)) ENGINE=InnoDB");
    $root->pdo->exec("CREATE TABLE ".$name.".taxonomy_attribute (category_id BIGINT UNSIGNED NOT NULL, attribute_id BIGINT UNSIGNED NOT NULL, payload_json TEXT NOT NULL, central_active TINYINT NOT NULL DEFAULT 1, PRIMARY KEY(category_id,attribute_id), FOREIGN KEY(category_id) REFERENCES taxonomy_category(id)) ENGINE=InnoDB");
    $root->pdo->exec("CREATE TABLE ".$name.".taxonomy_value (category_id BIGINT UNSIGNED NOT NULL, attribute_id BIGINT UNSIGNED NOT NULL, id BIGINT UNSIGNED NOT NULL, payload_json TEXT NOT NULL, central_active TINYINT NOT NULL DEFAULT 1, PRIMARY KEY(category_id,attribute_id,id), FOREIGN KEY(category_id,attribute_id) REFERENCES taxonomy_attribute(category_id,attribute_id)) ENGINE=InnoDB");
    $root->pdo->exec("CREATE TABLE ".$name.".catalog_receipt (id INT PRIMARY KEY, token CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL, manifest_json TEXT NULL) ENGINE=InnoDB");
    $root->pdo->exec("INSERT INTO ".$name.".catalog_receipt(id,token) VALUES(1,NULL)");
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

/** Apply actual signed-TLS page responses into the disposable target's separate SQL schema.
 * This is test-only target integration evidence, not a production target importer.
 */
function h05TargetDbCatalogApply(array $target,array $response): array
{
    if(($response['target_app_id']??null)!==$target['app'])throw new RuntimeException('H05 catalog target identity mismatch');
    $db=new Database($target['db']);
    return $db->transaction(function()use($db,$response){
        h05TargetDbCatalogWrite($db,$response);
        return h05TargetDbCatalogState($db);
    });
}

function h05TargetDbCatalogWrite(Database $db,array $response): void
{
        if(isset($response['categories'])){
            foreach($response['categories'] as $selection){
                $parent=null;
                foreach($selection['path'] as $node){
                    if($node['parent_id']!==$parent)throw new RuntimeException('H05 catalog path is incomplete');
                    $selected=$node['id']===$selection['category_id']?$selection['scope_revision']:null;
                    $old=$db->one('SELECT parent_id,scope_revision FROM taxonomy_category WHERE id=? FOR UPDATE',[$node['id']]);
                    if($selected!==null&&$old&&$old['scope_revision']!==null&&(int)$old['scope_revision']>$selected)throw new RuntimeException('H05 catalog selection is stale');
                    $db->execute('INSERT INTO taxonomy_category(id,parent_id,central_name,selectable,release_id,scope_revision) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE parent_id=VALUES(parent_id),central_name=VALUES(central_name),selectable=VALUES(selectable),release_id=VALUES(release_id),scope_revision=COALESCE(VALUES(scope_revision),scope_revision),central_active=1',[$node['id'],$parent,$node['name'],(int)$node['selectable'],$node['release_id'],$selected]);
                    $parent=$node['id'];
                }
                if($parent!==$selection['category_id'])throw new RuntimeException('H05 catalog selected node unavailable');
            }
        }else{
            $scope=$db->one('SELECT id,parent_id,scope_revision FROM taxonomy_category WHERE id=? FOR UPDATE',[$response['selected_category_id']]);
            if(!$scope||(int)$scope['scope_revision']!==$response['scope_revision'])throw new RuntimeException('H05 target scope revision mismatch');
            $seen=[];$node=$scope;
            while($node&&(int)$node['id']!==$response['category_id']){
                if($node['parent_id']===null||count($seen)>=64||isset($seen[$node['id']]))throw new RuntimeException('H05 target category outside scope path');
                $seen[$node['id']]=true;
                $node=$db->one('SELECT id,parent_id FROM taxonomy_category WHERE id=? FOR UPDATE',[$node['parent_id']]);
            }
            if(!$node)throw new RuntimeException('H05 target path missing');
            if(isset($response['attributes'])){
                foreach($response['attributes'] as $a)$db->execute('INSERT INTO taxonomy_attribute(category_id,attribute_id,payload_json) VALUES(?,?,?) ON DUPLICATE KEY UPDATE payload_json=VALUES(payload_json),central_active=1',[$response['category_id'],$a['attribute_id'],json_encode($a,JSON_THROW_ON_ERROR)]);
            }else{
                if(!$db->one('SELECT attribute_id FROM taxonomy_attribute WHERE category_id=? AND attribute_id=? FOR UPDATE',[$response['category_id'],$response['attribute_id']]))throw new RuntimeException('H05 target attribute missing');
                foreach($response['values'] as $v)$db->execute('INSERT INTO taxonomy_value(category_id,attribute_id,id,payload_json) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE payload_json=VALUES(payload_json),central_active=1',[$response['category_id'],$response['attribute_id'],$v['id'],json_encode($v,JSON_THROW_ON_ERROR)]);
            }
        }
}

function h05TargetDbCatalogState(Database $db): array
{
    $rows=$db->all('SELECT id,parent_id,scope_revision,local_title,central_active FROM taxonomy_category ORDER BY id');
    $payloadHash=hash('sha256',json_encode([$db->all('SELECT * FROM taxonomy_category ORDER BY id'),$db->all('SELECT * FROM taxonomy_attribute ORDER BY category_id,attribute_id'),$db->all('SELECT * FROM taxonomy_value ORDER BY category_id,attribute_id,id')],JSON_THROW_ON_ERROR));
    return ['nodes'=>$rows,'attributes'=>(int)$db->one('SELECT COUNT(*) n FROM taxonomy_attribute WHERE central_active=1')['n'],'values'=>(int)$db->one('SELECT COUNT(*) n FROM taxonomy_value WHERE central_active=1')['n'],'payload_digest'=>$payloadHash,'receipt'=>$db->one('SELECT token FROM catalog_receipt WHERE id=1')['token']];
}

/** Use the real transport-neutral source client with a physically independent DB transaction.
 * Historical rows/local presentation survive; removal disables rather than deletes.
 */
function h05TargetDbCatalogSnapshot(array $target,callable $call,bool $expectRollback=false): array
{
    $db=new Database($target['db']);$before=h05TargetDbCatalogState($db);
    try{
        $manifest=HubCatalogSnapshot::import($target['app'],$call,[$db,'transaction'],static function(string $phase,array $response)use($db){
            if($phase==='begin'){
                $db->one('SELECT id FROM catalog_receipt WHERE id=1 FOR UPDATE');
                $db->execute('UPDATE taxonomy_value SET central_active=0');
                $db->execute('UPDATE taxonomy_attribute SET central_active=0');
                $db->execute('UPDATE taxonomy_category SET central_active=0,scope_revision=NULL');
            }elseif($phase==='receipt'){
                $db->execute('UPDATE catalog_receipt SET token=?,manifest_json=? WHERE id=1',[$response['snapshot_token'],json_encode($response,JSON_THROW_ON_ERROR)]);
            }else h05TargetDbCatalogWrite($db,$response);
        });
    }catch(RuntimeException $e){
        if(!$expectRollback||$e->getMessage()!=='Incomplete, stale or conflicting central catalog snapshot.'||h05TargetDbCatalogState($db)!==$before)throw $e;
        return ['rolled_back'=>true,'state'=>$before];
    }
    if($expectRollback)throw new RuntimeException('H05 incomplete snapshot was unexpectedly committed');
    $state=h05TargetDbCatalogState($db);
    if($state['receipt']!==$manifest['snapshot_token']||$state['attributes']!==$manifest['attribute_count']||$state['values']!==$manifest['value_count'])throw new RuntimeException('H05 target receipt/content mismatch after commit');
    $persisted=json_decode($db->one('SELECT manifest_json FROM catalog_receipt WHERE id=1')['manifest_json'],true,32,JSON_THROW_ON_ERROR);
    if($db->pdo->inTransaction()||$persisted!==$manifest)throw new RuntimeException('H05 catalog acknowledgment requires committed local receipt');
    HubCatalogSnapshot::acknowledge($target['app'],$call,$persisted);
    return ['manifest'=>$manifest,'state'=>$state];
}

function h05TargetDbCatalogLocalTitle(array $target,array $payload): array
{
    $db=new Database($target['db']);
    $db->execute('UPDATE taxonomy_category SET local_title=? WHERE id=?',[$payload['title'],$payload['id']]);
    return ['updated'=>true];
}

function h05TargetDbClean(Database $root,array $target): void
{
    $name=$target['db']['database'];$user=$target['db']['username'];
    if(!preg_match('/^kp_h05_[a-f0-9]{12}$/D',$name)||!preg_match('/^h05_[a-f0-9]{12}$/D',$user))throw new RuntimeException('H05 fixture cleanup identity');
    $root->pdo->exec('DROP DATABASE IF EXISTS '.$name);
    $root->pdo->exec("DROP USER IF EXISTS '".$user."'@'%'");
}
