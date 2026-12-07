<?php
declare(strict_types=1);
namespace KodPazar\Http;
use KodPazar\Core\{Config,Database,Mode,Auth,Security,Installer,HttpError};
use KodPazar\Modules\Registry;
final class Application {
    public function run(): void {
        header('X-Content-Type-Options: nosniff');header('X-Frame-Options: DENY');header('Referrer-Policy: same-origin');header("Content-Security-Policy: default-src 'self'; style-src 'self'; script-src 'self'; img-src 'self' data:; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");header('Cache-Control: no-store');
        Security::start();
        try {
            $config=Config::read();$route=(string)($_GET['r']??'dashboard');$method=$_SERVER['REQUEST_METHOD']??'GET';$post=$method==='POST';
            if(in_array($route,['webhook','billing-webhook'],true)||str_starts_with($route,'api/')){
                if(!$config){http_response_code(503);header('Content-Type: application/json');echo '{"error":"Not installed"}';return;}
                session_write_close();
                (new ApiController(new Database($config),$config))->dispatch($route,$method);
                return;
            }
            if($post)Security::verifyCsrf();
            if(!$config){if($post){$secret=Config::directory().'/setup.key';if(!is_file($secret)||!hash_equals(trim((string)file_get_contents($secret)),(string)($_POST['setup_key']??'')))throw new HttpError(403,'Kurulum anahtarı geçersiz.');(new Installer())->install($_POST);unlink($secret);View::redirect('login');}View::render('setup',['title'=>'Kurulum']);return;}
            $db=new Database($config);if((new \KodPazar\Core\Migrations($db,$config['mode']))->pending())throw new HttpError(503,'Veritabanı güncellemesi gerekli. Yönetici migrate komutunu çalıştırmalıdır.');$auth=new Auth($db);$user=$auth->user();
            if($route==='password-reset'){if($user)throw new HttpError(404,'Sayfa bulunamadı.');PasswordResetController::handle($db,$post);return;}
            if($route==='plans-public'){if(!Mode::saas($config)||$user||$post)throw new HttpError(404,'Sayfa bulunamadı.');View::render('public_plans',['title'=>'KodPazar işletme platformu','publicPage'=>true,'plans'=>$db->all('SELECT name,monthly_price,product_limit,connection_limit FROM plans WHERE active=1 ORDER BY monthly_price,id'),'registrationOpen'=>(new \KodPazar\Domain\Registration($db))->enabled()&&\KodPazar\Core\AccountMail::enabled()]);return;}
            if($route==='register'){if(!Mode::saas($config)||$user)throw new HttpError(404,'Sayfa bulunamadı.');RegistrationController::publicPage($db,$post);return;}
            if(!$user){if($post&&$route==='login'){if($auth->login((string)($_POST['email']??''),(string)($_POST['password']??'')))View::redirect('dashboard');throw new HttpError(401,'Giriş bilgileri hatalı.');}View::render('login',['title'=>'Giriş','saasPublic'=>Mode::saas($config),'registrationOpen'=>Mode::saas($config)&&(new \KodPazar\Domain\Registration($db))->enabled()]);return;}
            if($route==='logout'&&$post){Auth::logout();View::redirect('login');}
            $saas=Mode::saas($config);$registry=new Registry($db,$config);
            if ($user['role'] === 'platform_admin' && !$saas) throw new HttpError(403,'Platform kapalı.');
            if ($route === 'profile') {
                $menu = Navigation::build($user,$saas,$user['tenant_id'] ? $registry->available((int)$user['tenant_id']) : []);
                if ($post) {
                    if (($_POST['new_password'] ?? '') !== ($_POST['confirmation'] ?? '')) {
                        throw new \InvalidArgumentException('Parolalar eşleşmiyor.');
                    }
                    (new \KodPazar\Core\Password($db))->change((int)$user['id'],(string)($_POST['current_password']??''),(string)($_POST['new_password']??''));
                    \KodPazar\Core\Audit::record($db,$user,'account.password_change');
                    Auth::logout();
                    View::redirect('login');
                }
                View::render('profile',['title'=>'Profilim'],$menu,$user);
                return;
            }
            if($user['role']==='platform_admin') {
                if(!$saas)throw new HttpError(403,'Platform kapalı.');
                $controller=new PlatformController($db,$config,$user,Navigation::build($user,true));$controller->dispatch($route==='dashboard'?'platform':$route,$post);return;
            }
            if($route==='dashboard'&&!$post&&!\KodPazar\Core\Permissions::allows($user,'dashboard')) View::redirect('profile');
            $tenant=Auth::tenant($user);$menu=Navigation::build($user,$saas,$registry->available($tenant));
            (new TenantController($db,$config,$user,$menu,$registry))->dispatch($route,$post);
        }catch(HttpError $e){http_response_code($e->status);View::render('error',['title'=>'İşlem tamamlanamadı','message'=>$e->getMessage()]);}
        catch(\InvalidArgumentException|\JsonException $e){http_response_code(422);View::render('error',['title'=>'Bilgileri kontrol edin','message'=>$e->getMessage()]);}
        catch(\Throwable $e){error_log('KodPazar: '.get_class($e));http_response_code(500);View::render('error',['title'=>'İşlem tamamlanamadı','message'=>'Sistem işlemi tamamlayamadı. Kurulum gereksinimlerini ve sunucu kayıtlarını kontrol edin.']);}
    }
}
