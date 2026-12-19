<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\HubCatalogSnapshot;

/** Bounded central taxonomy bootstrap and target-signed committed receipt ledger. */
final class HubCatalogExport
{
    public function __construct(private Database $db,private HubServiceIdentity $identity){}

    public function signed(array $claim,string $signature,string $action,array $args): array
    {
        if(!in_array($action,['catalog-categories','catalog-attributes','catalog-values','catalog-snapshot','catalog-ack','catalog-receipt'],true))throw new HttpError(404,'Katalog işlemi bulunamadı.');
        $payload=json_encode(['h05.catalog',$action,$args],JSON_THROW_ON_ERROR);
        $result=$this->db->transaction(function()use($claim,$signature,$action,$args,$payload){
            $app=$this->identity->consume($claim,$signature,$action==='catalog-ack'?'catalog.ack':'catalog.read',$payload);
            // A valid signed nonce is consumed even if the current target scope rejects the read.
            try{return $this->db->transaction(function()use($app,$action,$args,$claim){
                $target=$this->db->one("SELECT t.target_app_id,a.revision FROM hub_projection_targets t JOIN hub_applications a ON a.id=t.target_app_id JOIN modules m ON m.id=t.module_id WHERE t.target_app_id=? AND t.active=1 AND a.status='active' AND a.source_kind='web_panel' AND m.type='marketplace' AND m.installed=1 AND m.active=1 FOR SHARE",[$app]);
                if(!$target||!$this->db->one('SELECT s.id FROM hub_application_sectors g JOIN hub_sector_profiles s ON s.id=g.sector_id WHERE g.app_id=? AND g.active=1 AND s.active=1 LIMIT 1 FOR SHARE',[$app])||
                    !$this->db->one('SELECT k.key_id FROM hub_service_keys k WHERE k.app_id=? AND k.key_id=? AND NOT EXISTS (SELECT 1 FROM hub_service_keys k2 WHERE k2.app_id<>k.app_id AND k2.public_key=k.public_key) FOR SHARE',[$app,$claim['key_id']]))throw new HttpError(403,'Bağımsız katalog hedefi yetkili değil.');
                $revision=(int)$target['revision'];
                if($action==='catalog-snapshot')$page=$this->snapshot($app,$revision,$args);
                elseif($action==='catalog-ack'||$action==='catalog-receipt')$page=$this->receipt($app,$revision,$claim['key_id'],$action,$args);
                else{
                    if($args['limit']<1||$args['limit']>100||$args['after']<0)throw new HttpError(422,'Katalog sayfası geçersiz.');
                    $page=$action==='catalog-categories'?$this->categories($app,$revision,$args):$this->schema($app,$revision,$action,$args);
                }
                return ['value'=>['target_app_id'=>$app,'target_app_revision'=>(int)$target['revision']]+$page];
            });}catch(HttpError $e){return ['error'=>$e];}
        });
        if(isset($result['error']))throw $result['error'];
        return $result['value'];
    }

    /** Structural ancestors are included only along the explicitly selected path. */
    private function path(int $id,array &$cache): array
    {
        $path=[];$seen=[];$current=$id;
        while($current!==null){
            if(count($path)>=64||isset($seen[$current]))throw new HttpError(409,'Merkezi kategori ağacı geçersiz.');
            $seen[$current]=true;
            if(!isset($cache[$current])){
                $row=$this->db->one("SELECT c.id,c.parent_id,c.name,c.selectable,c.release_id FROM global_catalog_categories c JOIN global_catalog_releases r ON r.id=c.release_id WHERE c.id=? AND c.active=1 AND r.status='approved' FOR SHARE",[$current]);
                if(!$row)throw new HttpError(409,'Merkezi kategori yolu güncel değil.');
                $cache[$current]=['id'=>(int)$row['id'],'parent_id'=>$row['parent_id']===null?null:(int)$row['parent_id'],'name'=>$row['name'],'selectable'=>(int)$row['selectable']===1,'release_id'=>(int)$row['release_id']];
            }
            $node=$cache[$current];$path[]=$node;$current=$node['parent_id'];
        }
        return array_reverse($path);
    }

