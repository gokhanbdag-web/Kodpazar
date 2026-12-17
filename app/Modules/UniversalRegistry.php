<?php
declare(strict_types=1);
namespace KodPazar\Modules;

/** Server-owned application-neutral registry. Registration never activates a module or grants access. */
final class UniversalRegistry
{
    private array $types=[];
    private array $profiles=[];

    public function __construct(array $definitions)
    {
        UniversalSchema::keys($definitions,['types','profiles']);
        foreach($definitions['types'] as $name=>$versions){
            UniversalSchema::key($name);
            foreach($versions as $version=>$capabilities){
                UniversalSchema::version((string)$version);
                self::names($capabilities);
                $this->types[$name][(string)$version]=$capabilities;
            }
        }
        foreach($definitions['profiles'] as $id=>$versions){
            UniversalSchema::key($id);
            foreach($versions as $version=>$profile){
                UniversalSchema::version((string)$version);
                $this->register($id,(string)$version,$profile);
            }
        }
    }

    public static function names(array $names): void
    {
        UniversalSchema::list($names);
        foreach($names as $name)UniversalSchema::key($name);
        if(count(array_unique($names))!==count($names))UniversalSchema::fail();
    }

    private static function plain($label): void
    {
        if(!is_string($label)||!preg_match('/^[\\p{L}\\p{N} ._()\\/-]{1,120}$/uD',$label))UniversalSchema::fail();
    }

    private function register(string $id,string $version,array $profile): void
    {
        UniversalSchema::keys($profile,['type','type_version','metadata_version','min_client','auth','fields','operations','sectors','countries','products','categories','quota','health']);
        UniversalSchema::key($profile['type']);
        UniversalSchema::version($profile['type_version']);
        UniversalSchema::version($profile['metadata_version']);
        UniversalSchema::version($profile['min_client']);
        $known=$this->types[$profile['type']][$profile['type_version']]??null;
        if($known===null||!in_array($profile['auth'],['api_key','oauth','none'],true)||!in_array($profile['health'],['unknown','healthy','degraded','unavailable'],true))UniversalSchema::fail();
        foreach(['countries','products','categories'] as $key)self::names($profile[$key]);
        if(!is_array($profile['sectors'])||!$profile['sectors'])UniversalSchema::fail();
        foreach($profile['sectors'] as $sector=>$schemaVersion){
            UniversalSchema::key($sector);
            UniversalSchema::version($schemaVersion);
        }
        if(!is_int($profile['quota'])||$profile['quota']<1||$profile['quota']>1000000||count($profile['fields'])>32||count($profile['operations'])>100)UniversalSchema::fail();
        foreach($profile['fields'] as $key=>$field){
            UniversalSchema::key($key);
            UniversalSchema::keys($field,['label','type','required','write_only','max_length']);
            self::plain($field['label']);
            if(!in_array($field['type'],['text','secret','boolean','integer'],true)||!is_bool($field['required'])||!is_bool($field['write_only'])||$field['write_only']!==($field['type']==='secret')||
                !is_int($field['max_length'])||$field['max_length']<1||$field['max_length']>4096)UniversalSchema::fail();
            if(preg_match('/password|secret|token|api[_-]?key|credential/i',$key)&&!$field['write_only'])UniversalSchema::fail();
        }
        if($profile['auth']==='api_key'&&!in_array('secret',array_column($profile['fields'],'type'),true))UniversalSchema::fail();
        foreach($profile['operations'] as $name=>$op){
            UniversalSchema::key($name);
            UniversalSchema::keys($op,['label','schema','max_bytes','ui','extension_required']);
            self::plain($op['label']);
            if(!in_array($name,$known,true)||!is_bool($op['ui'])||!is_bool($op['extension_required'])||!is_int($op['max_bytes'])||$op['max_bytes']<1||$op['max_bytes']>262144)UniversalSchema::fail();
            UniversalSchema::definition($op['schema']);
        }
        $this->profiles[$id][$version]=$profile;
    }

    /** Explicit opt-in only. Unknown version/type and capabilities not declared by the installed manifest are denied. */
    public function profile(array $module): ?array
    {
        $profile=$this->profiles[$module['id']][$module['version']]??null;
        if($profile===null||$profile['type']!==$module['type'])return null;
        $manifest=json_decode($module['manifest'],true,32,JSON_THROW_ON_ERROR);
        if(!is_array($manifest)||($manifest['id']??null)!==$module['id']||($manifest['version']??null)!==$module['version']||($manifest['type']??null)!==$module['type']||!is_array($manifest['capabilities']??null))return null;
        $profile['operations']=array_intersect_key($profile['operations'],array_fill_keys($manifest['capabilities'],true));
        return $profile;
    }

    /** Legacy adapter projection does not modify its manifest, signature, operation payload or execution path. */
    public static function legacy(array $manifest): array
    {
        $m=Manifest::validate($manifest);
        return ['id'=>$m['id'],'type'=>$m['type'],'version'=>$m['version'],'capabilities'=>$m['capabilities']];
    }
}
