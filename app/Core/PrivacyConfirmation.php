<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class PrivacyConfirmation
{
    public function __construct(private Database $db,private string $key) {}

    public function run(array $actor,string $password,string $code,callable $operation)
    {
        Auth::requireRole($actor,['owner']);
        $tenant=Auth::tenant($actor);$id=(int)$actor['id'];
        $bucket=hash('sha256','privacy-confirm|'.$id);
        $this->db->execute('INSERT INTO login_attempts(bucket,attempts,expires_at) VALUES(?,1,DATE_ADD(NOW(),INTERVAL 15 MINUTE)) ON DUPLICATE KEY UPDATE attempts=IF(expires_at<NOW(),1,attempts+1),expires_at=IF(expires_at<NOW(),DATE_ADD(NOW(),INTERVAL 15 MINUTE),expires_at)',[$bucket]);
        if((int)$this->db->one('SELECT attempts FROM login_attempts WHERE bucket=?',[$bucket])['attempts']>5)throw new HttpError(429,'Çok fazla doğrulama denemesi.');
        return $this->db->transaction(function()use($tenant,$id,$password,$code,$operation,$bucket){
            if(!$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE',[$tenant])
                ||!$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND role='owner' AND active=1 FOR UPDATE",[$tenant,$id])
                ||!password_verify($password,(new AccountCredentials($this->db))->hash($id))
                ||!(new Mfa($this->db,$this->key))->verify($id,$code))throw new HttpError(403,'Yönetici doğrulaması başarısız.');
            $result=$operation();
            $this->db->execute('DELETE FROM login_attempts WHERE bucket=?',[$bucket]);
            return $result;
        });
    }
}
