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
        if(in_array($route,['billing','support','announcements'],true)){SaasController::handle($this->db,$this->config,$this->user,$this->menu,$route,$post);return;}
        if($route==='purchases'){if(!Mode::packages($this->config)||$post)throw new HttpError(404,'Sayfa bulunamadı.');View::render('purchases',['title'=>'Paket satın almaları','rows'=>(new \KodPazar\Domain\PurchaseIntents($this->db))->rows()],$this->menu,$this->user);return;}
        if($route==='registrations'){if(Mode::packages($this->config))throw new HttpError(404,'Sayfa bulunamadı.');RegistrationController::platformPage($this->db,$this->user,$this->menu,$post);return;}
        if(in_array($route,['packages','package-upload'],true)){PackageController::handle($this->db,$this->config,$this->user,$this->menu,$post,$route);return;}
        if($post){$this->mutate($route);Audit::record($this->db,$this->user,'platform.'.$route);$_SESSION['flash']='Kaydedildi.';View::redirect($route);}
        switch($route){
            case 'platform':
                if(!Mode::packages($this->config)){$data=['title'=>'Platform genel bakış','overview'=>$this->db->one('SELECT COUNT(*) firms,COALESCE(SUM(active=1),0) active_firms FROM tenants'),'installedModules'=>$this->db->one('SELECT COUNT(*) n FROM modules WHERE installed=1')['n']];$view='platform_free';break;}
                $metrics=new \KodPazar\Domain\SaasMetrics($this->db,$this->config);
                $data=['title'=>'Platform genel bakış','overview'=>$metrics->overview(),
                    'collections'=>$metrics->collections(),'firms'=>$metrics->firms(max(0,(int)($_GET['after']??0))),
                    'installedModules'=>$this->db->one('SELECT COUNT(*) n FROM modules WHERE installed=1')['n']];
                $view='platform';break;
            case 'firms':$data=['title'=>'Firmalar','packagesEnabled'=>Mode::packages($this->config),'rows'=>$this->db->all('SELECT t.id,t.name,t.active,COALESCE(l.maximum,50) staff_maximum FROM tenants t LEFT JOIN tenant_staff_limits l ON l.tenant_id=t.id ORDER BY t.id DESC')];$view='firms';break;
            case 'plans':$data=['title'=>'Abonelik paketleri','rows'=>$this->db->all('SELECT p.*,y.annual_price FROM plans p LEFT JOIN plan_yearly_prices y ON y.plan_id=p.id ORDER BY p.id'),'modules'=>$this->db->all('SELECT id,name FROM modules WHERE installed=1'),'grants'=>$this->db->all('SELECT * FROM plan_modules'),'limits'=>$this->db->all('SELECT * FROM plan_resource_limits')];$view='plans';break;
            case 'subscriptions':$data=['title'=>'Abonelikler','rows'=>$this->db->all('SELECT s.*,t.name,p.name plan FROM subscriptions s JOIN tenants t ON t.id=s.tenant_id JOIN plans p ON p.id=s.plan_id'),'tenants'=>$this->db->all('SELECT id,name FROM tenants'),'plans'=>$this->db->all('SELECT id,name FROM plans WHERE active=1')];$view='subscriptions';break;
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
            $this->db->transaction(function()use($name,$email,$password){$this->db->execute('INSERT INTO tenants(name) VALUES(?)',[$name]);$id=$this->db->id();(new \KodPazar\Core\AccountCredentials($this->db))->createOwner($id,$email,$password);});return;
        }
        if($route==='plans'){
            if(($p['action']??'')==='annual-price'){(new \KodPazar\Domain\PlanTerms($this->db))->save((int)$p['plan_id'],(string)($p['annual_price']??''));return;}
            if(($p['action']??'')==='limits'){(new \KodPazar\Core\PlanLimits($this->db))->save((int)$p['plan_id'],$p['limits']??[]);return;}
            if(($p['action']??'')==='grant'){$id=(int)$p['plan_id'];$m=(string)$p['module_id'];$this->db->transaction(function()use($p,$id,$m){if(($p['enabled']??'')==='1'){$this->db->execute('INSERT IGNORE INTO plan_modules(plan_id,module_id) SELECT ?,id FROM modules WHERE id=? AND installed=1',[$id,$m]);foreach($this->db->all('SELECT tenant_id FROM subscriptions WHERE plan_id=?',[$id]) as $s)(new \KodPazar\Domain\SyncQueue($this->db))->resyncModule((int)$s['tenant_id'],$m);}else $this->db->execute('DELETE FROM plan_modules WHERE plan_id=? AND module_id=?',[$id,$m]);});return;}
            $name=trim((string)$p['name']);if($name==='')throw new \InvalidArgumentException('Paket adı zorunlu.');$limits=[];foreach(['product_limit','connection_limit'] as $k){$v=trim((string)($p[$k]??''));if($v!==''&&!ctype_digit($v))throw new \InvalidArgumentException('Geçersiz limit.');$limits[]=$v===''?null:(int)$v;}$this->db->execute('INSERT INTO plans(name,monthly_price,product_limit,connection_limit) VALUES(?,?,?,?)',[$name,Catalog::money($p['monthly_price']),...$limits]);return;
        }
        if($route==='subscriptions'){$status=(string)$p['status'];if(!in_array($status,['active','trial','suspended','cancelled'],true))throw new \InvalidArgumentException('Geçersiz abonelik durumu.');$end=trim((string)($p['ends_at']??''));if($end!==''&&!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$end))throw new \InvalidArgumentException('Geçersiz tarih.');$this->db->transaction(function()use($p,$status,$end){$this->db->execute('INSERT INTO subscriptions(tenant_id,plan_id,status,ends_at) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE plan_id=VALUES(plan_id),status=VALUES(status),ends_at=VALUES(ends_at)',[(int)$p['tenant_id'],(int)$p['plan_id'],$status,$end===''?null:$end.' 23:59:59']);(new \KodPazar\Domain\SyncQueue($this->db))->resyncTenant((int)$p['tenant_id']);});return;}
        throw new HttpError(405,'İşlem desteklenmiyor.');
    }
}
