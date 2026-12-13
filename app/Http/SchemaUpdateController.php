<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\{Config,HttpError,SchemaUpdate,Security};

/** Separate, explicitly provisioned server-operator credential, never a tenant or platform account. */
final class SchemaUpdateController
{
    public static function enabled(): bool
    {
        return !empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'
            &&preg_match('/^[a-f0-9]{64}$/D',(string)getenv('KODPAZAR_SCHEMA_UPDATE_TOKEN_HASH'))===1;
    }

    public static function authorized($token,string $hash): bool
    {
        return is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token)===1
            &&preg_match('/^[a-f0-9]{64}$/D',$hash)===1&&hash_equals($hash,hash('sha256',$token));
    }

    public static function handle(): void
    {
        if(!self::enabled()||!Config::read())throw new HttpError(404,'Sayfa bulunamadı.');
        $method=$_SERVER['REQUEST_METHOD']??'GET';
        if(!in_array($method,['GET','HEAD','POST'],true)){header('Allow: GET, HEAD, POST');throw new HttpError(405,'Yöntem desteklenmiyor.');}
        header('Referrer-Policy: no-referrer');
        if($method==='HEAD')return;
        // The recovery form must not share an account session or its CSRF namespace.
        $directory=Config::directory().'/schema-operator-sessions';
        if(is_link($directory)||(!is_dir($directory)&&!@mkdir($directory,0700)&&!is_dir($directory)))throw new \RuntimeException('Operator session storage unavailable.');
        // Do not inherit a hosting-wide account session backend or cache policy.
        if(ini_get('session.save_handler')!=='files'&&ini_set('session.save_handler','files')===false)throw new HttpError(503,'Operatör oturumu kullanılamıyor.');
        if(session_save_path($directory)===false||session_save_path()!==$directory)throw new HttpError(503,'Operatör oturumu kullanılamıyor.');
        Security::start('kodpazar_schema_operator');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        if(session_status()!==PHP_SESSION_ACTIVE)throw new HttpError(503,'Operatör oturumu kullanılamıyor.');
        $result=null;
        if($method==='POST'){
            Security::verifyCsrf();
            if(!self::authorized($_POST['operator_token']??null,(string)getenv('KODPAZAR_SCHEMA_UPDATE_TOKEN_HASH')))throw new HttpError(403,'Güncelleme yetkisi geçersiz.');
            // Release the session before the long-running operation. No credential is persisted.
            session_write_close();
            $result=(new SchemaUpdate())->run((string)getenv('KODPAZAR_BACKUP_KEY'));
        }
        View::render('schema_update',['title'=>'Veritabanı güncellemesi','result'=>$result]);
    }
}