    /** Fingerprint the complete selected scope (not just the current page) for safe cursor continuation. */
    private function categories(int $app,int $appRevision,array $args): array
    {
        $limit=$args['limit'];$cache=[];$rows=[];
        $hash=hash_init('sha256');hash_update($hash,json_encode(['h05.catalog.scope',$app,$appRevision],JSON_THROW_ON_ERROR)."\n");
        $statement=$this->db->execute('SELECT category_id,revision FROM hub_projection_categories WHERE target_app_id=? AND active=1 ORDER BY category_id FOR SHARE',[$app]);
        while($row=$statement->fetch()){
            $id=(int)$row['category_id'];$revision=(int)$row['revision'];
            hash_update($hash,json_encode([$id,$revision],JSON_THROW_ON_ERROR)."\n");
            if($id>$args['after']&&count($rows)<=$limit)$rows[]=['category_id'=>$id,'revision'=>$revision];
        }
        $statement->closeCursor();
        $token=hash_final($hash);
        if(($args['after']>0&&!isset($args['selection_token']))||(isset($args['selection_token'])&&!hash_equals($token,$args['selection_token'])))throw new HttpError(409,'Kategori seçim kapsamı değişti; baştan alın.');
        $next=count($rows)>$limit?$rows[$limit-1]['category_id']:null;
        $items=[];
        foreach(array_slice($rows,0,$limit) as $r){
            $id=$r['category_id'];$items[]=['category_id'=>$id,'scope_revision'=>$r['revision'],'path'=>$this->path($id,$cache)];
        }
        return ['selection_token'=>$token,'categories'=>$items,'next_after'=>$next];
    }

    /** All active selected paths and every distinct node's full schema, independent of page sizes.
     * No remote write or durable delivery claim is made by this read operation.
     */
    private function snapshot(int $app,int $appRevision,array $args): array
    {
        $rows=$this->db->all('SELECT category_id,revision FROM hub_projection_categories WHERE target_app_id=? AND active=1 ORDER BY category_id LIMIT '.(HubCatalogSnapshot::MAX_SELECTIONS+1).' FOR SHARE',[$app]);
        $manifest=$this->selectionManifest($app,$appRevision,$rows);
        if(isset($args['snapshot_token'])&&!hash_equals($manifest['snapshot_token'],$args['snapshot_token']))throw new HttpError(409,'Katalog aktarım sürümü değişti; baştan alın.');
        unset($manifest['preview_paths'],$manifest['variation_count']);
        return $manifest;
    }

    /** A receipt is an authenticated target claim after its local commit, not a distributed transaction.
     * Recompute and lock the complete current manifest before accepting or reporting a receipt.
     * Old and restored claims are retained but never reported as current delivery evidence.
     */
    private function receipt(int $app,int $revision,string $key,string $action,array $args): array
    {
        $manifest=$this->snapshot($app,$revision,$args);
        $row=$this->db->one('SELECT key_id,target_app_revision,selected_count,node_count,attribute_count,value_count,active,acknowledged_at FROM hub_catalog_receipts WHERE target_app_id=? AND snapshot_token=? FOR UPDATE',[$app,$manifest['snapshot_token']]);
        $fields=['selected_count','node_count','attribute_count','value_count'];
        if($action==='catalog-ack'){
            if($args['target_app_revision']!==$revision)throw new HttpError(409,'Katalog hedef sürümü değişti.');
            foreach($fields as $field)if($args[$field]!==$manifest[$field])throw new HttpError(409,'Katalog teslim kapsamı eşleşmiyor.');
        }
        $current=$row!==null&&(int)$row['active']===1&&$row['key_id']===$key&&(int)$row['target_app_revision']===$revision;
        if($current)foreach($fields as $field)if((int)$row[$field]!==$manifest[$field])$current=false;
        if($action==='catalog-receipt')return $manifest+['acknowledged'=>$current,'acknowledged_at'=>$current?$row['acknowledged_at']:null];
        if($row!==null&&!$current)throw new HttpError(409,'Eski veya çelişkili katalog teslim kaydı.');
        $duplicate=$current;
        if(!$current){
            $this->db->execute('INSERT INTO hub_catalog_receipts(target_app_id,snapshot_token,key_id,target_app_revision,selected_count,node_count,attribute_count,value_count,acknowledged_at) VALUES(?,?,?,?,?,?,?,?,UTC_TIMESTAMP())',[$app,$manifest['snapshot_token'],$key,$revision,$manifest['selected_count'],$manifest['node_count'],$manifest['attribute_count'],$manifest['value_count']]);
            $row=$this->db->one('SELECT acknowledged_at FROM hub_catalog_receipts WHERE target_app_id=? AND snapshot_token=?',[$app,$manifest['snapshot_token']]);
        }
        return $manifest+['acknowledged'=>true,'acknowledged_at'=>$row['acknowledged_at'],'duplicate'=>$duplicate];
    }

