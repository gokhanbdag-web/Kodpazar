<?php
declare(strict_types=1);
namespace KodPazar\Core;

/** A shared identity ID preserves audit and resource foreign keys; secrets live in role-specific stores. */
final class AccountCredentials
{
    public function __construct(private Database $db) {}

    public function role(int $user): string
    {
        $role=$this->db->one('SELECT role FROM account_identities WHERE id=?',[$user])['role']??null;
        if(!in_array($role,['owner','staff','platform_admin'],true))throw new HttpError(403,'Hesap bulunamadı.');
        return $role;
    }

    private function table(int $user): array
    {
        return match($this->role($user)){
            'owner'=>['users','user_id'],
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
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Credential update requires transaction.');
        $identity=$this->db->one('SELECT tenant_id FROM account_identities WHERE id=? FOR UPDATE',[$user]);
        if(!$identity)throw new HttpError(403,'Hesap bulunamadı.');
        if($this->db->one('SELECT user_id FROM staff_privacy_erasure WHERE user_id=?',[$user]))throw new HttpError(409,'Kimlik bilgileri temizlenmiş hesap değiştirilemez.');
        [$table,$key]=$this->table($user);
        if($this->db->execute("UPDATE $table SET password_hash=? WHERE $key=?",[$hash,$user])->rowCount()!==1)throw new HttpError(403,'Hesap kimlik bilgisi güncellenemedi.');
        if($identity['tenant_id']!==null)(new ModuleActorRevision($this->db))->bump((int)$identity['tenant_id'],$user);
    }

    public function createStaff(int $tenant,string $email,string $password,bool $active=true): int
    {
        return $this->create($tenant,$email,password_hash($password,PASSWORD_DEFAULT),'staff',$active);
    }

    public function createOwner(int $tenant,string $email,string $password): int
    {
        return $this->createOwnerHash($tenant,$email,password_hash($password,PASSWORD_DEFAULT));
    }

    public function createOwnerHash(int $tenant,string $email,string $hash): int
    {
        return $this->create($tenant,$email,$hash,'owner',true);
    }

    private function create(int $tenant,string $email,string $hash,string $role,bool $active): int
    {
        if(!in_array($role,['owner','staff'],true)||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>190||$hash==='')throw new \InvalidArgumentException('Invalid account.');
        return $this->db->transaction(function()use($tenant,$email,$hash,$role,$active){
            $this->db->execute('INSERT INTO account_identities(tenant_id,email,role,active) VALUES(?,?,?,?)',[$tenant,$email,$role,(int)$active]);
            $id=$this->db->id();
            $table=$role==='owner'?'users':'personnel_users';
            $this->db->execute("INSERT INTO $table(user_id,password_hash) VALUES(?,?)",[$id,$hash]);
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
            'reset'=>$role==='staff'?'personnel_password_resets':'password_resets',
            default=>throw new \LogicException('Unknown security store.'),
        };
    }
}
