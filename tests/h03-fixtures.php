<?php
declare(strict_types=1);
use KodPazar\Modules\UniversalSchema as S;

function h03Operation(bool $extension): array {
    return ['label'=>'Read item','schema'=>S::object(['product'=>S::identifier(),'category'=>S::identifier(),'country'=>S::identifier()],['product','category','country']),
        'max_bytes'=>16384,'ui'=>true,'extension_required'=>$extension];
}
function h03Envelope(string $sector): string {
    $ext=[
        'jewelry'=>['weight'=>['value'=>'12.345600','unit'=>'gram'],'fineness'=>['value'=>'916.000','unit'=>'milyem']],
        'food'=>['menu_id'=>'menu-1','modifiers'=>[['modifier_id'=>'extra-1','quantity'=>2]]],
        'retail'=>['sku'=>'sku-1']
    ];
    return json_encode(['version'=>'1','id'=>'batch-1','payload'=>['product'=>'shipping','category'=>'standard','country'=>'tr'],
        'extensions'=>[['namespace'=>$sector,'version'=>'1','data'=>$ext[$sector]]]],JSON_THROW_ON_ERROR);
}
function h03Module(string $type): array {
    return ['id'=>'h03-'.$type,'name'=>'H03 fixture '.$type,'type'=>$type,'version'=>'1.0.0','core_min'=>'1.0.0','php_min'=>'8.0','entrypoint'=>'adapter.php',
        'capabilities'=>['read_item','other_item'],'fields'=>['api_key'=>['label'=>'API key','secret'=>true,'required'=>true]]];
}
function h03Registry(): array {
    $defs=['types'=>[],'profiles'=>[]];
    foreach(['shipping','invoice','marketplace'] as $type){
        $defs['types'][$type]['1']=['read_item','other_item','not_installed'];
        $defs['profiles']['h03-'.$type]['1.0.0']=[
            'type'=>$type,'type_version'=>'1','metadata_version'=>'1','min_client'=>'1','auth'=>$type==='invoice'?'oauth':'api_key',
            'fields'=>['api_key'=>['label'=>'API key','type'=>'secret','required'=>true,'write_only'=>true,'max_length'=>128]],
            'operations'=>['read_item'=>h03Operation(true),'other_item'=>h03Operation(false),'not_installed'=>h03Operation(false)],
            'sectors'=>['jewelry'=>'1','food'=>'1','retail'=>'1'],'countries'=>['tr','de'],'products'=>['shipping','invoice'],
            'categories'=>['standard','premium'],'quota'=>100,'health'=>'unknown'
        ];
    }
    return $defs;
}
