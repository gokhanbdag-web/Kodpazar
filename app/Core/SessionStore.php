<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class SessionStore
{
    public function __construct(private Database $db) {}

    public function issue(int $user,string $stamp,string $device): string
    {
        $token=bin2hex(random_bytes(32));
        $device=preg_replace('/[^\x20-\x7E]/','?',substr($device,0,200));
        $this->db->execute('INSERT INTO '.(new AccountCredentials($this->db))->securityTable($user,'sessions').'(user_id,token_hash,credential_stamp,device) VALUES(?,?,?,?)',[$user,hash('sha256',$token),$stamp,$device]);
        return $token;
    }

    public function active(int $user,string $token,string $stamp): bool
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$token))return false;
        $row=$this->db->one("SELECT id,credential_stamp,last_seen FROM " . (new AccountCredentials($this->db))->securityTable($user,'sessions') . " WHERE user_id=? AND token_hash=? AND revoked_at IS NULL AND last_seen>DATE_SUB(NOW(),INTERVAL 12 HOUR) AND created_at>DATE_SUB(NOW(),INTERVAL 7 DAY)",[$user,hash('sha256',$token)]);
        if(!$row||!hash_equals($row['credential_stamp'],$stamp))return false;
        $this->db->execute('UPDATE '.(new AccountCredentials($this->db))->securityTable($user,'sessions').' SET last_seen=NOW() WHERE id=? AND revoked_at IS NULL AND last_seen<DATE_SUB(NOW(),INTERVAL 1 MINUTE)',[$row['id']]);
        return true;
    }

    public function rows(int $user,string $token,string $stamp): array
    {
        return $this->db->all("SELECT id,device,created_at,last_seen,token_hash=? AS current_session FROM " . (new AccountCredentials($this->db))->securityTable($user,'sessions') . " WHERE user_id=? AND credential_stamp=? AND revoked_at IS NULL AND last_seen>DATE_SUB(NOW(),INTERVAL 12 HOUR) AND created_at>DATE_SUB(NOW(),INTERVAL 7 DAY) ORDER BY current_session DESC,last_seen DESC LIMIT 100",[hash('sha256',$token),$user,$stamp]);
    }

    public function revoke(int $user,int $id): void
    {
        $this->db->execute('UPDATE '.(new AccountCredentials($this->db))->securityTable($user,'sessions').' SET revoked_at=NOW() WHERE user_id=? AND id=? AND revoked_at IS NULL',[$user,$id]);
    }

    public function revokeToken(int $user,string $token): void
    {
        $this->db->execute('UPDATE '.(new AccountCredentials($this->db))->securityTable($user,'sessions').' SET revoked_at=NOW() WHERE user_id=? AND token_hash=? AND revoked_at IS NULL',[$user,hash('sha256',$token)]);
    }

    public function revokeAll(int $user): void
    {
        $this->db->execute('UPDATE '.(new AccountCredentials($this->db))->securityTable($user,'sessions').' SET revoked_at=NOW() WHERE user_id=? AND revoked_at IS NULL',[$user]);
    }
}
