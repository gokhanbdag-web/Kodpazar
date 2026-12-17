<?php
declare(strict_types=1);
namespace KodPazar\Modules;

/** Versioned wire extension registry. No sector business calculations or unit conversions. */
final class SectorSchemas
{
    private array $schemas=[];

    public function register(string $namespace,string $version,array $schema): void
    {
        UniversalSchema::key($namespace);
        UniversalSchema::version($version);
        UniversalSchema::definition($schema);
        if(isset($this->schemas[$namespace][$version]))UniversalSchema::fail();
        $this->schemas[$namespace][$version]=$schema;
    }

    public function get(string $namespace,string $version): array
    {
        if(!isset($this->schemas[$namespace][$version]))UniversalSchema::fail();
        return $this->schemas[$namespace][$version];
    }

    public static function standard(): self
    {
        $r=new self();
        $id=UniversalSchema::identifier();
        $r->register('jewelry','1',UniversalSchema::object([
            'weight'=>UniversalSchema::object([
                'value'=>UniversalSchema::decimal(),
                'unit'=>['type'=>'string','maxLength'=>4,'enum'=>['gram']]
            ],['value','unit']),
            'fineness'=>UniversalSchema::object([
                'value'=>UniversalSchema::decimal(UniversalSchema::FINENESS),
                'unit'=>['type'=>'string','maxLength'=>6,'enum'=>['milyem']]
            ],['value','unit'])
        ],['weight','fineness']));
        $r->register('food','1',UniversalSchema::object([
            'menu_id'=>$id,
            'modifiers'=>['type'=>'array','maxItems'=>50,'items'=>UniversalSchema::object([
                'modifier_id'=>$id,'quantity'=>['type'=>'integer','minimum'=>1,'maximum'=>100]
            ],['modifier_id','quantity'])]
        ],['menu_id','modifiers']));
        $r->register('retail','1',UniversalSchema::object(['sku'=>$id],['sku']));
        return $r;
    }

    /** The signed sector/version determines admissible extensions; unknown extensions are rejected. */
    public function envelope(string $json,string $sector,string $version,array $bodySchema): \stdClass
    {
        $v=UniversalSchema::decode($json);
        if(!$v instanceof \stdClass)UniversalSchema::fail();
        UniversalSchema::keys(get_object_vars($v),['version','id','payload','extensions']);
        if($v->version!=='1'||!is_array($v->extensions))UniversalSchema::fail();
        UniversalSchema::validate(UniversalSchema::identifier(),$v->id);
        UniversalSchema::validate($bodySchema,$v->payload);
        UniversalSchema::list($v->extensions,8);
        $seen=[];
        foreach($v->extensions as $extension){
            if(!$extension instanceof \stdClass)UniversalSchema::fail();
            UniversalSchema::keys(get_object_vars($extension),['namespace','version','data']);
            if($extension->namespace!==$sector||$extension->version!==$version||isset($seen[$sector]))UniversalSchema::fail();
            $schema=$this->get($sector,$version);
            UniversalSchema::validate($schema,$extension->data);
            $seen[$sector]=true;
        }
        return $v;
    }
}
