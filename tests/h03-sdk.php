<?php
declare(strict_types=1);
use KodPazar\Modules\{UniversalSchema as S,SectorSchemas,UniversalRegistry,LocalJsonLinesReader,MigrationProtocol};

if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
require __DIR__.'/h03-fixtures.php';

function h03Check(bool $ok,string $name): void {
    if(!$ok)throw new RuntimeException('H03 '.$name);
    echo "PASS H03 $name\n";
}
function h03Reject(callable $test,string $name):void {
    try{$test();}catch(InvalidArgumentException|LogicException $e){h03Check(true,$name);return;}
    h03Check(false,$name);
}

$schemas=SectorSchemas::standard();
$op=h03Operation(true);
$j=h03Envelope('jewelry');
$food=h03Envelope('food');
h03Check($schemas->envelope($j,'jewelry','1',$op['schema'])->extensions[0]->data->weight->value==='12.345600','jewelry exact gram decimal scale');
h03Check($schemas->envelope($food,'food','1',$op['schema'])->extensions[0]->data->modifiers[0]->quantity===2,'food menu modifiers');
h03Check($schemas->envelope(h03Envelope('retail'),'retail','1',$op['schema'])->extensions[0]->data->sku==='sku-1','retail SKU');
foreach([
    [str_replace('"12.345600"','12.345600',$j),'jewelry','float rejected'],
    [str_replace('"gram"','"kg"',$j),'jewelry','unknown unit denied'],
    [str_replace('"916.000"','"1000.001"',$j),'jewelry','fineness out of range'],
    [str_replace('"12.345600"','"12.3456001"',$j),'jewelry','precision beyond scale denied'],
    [str_replace('"12.345600"','"1e2"',$j),'jewelry','scientific notation denied'],
    [str_replace('"namespace":"jewelry"','"namespace":"unknown"',$j),'jewelry','unknown extension denied'],
    [str_replace('"version":"1","data"','"version":"2","data"',$j),'jewelry','unknown extension version denied'],
    [$j,'food','cross sector extension denied'],
    [str_replace('"id":"batch-1"','"id":"first","id":"batch-1"',$j),'jewelry','duplicate JSON property denied'],
    [str_replace('"id":"batch-1"','"id":"first","\\u0069d":"batch-1"',$j),'jewelry','escaped duplicate JSON property denied'],
    [str_replace('"quantity":2','"quantity":0',$food),'food','modifier quantity bounds'],
    [str_replace('"quantity":2','"quantity":"2"',$food),'food','modifier numeric string denied'],
    [str_replace('"product":"shipping"','"product":"shipping","unapproved":true',$j),'jewelry','unknown payload field denied'],
] as [$body,$sector,$label])h03Reject(fn()=>$schemas->envelope($body,$sector,'1',$op['schema']),$label);
h03Reject(fn()=>S::definition(['type'=>'string','maxLength'=>30,'pattern'=>'(a+)+']),'unreviewed regex denied');
h03Reject(fn()=>S::definition(['type'=>'object','properties'=>['name'=>['type'=>'string','maxLength'=>20]],'required'=>[],'additionalProperties'=>true]),'open schema denied');
$defs=h03Registry();
$r=new UniversalRegistry($defs);
foreach(['shipping','invoice','marketplace'] as $type){
    $m=h03Module($type);
    $p=$r->profile(['id'=>$m['id'],'type'=>$type,'version'=>'1.0.0','manifest'=>json_encode($m,JSON_THROW_ON_ERROR)]);
    h03Check(isset($p['operations']['read_item'])&&!isset($p['operations']['not_installed']),'installed '.$type.' manifest capability intersection');
    h03Check(UniversalRegistry::legacy($m)===['id'=>$m['id'],'type'=>$type,'version'=>'1.0.0','capabilities'=>$m['capabilities']],'legacy '.$type.' manifest unchanged');
    h03Check($r->profile(['id'=>$m['id'],'type'=>$type,'version'=>'2.0.0','manifest'=>json_encode($m)])===null,'unapproved '.$type.' module version denied');
}
$dynamic=$defs;
$dynamic['types']['restaurant-order']['3']=['read_item'];
$dynamic['profiles']['h03-new']['1.0.0']=array_replace($defs['profiles']['h03-shipping']['1.0.0'],
    ['type'=>'restaurant-order','type_version'=>'3','operations'=>['read_item'=>h03Operation(false)]]);
$dr=new UniversalRegistry($dynamic);
$m=array_replace(h03Module('shipping'),['id'=>'h03-new','type'=>'restaurant-order']);
h03Check($dr->profile(['id'=>'h03-new','type'=>'restaurant-order','version'=>'1.0.0','manifest'=>json_encode($m)])['type_version']==='3','new declared provider type discoverable without hardcoded names');
$bad=$defs;$bad['profiles']['h03-shipping']['1.0.0']['fields']['api_key']['write_only']=false;
h03Reject(fn()=>new UniversalRegistry($bad),'secret cannot be readable');
$bad=$defs;$bad['profiles']['h03-shipping']['1.0.0']['fields']['api_key']['default']='secret';
h03Reject(fn()=>new UniversalRegistry($bad),'secret default cannot enter metadata');
$bad=$defs;$bad['profiles']['h03-shipping']['1.0.0']['fields']['api_key']['label']='<script>bad</script>';
h03Reject(fn()=>new UniversalRegistry($bad),'executable renderer markup denied');
$bad=$defs;$bad['profiles']['h03-shipping']['1.0.0']['operations']['unknown']=h03Operation(false);
h03Reject(fn()=>new UniversalRegistry($bad),'operation outside type definition denied');
$bad=$defs;$bad['profiles']['h03-shipping']['1.0.0']['metadata_version']='latest';
h03Reject(fn()=>new UniversalRegistry($bad),'unversioned metadata denied');

