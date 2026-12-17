<?php
declare(strict_types=1);
namespace KodPazar\Http;
use KodPazar\Core\{Database,Auth,Audit,Mode,HttpError};use KodPazar\Modules\Registry;use KodPazar\Domain\{Catalog,Inventory,Orders,Publishing,Fulfillment,Reservations,Mappings};
final class TenantController extends TenantContext
{
    public function dispatch(string $route,bool $post): void {
        $t=$this->tenant;$db=$this->db;
        if($route==='global-catalog'){
            if(Mode::saas($this->config))throw new HttpError(403,'Merkezi katalog platforma aittir.');
            Auth::requireRole($this->user,['owner']);
            GlobalCatalogController::handle($db,$this->user,$this->menu,$post,true);return;
        }
        if($route==='privacy'){(new PrivacyController($db,$this->config,$this->user,$this->menu,$this->registry))->dispatch($post);return;}
        if(in_array($route,['subscription','billing'],true)&&!Mode::packages($this->config))throw new HttpError(404,'Sayfa bulunamadı.');
        if(Mode::packages($this->config)){
            $access=(new \KodPazar\Domain\SubscriptionLifecycle($db))->access($t);
            $recovery=in_array($route,['billing','subscription','support','announcements'],true);
            if(!$recovery&&($access==='blocked'||($access==='grace'&&$post)))throw new HttpError(403,'Abonelik süresi doldu. Yenileme gerekli.');
        }
        if(!\KodPazar\Core\StaffResourceScope::route($this->user,$route,$post&&!($route==='dashboard'&&in_array($_POST['action']??'',['dashboard-layout','dashboard-reset'],true))))throw new HttpError(403,'Kaynak kapsamı dışında.');
        if(in_array($route,['billing','support','announcements'],true)){SaasController::handle($db,$this->config,$this->user,$this->menu,$route,$post);return;}
        \KodPazar\Core\Permissions::enforce($this->user,$route,$post&&!($route==='dashboard'&&in_array($_POST['action']??'',['dashboard-layout','dashboard-reset'],true))&&$route!=='notifications');
        if($post&&Mode::packages($this->config)&&!$db->one("SELECT s.tenant_id FROM subscriptions s JOIN plans p ON p.id=s.plan_id AND p.active=1 WHERE s.tenant_id=? AND s.status IN ('active','trial') AND (s.ends_at IS NULL OR s.ends_at>NOW())",[$t]))throw new HttpError(403,'Aktif abonelik gerekli.');
        if($route==='hub-admin'){
            if(Mode::saas($this->config))throw new HttpError(403,'Hub uygulama yönetimi platforma aittir.');
            HubAdminController::handle($db,$this->config,$this->user,$this->menu,$post);return;
        }
        if($route==='hub-management'){HubManagementController::handle($db,$this->config,$this->user,$this->menu,$post);return;}
        if($route==='global-catalog-requests'){
            if(!Mode::saas($this->config))throw new HttpError(404,'Sayfa bulunamadı.');
            GlobalCatalogRequestController::handle($db,$this->user,$this->menu,$post,false);return;
        }
        if($route==='dashboard'&&$post&&in_array($_POST['action']??'',['dashboard-layout','dashboard-reset'],true)){
            \KodPazar\Core\Permissions::enforce($this->user,'dashboard',false);
            $components=new \KodPazar\Domain\DashboardComponents($db,$this->registry);
            $allowed=array_column($components->items($this->user,$components->modules($t,$this->user,\KodPazar\Domain\ReportPeriod::fromQuery([]))),'id');
            $layout=new \KodPazar\Domain\DashboardPreferences($db);
            if($_POST['action']==='dashboard-reset')$layout->save($t,(int)$this->user['id'],$allowed,[],[]);
            else{
                foreach(['order','hidden','widths'] as $key)if(isset($_POST[$key])&&!is_array($_POST[$key]))throw new HttpError(422,'Geçersiz dashboard düzeni.');
                $layout->save($t,(int)$this->user['id'],$allowed,$_POST['order']??[],$_POST['hidden']??[],$_POST['widths']??[]);
            }
            View::redirect('dashboard');
        }
        if($route==='orders'&&!$post&&($_GET['export']??'')==='xlsx'){if(isset($this->user['resource_scope']))(new \KodPazar\Domain\ScopedOrders($db))->export($t,$this->user['resource_scope'],$_GET);else (new \KodPazar\Domain\OrderOperations($db))->export($t,$_GET);return;}
        if($route==='product-image'&&!$post){(new \KodPazar\Domain\ProductImages($db))->send($t,(int)($_GET['id']??0));return;}
        if($route==='inventory'&&!$post&&($_GET['export']??'')==='xlsx'){(new \KodPazar\Domain\StockTransfer($db))->export($t,$this->user['resource_scope']['ids']??null);return;}
        if($route==='products'&&!$post&&in_array($_GET['export']??'',['csv','xlsx'],true)){if(isset($this->user['resource_scope'])||!\KodPazar\Core\Permissions::cost($this->user))throw new HttpError(403,'Maliyet içeren katalog aktarımı yetkisi yok.');(new \KodPazar\Domain\CatalogTransfer($db,$this->config))->export($t,(string)$_GET['export'],($_GET['kind']??'')==='variants',($_GET['kind']??'')==='central-variants');return;}
        if($route==='reports'&&!$post&&($_GET['export']??'')==='pdf'){
            \KodPazar\Domain\ReportPdfExport::tenant($db,$this->registry,$t,$this->user,\KodPazar\Domain\ReportPeriod::fromQuery($_GET));return;
        }
        if($route==='reports'&&!$post&&in_array($_GET['export']??'',['csv','xlsx'],true)){
            $period=\KodPazar\Domain\ReportPeriod::fromQuery($_GET);
            if(isset($this->user['resource_scope'])&&\KodPazar\Core\Permissions::financial($this->user)){(new \KodPazar\Domain\ScopedFinancialReport($db))->export($t,$this->user['resource_scope'],$period,(string)$_GET['export']);return;}
            if(isset($this->user['resource_scope'])||!\KodPazar\Core\Permissions::financial($this->user)){(new \KodPazar\Domain\ScopedOrders($db))->exportReport($t,$this->user['resource_scope']??null,$period,(string)$_GET['export']);return;}
            if(($_GET['detail']??'')==='1'){
                $details=(new \KodPazar\Domain\ReportDetails($db,$this->registry))->read($t,$period);
                \KodPazar\Domain\ReportExport::download((string)$_GET['export'],$period,$details);
                return;
            }
            $reports=new \KodPazar\Domain\FinancialReports($db);
            if($_GET['export']==='xlsx')$reports->exportXlsx($t,$period->start,$period->end);else $reports->exportCsv($t,$period->start,$period->end);
            return;
        }
        if(in_array($route,['packages','package-upload'],true)){PackageController::handle($db,$this->config,$this->user,$this->menu,$post,$route);return;}
        if(in_array($route,['staff','company','modules','audit','subscription','api-keys','finance','system-health'],true)||str_starts_with($route,'integration:'))Auth::requireRole($this->user,['owner']);
        if($route==='subscription'&&!Mode::saas($this->config))throw new HttpError(404,'Sayfa bulunamadı.');
        if(str_starts_with($route,'module-page:')){
            $parts=explode(':',$route);
            if(count($parts)!==3)throw new HttpError(404,'Sayfa bulunamadı.');
            $scopeService=new \KodPazar\Core\ModulePageScope($db,$this->registry);
            $staff=$this->user['role']==='staff';$uid=(int)$this->user['id'];
            if($post){
                $db->transaction(function()use($db,$t,$parts,$scopeService,$staff,$uid,$route){
                    if($staff){
                        if(!$db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND role='staff' AND active=1 FOR UPDATE",[$t,$uid]))throw new HttpError(403,'Personel etkin değil.');
                        $grant=$db->one('SELECT can_execute FROM staff_module_pages WHERE tenant_id=? AND user_id=? AND module_id=?',[$t,$uid,$parts[1]]);
                        if(!$grant||!(int)$grant['can_execute'])throw new HttpError(403,'İşlem yetkisi yok.');
                    }
                    $current=$staff?(new \KodPazar\Core\StaffResourceScope($db,$this->registry))->apply($this->user):$this->user;
                    if(!\KodPazar\Core\StaffResourceScope::route($current,$route,true))throw new HttpError(403,'Kaynak kapsamı dışında.');
                    $scope=$staff?$scopeService->read($t,$uid,$parts[1]):null;
                    if(($current['resource_scope']['mode']??'')==='combined'&&$scope===null)throw new HttpError(403,'Açık modül işlem kapsamı gerekli.');
                    $page=(new \KodPazar\Modules\Pages($db,$this->registry))->page($t,$parts[1],$parts[2],$scope,isset($current['resource_scope'])?\KodPazar\Core\StaffResourceScope::stores($current['resource_scope']):null);
                    if(!in_array($_POST['operation']??'',array_column($page['actions'],'operation'),true)||!in_array((int)($_POST['connection_id']??0),array_map('intval',array_column($page['connections'],'id')),true))throw new HttpError(403,'Bağlantı veya işlem yetkisi yok.');
                    (new \KodPazar\Modules\Actions($db,$this->registry))->queue($t,$parts[1],(int)$_POST['connection_id'],(string)$_POST['operation'],$_POST['values']??[],$current['resource_scope']??null,$current,$parts[2],$_FILES['action_files']??[]);
                    Audit::record($db,$this->user,'module.page.action',$route);
                });
                View::redirect($route);
            }
            $scope=$staff?$scopeService->read($t,$uid,$parts[1]):null;
            $page=(new \KodPazar\Modules\Pages($db,$this->registry))->page($t,$parts[1],$parts[2],$scope,isset($this->user['resource_scope'])?\KodPazar\Core\StaffResourceScope::stores($this->user['resource_scope']):null);
            if(!\KodPazar\Core\Permissions::financial($this->user)||($this->user['resource_scope']['mode']??'')==='combined'){$page['cards']=[];$page['charts']=[];}
            $resource=$this->user['resource_scope']??null;
            if(($resource['mode']??'')==='combined'&&$scope===null)$page['actions']=[];
            $page['actions']=array_values(array_filter($page['actions'],static fn($a)=>\KodPazar\Modules\WarehouseActionScope::allows($a,$resource)));
            $page['actionWarehouses']=(new \KodPazar\Modules\WarehouseActionScope($db))->choices($t,$resource);
            if(!\KodPazar\Core\Permissions::allows($this->user,$route,true))$page['actions']=[];
            $this->render('module_page',['title'=>$page['page']['label']]+$page);
            return;
        }
        if(str_starts_with($route,'integration:')){(new IntegrationController($db,$this->config,$this->user,$this->menu,$this->registry))->dispatch(substr($route,12),$post);return;}
        if(in_array($route,['dashboard','reports'],true)&&!$post){(new ReportsController($db,$this->config,$this->user,$this->menu,$this->registry))->read($route);return;}
        $class=match($route){
            'products','product','categories','brands','attributes'=>CatalogController::class,
            'inventory','warehouses'=>InventoryController::class,
            'orders','order-detail','returns'=>OrderController::class,
            'customers'=>CustomerController::class,
            'system-health','notifications','finance','modules','staff','company','api-keys','audit','subscription'=>TenantAdminController::class,
            default=>throw new HttpError(404,'Sayfa bulunamadı.'),
        };
        $controller=new $class($db,$this->config,$this->user,$this->menu,$this->registry);
        if($post){
            if($this->user['role']==='staff'){
                $params=$db->transaction(function()use($db,$t,$route,$class){
                    if(!$db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND role='staff' AND active=1 FOR UPDATE",[$t,(int)$this->user['id']]))throw new HttpError(403,'Personel etkin değil.');
                    $current=(new \KodPazar\Core\StaffResourceScope($db,$this->registry))->apply($this->user);
                    unset($current['permissions']);$grants=(new \KodPazar\Core\Roles($db))->grants($t,(int)$current['id']);if($grants!==null)$current['permissions']=$grants;
                    \KodPazar\Core\Permissions::enforce($current,$route,true);
                    return (new $class($db,$this->config,$current,$this->menu,$this->registry))->mutate($route);
                });
            }else $params=$controller->mutate($route);Audit::record($db,$this->user,'tenant.'.$route);$_SESSION['flash']='İşlem kaydedildi.';View::redirect($route,$params);}
        $controller->read($route);
    }
}
