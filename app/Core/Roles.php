<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class Roles
{
    public function __construct(private Database $db) {}

    public function save(int $tenant, int $id, string $name, array $permissions): int
    {
        $name=trim($name);
        if ($name===''||strlen($name)>180||array_diff($permissions,array_keys(Permissions::LABELS))) {
            throw new \InvalidArgumentException('Rol veya yetki bilgileri geçersiz.');
        }
        foreach (['catalog','inventory','orders'] as $group) {
            if (in_array($group.'.write',$permissions,true) && !in_array($group.'.read',$permissions,true)) {
                throw new \InvalidArgumentException('Düzenleme yetkisi için görüntüleme yetkisi gerekir.');
            }
        }
        return $this->db->transaction(function()use($tenant,$id,$name,$permissions){
            if($id){
                if(!$this->db->one('SELECT id FROM tenant_roles WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$id])) throw new HttpError(404,'Rol bulunamadı.');
                $this->db->execute('UPDATE tenant_roles SET name=? WHERE tenant_id=? AND id=?',[$name,$tenant,$id]);
            }else{
                $this->db->execute('INSERT INTO tenant_roles(tenant_id,name) VALUES(?,?)',[$tenant,$name]);
                $id=$this->db->id();
            }
            $this->db->execute('DELETE FROM role_permissions WHERE tenant_id=? AND role_id=?',[$tenant,$id]);
            foreach(array_unique($permissions) as $permission){
                $this->db->execute('INSERT INTO role_permissions(tenant_id,role_id,permission) VALUES(?,?,?)',[$tenant,$id,$permission]);
            }
            return $id;
        });
    }

    public function assign(int $tenant, int $user, int $role): void
    {
        $this->db->transaction(function()use($tenant,$user,$role){
            if(!$this->db->one("SELECT id FROM users WHERE tenant_id=? AND id=? AND role='staff' FOR UPDATE",[$tenant,$user])) throw new HttpError(404,'Personel bulunamadı.');
            if($role===0){
                $this->db->execute('DELETE FROM staff_roles WHERE tenant_id=? AND user_id=?',[$tenant,$user]);
                return;
            }
            if(!$this->db->one('SELECT id FROM tenant_roles WHERE tenant_id=? AND id=?',[$tenant,$role])) throw new HttpError(404,'Rol bulunamadı.');
            $this->db->execute('INSERT INTO staff_roles(tenant_id,user_id,role_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE role_id=VALUES(role_id)',[$tenant,$user,$role]);
        });
    }

    public function grants(int $tenant, int $user): ?array
    {
        $role=$this->db->one('SELECT sr.role_id FROM staff_roles sr JOIN users u ON u.id=sr.user_id AND u.tenant_id=sr.tenant_id WHERE sr.tenant_id=? AND sr.user_id=?',[$tenant,$user]);
        if(!$role) return null;
        return array_column($this->db->all('SELECT permission FROM role_permissions WHERE tenant_id=? AND role_id=?',[$tenant,$role['role_id']]),'permission');
    }

    public function rows(int $tenant): array
    {
        $rows=$this->db->all('SELECT id,name FROM tenant_roles WHERE tenant_id=? ORDER BY name',[$tenant]);
        foreach($rows as &$row){
            $row['permissions']=array_column($this->db->all('SELECT permission FROM role_permissions WHERE tenant_id=? AND role_id=?',[$tenant,$row['id']]),'permission');
        }
        unset($row);
        return $rows;
    }
}
