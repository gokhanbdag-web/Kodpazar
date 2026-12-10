<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class StaffPasswordReset
{
    public function __construct(private Database $db,private string $key) {}

    public function reset(array $actor,int $staff,string $current,string $code,string $next): void
    {
        Auth::requireRole($actor,['owner']);
        $tenant=Auth::tenant($actor);
        if(strlen($next)<12||strlen($next)>72)throw new \InvalidArgumentException('Yeni parola 12–72 bayt olmalıdır.');
        $bucket=hash('sha256','staff-reset|'.$actor['id']);
        $this->db->execute('INSERT INTO login_attempts(bucket,attempts,expires_at) VALUES(?,1,DATE_ADD(NOW(),INTERVAL 15 MINUTE)) ON DUPLICATE KEY UPDATE attempts=IF(expires_at<NOW(),1,attempts+1),expires_at=IF(expires_at<NOW(),DATE_ADD(NOW(),INTERVAL 15 MINUTE),expires_at)',[$bucket]);
        if((int)$this->db->one('SELECT attempts FROM login_attempts WHERE bucket=?',[$bucket])['attempts']>5)throw new HttpError(429,'Çok fazla doğrulama denemesi.');
        $this->db->transaction(function()use($actor,$staff,$tenant,$current,$code,$next,$bucket){
            $owner=$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND role='owner' AND active=1 FOR UPDATE",[$tenant,$actor['id']]);
            if(!$owner||!password_verify($current,(new AccountCredentials($this->db))->hash((int)$actor['id']))||!(new Mfa($this->db,$this->key))->verify((int)$actor['id'],$code))throw new HttpError(403,'Yönetici doğrulaması başarısız.');
            $target=$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND role='staff' FOR UPDATE",[$tenant,$staff]);
            if(!$target)throw new HttpError(404,'Personel bulunamadı.');
            (new AccountCredentials($this->db))->set($staff,password_hash($next,PASSWORD_DEFAULT));
            (new SessionStore($this->db))->revokeAll($staff);
            Audit::record($this->db,$actor,'staff.password_reset','Staff ID: '.$staff);
            $this->db->execute('DELETE FROM login_attempts WHERE bucket=?',[$bucket]);
        });
    }
}
