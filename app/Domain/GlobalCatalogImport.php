<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

/** Import the pinned Shopify MIT Turkish distribution, preserving source identities. */
final class GlobalCatalogImport
{
    public const VERSION='2026-08';
    private const SOURCE='shopify';
    public function __construct(private Database $db){}

    private static function key($v,string $kind): string
    {
        if(!is_string($v)||strlen($v)>190||!preg_match('~^gid://shopify/Taxonomy'.$kind.'/[A-Za-z0-9_-]+$~D',$v))throw new \InvalidArgumentException('Invalid taxonomy '.$kind.' identity.');
        return $v;
    }

    private static function label($v): string
    {
        if(!is_string($v)||trim($v)===''||strlen($v)>1020||preg_match('/[\x00-\x1f\x7f]/',$v)||!preg_match('/^.{1,255}$/usD',$v))throw new \InvalidArgumentException('Invalid taxonomy label.');
        return $v;
    }

    private static function list($v): array
    {
        if(!is_array($v)||array_values($v)!==$v)throw new \InvalidArgumentException('Expected taxonomy list.');
        return $v;
    }

    /** Validate identities, topology and links before any DB mutation. */
    public static function normalize(array $categories,array $attributes,string $expectedVersion=self::VERSION): array
    {
        if(($categories['version']??null)!==$expectedVersion||($attributes['version']??null)!==$expectedVersion)throw new \InvalidArgumentException('Unexpected taxonomy version.');
        $a=[];$c=[];
        foreach(self::list($attributes['attributes']??null) as $row){
            $key=self::key($row['id']??null,'Attribute');
            if(isset($a[$key]))throw new \InvalidArgumentException('Duplicate taxonomy attribute.');
            $values=[];
            foreach(self::list($row['values']??null) as $value){
                $id=self::key($value['id']??null,'Value');
                if(isset($values[$id]))throw new \InvalidArgumentException('Duplicate taxonomy value.');
                $values[$id]=self::label($value['name']??null);
            }
            $a[$key]=['name'=>self::label($row['name']??null),'values'=>$values];
        }
        foreach(self::list($categories['verticals']??null) as $vertical){
            foreach(self::list($vertical['categories']??null) as $row){
                $key=self::key($row['id']??null,'Category');
                if(isset($c[$key])||!array_key_exists('parent_id',$row))throw new \InvalidArgumentException('Duplicate or incomplete category.');
                $parent=$row['parent_id']===null?null:self::key($row['parent_id'],'Category');
                $links=[];
                foreach(self::list($row['attributes']??null) as $attr){
                    $id=self::key($attr['id']??null,'Attribute');
                    if(!isset($a[$id]))throw new \InvalidArgumentException('Unknown category attribute: '.$id);
                    $links[$id]=true;
                }
                $c[$key]=['name'=>self::label($row['name']??null),'parent'=>$parent,'attributes'=>array_keys($links)];
            }
        }
        if(!$a||!$c)throw new \InvalidArgumentException('Empty taxonomy.');
        $parents=[];$ordered=[];$visiting=[];
        $visit=function(string $key)use(&$visit,&$ordered,&$visiting,&$parents,$c):void{
            if(isset($ordered[$key]))return;
            if(isset($visiting[$key])||!isset($c[$key]))throw new \InvalidArgumentException('Cyclic or missing taxonomy parent.');
            $visiting[$key]=true;
            $p=$c[$key]['parent'];
            if($p!==null){$visit($p);$parents[$p]=true;}
            $ordered[$key]=$c[$key];
            unset($visiting[$key]);
        };
        foreach(array_keys($c) as $key)$visit($key);
        foreach($ordered as $key=>&$row)$row['selectable']=!isset($parents[$key]);
        unset($row);
        return ['categories'=>$ordered,'attributes'=>$a];
    }

    /** Explicit operator-approved initial import only; never overwrite an existing release. */
    public function install(array $categories,array $attributes,string $digest): array
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$digest))throw new \InvalidArgumentException('Invalid release digest.');
        $data=self::normalize($categories,$attributes);
        return $this->db->transaction(function()use($data,$digest){
            $previous=$this->db->one("SELECT id,content_sha256,status FROM global_catalog_releases WHERE source=? AND source_version=? AND locale='tr' FOR UPDATE",[self::SOURCE,self::VERSION]);
            if($previous){
                if($previous['status']!=='approved'||!hash_equals($previous['content_sha256'],$digest))throw new \RuntimeException('Release identity conflict.');
                return ['release_id'=>(int)$previous['id'],'already_installed'=>true];
            }
            if($this->db->one("SELECT id FROM global_catalog_releases WHERE source=? LIMIT 1 FOR UPDATE",[self::SOURCE]))throw new \RuntimeException('Existing source requires reviewed upgrade.');
            $this->db->execute("INSERT INTO global_catalog_releases(source,source_version,locale,content_sha256,status) VALUES(?,?, 'tr',?,'staged')",[self::SOURCE,self::VERSION,$digest]);
            $release=$this->db->id();$ids=[];$categoryIds=[];$valueCount=0;
            foreach($data['attributes'] as $key=>$row){
                $this->db->execute('INSERT INTO global_catalog_attributes(source,source_key,name,data_type,active,release_id) VALUES(?,?,?,?,1,?)',[self::SOURCE,$key,$row['name'],$row['values']?'enum':'text',$release]);
                $id=$ids[$key]=$this->db->id();
                foreach($row['values'] as $v=>$label){
                    $this->db->execute('INSERT INTO global_catalog_values(attribute_id,source_key,name,active,release_id) VALUES(?,?,?,1,?)',[$id,$v,$label,$release]);
                    $valueCount++;
                }
            }
            foreach($data['categories'] as $key=>$row){
                $this->db->execute('INSERT INTO global_catalog_categories(source,source_key,parent_id,name,active,selectable,release_id) VALUES(?,?,?,?,1,?,?)',[self::SOURCE,$key,$row['parent']===null?null:$categoryIds[$row['parent']],$row['name'],(int)$row['selectable'],$release]);
                $id=$categoryIds[$key]=$this->db->id();
                foreach($row['attributes'] as $attr)$this->db->execute('INSERT INTO global_catalog_category_attributes(category_id,attribute_id,required,variation,active) VALUES(?,?,0,0,1)',[$id,$ids[$attr]]);
            }
            $this->db->execute("UPDATE global_catalog_releases SET status='approved' WHERE id=?",[$release]);
            return ['release_id'=>$release,'already_installed'=>false,'categories'=>count($categoryIds),'attributes'=>count($ids),'values'=>$valueCount];
        });
    }
}
