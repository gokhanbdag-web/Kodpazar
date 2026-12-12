<?php
declare(strict_types=1);
namespace KodPazar\Modules;

final class ActionFields
{
    public const TYPES=['text','number','date','textarea','select','multiselect','rows','file'];
    public static function validate(array $fields,bool $nested=false): void
    {
        if(count($fields)>40)throw new \InvalidArgumentException('Çok fazla işlem alanı.');
        foreach($fields as $key=>$field){
            if(in_array($key,['action_files','action_artifacts'],true)||!is_string($key)||!preg_match('/^[a-z][a-z0-9_]{1,39}$/D',$key)||!is_array($field)||!is_string($field['label']??null)||strlen($field['label'])>120||!in_array($field['type']??'text',self::TYPES,true))throw new \InvalidArgumentException('Geçersiz işlem alanı.');
            $type=$field['type']??'text';
            if(isset($field['required'])&&!is_bool($field['required']))throw new \InvalidArgumentException('Geçersiz zorunlu alan.');
            if(in_array($type,['select','multiselect'],true)){
                $options=$field['options']??null;
                if(!is_array($options)||!$options||count($options)>100)throw new \InvalidArgumentException('Geçersiz seçenekler.');
                foreach($options as $value=>$label)if(strlen((string)$value)>100||(string)$value===''||!is_string($label)||strlen($label)>120)throw new \InvalidArgumentException('Geçersiz seçenek.');
            }
            if($type==='file'){
                if($nested||!is_array($field['mimes']??null)||!$field['mimes']||count(array_filter($field['mimes'],static fn($mime)=>!is_string($mime)||!in_array($mime,['image/jpeg','image/png','application/pdf'],true))))throw new \InvalidArgumentException('Geçersiz dosya alanı.');
            }
            if($type==='rows'){
                if($nested||!is_array($field['fields']??null)||!$field['fields']||count($field['fields'])>12)throw new \InvalidArgumentException('Geçersiz satır alanları.');
                self::validate($field['fields'],true);
            }
        }
    }

    public static function normalize(array $fields,array $values): array
    {
        $out=[];
        foreach($fields as $key=>$field){
            $type=$field['type']??'text';$required=$field['required']??true;
            if($type==='file')continue;
            $value=$values[$key]??($type==='multiselect'?[]:'');
            if($type==='rows'){
                if(!is_string($value)||strlen($value)>32768)throw new \InvalidArgumentException('Geçersiz satırlar.');
                $rows=$value===''?[]:json_decode($value,true,8,JSON_THROW_ON_ERROR);
                if(!is_array($rows)||($rows!==[]&&array_keys($rows)!==range(0,count($rows)-1))||count($rows)>50||($required&&!$rows))throw new \InvalidArgumentException('Geçersiz satırlar.');
                $out[$key]=[];
                foreach($rows as $row){
                    if(!is_array($row)||array_diff(array_keys($row),array_keys($field['fields'])))throw new \InvalidArgumentException('Bilinmeyen satır alanı.');
                    $out[$key][]=self::normalize($field['fields'],$row);
                }
                continue;
            }
            if($type==='multiselect'){
                if(!is_array($value)||count($value)>100||($required&&!$value))throw new \InvalidArgumentException('Geçersiz çoklu seçim.');
                $selected=[];
                foreach($value as $item){
                    if(!is_string($item)||!array_key_exists($item,$field['options'])||in_array($item,$selected,true))throw new \InvalidArgumentException('Geçersiz seçenek.');
                    $selected[]=$item;
                }
                $out[$key]=$selected;continue;
            }
            if(!is_string($value)&&!is_int($value))throw new \InvalidArgumentException('Geçersiz işlem alanı.');
            $value=trim((string)$value);
            if(($required&&$value==='')||strlen($value)>($type==='textarea'?16384:4096)||str_contains($value,"\0"))throw new \InvalidArgumentException('Geçersiz işlem alanı: '.$field['label']);
            if($value!==''&&$type==='select'&&!array_key_exists($value,$field['options']))throw new \InvalidArgumentException('Geçersiz seçenek.');
            if($value!==''&&$type==='number'&&!preg_match('/^-?\d{1,12}(\.\d{1,4})?$/D',$value))throw new \InvalidArgumentException('Geçersiz sayı.');
            if($value!==''&&$type==='date'){
                $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$value);
                if(!$date||$date->format('Y-m-d')!==$value)throw new \InvalidArgumentException('Geçersiz tarih.');
            }
            $out[$key]=$value;
        }
        if(strlen(json_encode($out,JSON_THROW_ON_ERROR))>131072)throw new \InvalidArgumentException('İşlem verisi çok büyük.');
        return $out;
    }
}
