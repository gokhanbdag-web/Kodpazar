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
    foreach(['db/core.sql','db/migrations/3.76.0-core.sql','db/migrations/3.77.0-core.sql','db/migrations/3.78.0-core.sql','db/migrations/3.79.0-core.sql','db/migrations/3.80.0-core.sql'] as $file){
        $sql=file_get_contents(KP_ROOT.'/'.$file);
        if($sql===false)throw new RuntimeException('Missing schema: '.$file);
        foreach(explode(';',$sql) as $statement)if(trim($statement)!=='')$db->pdo->exec($statement);
    }
    $result=(new GlobalCatalogImport($db))->install($categories,$attributes,hash('sha256',$categoryHash.$attributeHash));
    $expected=0;foreach($categories['verticals'] as $vertical)$expected+=count($vertical['categories']);
    if($expected<5000||$result['categories']!==$expected||$result['attributes']!==count($attributes['attributes'])||$result['attributes']<1000||$result['values']<10000)throw new RuntimeException('Incomplete real distribution import.');
    if((int)$db->one('SELECT COUNT(*) n FROM global_catalog_categories')['n']!==$expected||(int)$db->one('SELECT COUNT(*) n FROM global_catalog_provider_categories')['n']!==0)throw new RuntimeException('Unexpected catalog state.');
    $wiz=new \KodPazar\Domain\HubCatalogBulk($db);
    $profiles=$wiz->starterProfiles();
    if(count($profiles)!==4||count($profiles['general']['roots']??[])!==6)throw new RuntimeException('Pinned real taxonomy starter profiles unavailable.');
    foreach(['jewelry'=>'aa-6','clothing'=>'aa-1','electronics'=>'el'] as $key=>$code){
        $root=$profiles[$key]['roots'][0];
        $row=$db->one('SELECT source_key FROM global_catalog_categories WHERE id=?',[$root]);
        if($row['source_key']!=='gid://shopify/TaxonomyCategory/'.$code||count($wiz->categoryOptions('',1,$root)['categories'])===0||(int)$wiz->categoryOptions('#'.$root)['categories'][0]['id']!==$root)throw new RuntimeException('Real taxonomy profile root or exact ID browse mismatch.');
    }
    $p1=$wiz->categoryOptions('a',1);$p2=$wiz->categoryOptions('a',2);
    if(count($p1['categories'])!==100||!$p1['category_has_next']||count($p2['categories'])!==100||array_intersect(array_column($p1['categories'],'id'),array_column($p2['categories'],'id')))throw new RuntimeException('Real large taxonomy paging mismatch.');
    echo "PASS H05 pinned real Turkish taxonomy starter identities and bounded search pagination\n";
    $cutover=new \KodPazar\Domain\GlobalCatalogCutover($db);
    $policy=new \KodPazar\Domain\GlobalCatalogPolicy($db);
    if($policy->locked()||!$cutover->readiness()['ready'])throw new RuntimeException('Fresh central taxonomy is not ready.');
    if(\KodPazar\Core\Maintenance::enabled())throw new RuntimeException('Unexpected maintenance state.');
    \KodPazar\Core\Maintenance::set(true);
    try{
        $lock=\KodPazar\Core\Maintenance::exclusive();
        try{
            if(!($cutover->activate()['activated']??false)||!$policy->locked()||!($cutover->activate()['already_locked']??false))throw new RuntimeException('Permanent cutover activation failed.');
            try{$policy->assertCreate(null,null);throw new RuntimeException('Unclassified product allowed.');}catch(\KodPazar\Core\HttpError $e){if($e->status!==422)throw $e;}
            try{$policy->denyLegacyWrite();throw new RuntimeException('Legacy definition allowed.');}catch(\KodPazar\Core\HttpError $e){if($e->status!==403)throw $e;}
        }finally{fclose($lock);}
    }finally{\KodPazar\Core\Maintenance::set(false);}
    $result['isolated_cutover_activated']=$policy->locked();
    echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
    unset($db);
}finally{$admin->pdo->exec('DROP DATABASE '.$schema);}
