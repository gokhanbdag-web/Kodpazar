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
    $root->pdo->exec("CREATE TABLE ".$name.".order_line (order_ref CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,projection_ref CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,projection_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,projection_json MEDIUMTEXT NOT NULL,quantity INT UNSIGNED NOT NULL) ENGINE=InnoDB");
    $root->pdo->exec("CREATE TABLE ".$name.".order_intent (order_ref CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,revision INT UNSIGNED NOT NULL,request_json TEXT NOT NULL,event_json TEXT NULL,PRIMARY KEY(order_ref,revision),FOREIGN KEY(order_ref) REFERENCES order_line(order_ref)) ENGINE=InnoDB");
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
        if(($p['policy']['schema_mode']??null)==='catalog-reference-v1')h05TargetDbVerifyCatalogReference($db,$p);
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

/** Independently check the persisted local catalog, not just the received token. */
function h05TargetDbVerifyCatalogReference(Database $db,array $projection): void
{
    $policy=$projection['policy'];
    $receipt=$db->one('SELECT token,manifest_json FROM catalog_receipt WHERE id=1 FOR UPDATE');
    $manifest=json_decode($receipt['manifest_json']??'null',true,32,JSON_THROW_ON_ERROR);
    if(!$manifest||$receipt['token']!==$policy['catalog_snapshot_token']||$manifest['snapshot_token']!==$receipt['token']||$manifest['target_app_id']!==$policy['target_app_id']||$manifest['target_app_revision']!==$policy['target_app_revision'])throw new RuntimeException('H05 target catalog reference lacks committed matching receipt');
    $selected=[];foreach($projection['attributes'] as $a)$selected[$a['attribute_id']]=$a;
    $previous=null;$variations=[];$seen=[];
    foreach($policy['category_path'] as $ref){
        $id=$ref['id'];$node=$db->one('SELECT * FROM taxonomy_category WHERE id=? AND central_active=1 FOR UPDATE',[$id]);
        if(!$node||($node['parent_id']===null?null:(int)$node['parent_id'])!==$previous||$ref['parent_id']!==$previous||$node['central_name']!==$ref['name']||(int)$node['release_id']!==$ref['release_id'])throw new RuntimeException('H05 target catalog reference path mismatch');
        $previous=$id;$leaf=$id===$projection['category_id'];
        if($leaf&&((int)$node['scope_revision']!==$policy['category_revision']||(int)$node['selectable']!==1))throw new RuntimeException('H05 target catalog selection mismatch');
        $hash=HubCatalogSnapshot::node($id);
        foreach($db->all('SELECT attribute_id,payload_json FROM taxonomy_attribute WHERE category_id=? AND central_active=1 ORDER BY attribute_id FOR SHARE',[$id]) as $ar){
            $a=json_decode($ar['payload_json'],true,32,JSON_THROW_ON_ERROR);
            $aid=(int)$ar['attribute_id'];
            if($a['attribute_id']!==$aid)throw new RuntimeException('H05 local catalog attribute ID mismatch');
            $line=[$aid,$a['name'],$a['data_type'],$a['release_id'],(int)$a['required'],(int)$a['variation']];
            $values=$db->all('SELECT id,payload_json FROM taxonomy_value WHERE category_id=? AND attribute_id=? AND central_active=1 ORDER BY id FOR SHARE',[$id,$aid]);
            $validIds=[];
            foreach($values as $v){
                $row=json_decode($v['payload_json'],true,32,JSON_THROW_ON_ERROR);
                if($row['id']!==(int)$v['id'])throw new RuntimeException('H05 local catalog value ID mismatch');
                $validIds[]=$row['id'];HubCatalogSnapshot::add($hash,array_merge($line,[$row['id'],$row['name'],$row['release_id']]));
            }
            if(!$values)HubCatalogSnapshot::add($hash,array_merge($line,[null,null,null]));
            if(!$leaf)continue;
            $choice=$selected[$aid]??null;
            if(($a['required']||$a['variation'])&&$choice===null)throw new RuntimeException('H05 target required catalog value missing');
            if($choice===null)continue;
            $seen[$aid]=true;
            if($a['data_type']==='enum'){
                if(!in_array($choice['value_id']??null,$validIds,true))throw new RuntimeException('H05 target catalog enum mismatch');
                if($a['variation'])$variations[]=['attribute_id'=>$aid,'value_id'=>$choice['value_id']];
            }elseif(!is_string($choice['text']??null)||trim($choice['text'])==='')throw new RuntimeException('H05 target catalog text mismatch');
        }
        if(!hash_equals($ref['node_token'],hash_final($hash)))throw new RuntimeException('H05 target catalog node digest mismatch');
    }
    if($previous!==$projection['category_id']||count($seen)!==count($selected)||$variations!==$policy['variation_values'])throw new RuntimeException('H05 target catalog reference leaf or variant mismatch');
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


/** Independent restricted ERP fixture, no Core write privilege; commits before reporting receipt. */
function h05OrderSourceCreate(Database $root,array $config): array
{
    $source=h05TargetDbCreate($root,$config,0);$name=$source['db']['database'];
    $root->pdo->exec('CREATE TABLE '.$name.'.erp_stock (id INT PRIMARY KEY,on_hand INT UNSIGNED NOT NULL,reserved INT UNSIGNED NOT NULL) ENGINE=InnoDB');
    $root->pdo->exec('CREATE TABLE '.$name.'.erp_orders (id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,revision INT UNSIGNED NOT NULL,quantity INT UNSIGNED NOT NULL,state VARCHAR(16) NOT NULL) ENGINE=InnoDB');
    $root->pdo->exec('CREATE TABLE '.$name.'.erp_events (id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,revision INT UNSIGNED NOT NULL,digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,terms_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,terms_json TEXT NOT NULL,receipt CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,PRIMARY KEY(id,revision)) ENGINE=InnoDB');
    $root->pdo->exec('INSERT INTO '.$name.'.erp_stock VALUES(1,5,0)');
    return $source;
}

function h05OrderSourceCommit(array $source,array $event): array
{
    \KodPazar\Modules\HubOrderSync::validate($event,'h05-http-item');
    $db=new Database($source['db']);
    $receipt=$db->transaction(function()use($db,$event){
        $stock=$db->one('SELECT * FROM erp_stock WHERE id=1 FOR UPDATE');
        $old=$db->one('SELECT * FROM erp_events WHERE id=? AND revision=? FOR UPDATE',[$event['order_id'],$event['order_revision']]);
        if($old){
            if($old['digest']!==$event['event_digest']||$old['terms_digest']!==$event['terms_digest']||json_decode($old['terms_json'],true,32,JSON_THROW_ON_ERROR)!==$event['terms'])throw new RuntimeException('H05 ERP event digest or historical terms changed');
            return $old['receipt'];
        }
        if(!$event['pending']||$event['sku']!=='h05-http-item')throw new RuntimeException('H05 ERP source event not pending or out of scope');
        $order=$db->one('SELECT * FROM erp_orders WHERE id=? FOR UPDATE',[$event['order_id']]);
        $q=$event['quantity'];$on=(int)$stock['on_hand'];$reserved=(int)$stock['reserved'];
        $action=$event['action'];$revision=$event['order_revision'];
        if(!$order){
            if($action!=='reserve'||$revision!==1||$on-$reserved<$q)throw new RuntimeException('H05 ERP insufficient or invalid initial reserve');
            $reserved+=$q;$state='reserved';
            $db->execute('INSERT INTO erp_orders VALUES(?,?,?,?)',[$event['order_id'],$revision,$q,$state]);
        }else{
            if((int)$order['revision']+1!==$revision||(int)$order['quantity']!==$q)throw new RuntimeException('H05 ERP order revision mismatch');
            if($action==='consume'&&$order['state']==='reserved'&&$reserved>=$q&&$on>=$q){$on-=$q;$reserved-=$q;$state='consumed';}
            elseif($action==='cancel'&&$order['state']==='reserved'&&$reserved>=$q){$reserved-=$q;$state='cancelled';}
            elseif($action==='return'&&$order['state']==='consumed'){$on+=$q;$state='returned';}
            else throw new RuntimeException('H05 ERP invalid transition');
            $db->execute('UPDATE erp_orders SET revision=?,state=? WHERE id=?',[$revision,$state,$event['order_id']]);
        }
        $db->execute('UPDATE erp_stock SET on_hand=?,reserved=? WHERE id=1',[$on,$reserved]);
        $receipt=hash('sha256',json_encode(['erp.commit',$event['order_id'],$revision,$event['event_digest'],$event['terms_digest'],$on,$reserved,$state],JSON_THROW_ON_ERROR));
        $db->execute('INSERT INTO erp_events VALUES(?,?,?,?,?,?)',[$event['order_id'],$revision,$event['event_digest'],$event['terms_digest'],json_encode($event['terms'],JSON_THROW_ON_ERROR),$receipt]);
        return $receipt;
    });
    // Reopen the restricted connection to establish durably persisted state before signing.
    $read=new Database($source['db']);$stock=$read->one('SELECT * FROM erp_stock WHERE id=1');
    $saved=$read->one('SELECT receipt,terms_digest,terms_json FROM erp_events WHERE id=? AND revision=?',[$event['order_id'],$event['order_revision']]);
    if(!$saved||$saved['receipt']!==$receipt||$saved['terms_digest']!==$event['terms_digest']||json_decode($saved['terms_json'],true,32,JSON_THROW_ON_ERROR)!==$event['terms'])throw new RuntimeException('H05 ERP committed event and terms not durable');
    return ['receipt_ref'=>$receipt,'accepted'=>true,'on_hand'=>(int)$stock['on_hand'],'reserved'=>(int)$stock['reserved']];
}


/** Independently persisted target intent, then real SDK send; exact retry cannot replace local intent. */
function h05TargetDbOrderRequest(array $target,callable $call,array $args): array
{
    $db=new Database($target['db']);$revision=$args['order_revision']+1;
    $projection=$db->transaction(function()use($db,$args,$revision){
        $line=$db->one('SELECT * FROM order_line WHERE order_ref=? FOR UPDATE',[$args['order_ref']]);
        if(!$line){
            $listing=$db->one('SELECT * FROM listing WHERE ref=? FOR UPDATE',[$args['ref']]);
            if(!$listing||(int)$listing['active']!==1||(int)$listing['revision']!==$args['revision']||$listing['digest']!==$args['digest']||$args['action']!=='reserve'||$revision!==1||$args['quantity']>(int)$listing['quantity'])throw new RuntimeException('H05 target initial order lacks exact active listing');
            $db->execute('INSERT INTO order_line VALUES(?,?,?,?,?)',[$args['order_ref'],$args['ref'],$args['digest'],$listing['payload_json'],$args['quantity']]);
            $line=$db->one('SELECT * FROM order_line WHERE order_ref=? FOR UPDATE',[$args['order_ref']]);
        }
        $p=json_decode($line['projection_json'],true,32,JSON_THROW_ON_ERROR);
        if($line['projection_ref']!==$args['ref']||$line['projection_digest']!==$args['digest']||$p['revision']!==$args['revision']||(int)$line['quantity']!==$args['quantity'])throw new RuntimeException('H05 immutable target order projection mismatch');
        $intent=json_encode($args,JSON_THROW_ON_ERROR);
        $old=$db->one('SELECT request_json FROM order_intent WHERE order_ref=? AND revision=? FOR UPDATE',[$args['order_ref'],$revision]);
        if($old&&$old['request_json']!==$intent)throw new RuntimeException('H05 conflicting local target order intent');
        if(!$old)$db->execute('INSERT INTO order_intent(order_ref,revision,request_json) VALUES(?,?,?)',[$args['order_ref'],$revision,$intent]);
        return ['projection'=>$p,'digest'=>$line['projection_digest']];
    });
    if($db->pdo->inTransaction())throw new RuntimeException('H05 target intent must commit before send');
    $event=\KodPazar\Modules\HubOrderSync::targetRequest($call,$projection,$args['order_ref'],$args['order_revision'],$args['action'],$args['quantity']);
    h05TargetDbStoreOrderEvent($db,$event);
    return ['event'=>$event,'intent_committed'=>true];
}

function h05TargetDbStoreOrderEvent(Database $db,array $event): void
{
    $db->transaction(function()use($db,$event){
        $intent=$db->one('SELECT event_json FROM order_intent WHERE order_ref=? AND revision=? FOR UPDATE',[$event['order_ref'],$event['order_revision']]);
        if(!$intent)throw new RuntimeException('H05 target receipt without local intent');
        if($intent['event_json']!==null){
            $old=json_decode($intent['event_json'],true,32,JSON_THROW_ON_ERROR);
            if($old['event_digest']!==$event['event_digest']||$old['terms_digest']!==$event['terms_digest']||(!$old['pending']&&($event['pending']||$old['receipt_ref']!==$event['receipt_ref']||$old['accepted']!==$event['accepted'])))throw new RuntimeException('H05 target receipt regression or conflict');
        }
        $db->execute('UPDATE order_intent SET event_json=? WHERE order_ref=? AND revision=?',[json_encode($event,JSON_THROW_ON_ERROR),$event['order_ref'],$event['order_revision']]);
    });
}

function h05TargetDbOrderRead(array $target,callable $call,string $orderRef,int $revision): array
{
    $db=new Database($target['db']);
    $line=$db->one('SELECT * FROM order_line WHERE order_ref=?',[$orderRef]);
    if(!$line)throw new RuntimeException('H05 target has no persisted line');
    $projection=['projection'=>json_decode($line['projection_json'],true,32,JSON_THROW_ON_ERROR),'digest'=>$line['projection_digest']];
    $event=\KodPazar\Modules\HubOrderSync::targetRead($call,$projection,$orderRef,(int)$line['quantity'],$revision);
    h05TargetDbStoreOrderEvent($db,$event);
    $read=new Database($target['db']);$row=$read->one('SELECT event_json FROM order_intent WHERE order_ref=? AND revision=?',[$orderRef,$revision]);
    return ['event'=>$event,'stored'=>json_decode($row['event_json'],true,32,JSON_THROW_ON_ERROR)];
}