$dir=sys_get_temp_dir().'/h03-'.bin2hex(random_bytes(12));mkdir($dir,0700);
try{
    $path=$dir.'/source.ndjson';
    $row=static fn(string $id,$weight,array $extra=[]): string=>json_encode(['id'=>$id,'fields'=>['weight'=>$weight,'unit'=>'gram']+$extra],JSON_THROW_ON_ERROR)."\n";
    $source=['product'=>'fixture-export','version'=>'1.2','source_id'=>'source-a','group'=>'products'];
    $grant=['tenant'=>'tenant-a','sector'=>'jewelry','owner'=>'owner-a','source_id'=>'source-a','product'=>'fixture-export','version'=>'1.2','group'=>'products','method'=>'migration_file','read_authorized'=>true,'local_only'=>true,'mapping_version'=>'1','limit'=>1];
    $map=['mass'=>'weight','unit'=>'unit'];
    $target=S::object(['mass'=>S::decimal(),'unit'=>['type'=>'string','enum'=>['gram'],'maxLength'=>4]],['mass','unit']);
    $create=static function(string $bytes)use($path,$dir,$source):LocalJsonLinesReader {
        file_put_contents($path,$bytes);
        return new LocalJsonLinesReader($dir,'source.ndjson',$source+['snapshot_digest'=>hash('sha256',$bytes)]);
    };
    $bytes=$row('old-1','1.234500').$row('old-2','2.000001');
    $reader=$create($bytes);
    $protocol=new MigrationProtocol($reader,$grant,$map,$target);
    $preview=$protocol->preview();
    h03Check($preview['rows'][0]['normalized']->mass==='1.234500'&&$preview['evidence']['valid_count']===1&&strlen($preview['rows'][0]['source_digest'])===64,'migration mapping preserves identity and exact precision');
    h03Reject(fn()=>$protocol->approve('wrong',$preview['digest'],true),'migration foreign owner denied');
    h03Reject(fn()=>$protocol->approve('owner-a',str_repeat('0',64),true),'migration changed digest denied');
    h03Reject(fn()=>$protocol->approve('owner-a',$preview['digest'],false),'migration explicit owner confirmation required');
    $approved=$protocol->approve('owner-a',$preview['digest'],true);
    h03Check(!$approved['last_page']&&!$approved['target_written'],'migration page preview approval never writes target');
    h03Reject(fn()=>$protocol->approve('owner-a',$preview['digest'],true),'migration preview replay denied');
    $preview=$protocol->preview();
    h03Check($preview['rows'][0]['source_id']==='old-2'&&$protocol->approve('owner-a',$preview['digest'],true)['last_page'],'migration bounded cursor next page');
    h03Check(hash_file('sha256',$path)===hash('sha256',$bytes),'migration source untouched');
    h03Reject(fn()=>new MigrationProtocol($reader,array_replace($grant,['read_authorized'=>false]),$map,$target),'migration source read grant required');
    h03Reject(fn()=>new MigrationProtocol($reader,array_replace($grant,['local_only'=>false]),$map,$target),'private migration disallowed at Hub');
    h03Reject(fn()=>new MigrationProtocol($reader,array_replace($grant,['version'=>'2']),$map,$target),'migration source version mismatch');
    h03Reject(fn()=>new MigrationProtocol($reader,array_replace($grant,['method'=>'migration_api']),$map,$target),'migration source method independently granted');
    h03Reject(fn()=>new MigrationProtocol($reader,$grant,['mass'=>'password','unit'=>'unit'],$target),'migration credential mapping denied');
    h03Reject(fn()=>new LocalJsonLinesReader($dir,'../source.ndjson',$source+['snapshot_digest'=>hash('sha256',$bytes)]),'migration path traversal denied');
    foreach([$row('old-1',1.2345),$row('old-1','1.2',['api_key'=>'secret-fixture']),"{broken}\n"] as $invalid){
        $p=new MigrationProtocol($create($invalid),$grant,$map,$target);$v=$p->preview();
        h03Check($v['evidence']['quarantine_count']===1&&$v['rows']===[]&&!str_contains(json_encode($v),'secret-fixture'),'migration quarantines invalid row without raw data');
        h03Reject(fn()=>$p->approve('owner-a',$v['digest'],true),'quarantine blocks approval');
    }
    $p=new MigrationProtocol($create($row('old-1','1.2').$row('old-1','2.2')),$grant,$map,$target);
    $v=$p->preview();$p->approve('owner-a',$v['digest'],true);
    h03Check($p->preview()['evidence']['quarantine_count']===1,'duplicate source identity across pages quarantined');
    $reader=$create($bytes);$p=new MigrationProtocol($reader,$grant,$map,$target);$v=$p->preview();
    file_put_contents($path,$row('old-1','8.8'));
    try{$p->approve('owner-a',$v['digest'],true);h03Check(false,'source change blocked');}
    catch(RuntimeException $e){h03Check(true,'source change blocked before approval');}
}finally{
    if(is_file($dir.'/source.ndjson'))unlink($dir.'/source.ndjson');
    rmdir($dir);
}
