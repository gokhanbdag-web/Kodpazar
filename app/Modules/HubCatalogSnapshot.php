<?php
declare(strict_types=1);
namespace KodPazar\Modules;

/** Transport-neutral first-party target bootstrap; the host owns TLS, assertion signing and its local transaction.
 * Only central catalog projection rows may be passed to the writer, never orders or private source stock.
 */
final class HubCatalogSnapshot
{
    public const MAX_SELECTIONS=20000;
    public const MAX_NODES=30000;
    public const MAX_PATH_ENTRIES=250000;
    public const MAX_ATTRIBUTES=100000;
    public const MAX_VALUES=250000;

    public static function add(\HashContext $hash,array $row): void
    {
        hash_update($hash,json_encode($row,JSON_THROW_ON_ERROR)."\n");
    }

    public static function begin(int $app,int $revision): \HashContext
    {
        $h=hash_init('sha256');self::add($h,['h05.catalog.snapshot.v1',$app,$revision]);return $h;
    }

    public static function node(int $id): \HashContext
    {
        $h=hash_init('sha256');self::add($h,['h05.catalog.node.v1',$id]);return $h;
    }

    private static function ensure(bool $condition): void
    {
        if(!$condition)throw new \RuntimeException('Incomplete, stale or conflicting central catalog snapshot.');
    }

    private static function digest($value): bool
    {
        return is_string($value)&&preg_match('/\A[a-f0-9]{64}\z/D',$value)===1;
    }

    private static function positive($value): bool
    {
        return is_int($value)&&$value>0;
    }

    private static function page(callable $call,string $action,array $args,int $app,int $revision): array
    {
        $p=$call($action,$args);
        self::ensure(is_array($p)&&($p['target_app_id']??null)===$app&&($p['target_app_revision']??null)===$revision);
        return $p;
    }

    /** Return the next cursor only if the page strictly advances and is not truncated or duplicated. */
    private static function cursor(array $page,string $field,string $idField,int $after): ?int
    {
        self::ensure(isset($page[$field])&&is_array($page[$field])&&count($page[$field])<=100&&array_key_exists('next_after',$page));
        $last=$after;
        foreach($page[$field] as $row){
            self::ensure(is_array($row)&&self::positive($row[$idField]??null)&&$row[$idField]>$last);
            $last=$row[$idField];
        }
        $next=$page['next_after'];
        self::ensure($next===null||($next===$last&&$last>$after));
        return $next;
    }

    /** Send only a locally persisted receipt AFTER the host transaction commits.
     * On transport failure the host may retry the same exact receipt with a fresh signed nonce.
     * Core rechecks its current manifest and target identity; a stale receipt cannot acknowledge a newer snapshot.
     */
    public static function acknowledge(int $app,callable $call,array $receipt): array
    {
        self::ensure(($receipt['target_app_id']??null)===$app&&self::positive($receipt['target_app_revision']??null)&&self::digest($receipt['snapshot_token']??null));
        $args=['snapshot_token'=>$receipt['snapshot_token'],'target_app_revision'=>$receipt['target_app_revision']];
        foreach(['selected_count'=>self::MAX_SELECTIONS,'node_count'=>self::MAX_NODES,'attribute_count'=>self::MAX_ATTRIBUTES,'value_count'=>self::MAX_VALUES] as $field=>$max){
            self::ensure(is_int($receipt[$field]??null)&&$receipt[$field]>=0&&$receipt[$field]<=$max);
            $args[$field]=$receipt[$field];
        }
        $result=self::page($call,'catalog-ack',$args,$app,$receipt['target_app_revision']);
        foreach($args as $field=>$value)self::ensure(($result[$field]??null)===$value);
        self::ensure(($result['acknowledged']??null)===true&&is_bool($result['duplicate']??null)&&is_string($result['acknowledged_at']??null)&&$result['acknowledged_at']!=='');
        return $result;
    }

