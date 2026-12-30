<?php
declare(strict_types=1);
namespace KodPazar\Modules;

/** Strict, bounded JSON Schema subset supported by the universal SDK (no refs or executable keywords). */
final class UniversalSchema
{
    public const ID = '^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$';
    public const DECIMAL = '^(0|[1-9][0-9]{0,17})(\\.[0-9]{1,6})?$';
    public const FINENESS = '^((0|[1-9][0-9]{0,2})(\\.[0-9]{1,3})?|1000(\\.0{1,3})?)$';
    public const SIGNED_DECIMAL = '^-?(0|[1-9][0-9]{0,17})(\\.[0-9]{1,6})?$';
    private const PATTERNS = [self::ID,self::DECIMAL,self::FINENESS,self::SIGNED_DECIMAL];

    public static function fail(): void
    {
        throw new \InvalidArgumentException('Universal schema violation.');
    }

    public static function key($value): void
    {
        if(!is_string($value)||!preg_match('/^[a-z][a-z0-9_.-]{0,79}$/D',$value))self::fail();
    }

    public static function version($value): void
    {
        if(!is_string($value)||!preg_match('/^[0-9]{1,6}(?:\\.[0-9]{1,6}){0,2}$/D',$value))self::fail();
    }

    public static function keys(array $value,array $required,array $optional=[]): void
    {
        if(array_diff($required,array_keys($value))||array_diff(array_keys($value),array_merge($required,$optional)))self::fail();
    }

    public static function list(array $items,int $max=100): void
    {
        if($items!==array_values($items)||count($items)>$max)self::fail();
    }

    public static function definition(array $schema,int $depth=0): void
    {
        if($depth>8)self::fail();
        switch($schema['type']??null){
            case 'object':
                self::keys($schema,['type','properties','required','additionalProperties']);
                if($schema['additionalProperties']!==false||!is_array($schema['properties'])||!$schema['properties']||count($schema['properties'])>64||!is_array($schema['required']))self::fail();
                self::list($schema['required'],64);
                foreach($schema['required'] as $name)if(!is_string($name)||!array_key_exists($name,$schema['properties']))self::fail();
                foreach($schema['properties'] as $name=>$child){
                    self::key($name);
                    if(!is_array($child))self::fail();
                    self::definition($child,$depth+1);
                }
                break;
            case 'array':
                self::keys($schema,['type','items','maxItems'],['minItems']);
                if(!is_array($schema['items'])||!is_int($schema['maxItems'])||$schema['maxItems']<1||$schema['maxItems']>100||!is_int($schema['minItems']??0)||($schema['minItems']??0)<0||($schema['minItems']??0)>$schema['maxItems'])self::fail();
                self::definition($schema['items'],$depth+1);
                break;
            case 'string':
                self::keys($schema,['type','maxLength'],['minLength','pattern','enum']);
                if(!is_int($schema['maxLength'])||$schema['maxLength']<1||$schema['maxLength']>4096||!is_int($schema['minLength']??0)||($schema['minLength']??0)<0||($schema['minLength']??0)>$schema['maxLength'])self::fail();
                if(isset($schema['pattern'])&&!in_array($schema['pattern'],self::PATTERNS,true))self::fail();
                if(array_key_exists('pattern',$schema)&&!is_string($schema['pattern']))self::fail();
                if(array_key_exists('enum',$schema)){
                    if(!is_array($schema['enum'])||!$schema['enum'])self::fail();
                    self::list($schema['enum'],64);
                    foreach($schema['enum'] as $v)if(!is_string($v)||strlen($v)>128||!preg_match('/^[A-Za-z0-9_.:-]+$/D',$v))self::fail();
                }
                break;
            case 'integer':
                self::keys($schema,['type','minimum','maximum']);
                if(!is_int($schema['minimum'])||!is_int($schema['maximum'])||$schema['minimum']>$schema['maximum'])self::fail();
                break;
            case 'boolean':
                self::keys($schema,['type']);
                break;
            default: self::fail();
        }
    }

    public static function validate(array $schema,$value): void
    {
        self::definition($schema);
        self::value($schema,$value);
    }

    private static function value(array $schema,$value): void
    {
        switch($schema['type']){
            case 'object':
                if(!$value instanceof \stdClass)self::fail();
                $fields=get_object_vars($value);
                self::keys($fields,$schema['required'],array_keys($schema['properties']));
                foreach($fields as $key=>$v)self::value($schema['properties'][$key],$v);
                break;
            case 'array':
                if(!is_array($value))self::fail();
                self::list($value,$schema['maxItems']);
                if(count($value)<($schema['minItems']??0))self::fail();
                foreach($value as $v)self::value($schema['items'],$v);
                break;
            case 'string':
                if(!is_string($value)||!preg_match('//u',$value)||preg_match('/[\\x00-\\x1f\\x7f]/',$value))self::fail();
                // JSON Schema lengths count Unicode code points, not bytes.
                $length=preg_match_all('/./us',$value);
                if($length<($schema['minLength']??0)||$length>$schema['maxLength'])self::fail();
                if(isset($schema['pattern'])&&!preg_match('~'.$schema['pattern'].'~D',$value))self::fail();
                if(isset($schema['enum'])&&!in_array($value,$schema['enum'],true))self::fail();
                break;
            case 'integer':
                if(!is_int($value)||$value<$schema['minimum']||$value>$schema['maximum'])self::fail();
                break;
            case 'boolean':
                if(!is_bool($value))self::fail();
                break;
        }
    }

    public static function decode(string $json,int $limit=262144)
    {
        if(strlen($json)>$limit)self::fail();
        try{
            $value=json_decode($json,false,32,JSON_THROW_ON_ERROR);
            // The same signed bytes must not be interpreted differently by first/last-key parsers.
            preg_match_all('~"(?:[^"\\\\]|\\\\.)*"|[{}\\[\\]:,]~s',$json,$tokens);
            $stack=[];
            foreach($tokens[0] as $i=>$token){
                if($token==='{'||$token==='[')$stack[]=$token==='{'?[]:null;
                elseif($token==='}'||$token===']')array_pop($stack);
                elseif($token[0]==='"'&&($tokens[0][$i+1]??null)===':'){
                    $index=count($stack)-1;
                    $key=json_decode($token,true,2,JSON_THROW_ON_ERROR);
                    if(isset($stack[$index][$key]))self::fail();
                    $stack[$index][$key]=true;
                }
            }
            return $value;
        }catch(\JsonException $e){self::fail();}
    }

    public static function digest($value): string
    {
        return hash('sha256',json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }

    public static function object(array $properties,array $required): array
    {
        return ['type'=>'object','properties'=>$properties,'required'=>$required,'additionalProperties'=>false];
    }

    public static function identifier(): array
    {
        return ['type'=>'string','pattern'=>self::ID,'maxLength'=>128,'minLength'=>1];
    }

    public static function decimal(string $pattern=self::DECIMAL): array
    {
        return ['type'=>'string','pattern'=>$pattern,'maxLength'=>26,'minLength'=>1];
    }
}
