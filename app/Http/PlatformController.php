<?php
declare(strict_types=1);
namespace KodPazar\Http;
use KodPazar\Core\{Database,Auth,Audit,HttpError,Mode};use KodPazar\Domain\Catalog;
final class PlatformController {
    private Database $db;private array $config,$user,$menu;
    public function __construct(Database $db,array $config,array $user,array $menu){$this->db=$db;$this->config=$config;$this->user=$user;$this->menu=$menu;}
    public function dispatch(string $route,bool $post): void {
        Auth::requireRole($this->user,['platform_admin']);if(!Mode::saas($this->config))throw new HttpError(404,'Bulunamadı.');
        if(in_array($route,['plans','subscriptions','billing'],true)&&!Mode::packages($this->config))throw new HttpError(404,'Sayfa bulunamadı.');
        if($route==='global-catalog'){GlobalCatalogController::handle($this->db,$this->user,$this->menu,$post);return;}
        if($route==='global-catalog-requests'){GlobalCatalogRequestController::handle($this->db,$this->user,$this->menu,$post,true);return;}
        if($route==='platform-health'){if($post)throw new HttpError(405,'İşlem desteklenmiyor.');View::render('platform_health',['title'=>'Platform sistem durumu','health'=>(new \KodPazar\Core\SystemHealth($this->db,$this->config))->runtime()],$this->menu,$this->user);return;}
        if($route==='site-manage'){PublicSiteController::manage($this->db,$this->config,$this->user,$this->menu,$post);return;}
        if($route==='platform'){PlatformDashboardController::handle($this->db,$this->config,$this->user,$this->menu,$post);return;}
        if($route==='saas-finance'){SaasFinanceController::handle($this->db,$this->config,$this->user,$this->menu,$post);return;}
        if(in_array($route,['billing','support','announcements'],true)){SaasController::handle($this->db,$this->config,$this->user,$this->menu,$route,$post);return;}
        if($route==='purchases'){if(!Mode::packages($this->config)||$post)throw new HttpError(404,'Sayfa bulunamadı.');View::render('purchases',['title'=>'Paket satın almaları','rows'=>(new \KodPazar\Domain\PurchaseIntents($this->db))->rows(),'reviews'=>$this->db->all('SELECT intent_id,payment_id,reference,amount,reason,received_at FROM billing_review_events ORDER BY received_at DESC LIMIT 200')],$this->menu,$this->user);return;}
        if($route==='registrations'){if(Mode::packages($this->config))throw new HttpError(404,'Sayfa bulunamadı.');RegistrationController::platformPage($this->db,$this->user,$this->menu,$post);return;}
        if(in_array($route,['packages','package-upload'],true)){PackageController::handle($this->db,$this->config,$this->user,$this->menu,$post,$route);return;}
        if($post){$this->mutate($route);Audit::record($this->db,$this->user,'platform.'.$route);$_SESSION['flash']='Kaydedildi.';View::redirect($route);}
        switch($route){
            case 'firms':$data=['title'=>'Firmalar','packagesEnabled'=>Mode::packages($this->config),'rows'=>$this->db->all('SELECT t.id,t.name,t.active,COALESCE(l.maximum,50) staff_maximum FROM tenants t LEFT JOIN tenant_staff_limits l ON l.tenant_id=t.id ORDER BY t.id DESC')];$view='firms';break;
            case 'plans':$data=['title'=>'Abonelik paketleri','rows'=>$this->db->all('SELECT p.*,y.annual_price FROM plans p LEFT JOIN plan_yearly_prices y ON y.plan_id=p.id ORDER BY p.id'),'modules'=>$this->db->all('SELECT id,name FROM modules WHERE installed=1'),'grants'=>$this->db->all('SELECT * FROM plan_modules'),'limits'=>$this->db->all('SELECT * FROM plan_resource_limits')];$view='plans';break;
            case 'subscriptions':(new \KodPazar\Domain\SubscriptionLifecycle($this->db))->tick();$data=['title'=>'Abonelikler','rows'=>$this->db->all('SELECT s.*,t.name,p.name plan,COALESCE(x.grace_days,7) grace_days,COALESCE(x.cancel_at_end,0) cancel_at_end,x.next_plan_id FROM subscriptions s JOIN tenants t ON t.id=s.tenant_id JOIN plans p ON p.id=s.plan_id LEFT JOIN subscription_policies x ON x.tenant_id=s.tenant_id')];$view='subscriptions';break;
            case 'audit':$data=['title'=>'Platform işlem kayıtları','rows'=>$this->db->all('SELECT created_at,action,detail FROM audit_log WHERE tenant_id IS NULL ORDER BY id DESC LIMIT 200')];$view='audit';break;
            default:throw new HttpError(404,'Sayfa bulunamadı.');
        }
        View::render($view,$data,$this->menu,$this->user);
    }
    private function mutate(string $route): void {
        $p=$_POST;
        if($route==='firms'){
            if(($p['action']??'')==='staff-limit'){(new \KodPazar\Core\PersonnelLimits($this->db))->save($this->user,(int)$p['id'],(string)$p['maximum']);return;}
            if(($p['action']??'')==='toggle'){$this->db->execute('UPDATE tenants SET active=1-active WHERE id=?',[(int)$p['id']]);return;}
            if(Mode::packages($this->config))throw new HttpError(403,'Ücretli firma yalnız doğrulanmış paket satın alma sonrası açılabilir.');
            $email=filter_var($p['email']??'',FILTER_VALIDATE_EMAIL);$password=(string)($p['password']??'');$name=trim((string)($p['name']??''));if(!$email||strlen($password)<12||strlen($password)>72||$name==='')throw new \InvalidArgumentException('Firma, e-posta ve 12–72 bayt parola gerekli.');
            $this->db->transaction(function()use($name,$email,$password){\KodPazar\Domain\BillingGuard::lock($this->db);if($this->db->one("SELECT id FROM purchase_intents WHERE email=? AND state='paid'",[$email]))throw new HttpError(409,'Bu e-posta için açık işlem var; destek gerekli.');$this->db->execute('INSERT INTO tenants(name) VALUES(?)',[$name]);$id=$this->db->id();(new \KodPazar\Core\AccountCredentials($this->db))->createOwner($id,$email,$password);});return;
        }
        if($route==='plans'){
            if(($p['action']??'')==='annual-price'){(new \KodPazar\Domain\PlanTerms($this->db))->save((int)$p['plan_id'],(string)($p['annual_price']??''));return;}
            if(($p['action']??'')==='limits'){(new \KodPazar\Core\PlanLimits($this->db))->save((int)$p['plan_id'],$p['limits']??[]);return;}
            if(($p['action']??'')==='grant'){$id=(int)$p['plan_id'];$m=(string)$p['module_id'];$this->db->transaction(function()use($p,$id,$m){if(($p['enabled']??'')==='1'){$this->db->execute('INSERT IGNORE INTO plan_modules(plan_id,module_id) SELECT ?,id FROM modules WHERE id=? AND installed=1',[$id,$m]);foreach($this->db->all('SELECT tenant_id FROM subscriptions WHERE plan_id=?',[$id]) as $s)(new \KodPazar\Domain\SyncQueue($this->db))->resyncModule((int)$s['tenant_id'],$m);}else $this->db->execute('DELETE FROM plan_modules WHERE plan_id=? AND module_id=?',[$id,$m]);});return;}
            $name=trim((string)$p['name']);if($name==='')throw new \InvalidArgumentException('Paket adı zorunlu.');$limits=[];foreach(['product_limit','connection_limit'] as $k){$v=trim((string)($p[$k]??''));if($v!==''&&!ctype_digit($v))throw new \InvalidArgumentException('Geçersiz limit.');$limits[]=$v===''?null:(int)$v;}$this->db->execute('INSERT INTO plans(name,monthly_price,product_limit,connection_limit) VALUES(?,?,?,?)',[$name,Catalog::money($p['monthly_price']),...$limits]);return;
        }
        if($route==='subscriptions'){
            (new \KodPazar\Domain\SubscriptionLifecycle($this->db))->platformPolicy((int)($p['tenant_id']??0),\KodPazar\Http\ApiInput::integer($p['grace_days']??null,'grace_days',0,30),(string)($p['action']??''));
            return;
        }
        throw new HttpError(405,'İşlem desteklenmiyor.');
    }
}