    /** Internal, already-authorized projection policy reference. The target's current complete
     * catalog must be acknowledged by its current independent key; never use a historical receipt.
     */
    public function projectionReference(int $app,int $revision,string $key,array $path): array
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Catalog reference requires transaction.');
        $receipt=$this->receipt($app,$revision,$key,'catalog-receipt',[]);
        if(!$receipt['acknowledged'])throw new HttpError(409,'Güncel tam katalog teslim teyidi gerekli.');
        $refs=[];
        foreach($path as $node){
            unset($node['attributes']);
            $node['node_token']=$this->schemaFingerprints($node['id'],null)['node_token'];
            $refs[]=$node;
        }
        return ['catalog_snapshot_token'=>$receipt['snapshot_token'],'category_path'=>$refs];
    }

    /** Internal operator preview calls this only inside its authorized target/selection transaction. */
    public function selectionManifest(int $app,int $appRevision,array $rows,int $previewPage=1): array
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Catalog manifest requires transaction.');
        if(count($rows)>HubCatalogSnapshot::MAX_SELECTIONS)throw new HttpError(409,'Katalog seçim sınırı aşıldı.');
        if($previewPage<1||$previewPage>1001)throw new HttpError(422,'Geçersiz katalog önizleme sayfası.');
        $offset=($previewPage-1)*100;$index=0;
        $hash=HubCatalogSnapshot::begin($app,$appRevision);$cache=[];$nodes=[];$pathCount=0;$preview=[];
        foreach($rows as $row){
            $id=(int)$row['category_id'];$path=$this->path($id,$cache);
            $pathCount+=count($path);
            if($pathCount>HubCatalogSnapshot::MAX_PATH_ENTRIES)throw new HttpError(409,'Katalog üst yol sınırı aşıldı.');
            HubCatalogSnapshot::add($hash,['selection',$id,(int)$row['revision'],$path]);
            if($index>=$offset&&count($preview)<100)$preview[]=['id'=>$id,'path'=>implode(' / ',array_column($path,'name'))];
            $index++;
            foreach($path as $node)$nodes[$node['id']]=true;
        }
        if(count($nodes)>HubCatalogSnapshot::MAX_NODES)throw new HttpError(409,'Katalog düğüm sınırı aşıldı.');
        ksort($nodes,SORT_NUMERIC);$attributes=0;$values=0;$variations=0;
        foreach($nodes as $id=>$unused){
            $schema=$this->schemaFingerprints($id,null);
            $attributes+=$schema['attribute_count'];$values+=$schema['value_count'];$variations+=$schema['variation_count'];
            if($attributes>HubCatalogSnapshot::MAX_ATTRIBUTES||$values>HubCatalogSnapshot::MAX_VALUES)throw new HttpError(409,'Katalog şema sınırı aşıldı.');
            HubCatalogSnapshot::add($hash,['node',$id,$schema['node_token']]);
        }
        return ['snapshot_token'=>hash_final($hash),'selected_count'=>count($rows),'node_count'=>count($nodes),'attribute_count'=>$attributes,'value_count'=>$values,'variation_count'=>$variations,'preview_paths'=>$preview];
    }

    /** The scoped hash and independent node hash cover all rules and values, not just the page. */
    private function schemaFingerprints(int $node,?array $context): array
    {
        $nodeHash=HubCatalogSnapshot::node($node);
        $scopeHash=$context===null?null:hash_init('sha256');
        if($scopeHash!==null)HubCatalogSnapshot::add($scopeHash,$context);
        $attributes=0;$values=0;$variations=0;$previous=null;
        $statement=$this->db->execute("SELECT a.id,a.name,a.data_type,a.release_id,a.active,r.required,r.variation,l.status release_status,v.id value_id,v.name value_name,v.release_id value_release_id,vl.status value_release_status FROM global_catalog_category_attributes r JOIN global_catalog_attributes a ON a.id=r.attribute_id JOIN global_catalog_releases l ON l.id=a.release_id LEFT JOIN global_catalog_values v ON v.attribute_id=a.id AND v.active=1 AND a.data_type='enum' LEFT JOIN global_catalog_releases vl ON vl.id=v.release_id WHERE r.category_id=? AND r.active=1 ORDER BY a.id,v.id FOR SHARE",[$node]);
        try{
            while($r=$statement->fetch()){
                if((int)$r['active']!==1||$r['release_status']!=='approved'||!in_array($r['data_type'],['enum','text'],true)||((int)$r['variation']===1&&$r['data_type']!=='enum')||($r['value_id']!==null&&$r['value_release_status']!=='approved'))throw new HttpError(409,'Merkezi nitelik şeması uyumsuz.');
                $id=(int)$r['id'];
                if($id!==$previous){$attributes++;$variations+=(int)$r['variation'];$previous=$id;}
                if($r['value_id']!==null)$values++;
                if($attributes>HubCatalogSnapshot::MAX_ATTRIBUTES||$values>HubCatalogSnapshot::MAX_VALUES)throw new HttpError(409,'Kategori şema sınırı aşıldı.');
                $line=[$id,$r['name'],$r['data_type'],(int)$r['release_id'],(int)$r['required'],(int)$r['variation'],$r['value_id']===null?null:(int)$r['value_id'],$r['value_name'],$r['value_release_id']===null?null:(int)$r['value_release_id']];
                HubCatalogSnapshot::add($nodeHash,$line);
                if($scopeHash!==null)HubCatalogSnapshot::add($scopeHash,$line);
            }
        }finally{$statement->closeCursor();}
        return ['node_token'=>hash_final($nodeHash),'schema_token'=>$scopeHash===null?null:hash_final($scopeHash),'attribute_count'=>$attributes,'value_count'=>$values,'variation_count'=>$variations];
    }

    private function schema(int $app,int $appRevision,string $action,array $args): array
    {
        $selected=$args['selected_category_id'];$node=$args['category_id'];
        $scope=$this->db->one('SELECT revision FROM hub_projection_categories WHERE target_app_id=? AND category_id=? AND active=1 FOR SHARE',[$app,$selected]);
        if(!$scope)throw new HttpError(403,'Merkezi kategori hedefe onaylanmamış.');
        if((int)$scope['revision']!==$args['scope_revision'])throw new HttpError(409,'Kategori kapsam sürümü değişti.');
        $cache=[];$path=$this->path($selected,$cache);
        if(!in_array($node,array_column($path,'id'),true))throw new HttpError(403,'Kategori bu hedef yolunda değil.');
        $fingerprints=$this->schemaFingerprints($node,['h05.catalog.schema',$app,$appRevision,$selected,(int)$scope['revision'],$node,$path]);
        $token=$fingerprints['schema_token'];
        if((($args['after']>0||$action==='catalog-values')&&!isset($args['schema_token']))||(isset($args['schema_token'])&&!hash_equals($token,$args['schema_token'])))throw new HttpError(409,'Kategori şema sürümü değişti; baştan alın.');
        $limit=$args['limit'];$fetch=$limit+1;
        $base=" FROM global_catalog_category_attributes r JOIN global_catalog_attributes a ON a.id=r.attribute_id JOIN global_catalog_releases l ON l.id=a.release_id WHERE r.category_id=? AND r.active=1";
        if($action==='catalog-attributes'){
            $rows=$this->db->all('SELECT a.id,a.name,a.data_type,a.release_id,r.required,r.variation,a.active attribute_active,l.status release_status'.$base.' AND a.id>? ORDER BY a.id LIMIT '.$fetch.' FOR SHARE',[$node,$args['after']]);
            $next=count($rows)>$limit?(int)$rows[$limit-1]['id']:null;
            $items=[];
            foreach(array_slice($rows,0,$limit) as $r){
                if((int)$r['attribute_active']!==1||$r['release_status']!=='approved'||!in_array($r['data_type'],['enum','text'],true)||((int)$r['variation']===1&&$r['data_type']!=='enum'))throw new HttpError(409,'Merkezi nitelik şeması uyumsuz.');
                $items[]=['attribute_id'=>(int)$r['id'],'name'=>$r['name'],'data_type'=>$r['data_type'],'release_id'=>(int)$r['release_id'],'required'=>(int)$r['required']===1,'variation'=>(int)$r['variation']===1];
            }
            return ['selected_category_id'=>$selected,'category_id'=>$node,'scope_revision'=>(int)$scope['revision'],'schema_token'=>$token,'node_token'=>$fingerprints['node_token'],'attributes'=>$items,'next_after'=>$next];
        }
        $attribute=$args['attribute_id'];
        $rule=$this->db->one('SELECT a.data_type'.$base." AND a.id=? AND a.active=1 AND l.status='approved' FOR SHARE",[$node,$attribute]);
        if(!$rule||$rule['data_type']!=='enum')throw new HttpError(403,'Seçimli nitelik bu kategoriye yetkili değil.');
        $rows=$this->db->all("SELECT v.id,v.name,v.release_id,l.status release_status FROM global_catalog_values v JOIN global_catalog_releases l ON l.id=v.release_id WHERE v.attribute_id=? AND v.active=1 AND v.id>? ORDER BY v.id LIMIT ".$fetch.' FOR SHARE',[$attribute,$args['after']]);
        $next=count($rows)>$limit?(int)$rows[$limit-1]['id']:null;
        $items=[];foreach(array_slice($rows,0,$limit) as $r){
            if($r['release_status']!=='approved')throw new HttpError(409,'Merkezi nitelik değer sürümü güncel değil.');
            $items[]=['id'=>(int)$r['id'],'name'=>$r['name'],'release_id'=>(int)$r['release_id']];
        }
        return ['selected_category_id'=>$selected,'category_id'=>$node,'scope_revision'=>(int)$scope['revision'],'schema_token'=>$token,'node_token'=>$fingerprints['node_token'],'attribute_id'=>$attribute,'values'=>$items,'next_after'=>$next];
    }
}
