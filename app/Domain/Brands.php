<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{AuditChanges,Database,HttpError};

final class Brands
{
    public function __construct(private Database $db) {}

    public function save(int $tenant,?int $id,string $name,?int $actor=null): int
    {
        (new GlobalCatalogPolicy($this->db))->denyLegacyWrite();
        $name=trim($name);
        if($name===''||strlen($name)>180)throw new \InvalidArgumentException('Ad zorunlu.');
        return $this->db->transaction(function()use($tenant,$id,$name,$actor){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            if($id!==null){
                $before=$this->db->one('SELECT name FROM brands WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$id]);
                if(!$before)throw new HttpError(404,'Marka bulunamadı.');
                $this->db->execute('UPDATE brands SET name=? WHERE tenant_id=? AND id=?',[$name,$tenant,$id]);
            }else{
                $before=[];
                $this->db->execute('INSERT INTO brands(tenant_id,name) VALUES(?,?)',[$tenant,$name]);
                $id=$this->db->id();
            }
            AuditChanges::record($this->db,$tenant,$actor,'brand',$id,$before,['name'=>$name]);
            return $id;
        });
    }
}
