<?php
declare(strict_types=1);
namespace KodPazar\Core;
final class Auth {
    private Database $db;
    public function __construct(Database $db) {$this->db=$db;}
    public function user(): ?array {
        $id=(int)($_SESSION['uid']??0); if(!$id) return null;
        $user=$this->db->one('SELECT u.id,u.tenant_id,u.email,u.role FROM account_identities u LEFT JOIN tenants t ON t.id=u.tenant_id WHERE u.id=? AND u.active=1 AND ((u.role=\'platform_admin\' AND u.tenant_id IS NULL) OR (u.role IN (\'owner\',\'staff\') AND t.active=1))',[$id]);
        if(!$user||($_SESSION['account_role']??null)!==$user['role']||!hash_equals(hash('sha256',(new AccountCredentials($this->db))->hash($id)),(string)($_SESSION['credential_stamp']??''))){unset($_SESSION['uid'],$_SESSION['credential_stamp'],$_SESSION['session_token']);return null;}
        if(!(new SessionStore($this->db))->active($id,(string)($_SESSION['session_token']??''),(string)$_SESSION['credential_stamp'])){
            unset($_SESSION['uid'],$_SESSION['credential_stamp'],$_SESSION['session_token']);
            return null;
        }
        unset($user['password_hash']);
        if($user['role']==='staff'){
            $grants=(new Roles($this->db))->grants((int)$user['tenant_id'],(int)$user['id']);
            if($grants!==null)$user['permissions']=$grants;
            $config=Config::read();
            if($config){
                $registry=new \KodPazar\Modules\Registry($this->db,$config);
                $user['module_pages']=(new StaffModulePages($this->db,$registry))->grants((int)$user['tenant_id'],(int)$user['id']);
                $user['module_page_restrictions']=(new ModulePageScope($this->db,$registry))->pageRestrictions((int)$user['tenant_id'],(int)$user['id']);
                $user=(new StaffResourceScope($this->db,$registry))->apply($user);
            }
        }
        return $user;
    }
    public function login(string $email,string $password,string $code='',string $role='owner'): bool {
        if(!in_array($role,['owner','staff','platform_admin'],true))return false;
        $bucket=hash('sha256',$role.'|'.strtolower($email).'|'.($_SERVER['REMOTE_ADDR']??''));
        $this->db->execute('INSERT INTO login_attempts(bucket,attempts,expires_at) VALUES(?,1,DATE_ADD(NOW(),INTERVAL 15 MINUTE)) ON DUPLICATE KEY UPDATE attempts=IF(expires_at<NOW(),1,attempts+1),expires_at=IF(expires_at<NOW(),DATE_ADD(NOW(),INTERVAL 15 MINUTE),expires_at)',[$bucket]);
        $ipBucket=hash('sha256','ip|'.($_SERVER['REMOTE_ADDR']??''));
        $this->db->execute('INSERT INTO login_attempts(bucket,attempts,expires_at) VALUES(?,1,DATE_ADD(NOW(),INTERVAL 15 MINUTE)) ON DUPLICATE KEY UPDATE attempts=IF(expires_at<NOW(),1,attempts+1),expires_at=IF(expires_at<NOW(),DATE_ADD(NOW(),INTERVAL 15 MINUTE),expires_at)',[$ipBucket]);
        $ipLimit=$this->db->one('SELECT attempts FROM login_attempts WHERE bucket=?',[$ipBucket]);
        if ((int)$ipLimit['attempts'] > 100) throw new HttpError(429,'Çok fazla giriş denemesi.');
        $limit=$this->db->one('SELECT attempts FROM login_attempts WHERE bucket=?',[$bucket]); if((int)$limit['attempts']>10) throw new HttpError(429,'Çok fazla giriş denemesi.');
        $authenticated=$this->db->transaction(function()use($email,$password,$code,$role){
        $user=$this->db->one('SELECT u.id,u.tenant_id,u.email,u.role FROM account_identities u LEFT JOIN tenants t ON t.id=u.tenant_id WHERE u.email=? AND u.role=? AND u.active=1 AND ((u.role=\'platform_admin\' AND u.tenant_id IS NULL) OR (u.role IN (\'owner\',\'staff\') AND t.active=1)) FOR UPDATE',[$email,$role]);
        if(!$user)return false;
        $hash=(new AccountCredentials($this->db))->hash((int)$user['id']);
        if(!password_verify($password,$hash))return false;
        $config=Config::read();
        if(!$config||!(new Mfa($this->db,$config['key']))->verify((int)$user['id'],$code))return false;
        $stamp=hash('sha256',$hash);
        $token=(new SessionStore($this->db))->issue((int)$user['id'],$stamp,(string)($_SERVER['HTTP_USER_AGENT']??''));
        return ['uid'=>(int)$user['id'],'account_role'=>$role,'credential_stamp'=>$stamp,'session_token'=>$token];
        });
        if($authenticated===false)return false;
        $this->db->execute('DELETE FROM login_attempts WHERE bucket=?',[$bucket]);
        session_regenerate_id(true);$_SESSION=$authenticated;return true;
    }
    public static function requireRole(array $user,array $roles): void { if(!in_array($user['role'],$roles,true)) throw new HttpError(403,'Bu işlem için yetkiniz yok.'); }
    public static function tenant(array $user): int { if(empty($user['tenant_id'])) throw new HttpError(403,'Firma oturumu gerekli.'); return (int)$user['tenant_id']; }
    public static function logout(?Database $db=null): void {
        if($db&&isset($_SESSION['uid'],$_SESSION['session_token']))(new SessionStore($db))->revokeToken((int)$_SESSION['uid'],(string)$_SESSION['session_token']);
        $_SESSION=[]; session_destroy();
    }
}
