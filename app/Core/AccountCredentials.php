<?php
declare(strict_types=1);
namespace KodPazar\Core;

/** A shared identity ID preserves audit and resource foreign keys; secrets live in role-specific stores. */
final class AccountCredentials
{
    public function __construct(private Database $db) {}

    public function role(int $user): string
    {
        $role=$this->db->one('SELECT role FROM users WHERE id=?',[$user])['role']??null;
        if(!in_array($role,['owner','staff','platform_admin'],true))throw new HttpError(403,'Hesap bulunamadı.');
        return $role;
    }

    private function table(int $user): array
    {
        return match($this->role($user)){
            'owner'=>['users','id'],
            'staff'=>['personnel_users','user_id'],
            'platform_admin'=>['platform_admins','user_id'],
        };
    }

    public function hash(int $user): string
    {
        [$table,$key]=$this->table($user);
        $row=$this->db->one("SELECT password_hash FROM $table WHERE $key=?",[$user]);
        if(!$row||$row['password_hash']==='')throw new HttpError(403,'Hesap kimlik bilgisi bulunamadı.');
        return $row['password_hash'];
    }

    public function set(int $user,string $hash): void
    {
        [$table,$key]=$this->table($user);
        if($this->db->execute("UPDATE $table SET password_hash=? WHERE $key=?",[$hash,$user])->rowCount()!==1)throw new HttpError(403,'Hesap kimlik bilgisi güncellenemedi.');
    }

    public function createStaff(int $tenant,string $email,string $password,bool $active=true): int
    {
        return $this->db->transaction(function()use($tenant,$email,$password,$active){
            $this->db->execute("INSERT INTO users(tenant_id,email,password_hash,role,active) VALUES(?,?,'','staff',?)",[$tenant,$email,(int)$active]);
            $id=$this->db->id();
            $this->db->execute('INSERT INTO personnel_users(user_id,password_hash) VALUES(?,?)',[$id,password_hash($password,PASSWORD_DEFAULT)]);
            return $id;
        });
    }

    public function securityTable(int $user,string $kind): string
    {
        $role=$this->role($user);
        $prefix=match($role){'staff'=>'personnel_','platform_admin'=>'admin_',default=>''};
        return match($kind){
            'sessions'=>$prefix===''?'user_sessions':$prefix.'sessions',
            'mfa'=>$prefix===''?'user_mfa':$prefix.'mfa',
            'recovery'=>$prefix===''?'mfa_recovery_codes':$prefix.'recovery_codes',
            default=>throw new \LogicException('Unknown security store.'),
        };
    }
}
