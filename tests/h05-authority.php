<?php
declare(strict_types=1);
use KodPazar\Core\{Database,HttpError};
use KodPazar\Domain\HubStockAuthority;

/** Uses H04's real owner, live entitlement, central category and signed service fixtures. */
function checkH05Authority(Database $db,HubStockAuthority $authority,callable $call,array $operator,int $app,int $binding,int $sector,int $tenant,int $connection,int $second,array $ids,string $read,string $grant,string $otherGrant): void
{
    $check=static function(bool $ok,string $label):void{
        if(!$ok)throw new RuntimeException('H05 '.$label);
        echo "PASS H05 $label\n";
    };
    $deny=static function(callable $action,int $status,string $label)use($check):void{
        try{$action();}catch(HttpError $e){$check($e->status===$status,$label);return;}
        $check(false,$label);
    };
    $args=['sku'=>'fixture-001','source_version'=>1,'offered_quantity'=>7,'category_id'=>$ids[0],'product_type'=>'shipping','country'=>'tr'];
    $stage=static fn(string $g,array $a)=>$call($g,'stock.write','authority-snapshot',$a);
    $deny(fn()=>$stage($grant,$args),403,'unregistered source denied');
    $deny(fn()=>$authority->registerLocal($connection,'1','fixture-pool'),403,'owner cannot self claim unreviewed pool');
    $authority->review($operator,$app,$binding,$sector,$connection,'fixture-pool',true);
    $authority->review($operator,$app,$binding,$sector,$connection,'fixture-pool',true);
    $deny(fn()=>$authority->review($operator,$app,$binding,$sector,$second,'fixture-pool',true),409,'operator cannot approve duplicate physical identity');
    $authority->registerLocal($connection,'1','fixture-pool');
    $authority->registerLocal($connection,'1','fixture-pool');
    $check((int)$db->one('SELECT COUNT(*) n FROM hub_stock_authorities WHERE tenant_id=? AND pool_ref=?',[$tenant,'fixture-pool'])['n']===1,'idempotent owner approved authority');
    $deny(fn()=>$authority->registerLocal($second,'1','fixture-pool'),403,'second connection cannot claim same pool');
    $deny(fn()=>$authority->registerLocal($connection,'1','other-pool'),403,'authority cannot silently change pool');
    $deny(fn()=>$stage($otherGrant,$args),403,'second connection cannot stage authority stock');
    $deny(fn()=>$stage($read,$args),403,'read grant cannot stage authority stock');
    $deny(fn()=>$stage($grant,array_replace($args,['category_id'=>$ids[1]])),403,'ungranted category denied');
    $deny(fn()=>$stage($grant,array_replace($args,['offered_quantity'=>-1])),422,'negative quantity denied');
    $deny(fn()=>$stage($grant,$args+['pool'=>'different']),422,'client cannot select authority pool');
    $before=$db->all('SELECT * FROM inventory WHERE tenant_id=? ORDER BY variant_id,warehouse_id',[$tenant]);
    $first=$stage($grant,$args);
    $check($first['staged']===true&&$first['duplicate']===false&&$first['source_version']===1,'signed source snapshot staged');
    $again=$stage($grant,$args);
    $check($again['duplicate']===true&&$again['digest']===$first['digest'],'same signed content with new nonce is idempotent');
    $deny(fn()=>$stage($grant,array_replace($args,['offered_quantity'=>8])),409,'same version different content denied');
    $new=$stage($grant,array_replace($args,['source_version'=>2,'offered_quantity'=>0]));
    $check($new['source_version']===2&&$new['duplicate']===false,'newer snapshot including zero accepted for staging');
    $deny(fn()=>$stage($grant,$args),409,'stale snapshot denied');
    $row=$db->one('SELECT source_version,offered_quantity FROM hub_stock_snapshots WHERE tenant_id=? AND pool_ref=? AND sku=?',[$tenant,'fixture-pool',$args['sku']]);
    $check($row&&(int)$row['source_version']===2&&(int)$row['offered_quantity']===0,'stale and conflicting requests never overwrite current snapshot');
    $check($before===$db->all('SELECT * FROM inventory WHERE tenant_id=? ORDER BY variant_id,warehouse_id',[$tenant]),'external staging does not decrement independent Core physical stock');
}
