<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\{Config,Database};
use KodPazar\Domain\GlobalCatalogImport;
if($argc!==3)throw new RuntimeException('Pass both official gzip distributions.');
function upstream(string $path): array
{
    $handle=gzopen($path,'rb');
    if(!$handle)throw new RuntimeException('Missing upstream distribution.');
    $data='';
    try{
        while(!gzeof($handle)){
            $chunk=gzread($handle,1048576);
            if($chunk===false||($chunk===''&&!gzeof($handle))||strlen($data)+strlen($chunk)>268435456)throw new RuntimeException('Invalid distribution.');
            $data.=$chunk;
        }
    }finally{gzclose($handle);}
    return [json_decode($data,true,64,JSON_THROW_ON_ERROR),hash('sha256',$data)];
}
[$categories,$categoryHash]=upstream($argv[1]);
[$attributes,$attributeHash]=upstream($argv[2]);
$config=Config::read();$admin=new Database($config);
$schema='kp_taxonomy_'.bin2hex(random_bytes(6));
$admin->pdo->exec('CREATE DATABASE '.$schema.' CHARACTER SET utf8mb4');
try{
    $config['database']=$schema;$db=new Database($config);
    $sql=file_get_contents(KP_ROOT.'/db/migrations/3.76.0-core.sql');
    if($sql===false)throw new RuntimeException('Missing schema.');
    foreach(explode(';',$sql) as $statement)if(trim($statement)!=='')$db->pdo->exec($statement);
    $result=(new GlobalCatalogImport($db))->install($categories,$attributes,hash('sha256',$categoryHash.$attributeHash));
    $expected=0;foreach($categories['verticals'] as $vertical)$expected+=count($vertical['categories']);
    if($expected<5000||$result['categories']!==$expected||$result['attributes']!==count($attributes['attributes'])||$result['attributes']<1000||$result['values']<10000)throw new RuntimeException('Incomplete real distribution import.');
    if((int)$db->one('SELECT COUNT(*) n FROM global_catalog_categories')['n']!==$expected||(int)$db->one('SELECT COUNT(*) n FROM global_catalog_provider_categories')['n']!==0)throw new RuntimeException('Unexpected catalog state.');
    echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
    unset($db);
}finally{$admin->pdo->exec('DROP DATABASE '.$schema);}
