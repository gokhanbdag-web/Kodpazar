<?php
declare(strict_types=1);
namespace KodPazar\Modules;

use KodPazar\Core\Database;

final class Dependencies
{
    public static function validate(string $id,$dependencies): array
    {
        if(!is_array($dependencies)||count($dependencies)>20)throw new \InvalidArgumentException('Geçersiz bağımlılık listesi.');
        foreach($dependencies as $name=>$range){
            if(!is_string($name)||$name===$id||!preg_match('/^[a-z][a-z0-9-]{1,79}$/D',$name)||!is_array($range)||array_diff(array_keys($range),['min','max_exclusive'])||!isset($range['min'])||!is_string($range['min'])||!preg_match('/^\d+\.\d+\.\d+$/D',$range['min']))throw new \InvalidArgumentException('Geçersiz modül bağımlılığı.');
            if(isset($range['max_exclusive'])&&(!is_string($range['max_exclusive'])||!preg_match('/^\d+\.\d+\.\d+$/D',$range['max_exclusive'])||version_compare($range['max_exclusive'],$range['min'],'<=')))throw new \InvalidArgumentException('Geçersiz bağımlılık sürüm aralığı.');
        }
        return $dependencies;
    }

    public static function matches(string $version,array $range): bool
    {
        return version_compare($version,$range['min'],'>=')&&(!isset($range['max_exclusive'])||version_compare($version,$range['max_exclusive'],'<'));
    }

    private static function graph(array $rows): array
    {
        $graph=[];
        foreach($rows as $row){
            $manifest=json_decode($row['manifest'],true,512,JSON_THROW_ON_ERROR);
            $graph[$row['id']]=['version'=>$row['version'],'dependencies'=>self::validate($row['id'],$manifest['dependencies']??[])];
        }
        return $graph;
    }

    private static function valid(string $id,array $graph,array $visited=[]): bool
    {
        if(isset($visited[$id])||!isset($graph[$id]))return false;
        $visited[$id]=true;
        foreach($graph[$id]['dependencies'] as $dep=>$range){
            if(!isset($graph[$dep])||!self::matches($graph[$dep]['version'],$range)||!self::valid($dep,$graph,$visited))return false;
        }
        return true;
    }

    /** Fail closed for absent, inactive, unentitled, incompatible or cyclic dependencies. */
    public static function filter(array $rows): array
    {
        $graph=self::graph($rows);
        return array_values(array_filter($rows,fn($row)=>self::valid($row['id'],$graph)));
    }

    public static function candidate(Database $db,array $manifest,bool $activeOnly=false): void
    {
        $rows=$db->all('SELECT id,version,manifest FROM modules WHERE installed=1'.($activeOnly?' AND active=1':''));
        $graph=self::graph($rows);
        $id=$manifest['id'];
        $graph[$id]=['version'=>$manifest['version'],'dependencies'=>$manifest['dependencies']??[]];
        if(!self::valid($id,$graph))throw new \InvalidArgumentException('Modül bağımlılığı eksik, uyumsuz veya döngüsel.');
        foreach($graph as $name=>$entry){
            if(isset($entry['dependencies'][$id])&&!self::matches($manifest['version'],$entry['dependencies'][$id]))
                throw new \InvalidArgumentException('Kurulu bağımlı modül ile sürüm uyumsuz.');
        }
    }

    public static function preventRemoval(Database $db,string $id,bool $activeOnly): void
    {
        $rows=$db->all('SELECT id,version,manifest FROM modules WHERE installed=1'.($activeOnly?' AND active=1':''));
        foreach(self::graph($rows) as $name=>$entry)if(isset($entry['dependencies'][$id]))throw new \InvalidArgumentException('Önce bağımlı modülü '.($activeOnly?'pasifleştirin.':'kaldırın.'));
    }
}
