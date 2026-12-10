<?php
declare(strict_types=1);
namespace KodPazar\Domain;
use KodPazar\Core\{Database,HttpError,Config,Mode};

final class Registration
{
    public function __construct(private Database $db) {}

    private function freeMode(): void
    {
        $config=Config::read()??[];
        if(!Mode::saas($config)||Mode::packages($config))throw new HttpError(404,'Ücretsiz üyelik bulunamadı.');
    }

    public function settings(): array
    {
        $this->freeMode();
        return $this->db->one('SELECT s.*,p.name plan_name,p.active plan_active FROM registration_settings s LEFT JOIN plans p ON p.id=s.plan_id WHERE s.id=1');
    }

    public function enabled(): bool
    {
        $config=Config::read()??[];
        return Mode::saas($config)&&!Mode::packages($config)&&(bool)$this->settings()['enabled'];
    }

    public function configure(bool $enabled,?int $plan,int $days): void
    {
        $this->freeMode();
        $this->db->execute('UPDATE registration_settings SET enabled=?,plan_id=NULL WHERE id=1',[(int)$enabled]);
    }

    public function request(string $company,string $email,string $password,string $ip): ?string
    {
        if(!$this->enabled())throw new HttpError(404,'Başvuru kapalı.');
        $email=strtolower(trim($email));$company=trim($company);
        if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>190||$company===''||strlen($company)>180||strlen($password)<12||strlen($password)>72)throw new \InvalidArgumentException('Firma, geçerli e-posta ve 12–72 bayt parola gerekli.');
        $bucket=hash('sha256','registration|'.$ip);
        $this->db->execute('INSERT INTO login_attempts(bucket,attempts,expires_at) VALUES(?,1,DATE_ADD(NOW(),INTERVAL 15 MINUTE)) ON DUPLICATE KEY UPDATE attempts=IF(expires_at<NOW(),1,attempts+1),expires_at=IF(expires_at<NOW(),DATE_ADD(NOW(),INTERVAL 15 MINUTE),expires_at)',[$bucket]);
        if((int)$this->db->one('SELECT attempts FROM login_attempts WHERE bucket=?',[$bucket])['attempts']>5)throw new HttpError(429,'Çok fazla başvuru.');
        return $this->db->transaction(function()use($company,$email,$password){
            BillingGuard::lock($this->db);
            if($this->db->one('SELECT id FROM account_identities WHERE email=?',[$email])||$this->db->one("SELECT id FROM purchase_intents WHERE email=? AND state='paid'",[$email]))return null;
            $row=$this->db->one('SELECT * FROM registration_requests WHERE email=? FOR UPDATE',[$email]);
            if($row){
                if($row['status']!=='pending')return null;
                $verification=$this->db->one('SELECT *,expires_at>NOW() valid FROM registration_verifications WHERE request_id=? FOR UPDATE',[$row['id']]);
                if($verification&&($verification['verified_at']||$verification['valid']))return null;
                $id=(int)$row['id'];
                $this->db->execute('UPDATE registration_requests SET company=?,password_hash=? WHERE id=?',[$company,password_hash($password,PASSWORD_DEFAULT),$id]);
            }else{
                $this->db->execute('INSERT INTO registration_requests(company,email,password_hash) VALUES(?,?,?)',[$company,$email,password_hash($password,PASSWORD_DEFAULT)]);
                $id=$this->db->id();
            }
            $token=bin2hex(random_bytes(32));
            $this->db->execute('INSERT INTO registration_verifications(request_id,token_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE)) ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash),expires_at=VALUES(expires_at),verified_at=NULL',[$id,hash('sha256',$token)]);
            return $token;
        });
    }

    public function verify(string $email,string $token,string $password,string $ip): void
    {
        $this->freeMode();
        $bucket=hash('sha256','registration-verify|'.$ip);
        $this->db->execute('INSERT INTO login_attempts(bucket,attempts,expires_at) VALUES(?,1,DATE_ADD(NOW(),INTERVAL 15 MINUTE)) ON DUPLICATE KEY UPDATE attempts=IF(expires_at<NOW(),1,attempts+1),expires_at=IF(expires_at<NOW(),DATE_ADD(NOW(),INTERVAL 15 MINUTE),expires_at)',[$bucket]);
        if((int)$this->db->one('SELECT attempts FROM login_attempts WHERE bucket=?',[$bucket])['attempts']>20)throw new HttpError(429,'Çok fazla doğrulama isteği.');
        if(!preg_match('/^[a-f0-9]{64}$/D',$token))throw new HttpError(422,'Doğrulama bilgileri geçersiz.');
        $this->db->transaction(function()use($email,$token,$password){
            $row=$this->db->one("SELECT * FROM registration_requests WHERE email=? AND status='pending' FOR UPDATE",[strtolower(trim($email))]);
            if(!$row)throw new HttpError(422,'Doğrulama bilgileri geçersiz.');
            $v=$this->db->one('SELECT token_hash FROM registration_verifications WHERE request_id=? AND verified_at IS NULL AND expires_at>NOW() FOR UPDATE',[$row['id']]);
            if(!$v||!hash_equals($v['token_hash'],hash('sha256',$token))||!password_verify($password,$row['password_hash']))throw new HttpError(422,'Doğrulama bilgileri geçersiz.');
            $this->db->execute('UPDATE registration_verifications SET verified_at=NOW() WHERE request_id=?',[$row['id']]);
        });
    }

    public function approve(int $id): void
    {
        $this->freeMode();
        $this->db->transaction(function()use($id){
            BillingGuard::lock($this->db);
            $row=$this->db->one('SELECT * FROM registration_requests WHERE id=? FOR UPDATE',[$id]);
            if(!$row)throw new HttpError(404,'Başvuru bulunamadı.');
            if($row['status']==='approved')return;
            if($row['status']!=='pending')throw new HttpError(409,'Başvuru artık beklemiyor.');
            if(!$this->db->one('SELECT request_id FROM registration_verifications WHERE request_id=? AND verified_at IS NOT NULL',[$id]))throw new HttpError(409,'E-posta doğrulaması gerekli.');
            if(!$this->enabled())throw new HttpError(409,'Ücretsiz kayıt kapalı.');
            if($this->db->one('SELECT id FROM account_identities WHERE email=?',[$row['email']])||$this->db->one("SELECT id FROM purchase_intents WHERE email=? AND state='paid'",[$row['email']]))throw new HttpError(409,'Bu e-posta için mevcut hesap veya açık işlem var; destek gerekli.');
            $this->db->execute('INSERT INTO tenants(name) VALUES(?)',[$row['company']]);
            $tenant=$this->db->id();
            (new \KodPazar\Core\AccountCredentials($this->db))->createOwnerHash($tenant,$row['email'],$row['password_hash']);

            $this->db->execute("UPDATE registration_requests SET status='approved',tenant_id=?,password_hash='' WHERE id=?",[$tenant,$id]);
        });
    }

    public function reject(int $id): void
    {
        $this->freeMode();
        $this->db->execute("UPDATE registration_requests SET status='rejected',password_hash='' WHERE id=? AND status='pending'",[$id]);
    }

    public function rows(): array
    {
        $this->freeMode();
        return $this->db->all('SELECT r.id,r.company,r.email,r.status,r.created_at,v.verified_at FROM registration_requests r LEFT JOIN registration_verifications v ON v.request_id=r.id ORDER BY r.id DESC LIMIT 200');
    }
}
