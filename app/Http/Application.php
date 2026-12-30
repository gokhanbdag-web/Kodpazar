<?php
declare(strict_types=1);
namespace KodPazar\Http;
use KodPazar\Core\{Config,Database,Mode,Auth,Security,Installer,HttpError};
use KodPazar\Modules\Registry;
final class Application {
    public function run(bool $panel=false): void {
        header('X-Content-Type-Options: nosniff');header('X-Frame-Options: DENY');header('Referrer-Policy: same-origin');header("Content-Security-Policy: default-src 'self'; style-src 'self'; script-src 'self'; img-src 'self' data:; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");header('Cache-Control: no-store');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        if(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')header('Strict-Transport-Security: max-age=31536000');
        $maintenance=null;
        $user=null;
        $menu=[];
        try {
            if(!$panel&&($_GET['r']??null)==='schema-update'){SchemaUpdateController::handle();return;}
            (new \KodPazar\Core\AutomaticSchemaUpdate())->run();
            $maintenance=\KodPazar\Core\Maintenance::enter();
            $config=Config::read();$route=$_GET['r']??'dashboard';$method=$_SERVER['REQUEST_METHOD']??'GET';$post=$method==='POST';
            if(!is_string($route)||strlen($route)>200||preg_match('/[\x00-\x1f\x7f]/',$route))throw new HttpError(422,'Geçersiz rota.');
            if($config){
                $route=AdminLoginPath::route($config,$route,$_SERVER);
                if($route==='admin-login'&&in_array($method,['GET','HEAD'],true)&&parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH)!==AdminLoginPath::url($config)){
                    header('Location: '.AdminLoginPath::url($config),true,302);return;
                }
            }
            if($panel&&RouteUrl::isPublic($route))throw new HttpError(404,'Sayfa bulunamadı.');
            if(in_array($route,['webhook','billing-webhook','provider-media'],true)||str_starts_with($route,'api/')){
                if(!$config){http_response_code(503);header('Content-Type: application/json');echo '{"error":"Not installed"}';return;}
                (new ApiController(new Database($config),$config))->dispatch($route,$method);
                return;
            }
            if(!in_array($method,['GET','HEAD','POST'],true)){header('Allow: GET, HEAD, POST');throw new HttpError(405,'Yöntem desteklenmiyor.');}
            Security::start();
            if($post)Security::verifyCsrf();
            if(!$config){if($post){$secret=Config::directory().'/setup.key';if(!is_file($secret)||!is_string($_POST['setup_key']??null)||!hash_equals(trim((string)file_get_contents($secret)),$_POST['setup_key']))throw new HttpError(403,'Kurulum anahtarı geçersiz.');(new Installer())->install($_POST);unlink($secret);$installed=Config::read();if($installed&&Mode::saas($installed)){header('Location: '.AdminLoginPath::url($installed),true,303);exit;}View::redirect('login');}View::render('setup',['title'=>'Kurulum']);return;}
            $db=new Database($config);if((new \KodPazar\Core\Migrations($db,$config['mode']))->pending())throw new HttpError(503,'Veritabanı güncellemesi gerekli. Sunucu yöneticisi güvenli güncelleme işlemini başlatmalıdır.');$auth=new Auth($db);$user=$auth->user();
            if($route==='platform-health'&&(!Mode::saas($config)||!$user||$user['role']!=='platform_admin'))throw new HttpError(404,'Sayfa bulunamadı.');
            if($route==='saas-finance'){if(!Mode::packages($config))throw new HttpError(404,'Sayfa bulunamadı.');if(!$user||$user['role']!=='platform_admin')throw new HttpError(403,'Platform yönetici yetkisi gerekli.');}
            if($route==='personnel-activate'){if($user)throw new HttpError(404,'Sayfa bulunamadı.');StaffActivationController::handle($db,$post);return;}
            if($route==='password-reset'){if($user)throw new HttpError(404,'Sayfa bulunamadı.');PasswordResetController::handle($db,$post);return;}
            if($route==='site-media'){
                if(!Mode::saas($config)||$post||!is_string($_GET['kind']??null)||!is_string($_GET['id']??null))throw new HttpError(404,'Görsel bulunamadı.');
                $previewMedia=$user!==null&&$user['role']==='platform_admin'&&(new \KodPazar\Core\Mfa($db,$config['key']))->enabled((int)$user['id']);
                (new \KodPazar\Domain\PublicSiteMarketing($db,new \KodPazar\Domain\PublicSite($db,$config)))->send($_GET['kind'],$_GET['id'],$previewMedia);return;
            }
            if(in_array($route,['site-home','site-page','site-manage'],true)&&!Mode::saas($config))throw new HttpError(404,'Sayfa bulunamadı.');
            if($route==='site-manage'&&(!$user||$user['role']!=='platform_admin'))throw new HttpError(404,'Sayfa bulunamadı.');
            if(!$panel&&!$post&&$route==='dashboard'&&!isset($_GET['r'])){
                if(Mode::saas($config))$route='site-home';
                elseif($user)View::redirect('dashboard');
            }
            if(in_array($route,['site-home','site-page'],true)){
                PublicSiteController::show($db,$config,$route,$post,$user!==null);return;
            }
            if($route==='plans-public'){if(!Mode::packages($config)||$post)throw new HttpError(404,'Sayfa bulunamadı.');PublicSiteController::plans($db,$user!==null);return;}
            if(in_array($route,['purchase','purchase-status','purchase-activate'],true)){if(!Mode::packages($config)||$user)throw new HttpError(404,'Sayfa bulunamadı.');PurchaseController::handle($db,$route,$post);return;}
            if($route==='register'){if(!Mode::saas($config)||Mode::packages($config)||$user)throw new HttpError(404,'Sayfa bulunamadı.');RegistrationController::publicPage($db,$post);return;}
            if($user&&!$post&&in_array($route,['login','personnel-login'],true))View::redirect('dashboard');
            if(!$user){
                $role=['login'=>'owner','personnel-login'=>'staff','admin-login'=>'platform_admin'][$route]??'owner';
                if($post&&in_array($route,['login','personnel-login','admin-login'],true)){
                    foreach(['email','password','mfa_code'] as $field)if(!is_string($_POST[$field]??''))throw new HttpError(422,'Geçersiz giriş alanı.');
                    if($auth->login((string)($_POST['email']??''),(string)($_POST['password']??''),(string)($_POST['mfa_code']??''),$role))View::redirect('dashboard');
                    throw new HttpError(401,'Giriş bilgileri hatalı.');
                }
                $loginData=['title'=>['owner'=>'Müşteri girişi','staff'=>'Personel girişi','platform_admin'=>'Platform yönetici girişi'][$role],'loginRole'=>$role,'loginAction'=>$role==='platform_admin'?AdminLoginPath::url($config):View::url($role==='staff'?'personnel-login':'login'),'saasPublic'=>$role==='owner'&&Mode::packages($config),'registrationOpen'=>$role==='owner'&&Mode::saas($config)&&(new \KodPazar\Domain\Registration($db))->enabled()];
                if(Mode::saas($config)&&$role!=='platform_admin')PublicSiteController::render($db,'login',$loginData);else View::render('login',$loginData);return;
            }
            if($route==='logout'&&$post){Auth::logout($db);View::redirect('login');}
            $saas=Mode::saas($config);$packages=Mode::packages($config);$registry=new Registry($db,$config);
            if ($user['role'] === 'platform_admin' && !$saas) throw new HttpError(403,'Platform kapalı.');
            if($user['role']==='platform_admin'&&!(new \KodPazar\Core\Mfa($db,$config['key']))->enabled((int)$user['id'])){
                if($route!=='profile'){if($post)throw new HttpError(403,'Önce iki adımlı doğrulamayı etkinleştirin.');View::redirect('profile');}
                if($post&&!in_array($_POST['action']??'',['mfa-start','mfa-enable'],true))throw new HttpError(403,'Önce iki adımlı doğrulamayı etkinleştirin.');
            }
            if($route==='admin-login-settings'){AdminLoginSettings::handle($db,$config,$user,$post,$maintenance);return;}
            if($route==='package-mode'){
                if(!$saas||$user['role']!=='platform_admin')throw new HttpError(404,'Sayfa bulunamadı.');
                if($post){
                    if(!in_array($_POST['enabled']??null,['0','1'],true)||!in_array($_POST['expected']??null,['0','1'],true)||($_POST['confirmed']??'')!=='1')throw new HttpError(422,'Mod değişikliğini doğrulayın.');
                    // Upgrade the request's shared maintenance lock; no concurrent web or worker operation can observe a partial switch.
                    if(!flock($maintenance,LOCK_EX|LOCK_NB))throw new HttpError(409,'Başka işlemler sürüyor. Yeniden deneyin.');
                    $current=Config::read();
                    if(!$current||!Mode::saas($current)||Mode::packages($current)!==(($_POST['expected']??'')==='1'))throw new HttpError(409,'Ayar değişti; sayfayı yenileyin.');
                    $enabled=$_POST['enabled']==='1';
                    if(Mode::packages($current)!==$enabled){$db->transaction(function()use($db){\KodPazar\Domain\BillingGuard::lock($db);$db->execute("UPDATE purchase_intents SET state='cancelled' WHERE state='pending'");$db->execute("UPDATE subscription_payments SET status='cancelled' WHERE status='pending'");});$current['packages_enabled']=$enabled;Config::write($current);\KodPazar\Core\Audit::record($db,$user,'platform.package_mode',$enabled?'enabled':'disabled');}
                    View::redirect('package-mode');
                }
                View::render('package_mode',['title'=>'Paket yönetimi modu','packagesEnabled'=>$packages],Navigation::build($user,true,[],$packages),$user);return;
            }
            if ($route === 'profile') {
                $menu = Navigation::build($user,$saas,$user['tenant_id'] ? $registry->available((int)$user['tenant_id']) : [],$packages);
                $mfa=new \KodPazar\Core\Mfa($db,$config['key']);
                if($user['role']==='platform_admin'&&!$mfa->enabled((int)$user['id']))$menu=[];
                $profile=new \KodPazar\Core\UserProfile($db);
                $uid=(int)$user['id'];
                if(!$post&&($_GET['privacy_export']??'')==='1'){
                    PrivacyController::download('account-'.$uid,(new \KodPazar\Core\AccountPrivacy($db))->export($user));return;
                }
                $sessions=new \KodPazar\Core\SessionStore($db);
                if($post&&($_POST['action']??'')==='session-revoke'){
                    $sessions->revoke($uid,(int)($_POST['session_id']??0));
                    \KodPazar\Core\Audit::record($db,$user,'account.session_revoke');
                    View::redirect('profile');
                }
                if($post&&($_POST['action']??'')==='profile-save'){
                    $profile->save($uid,(string)($_POST['display_name']??''),(string)($_POST['phone']??''));
                    \KodPazar\Core\Audit::record($db,$user,'account.profile_update');
                    View::redirect('profile');
                }
                if($post&&($_POST['action']??'')==='mfa-start'){
                    if($mfa->enabled($uid))throw new HttpError(409,'Doğrulama zaten etkin.');
                    $_SESSION['mfa_setup']=['secret'=>\KodPazar\Core\Totp::generate(),'expires'=>time()+600,'attempts'=>0];
                    View::redirect('profile');
                }
                if($post&&($_POST['action']??'')==='mfa-enable'){
                    $setup=$_SESSION['mfa_setup']??null;
                    if(!$setup||$setup['expires']<time()||$setup['attempts']>=5){unset($_SESSION['mfa_setup']);throw new HttpError(403,'Kurulum süresi veya deneme sınırı doldu.');}
                    $_SESSION['mfa_setup']['attempts']++;
                    $codes=$mfa->enable($uid,(string)($_POST['current_password']??''),$setup['secret'],(string)($_POST['mfa_code']??''));
                    \KodPazar\Core\Audit::record($db,$user,'account.mfa_enable');
                    Auth::logout($db);
                    View::render('mfa_recovery',['title'=>'Kurtarma kodları','codes'=>$codes,'loginUrl'=>$user['role']==='platform_admin'?AdminLoginPath::url($config):View::url($user['role']==='staff'?'personnel-login':'login')]);
                    return;
                }
                if($post&&($_POST['action']??'')==='mfa-disable'){
                    if($user['role']==='platform_admin')throw new HttpError(403,'Platform yöneticisinde iki adımlı doğrulama zorunlu.');
                    // Persist the attempt outside the MFA transaction so failed checks cannot roll it back.
                    $bucket=hash('sha256','mfa-disable|'.$uid);
                    $db->execute('INSERT INTO login_attempts(bucket,attempts,expires_at) VALUES(?,1,DATE_ADD(NOW(),INTERVAL 15 MINUTE)) ON DUPLICATE KEY UPDATE attempts=IF(expires_at<NOW(),1,attempts+1),expires_at=IF(expires_at<NOW(),DATE_ADD(NOW(),INTERVAL 15 MINUTE),expires_at)',[$bucket]);
                    if((int)$db->one('SELECT attempts FROM login_attempts WHERE bucket=?',[$bucket])['attempts']>5)throw new HttpError(429,'Çok fazla doğrulama denemesi.');
                    $mfa->disable($uid,(string)($_POST['current_password']??''),(string)($_POST['mfa_code']??''));
                    $db->execute('DELETE FROM login_attempts WHERE bucket=?',[$bucket]);
                    \KodPazar\Core\Audit::record($db,$user,'account.mfa_disable');
                    Auth::logout($db);View::redirect('login');
                }
                if ($post) {
                    if (($_POST['new_password'] ?? '') !== ($_POST['confirmation'] ?? '')) {
                        throw new \InvalidArgumentException('Parolalar eşleşmiyor.');
                    }
                    (new \KodPazar\Core\Password($db))->change((int)$user['id'],(string)($_POST['current_password']??''),(string)($_POST['new_password']??''));
                    \KodPazar\Core\Audit::record($db,$user,'account.password_change');
                    Auth::logout($db);
                    View::redirect('login');
                }
                View::render('profile',['title'=>'Profilim','sessions'=>$sessions->rows($uid,(string)$_SESSION['session_token'],(string)$_SESSION['credential_stamp']),'profile'=>$profile->read($uid),'mfaEnabled'=>$mfa->enabled($uid),'mfaSetup'=>($_SESSION['mfa_setup']['expires']??0)>time()?$_SESSION['mfa_setup']['secret']:null],$menu,$user);
                return;
            }
            if($user['role']==='platform_admin') {
                if(!$saas)throw new HttpError(403,'Platform kapalı.');
                $menu=Navigation::build($user,true,[],$packages);
                if($route==='hub-admin'){HubAdminController::handle($db,$config,$user,$menu,$post);return;}
                $controller=new PlatformController($db,$config,$user,$menu);$controller->dispatch($route==='dashboard'?'platform':$route,$post);return;
            }
            if($route==='dashboard'&&!$post&&!\KodPazar\Core\Permissions::allows($user,'dashboard')) View::redirect('profile');
            $tenant=Auth::tenant($user);
            if($packages){
                $access=(new \KodPazar\Domain\SubscriptionLifecycle($db))->access($tenant);
                if($access==='blocked'&&$route==='dashboard'&&!$post)View::redirect($user['role']==='owner'?'subscription':'profile');
            }
            $menu=Navigation::build($user,$saas,$registry->available($tenant),$packages);
            if($packages&&$access==='blocked')foreach($menu as $group=>$links){$menu[$group]=array_intersect_key($links,array_flip(['profile','privacy','subscription','billing','support','announcements']));if(!$menu[$group])unset($menu[$group]);}
            if(isset($menu['Genel']['notifications']))$user['notification_unread']=(new \KodPazar\Domain\Notifications($db))->unreadCount($tenant,$user);
            (new TenantController($db,$config,$user,$menu,$registry))->dispatch($route,$post);
        }catch(HttpError $e){
            ErrorResponse::send($e->status,$e->getMessage(),$menu,$user);
        }catch(\InvalidArgumentException|\JsonException $e){
            ErrorResponse::send(422,$e instanceof \JsonException?'Geçersiz veri biçimi.':$e->getMessage(),$menu,$user);
        }catch(\Throwable $e){
            $reference=bin2hex(random_bytes(8));
            error_log('KodPazar ['.$reference.']: '.get_class($e));
            ErrorResponse::send(500,'Sistem işlemi tamamlayamadı. Hata kodunu sistem yöneticisine iletin.',$menu,$user,$reference);
        }
        finally{if(is_resource($maintenance))fclose($maintenance);}
    }
}
