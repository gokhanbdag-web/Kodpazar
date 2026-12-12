<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\{Config,Database,Maintenance};
use KodPazar\Domain\GlobalCatalogImport;

$mode=$argv[1]??'';
$preview=in_array($mode,['--preview-upgrade','--preview-label-upgrade'],true);
$apply=in_array($mode,['--apply-upgrade','--apply-label-upgrade'],true);
$labels=in_array($mode,['--preview-label-upgrade','--apply-label-upgrade'],true);
if(!(($mode==='--apply'&&$argc===4)||($preview&&$argc===5)||($apply&&$argc===6))){
    fwrite(STDERR,"Usage: --apply CATEGORIES ATTRIBUTES | --preview-upgrade VERSION CATEGORIES ATTRIBUTES | --apply-upgrade VERSION CATEGORIES ATTRIBUTES PLAN_SHA256 | --preview-label-upgrade VERSION CATEGORIES ATTRIBUTES | --apply-label-upgrade VERSION CATEGORIES ATTRIBUTES PLAN_SHA256\n");exit(2);
}
function taxonomyFile(string $path): string
{
    if(!is_file($path)||!is_readable($path)||filesize($path)>134217728)throw new RuntimeException('Missing or oversized taxonomy archive.');
    $file=gzopen($path,'rb');
    if(!$file)throw new RuntimeException('Cannot open taxonomy archive.');
    $data='';
    try{
        while(!gzeof($file)){
            $chunk=gzread($file,1048576);
            if($chunk===false||($chunk===''&&!gzeof($file)))throw new RuntimeException('Cannot read taxonomy archive.');
            if(strlen($data)+strlen($chunk)>268435456)throw new RuntimeException('Taxonomy exceeds decompression limit.');
            $data.=$chunk;
        }
    }finally{gzclose($file);}
    return $data;
}
try{
    $offset=$mode==='--apply'?2:3;
    $c=taxonomyFile($argv[$offset]);$a=taxonomyFile($argv[$offset+1]);
    $digest=hash('sha256',hash('sha256',$c).hash('sha256',$a));
    $categories=json_decode($c,true,64,JSON_THROW_ON_ERROR);$attributes=json_decode($a,true,64,JSON_THROW_ON_ERROR);
    unset($c,$a);
    // Reject accidental sample/truncated distributions; exact release integrity is an operator responsibility.
    $count=0;foreach($categories['verticals']??[] as $vertical)$count+=count($vertical['categories']??[]);
    if($count<5000||count($attributes['attributes']??[])<1000)throw new RuntimeException('Incomplete taxonomy distribution.');
    if($mode==='--apply')$result=(new GlobalCatalogImport(new Database(Config::read())))->install($categories,$attributes,$digest);
    else{
        $lock=$apply?Maintenance::exclusive():Maintenance::enter();
        try{$result=(new \KodPazar\Domain\GlobalCatalogUpgrade(new Database(Config::read())))->run($categories,$attributes,$argv[2],$digest,$apply?$argv[5]:null,$labels);}
        finally{fclose($lock);}
    }
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
}catch(Throwable $e){fwrite(STDERR,"Catalog import failed: ".$e->getMessage()."\n");exit(1);}
