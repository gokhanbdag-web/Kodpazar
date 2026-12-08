<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class StaffInvitations
{
    public function __construct(private Database $db) {}

    private function limit(string $key,int $maximum): void
    {
        $bucket=hash('sha256',$key);
        $this->db->execute('INSERT INTO login_attempts(bucket,attempts,expires_at) VALUES(?,1,DATE_ADD(NOW(),INTERVAL 15 MINUTE)) ON DUPLICATE KEY UPDATE attempts=IF(expires_at<NOW(),1,attempts+1),expires_at=IF(expires_at<NOW(),DATE_ADD(NOW(),INTERVAL 15 MINUTE),expires_at)',[$bucket]);
        if((int)$this->db->one('SELECT attempts FROM login_attempts WHERE bucket=?',[$bucket])['attempts']>$maximum)throw new HttpError(429,'Çok fazla personel davet işlemi.');
    }

    /** Return the secret only to the trusted mail delivery layer. */
    public function invite(array $actor,string $email): string
    {
        Auth::requireRole($actor,['owner']);
        $tenant=Auth::tenant($actor);$email=strtolower(trim($email));
        if(strlen($email)>190||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new \InvalidArgumentException('Geçerli e-posta girin.');
        $this->limit('staff-invite-tenant|'.$tenant,10);
        return $this->db->transaction(function()use($actor,$tenant,$email){
            if(!$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE',[$tenant]))throw new HttpError(403,'Firma etkin değil.');
            if(!$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND role='owner' AND active=1",[$tenant,$actor['id']]))throw new HttpError(403,'Firma yönetici yetkisi yok.');
            $row=$this->db->one('SELECT id,tenant_id,role,active FROM account_identities WHERE email=? FOR UPDATE',[$email]);
            if($row){
                if((int)$row['tenant_id']!==$tenant||$row['role']!=='staff'||$row['active']||!$this->db->one('SELECT user_id FROM staff_invitations WHERE user_id=?',[$row['id']]))throw new HttpError(409,'Bu adres için davet oluşturulamadı.');
                $id=(int)$row['id'];
            }else{
                (new PersonnelLimits($this->db))->enforce($tenant);
                $id=(new AccountCredentials($this->db))->createStaff($tenant,$email,bin2hex(random_bytes(32)),false);
            }
            $token=bin2hex(random_bytes(32));
            $this->db->execute('INSERT INTO staff_invitations(user_id,token_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 24 HOUR)) ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash),expires_at=VALUES(expires_at)',[$id,hash('sha256',$token)]);
            Audit::record($this->db,$actor,'staff.invited','Staff ID: '.$id);
            return $token;
        });
    }

    public function revoke(array $actor,int $id): void
    {
        Auth::requireRole($actor,['owner']);$tenant=Auth::tenant($actor);
        $this->db->transaction(function()use($actor,$tenant,$id){
            if(!$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND role='staff' AND active=0 FOR UPDATE",[$tenant,$id]))throw new HttpError(404,'Davet bulunamadı.');
            if(!$this->db->one('SELECT user_id FROM staff_invitations WHERE user_id=? FOR UPDATE',[$id]))throw new HttpError(404,'Davet bulunamadı.');
            $this->db->execute('UPDATE staff_invitations SET expires_at=NOW() WHERE user_id=?',[$id]);
            Audit::record($this->db,$actor,'staff.invite_revoked','Staff ID: '.$id);
        });
    }

    public function activate(string $email,string $token,string $password,string $ip): void
    {
        $this->limit('staff-activation-ip|'.$ip,20);
        if(strlen($password)<12||strlen($password)>72||!preg_match('/^[a-f0-9]{64}$/D',$token))throw new HttpError(422,'Geçersiz davet veya parola.');
        $this->db->transaction(function()use($email,$token,$password){
            $user=$this->db->one("SELECT u.id,u.tenant_id FROM account_identities u JOIN tenants t ON t.id=u.tenant_id AND t.active=1 WHERE u.email=? AND u.role='staff' AND u.active=0 FOR UPDATE",[strtolower(trim($email))]);
            if(!$user)throw new HttpError(422,'Davet geçersiz veya süresi dolmuş.');
            $invitation=$this->db->one('SELECT token_hash FROM staff_invitations WHERE user_id=? AND expires_at>NOW() FOR UPDATE',[$user['id']]);
            if(!$invitation||!hash_equals($invitation['token_hash'],hash('sha256',$token)))throw new HttpError(422,'Davet geçersiz veya süresi dolmuş.');
            (new AccountCredentials($this->db))->set((int)$user['id'],password_hash($password,PASSWORD_DEFAULT));
            $this->db->execute("UPDATE account_identities SET active=1 WHERE id=? AND role='staff'",[$user['id']]);
            $this->db->execute('DELETE FROM staff_invitations WHERE user_id=?',[$user['id']]);
            Audit::record($this->db,['id'=>$user['id'],'tenant_id'=>$user['tenant_id'],'role'=>'staff'],'staff.activated');
        });
    }
}
