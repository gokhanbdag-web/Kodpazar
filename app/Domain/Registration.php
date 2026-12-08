<?php
declare(strict_types=1);
namespace KodPazar\Domain;
use KodPazar\Core\{Database,HttpError,Config,Mode};

final class Registration
{
    public function __construct(private Database $db) {}

    public function settings(): array
    {
        return $this->db->one('SELECT s.*,p.name plan_name,p.active plan_active FROM registration_settings s LEFT JOIN plans p ON p.id=s.plan_id WHERE s.id=1');
    }

    public function enabled(): bool
    {
        $s=$this->settings();
        return (bool)$s['enabled']&&(!Mode::packages(Config::read()??[])||(bool)$s['plan_active']);
    }

    public function configure(bool $enabled,?int $plan,int $days): void
    {
        if(!Mode::packages(Config::read()??[])){$this->db->execute('UPDATE registration_settings SET enabled=? WHERE id=1',[(int)$enabled]);return;}
        if($days<1||$days>365)throw new \InvalidArgumentException('Deneme süresi 1–365 gün olmalıdır.');
        if($enabled&&(!$plan||!$this->db->one('SELECT id FROM plans WHERE id=? AND active=1',[$plan])))throw new \InvalidArgumentException('Etkin bir deneme paketi seçiniz.');
        $this->db->execute('UPDATE registration_settings SET enabled=?,plan_id=?,trial_days=? WHERE id=1',[(int)$enabled,$plan,$days]);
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
            if($this->db->one('SELECT id FROM users WHERE email=?',[$email]))return null;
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
        $this->db->transaction(function()use($id){
            $row=$this->db->one('SELECT * FROM registration_requests WHERE id=? FOR UPDATE',[$id]);
            if(!$row)throw new HttpError(404,'Başvuru bulunamadı.');
            if($row['status']==='approved')return;
            if($row['status']!=='pending')throw new HttpError(409,'Başvuru artık beklemiyor.');
            if(!$this->db->one('SELECT request_id FROM registration_verifications WHERE request_id=? AND verified_at IS NOT NULL',[$id]))throw new HttpError(409,'E-posta doğrulaması gerekli.');
            $settings=$this->settings();
            $packages=Mode::packages(Config::read()??[]);
            if($packages&&!$settings['plan_active'])throw new HttpError(409,'Etkin deneme paketi gerekli.');
            if($this->db->one('SELECT id FROM users WHERE email=?',[$row['email']]))throw new HttpError(409,'Bu e-posta için kullanıcı zaten mevcut.');
            $this->db->execute('INSERT INTO tenants(name) VALUES(?)',[$row['company']]);
            $tenant=$this->db->id();
            $this->db->execute("INSERT INTO users(tenant_id,email,password_hash,role) VALUES(?,?,?,'owner')",[$tenant,$row['email'],$row['password_hash']]);
            $days=(int)$settings['trial_days'];
            if($packages)$this->db->execute("INSERT INTO subscriptions(tenant_id,plan_id,status,ends_at) VALUES(?,?,'trial',DATE_ADD(NOW(),INTERVAL ".$days." DAY))",[$tenant,$settings['plan_id']]);
            $this->db->execute("UPDATE registration_requests SET status='approved',tenant_id=?,password_hash='' WHERE id=?",[$tenant,$id]);
        });
    }

    public function reject(int $id): void
    {
        $this->db->execute("UPDATE registration_requests SET status='rejected',password_hash='' WHERE id=? AND status='pending'",[$id]);
    }

    public function rows(): array
    {
        return $this->db->all('SELECT r.id,r.company,r.email,r.status,r.created_at,v.verified_at FROM registration_requests r LEFT JOIN registration_verifications v ON v.request_id=r.id ORDER BY r.id DESC LIMIT 200');
    }
}
