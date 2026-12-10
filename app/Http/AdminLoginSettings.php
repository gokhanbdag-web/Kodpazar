<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\{Auth,Audit,Config,Database,HttpError,Mfa,Mode};

final class AdminLoginSettings
{
    public static function handle(Database $db,array $config,array $user,bool $post,$lock): void
    {
        if(!Mode::saas($config)||$user['role']!=='platform_admin')throw new HttpError(404,'Sayfa bulunamadı.');
        $mfa=new Mfa($db,$config['key']);
        if(!$mfa->enabled((int)$user['id']))throw new HttpError(403,'İki adımlı doğrulama gerekli.');
        if($post){
            $path=AdminLoginPath::validate((string)($_POST['path']??''));
            if(!flock($lock,LOCK_EX|LOCK_NB))throw new HttpError(409,'Başka işlemler sürüyor. Yeniden deneyin.');
            $current=Config::read();
            if(!$current||!Mode::saas($current)||AdminLoginPath::path($current)!==($_POST['expected']??null))throw new HttpError(409,'Ayar değişti; sayfayı yenileyin.');
            $bucket=hash('sha256','admin-login-change|'.$user['id']);
            $db->execute('INSERT INTO login_attempts(bucket,attempts,expires_at) VALUES(?,1,DATE_ADD(NOW(),INTERVAL 15 MINUTE)) ON DUPLICATE KEY UPDATE attempts=IF(expires_at<NOW(),1,attempts+1),expires_at=IF(expires_at<NOW(),DATE_ADD(NOW(),INTERVAL 15 MINUTE),expires_at)',[$bucket]);
            if((int)$db->one('SELECT attempts FROM login_attempts WHERE bucket=?',[$bucket])['attempts']>5)throw new HttpError(429,'Çok fazla doğrulama denemesi.');
            $row=$db->one("SELECT id FROM account_identities WHERE id=? AND role='platform_admin' AND active=1",[$user['id']]);
            if(!$row||!password_verify((string)($_POST['password']??''),(new \KodPazar\Core\AccountCredentials($db))->hash((int)$user['id']))||!$mfa->verify((int)$user['id'],(string)($_POST['mfa_code']??'')))throw new HttpError(403,'Yönetici doğrulaması başarısız.');
            $current['admin_login_path']=$path;Config::write($current);
            Audit::record($db,$user,'platform.admin_login_path_changed');
            $db->execute('DELETE FROM login_attempts WHERE bucket=?',[$bucket]);
            View::redirect('admin-login-settings');
        }
        View::render('admin_login_settings',['title'=>'Yönetici giriş güvenliği','path'=>AdminLoginPath::path($config),'loginUrl'=>AdminLoginPath::url($config)],Navigation::build($user,true,[],Mode::packages($config)),$user);
    }
}