    /** Transaction must execute its work exactly once and commit only on success. The writer stages
     * begin/categories/attributes/values/receipt in that same transaction; failures must roll back.
     * The receipt means this target validated the complete content, not that Core holds a remote ack.
     */
    public static function import(int $app,callable $call,callable $transaction,callable $write): array
    {
        $manifest=$call('catalog-snapshot',[]);
        self::ensure(is_array($manifest)&&($manifest['target_app_id']??null)===$app&&self::positive($manifest['target_app_revision']??null)&&self::digest($manifest['snapshot_token']??null));
        foreach(['selected_count'=>self::MAX_SELECTIONS,'node_count'=>self::MAX_NODES,'attribute_count'=>self::MAX_ATTRIBUTES,'value_count'=>self::MAX_VALUES] as $field=>$max)self::ensure(is_int($manifest[$field]??null)&&$manifest[$field]>=0&&$manifest[$field]<=$max);
        return $transaction(function()use($app,$call,$write,$manifest){
            $revision=$manifest['target_app_revision'];$h=self::begin($app,$revision);
            $write('begin',$manifest);
            $after=0;$selectionToken=null;$selected=0;$pathEntries=0;$nodes=[];$contexts=[];
            do{
                $args=['after'=>$after,'limit'=>100];
                if($selectionToken!==null)$args['selection_token']=$selectionToken;
                $p=self::page($call,'catalog-categories',$args,$app,$revision);
                $next=self::cursor($p,'categories','category_id',$after);
                self::ensure(self::digest($p['selection_token']??null)&&($selectionToken===null||hash_equals($selectionToken,$p['selection_token'])));
                $selectionToken=$p['selection_token'];
                foreach($p['categories'] as $s){
                    $id=$s['category_id'];$scope=$s['scope_revision']??null;$path=$s['path']??null;
                    self::ensure(self::positive($scope)&&is_array($path)&&count($path)>0&&count($path)<=64);
                    $parent=null;$seen=[];
                    foreach($path as $node){
                        self::ensure(is_array($node)&&self::positive($node['id']??null)&&array_key_exists('parent_id',$node)&&$node['parent_id']===$parent&&!isset($seen[$node['id']]));
                        $parent=$node['id'];$seen[$parent]=true;
                        self::ensure(!isset($nodes[$parent])||$nodes[$parent]===$node);
                        $nodes[$parent]=$node;
                        if(!isset($contexts[$parent]))$contexts[$parent]=[$id,$scope];
                    }
                    self::ensure($parent===$id);
                    self::add($h,['selection',$id,$scope,$path]);
                    $selected++;$pathEntries+=count($path);
                    self::ensure($selected<=$manifest['selected_count']&&count($nodes)<=$manifest['node_count']&&$pathEntries<=self::MAX_PATH_ENTRIES);
                }
                $write('categories',$p);
                $after=$next;
            }while($next!==null);
            self::ensure($selected===$manifest['selected_count']&&count($nodes)===$manifest['node_count']);
            ksort($contexts,SORT_NUMERIC);$attributes=0;$values=0;
            foreach($contexts as $id=>$context){
                [$selection,$scope]=$context;$nodeHash=self::node($id);
                $base=['selected_category_id'=>$selection,'category_id'=>$id,'scope_revision'=>$scope];
                $schemaToken=null;$nodeToken=null;$after=0;
                do{
                    $args=$base+['after'=>$after,'limit'=>100];
                    if($schemaToken!==null)$args['schema_token']=$schemaToken;
                    $p=self::page($call,'catalog-attributes',$args,$app,$revision);
                    $next=self::cursor($p,'attributes','attribute_id',$after);
                    self::ensure(($p['selected_category_id']??null)===$selection&&($p['category_id']??null)===$id&&($p['scope_revision']??null)===$scope&&self::digest($p['schema_token']??null)&&self::digest($p['node_token']??null));
                    self::ensure(($schemaToken===null||hash_equals($schemaToken,$p['schema_token']))&&($nodeToken===null||hash_equals($nodeToken,$p['node_token'])));
                    $schemaToken=$p['schema_token'];$nodeToken=$p['node_token'];
                    $write('attributes',$p);
                    foreach($p['attributes'] as $a){
                        self::ensure(is_string($a['name']??null)&&in_array($a['data_type']??null,['text','enum'],true)&&self::positive($a['release_id']??null)&&is_bool($a['required']??null)&&is_bool($a['variation']??null)&&(!$a['variation']||$a['data_type']==='enum'));
                        $attributes++;self::ensure($attributes<=$manifest['attribute_count']);
                        $line=[$a['attribute_id'],$a['name'],$a['data_type'],$a['release_id'],(int)$a['required'],(int)$a['variation']];
                        $hasValues=false;
                        if($a['data_type']==='enum'){
                            $valueAfter=0;
                            do{
                                $v=self::page($call,'catalog-values',$base+['after'=>$valueAfter,'limit'=>100,'attribute_id'=>$a['attribute_id'],'schema_token'=>$schemaToken],$app,$revision);
                                $valueNext=self::cursor($v,'values','id',$valueAfter);
                                self::ensure(($v['selected_category_id']??null)===$selection&&($v['category_id']??null)===$id&&($v['scope_revision']??null)===$scope&&($v['attribute_id']??null)===$a['attribute_id']&&($v['schema_token']??null)===$schemaToken&&($v['node_token']??null)===$nodeToken);
                                foreach($v['values'] as $row){
                                    self::ensure(is_string($row['name']??null)&&self::positive($row['release_id']??null));
                                    $values++;self::ensure($values<=$manifest['value_count']);$hasValues=true;
                                    self::add($nodeHash,array_merge($line,[$row['id'],$row['name'],$row['release_id']]));
                                }
                                $write('values',$v);$valueAfter=$valueNext;
                            }while($valueNext!==null);
                        }
                        if(!$hasValues)self::add($nodeHash,array_merge($line,[null,null,null]));
                    }
                    $after=$next;
                }while($next!==null);
                $actual=hash_final($nodeHash);
                self::ensure($nodeToken!==null&&hash_equals($nodeToken,$actual));
                self::add($h,['node',$id,$actual]);
            }
            self::ensure($attributes===$manifest['attribute_count']&&$values===$manifest['value_count']&&hash_equals($manifest['snapshot_token'],hash_final($h)));
            $final=self::page($call,'catalog-snapshot',['snapshot_token'=>$manifest['snapshot_token']],$app,$revision);
            self::ensure($final===$manifest);
            $write('receipt',$manifest);
            return $manifest;
        });
    }
}
