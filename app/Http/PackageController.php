<?php
declare(strict_types=1);
namespace KodPazar\Http;
use KodPazar\Core\{Database,Audit,Mode,Auth,HttpError,Config};use KodPazar\Modules\{PackageManager,Registry};
final class PackageController {
    public static function handle(Database $db,array $config,array $user,array $menu,bool $post,string $route='packages'): void {
        Auth::requireRole($user,Mode::saas($config)?['platform_admin']:['owner']);$manager=new PackageManager($db);
        if($post){$lock=fopen(Config::directory().'/worker.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new HttpError(409,'Entegrasyon işlemleri çalışıyor; tamamlandıktan sonra tekrar deneyin.');try{$action=(string)($_POST['action']??'');if(($route==='package-upload')!==($action==='install'))throw new HttpError(405,'İşlem bu sayfada desteklenmiyor.');if($action==='install'){$f=$_FILES['package']??[];if(($f['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name']))throw new HttpError(422,'Geçerli ZIP dosyası seçin.');$m=$manager->install($f['tmp_name'],(string)$_POST['signature']);Audit::record($db,$user,'module.install',$m['id']);}
            else{$id=(string)$_POST['module_id'];$manager->change($id,$action,isset($_POST['version'])?(string)$_POST['version']:null);if($action==='activate'){
                if(!Mode::saas($config))(new Registry($db,$config))->toggle(Auth::tenant($user),$id,true);
                else foreach($db->all('SELECT tm.tenant_id FROM tenant_modules tm JOIN tenants t ON t.id=tm.tenant_id AND t.active=1 WHERE tm.module_id=? AND tm.active=1',[$id]) as $row){
                    $db->transaction(fn()=>(new \KodPazar\Domain\SyncQueue($db))->resyncModule((int)$row['tenant_id'],$id));
                }
            }Audit::record($db,$user,'module.'.$action,$id);}
            $_SESSION['flash']='Modül işlemi kaydedildi.';}finally{flock($lock,LOCK_UN);fclose($lock);}View::redirect('packages');}
        $modules=$db->all('SELECT * FROM modules WHERE installed=1 ORDER BY name');
        foreach($modules as &$module)$module['versions']=$manager->versions($module['id']);
        unset($module);
        View::render($route==='package-upload'?'package_upload':'packages',['title'=>$route==='package-upload'?'Modül yükle':'Modül yönetimi','modules'=>$modules],$menu,$user);
    }
}
