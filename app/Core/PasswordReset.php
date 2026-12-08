<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class PasswordReset
{
    public function __construct(private Database $db) {}

    private function limit(string $bucket,int $maximum): void
    {
        $key=hash('sha256',$bucket);
        $this->db->execute('INSERT INTO login_attempts(bucket,attempts,expires_at) VALUES(?,1,DATE_ADD(NOW(),INTERVAL 15 MINUTE)) ON DUPLICATE KEY UPDATE attempts=IF(expires_at<NOW(),1,attempts+1),expires_at=IF(expires_at<NOW(),DATE_ADD(NOW(),INTERVAL 15 MINUTE),expires_at)',[$key]);
        if((int)$this->db->one('SELECT attempts FROM login_attempts WHERE bucket=?',[$key])['attempts']>$maximum)throw new HttpError(429,'Çok fazla istek. Daha sonra deneyiniz.');
    }

    /**
     * Return a code only to the trusted delivery layer, never in an HTTP response.
     * The password hash stamp invalidates requests after any credential change.
     */
    public function issue(string $email,string $ip): ?string
    {
        $email=strtolower(trim($email));
        $this->limit('reset-request-ip|'.$ip,20);
        $this->limit('reset-request-email|'.$email,3);
        if(strlen($email)>190||!filter_var($email,FILTER_VALIDATE_EMAIL))return null;
        return $this->db->transaction(function()use($email){
            $row=$this->db->one('SELECT u.id FROM account_identities u LEFT JOIN tenants t ON t.id=u.tenant_id WHERE u.email=? AND u.role IN (\'owner\',\'staff\') AND u.active=1 AND t.active=1 FOR UPDATE',[$email]);
            if(!$row)return null;
            $table=(new AccountCredentials($this->db))->securityTable((int)$row['id'],'reset');
            $token=bin2hex(random_bytes(32));
            $this->db->execute('INSERT INTO '.$table.'(user_id,token_hash,credential_stamp,expires_at) VALUES(?,?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE)) ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash),credential_stamp=VALUES(credential_stamp),expires_at=VALUES(expires_at)',[$row['id'],hash('sha256',$token),hash('sha256',(new AccountCredentials($this->db))->hash((int)$row['id']))]);
            return $token;
        });
    }

    public function consume(string $email,string $token,string $password,string $ip): void
    {
        $email=strtolower(trim($email));
        $this->limit('reset-consume-ip|'.$ip,30);
        if(strlen($password)<12||strlen($password)>72)throw new \InvalidArgumentException('Yeni parola 12–72 bayt olmalıdır.');
        if(!preg_match('/^[a-f0-9]{64}$/D',$token))throw new HttpError(422,'Kod geçersiz veya süresi dolmuş.');
        $this->db->transaction(function()use($email,$token,$password){
            $user=$this->db->one('SELECT u.id,u.tenant_id FROM account_identities u LEFT JOIN tenants t ON t.id=u.tenant_id WHERE u.email=? AND u.role IN (\'owner\',\'staff\') AND u.active=1 AND t.active=1 FOR UPDATE',[$email]);
            if(!$user)throw new HttpError(422,'Kod geçersiz veya süresi dolmuş.');
            $table=(new AccountCredentials($this->db))->securityTable((int)$user['id'],'reset');
            $reset=$this->db->one('SELECT token_hash,credential_stamp FROM '.$table.' WHERE user_id=? AND expires_at>NOW() FOR UPDATE',[$user['id']]);
            if(!$reset||!hash_equals($reset['token_hash'],hash('sha256',$token))||!hash_equals($reset['credential_stamp'],hash('sha256',(new AccountCredentials($this->db))->hash((int)$user['id']))))throw new HttpError(422,'Kod geçersiz veya süresi dolmuş.');
            (new AccountCredentials($this->db))->set((int)$user['id'],password_hash($password,PASSWORD_DEFAULT));
            $this->db->execute('DELETE FROM '.$table.' WHERE user_id=?',[$user['id']]);
            $this->db->execute("INSERT INTO audit_log(tenant_id,user_id,action,detail) VALUES(?,?,'account.email_recovery','')",[$user['tenant_id'],$user['id']]);
        });
    }
}
