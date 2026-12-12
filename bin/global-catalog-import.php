<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\{Config,Database};
use KodPazar\Domain\GlobalCatalogImport;

if($argc!==4||$argv[1]!=='--apply'){fwrite(STDERR,"Usage: php -d memory_limit=1536M bin/global-catalog-import.php --apply categories.tr.json.gz attributes.tr.json.gz\n");exit(2);}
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
    $c=taxonomyFile($argv[2]);$a=taxonomyFile($argv[3]);
    $digest=hash('sha256',hash('sha256',$c).hash('sha256',$a));
    $categories=json_decode($c,true,64,JSON_THROW_ON_ERROR);$attributes=json_decode($a,true,64,JSON_THROW_ON_ERROR);
    unset($c,$a);
    // Reject accidental sample/truncated distributions; exact release integrity is an operator responsibility.
    $count=0;foreach($categories['verticals']??[] as $vertical)$count+=count($vertical['categories']??[]);
    if($count<5000||count($attributes['attributes']??[])<1000)throw new RuntimeException('Incomplete taxonomy distribution.');
    $result=(new GlobalCatalogImport(new Database(Config::read())))->install($categories,$attributes,$digest);
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
}catch(Throwable $e){fwrite(STDERR,"Catalog import failed: ".$e->getMessage()."\n");exit(1);}
