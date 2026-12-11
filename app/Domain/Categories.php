<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class Categories
{
    public function __construct(private Database $db) {}

    public function rows(int $tenant): array
    {
        $rows=$this->db->all('SELECT c.*,p.parent_id FROM categories c LEFT JOIN category_parents p ON p.tenant_id=c.tenant_id AND p.category_id=c.id WHERE c.tenant_id=? ORDER BY c.name',[$tenant]);
        $map=array_column($rows,null,'id');
        foreach($rows as &$row){
            $names=[$row['name']];$parent=$row['parent_id'];$visited=[(int)$row['id']=>true];
            while($parent!==null&&isset($map[$parent])&&!isset($visited[$parent])){
                $visited[$parent]=true;array_unshift($names,$map[$parent]['name']);$parent=$map[$parent]['parent_id'];
            }
            $row['label']=$row['name'];$row['name']=implode(' / ',$names);
        }
        unset($row);
        usort($rows,static fn($a,$b)=>strcmp($a['name'],$b['name']));
        return $rows;
    }

    public function save(int $tenant,?int $id,string $name,?int $parent,?int $actor=null): int
    {
        (new GlobalCatalogPolicy($this->db))->denyLegacyWrite();
        $name=trim($name);
        if($name===''||strlen($name)>180)throw new \InvalidArgumentException('Kategori adı zorunlu.');
        return $this->db->transaction(function()use($tenant,$id,$name,$parent,$actor){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $before=null;
            if($id===null){
                $this->db->execute('INSERT INTO categories(tenant_id,name) VALUES(?,?)',[$tenant,$name]);$id=$this->db->id();
            }else{
                $before=$this->db->one('SELECT name FROM categories WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$id]);
                if(!$before)throw new HttpError(404,'Kategori bulunamadı.');
                $before['parent_id']=$this->db->one('SELECT parent_id FROM category_parents WHERE tenant_id=? AND category_id=?',[$tenant,$id])['parent_id']??null;
                $this->db->execute('UPDATE categories SET name=? WHERE tenant_id=? AND id=?',[$name,$tenant,$id]);
            }
            if($parent!==null&&!$this->db->one('SELECT id FROM categories WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$parent]))throw new HttpError(404,'Üst kategori bulunamadı.');
            $parents=array_column($this->db->all('SELECT category_id,parent_id FROM category_parents WHERE tenant_id=?',[$tenant]),'parent_id','category_id');
            if($parent===null)unset($parents[$id]);else $parents[$id]=$parent;
            foreach($parents as $child=>$unused){
                $visited=[];$cursor=$child;
                while(isset($parents[$cursor])){
                    if(isset($visited[$cursor])||count($visited)>=20)throw new HttpError(422,'Kategori döngüsü veya 20 seviye sınırı.');
                    $visited[$cursor]=true;$cursor=$parents[$cursor];
                }
            }
            if($parent===null)$this->db->execute('DELETE FROM category_parents WHERE tenant_id=? AND category_id=?',[$tenant,$id]);
            else $this->db->execute('INSERT INTO category_parents(tenant_id,category_id,parent_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE parent_id=VALUES(parent_id)',[$tenant,$id,$parent]);
            if($before!==null)\KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'category',$id,$before,['name'=>$name,'parent_id'=>$parent]);
            return $id;
        });
    }
}
