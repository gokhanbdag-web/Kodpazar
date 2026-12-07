<?php
declare(strict_types=1);
namespace KodPazar\Http;
use KodPazar\Core\{Database,Auth,Audit,Mode,HttpError};use KodPazar\Modules\Registry;use KodPazar\Domain\{Catalog,Inventory,Orders,Publishing,Fulfillment,Reservations,Mappings};
final class TenantController {
    private Database $db;private array $config,$user,$menu;private Registry $registry;private int $tenant;
    public function __construct(Database $db,array $config,array $user,array $menu,Registry $registry){$this->db=$db;$this->config=$config;$this->user=$user;$this->menu=$menu;$this->registry=$registry;$this->tenant=Auth::tenant($user);}
    private function rows(string $table): array {if($table==='categories')return (new \KodPazar\Domain\Categories($this->db))->rows($this->tenant);return $this->db->all('SELECT * FROM '.$table.' WHERE tenant_id=? ORDER BY id DESC',[$this->tenant]);}
    private function render(string $view,array $data): void {View::render($view,$data,$this->menu,$this->user);}
    public function dispatch(string $route,bool $post): void {
        $t=$this->tenant;$db=$this->db;
        if(in_array($route,['billing','support'],true)){SaasController::handle($db,$this->config,$this->user,$this->menu,$route,$post);return;}
        \KodPazar\Core\Permissions::enforce($this->user,$route,$post&&!($route==='dashboard'&&($_POST['action']??'')==='dashboard-layout')&&$route!=='notifications');
        if($post&&Mode::saas($this->config)&&!$db->one("SELECT s.tenant_id FROM subscriptions s JOIN plans p ON p.id=s.plan_id AND p.active=1 WHERE s.tenant_id=? AND s.status IN ('active','trial') AND (s.ends_at IS NULL OR s.ends_at>NOW())",[$t]))throw new HttpError(403,'Aktif abonelik gerekli.');
        if($route==='dashboard'&&$post&&($_POST['action']??'')==='dashboard-layout'){
            \KodPazar\Core\Permissions::enforce($this->user,'dashboard',false);
            $allowed=array_column($this->registry->available($t),'id');
            (new \KodPazar\Domain\DashboardPreferences($db))->save($t,(int)$this->user['id'],$allowed,$_POST['order']??[],$_POST['hidden']??[],$_POST['widths']??[]);
            View::redirect('dashboard');
        }
        if($route==='orders'&&!$post&&($_GET['export']??'')==='xlsx'){(new \KodPazar\Domain\OrderOperations($db))->export($t,$_GET);return;}
        if($route==='product-image'&&!$post){(new \KodPazar\Domain\ProductImages($db))->send($t,(int)($_GET['id']??0));return;}
        if($route==='inventory'&&!$post&&($_GET['export']??'')==='xlsx'){(new \KodPazar\Domain\StockTransfer($db))->export($t);return;}
        if($route==='products'&&!$post&&in_array($_GET['export']??'',['csv','xlsx'],true)){(new \KodPazar\Domain\CatalogTransfer($db,$this->config))->export($t,(string)$_GET['export'],($_GET['kind']??'')==='variants');return;}
        if($route==='reports'&&!$post&&in_array($_GET['export']??'',['csv','xlsx'],true)){
            $days=(int)($_GET['days']??30);if(!in_array($days,[7,30,90],true))$days=30;
            $reports=new \KodPazar\Domain\FinancialReports($db);$since=date('Y-m-d H:i:s',strtotime('-'.$days.' days'));
            if($_GET['export']==='xlsx')$reports->exportXlsx($t,$since);else $reports->exportCsv($t,$since);
            return;
        }
        if(in_array($route,['packages','package-upload'],true)){PackageController::handle($db,$this->config,$this->user,$this->menu,$post,$route);return;}
        if(in_array($route,['staff','company','modules','audit','subscription','api-keys','finance','system-health'],true)||str_starts_with($route,'integration:'))Auth::requireRole($this->user,['owner']);
        if($route==='subscription'&&!Mode::saas($this->config))throw new HttpError(404,'Sayfa bulunamadı.');
        if(str_starts_with($route,'module-page:')){
            Auth::requireRole($this->user,['owner']);
            $parts=explode(':',$route);
            if(count($parts)!==3)throw new HttpError(404,'Sayfa bulunamadı.');
            $page=(new \KodPazar\Modules\Pages($db,$this->registry))->page($t,$parts[1],$parts[2]);
            if($post){
                if(!in_array($_POST['operation']??'',array_column($page['actions'],'operation'),true))throw new HttpError(403,'Bu sayfada işlem tanımlı değil.');
                (new \KodPazar\Modules\Actions($db,$this->registry))->queue($t,$parts[1],(int)$_POST['connection_id'],(string)$_POST['operation'],$_POST['values']??[]);
                Audit::record($db,$this->user,'module.page.action',$route);
                View::redirect($route);
            }
            $this->render('module_page',['title'=>$page['page']['label']]+$page);
            return;
        }
        if(str_starts_with($route,'integration:')){$this->integration(substr($route,12),$post);return;}
        if($post){$params=$this->mutate($route);Audit::record($db,$this->user,'tenant.'.$route);$_SESSION['flash']='İşlem kaydedildi.';View::redirect($route,$params);}
        switch($route){
            case 'system-health':$this->render('system_health',['title'=>'Sistem durumu','health'=>(new \KodPazar\Core\SystemHealth($db,$this->config))->snapshot($t)]);return;
            case 'notifications':$this->render('notifications',['title'=>'Bildirimler','rows'=>(new \KodPazar\Domain\Notifications($db))->rows($t,$this->user)]);return;
            case 'finance':$settlements=new \KodPazar\Domain\Settlements($db,$this->registry);$this->render('settlements',['title'=>'Finans ve hakediş','settlements'=>$settlements->rows($t),'candidates'=>$settlements->candidates($t),'expenses'=>(new \KodPazar\Domain\Expenses($db))->rows($t)]);return;
            case 'dashboard':case 'reports': $this->dashboard($route);return;
            case 'attributes':$attributes=new \KodPazar\Domain\Attributes($db);$this->render('attributes',['title'=>'Ürün nitelikleri','attributes'=>$attributes->rows($t),'rules'=>$attributes->rules($t),'categories'=>$this->rows('categories')]);return;
            case 'categories':$this->render('categories',['title'=>'Kategoriler','rows'=>$this->rows('categories')]);return;
            case 'warehouses':$this->render('warehouses',['title'=>'Depolar','rows'=>(new \KodPazar\Domain\WarehouseOperations($db))->rows($t)]);return;
            case 'brands':$labels=['categories'=>'Kategoriler','brands'=>'Markalar','warehouses'=>'Depolar'];$this->render('named',['title'=>$labels[$route],'rows'=>$this->rows($route),'route'=>$route]);return;
            case 'products':$import=$_SESSION['catalog_import']??null;$publication=$_SESSION['bulk_publication']??null;unset($_SESSION['catalog_import'],$_SESSION['bulk_publication']);$this->render('products',['publication'=>$publication,'import'=>$import,'title'=>'Ürünler','rows'=>(new \KodPazar\Domain\CatalogOperations($db))->search($t,$_GET),'categories'=>$this->rows('categories'),'brands'=>$this->rows('brands'),'targets'=>$this->publishTargets()]);return;
            case 'product':$id=(int)($_GET['id']??0);$product=$db->one('SELECT * FROM products WHERE tenant_id=? AND id=?',[$t,$id]);if(!$product)throw new HttpError(404,'Ürün bulunamadı.');$this->render('product',['title'=>$product['name'],'product'=>$product,'channelOverrides'=>array_map(fn($c)=>['connection'=>$c,'data'=>(new \KodPazar\Domain\ListingOperations($db,$this->registry))->overrides($t,$id,(int)$c['id'])],$this->publishTargets()),'specs'=>(new \KodPazar\Domain\ProductSpecs($db))->read($t,$id),'attributeDefinitions'=>(new \KodPazar\Domain\Attributes($db))->eligible($t,$product['category_id']===null?null:(int)$product['category_id']),'productSelection'=>(new \KodPazar\Domain\Attributes($db))->selected($t,$id),'variantSelections'=>$db->all('SELECT a.* FROM variant_attribute_values a JOIN variants v ON v.tenant_id=a.tenant_id AND v.id=a.variant_id WHERE a.tenant_id=? AND v.product_id=?',[$t,$id]),'imageResult'=>$_SESSION['image_upload_result']??null,'images'=>(new \KodPazar\Domain\ProductImages($db))->rows($t,$id),'variants'=>$db->all('SELECT v.*,vc.cost variant_cost FROM variants v LEFT JOIN variant_costs vc ON vc.tenant_id=v.tenant_id AND vc.variant_id=v.id WHERE v.tenant_id=? AND v.product_id=?',[$t,$id]),'categories'=>$this->rows('categories'),'brands'=>$this->rows('brands'),'targets'=>$this->publishTargets(),'listings'=>$this->visibleListings($id)]);unset($_SESSION['image_upload_result']);return;
            case 'inventory':$this->render('inventory',['title'=>'Stok yönetimi','damaged'=>(new \KodPazar\Domain\DamagedInventory($db))->rows($t),'damagedMovements'=>(new \KodPazar\Domain\DamagedInventory($db))->movements($t),'variants'=>$this->variants(),'warehouses'=>$this->rows('warehouses'),'rows'=>$db->all('SELECT i.*,v.sku,w.name warehouse,COALESCE(p.minimum_stock,0) minimum_stock,COALESCE(p.safety_stock,0) safety_stock FROM inventory i JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id JOIN warehouses w ON w.tenant_id=i.tenant_id AND w.id=i.warehouse_id LEFT JOIN inventory_policies p ON p.tenant_id=i.tenant_id AND p.variant_id=i.variant_id AND p.warehouse_id=i.warehouse_id WHERE i.tenant_id=?',[$t]),'movements'=>(new \KodPazar\Domain\StockTransfer($db))->movements($t,$_GET)]);return;
            case 'order-detail':$this->render('order_detail',['title'=>'Sipariş detayı']+(new \KodPazar\Domain\OrderOperations($db))->detail($t,(int)($_GET['id']??0)));return;
            case 'returns':$this->render('returns',['title'=>'İade talepleri','rows'=>(new \KodPazar\Domain\ReturnRequests($db))->rows($t),'lines'=>(new \KodPazar\Domain\OrderReturns($db))->lines($t)]);return;
            case 'orders':$returns=new \KodPazar\Domain\OrderReturns($db);$bulkResult=$_SESSION['order_bulk']??null;unset($_SESSION['order_bulk']);$this->render('orders',['bulkResult'=>$bulkResult,'title'=>'Siparişler','rows'=>(new \KodPazar\Domain\OrderOperations($db))->search($t,$_GET),'variants'=>$this->variants(),'warehouses'=>$this->rows('warehouses'),'returnLines'=>$returns->lines($t),'returns'=>$returns->rows($t)]);return;
            case 'modules':$this->render('modules',['title'=>'Entegrasyon yönetimi','modules'=>$this->registry->available($t,false)]);return;
            case 'staff':$this->render('staff',['title'=>'Personel','rows'=>$db->all('SELECT u.id,u.email,u.role,u.active,sr.role_id FROM users u LEFT JOIN staff_roles sr ON sr.tenant_id=u.tenant_id AND sr.user_id=u.id WHERE u.tenant_id=? ORDER BY u.id',[$t]),'roles'=>(new \KodPazar\Core\Roles($db))->rows($t)]);return;
            case 'company':$this->render('company',['title'=>'Firma bilgileri','company'=>(new \KodPazar\Domain\CompanyProfile($db))->read($t)]);return;
            case 'api-keys':
                $token=$_SESSION['issued_api_token']??null;unset($_SESSION['issued_api_token']);
                $this->render('api_keys',['title'=>'API erişimi','rows'=>(new \KodPazar\Core\ApiTokens($db))->rows($t),'issued'=>$token]);return;
            case 'audit':$this->render('audit',['title'=>'İşlem kayıtları','rows'=>Audit::search($db,$t,$_GET)]);return;
            case 'subscription':$this->render('subscription',['title'=>'Aboneliğim','subscription'=>$db->one('SELECT s.*,p.name,p.product_limit,p.connection_limit FROM subscriptions s JOIN plans p ON p.id=s.plan_id WHERE s.tenant_id=?',[$t])]);return;
            default:throw new HttpError(404,'Sayfa bulunamadı.');
        }
    }
    private function visibleListings(int $product): array {
        $ids=array_column($this->registry->connections($this->tenant,'marketplace'),'id');
        if(!$ids)return [];
        $placeholders=implode(',',array_fill(0,count($ids),'?'));
        return $this->db->all("SELECT l.*,c.name FROM listings l JOIN connections c ON c.tenant_id=l.tenant_id AND c.id=l.connection_id WHERE l.tenant_id=? AND l.product_id=? AND c.id IN ($placeholders)",[$this->tenant,$product,...$ids]);
    }
    private function variants(): array {return $this->db->all('SELECT id,sku name FROM variants WHERE tenant_id=? ORDER BY sku',[$this->tenant]);}
    private function publishTargets(): array {return array_values(array_filter($this->registry->connections($this->tenant,'marketplace'),fn($c)=>in_array('publish_product',$c['capabilities'],true)));}
    private function mutate(string $route): array {
        $p=$_POST;$t=$this->tenant;$db=$this->db;$action=(string)($p['action']??'');
        if(in_array($route,['categories','brands','warehouses'],true)&&$action==='delete'){(new \KodPazar\Domain\CatalogRemoval($db))->named($t,$route,(int)$p['id']);return [];}
        if($route==='notifications'&&$action==='read'){(new \KodPazar\Domain\Notifications($db))->read($t,$this->user,(int)$p['id']);return [];}
        if($route==='finance'){
            $settlements=new \KodPazar\Domain\Settlements($db,$this->registry);
            if($action==='settlement-add')$settlements->create($t,(int)$p['order_id'],(string)$p['reference'],(string)$p['amount'],(string)$p['date'],(string)($p['description']??''));
            elseif($action==='settlement-confirm')$settlements->confirm($t,(int)$p['id'],(string)$p['amount'],(string)$p['date']);
            elseif($action==='expense-add')(new \KodPazar\Domain\Expenses($db))->add($t,(string)$p['category'],(string)$p['amount'],(string)$p['date'],(string)$p['description']);
            else throw new HttpError(405,'İşlem desteklenmiyor.');
            return [];
        }
        if($route==='attributes'){
            $attributes=new \KodPazar\Domain\Attributes($db);
            if($action==='attribute-add')$attributes->create($t,(string)$p['name'],($p['variation']??'')==='1');
            elseif($action==='value-add')$attributes->value($t,(int)$p['attribute_id'],(string)$p['name']);
            elseif($action==='rename')$attributes->rename($t,(string)$p['kind'],(int)$p['id'],(string)$p['name']);
            elseif($action==='remove')$attributes->remove($t,(string)$p['kind'],(int)$p['id']);
            elseif(in_array($action,['rule-save','rule-remove'],true))$attributes->rule($t,(int)$p['category_id'],(int)$p['attribute_id'],($p['required']??'')==='1',$action==='rule-remove');
            else throw new HttpError(405,'İşlem desteklenmiyor.');
            return [];
        }
        if($route==='categories'){(new \KodPazar\Domain\Categories($db))->save($t,$action==='rename'?(int)$p['id']:null,(string)$p['name'],(int)($p['parent_id']??0)?:null);return [];}
        if($route==='warehouses'&&$action==='rename'){(new \KodPazar\Domain\WarehouseOperations($db))->save($t,(int)$p['id'],$p);return [];}
        if(in_array($route,['brands','warehouses'],true)){$name=trim((string)$p['name']);if($name===''||strlen($name)>180)throw new \InvalidArgumentException('Ad zorunlu.');if($action==='rename')$db->execute('UPDATE '.$route.' SET name=? WHERE tenant_id=? AND id=?',[$name,$t,(int)$p['id']]);else $db->transaction(function()use($db,$route,$t,$name){if($route==='warehouses')(new \KodPazar\Core\PlanLimits($db))->enforce($t,'warehouses');$db->execute('INSERT INTO '.$route.'(tenant_id,name) VALUES(?,?)',[$t,$name]);});return [];}
        if($route==='products'&&in_array($action,['bulk-archive','bulk-activate','bulk-delete','bulk-publish'],true)){
            $bulk=new \KodPazar\Domain\BulkCatalog($db,$this->config);
            if($action==='bulk-delete')(new \KodPazar\Domain\CatalogRemoval($db))->products($t,$p['ids']??[]);
            elseif($action==='bulk-publish')$_SESSION['bulk_publication']=$bulk->publish($t,$p['ids']??[],$p['targets']??[]);
            else $bulk->archive($t,$p['ids']??[],$action==='bulk-activate');
            return [];
        }
        if($route==='product'&&$action==='duplicate'){
            $new=(new \KodPazar\Domain\BulkCatalog($db,$this->config))->duplicate($t,(int)$p['id'],(string)$p['copy_sku']);
            return ['id'=>$new];
        }
        if($route==='inventory'&&$action==='damaged'){
            (new \KodPazar\Domain\DamagedInventory($db))->move($t,(int)$p['variant_id'],(int)$p['warehouse_id'],\KodPazar\Domain\WarehouseOperations::quantity($p['quantity']??''),(string)$p['operation']);
            return [];
        }
        if($route==='inventory'&&$action==='stock-import'){
            $file=$_FILES['stock_file']??[];
            if(($file['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name']))throw new HttpError(422,'XLSX dosyası seçin.');
            (new \KodPazar\Domain\StockTransfer($db))->import($t,$file['tmp_name']);
            return [];
        }
        if($route==='products'&&$action==='bulk-price'){(new \KodPazar\Domain\CatalogOperations($db))->price($t,$p['ids']??[],(string)$p['bulk_price']);return [];}
        if($route==='products'&&$action==='import'){
            $file=$_FILES['catalog']??[];
            if(($file['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name']))throw new HttpError(422,'CSV dosyası seçin.');
            $_SESSION['catalog_import']=(new \KodPazar\Domain\CatalogTransfer($db,$this->config))->import($t,$file['tmp_name'],strtolower(pathinfo((string)$file['name'],PATHINFO_EXTENSION))==='xlsx'?'xlsx':'csv',($p['import_mode']??'create')==='update',($p['import_kind']??'')==='variants');
            return [];
        }
        if($route==='products'){$id=(new Catalog($db,$this->config))->create($t,$p);$targets=$p['targets']??[];if($targets)(new Publishing($db,$this->registry))->queue($t,$id,$targets,$p['prices']??[]);return [];}
        if($route==='product'&&in_array($action,['image-add','image-remove','image-position','image-reorder'],true)){
            $id=(int)$p['id'];$images=new \KodPazar\Domain\ProductImages($db);
            if($action==='image-add'){
                $file=$_FILES['image']??[];$paths=$file['tmp_name']??[];$errors=$file['error']??[];
                if(!is_array($paths)||!$paths||count($paths)>10)throw new HttpError(422,'1–10 görsel seçin.');
                $result=['uploaded'=>0,'errors'=>[]];
                foreach($paths as $i=>$path){
                    try{
                        if(($errors[$i]??1)!==UPLOAD_ERR_OK||!is_uploaded_file($path))throw new HttpError(422,'Dosya yüklenemedi.');
                        $images->add($t,$id,(int)($p['variant_id']??0)?:null,$path);$result['uploaded']++;
                    }catch(HttpError|\InvalidArgumentException $e){$result['errors'][]='Dosya '.($i+1).': '.$e->getMessage();}
                }
                $_SESSION['image_upload_result']=$result;
            }elseif($action==='image-reorder')$images->reorder($t,$id,$p['image_ids']??[]);
            elseif($action==='image-remove')$images->remove($t,$id,(int)$p['image_id']);
            else $images->position($t,$id,(int)$p['image_id'],(int)$p['position']);
            return ['id'=>$id];
        }
        if($route==='product'){$id=(int)$p['id'];$catalog=new Catalog($db,$this->config);if($action==='channel-price')(new \KodPazar\Domain\ChannelPricing($db,$this->registry))->apply($t,$id,(int)$p['connection_id'],(string)$p['fixed'],(string)$p['commission'],(string)$p['margin']);elseif($action==='listing-content')(new \KodPazar\Domain\ListingOperations($db,$this->registry))->content($t,$id,(int)$p['connection_id'],(string)$p['title'],(string)$p['description'],$p['variant_prices']??[]);elseif($action==='listing-operation')(new \KodPazar\Domain\ListingOperations($db,$this->registry))->queue($t,$id,(int)$p['connection_id'],(string)$p['operation']);elseif($action==='active')(new \KodPazar\Domain\CatalogOperations($db))->active($t,$id,($p['active']??'')==='1');elseif($action==='attribute-save')(new \KodPazar\Domain\Attributes($db))->saveProduct($t,$id,$p['attribute_values']??[]);elseif($action==='variant-generate')(new \KodPazar\Domain\VariantGenerator($db,$catalog))->generate($t,$id,$p['axes']??[]);elseif($action==='variant')$catalog->addVariant($t,$id,$p);elseif($action==='variant-delete')(new \KodPazar\Domain\CatalogRemoval($db))->variant($t,$id,(int)$p['variant_id']);elseif($action==='variant-update'){$p['attribute_values']=$p['attribute_values']??[];$catalog->updateVariant($t,$id,(int)$p['variant_id'],$p);}elseif($action==='publish')(new Publishing($db,$this->registry))->queue($t,$id,$p['targets']??[],$p['prices']??[]);elseif($action==='update')$catalog->update($t,$id,$p);else throw new HttpError(405,'İşlem desteklenmiyor.');return ['id'=>$id];}
        if($route==='inventory'&&in_array($action,['count','policy'],true)){
            $ops=new \KodPazar\Domain\WarehouseOperations($db);
            if($action==='count')$ops->countStock($t,(int)$p['variant_id'],(int)$p['warehouse_id'],\KodPazar\Domain\WarehouseOperations::quantity($p['quantity']??''));
            else $ops->policy($t,(int)$p['variant_id'],(int)$p['warehouse_id'],\KodPazar\Domain\WarehouseOperations::quantity($p['minimum_stock']??''),\KodPazar\Domain\WarehouseOperations::quantity($p['safety_stock']??''));
            return [];
        }
        if($route==='inventory'){$stock=new Inventory($db);if($action==='reserve'||$action==='release'){ $quantity=(int)$p['quantity'];if($quantity<1)throw new \InvalidArgumentException('Miktar pozitif olmalıdır.');(new Reservations($db))->adjust($t,(int)$p['variant_id'],(int)$p['warehouse_id'],$action==='reserve'?$quantity:-$quantity);return [];}if($action==='transfer')$stock->transfer($t,(int)$p['variant_id'],(int)$p['warehouse_id'],(int)$p['to_id'],(int)$p['quantity']);else $stock->adjust($t,(int)$p['variant_id'],(int)$p['warehouse_id'],(int)$p['delta'],'manual');return [];}
        if($route==='order-detail'){
            $id=(int)$p['id'];$ops=new \KodPazar\Domain\OrderOperations($db);
            if($action==='note')$ops->note($t,$id,(int)$this->user['id'],(string)$p['body']);
            elseif($action==='stage')$ops->stage($t,$id,(int)$this->user['id'],(string)$p['stage']);
            else throw new HttpError(405,'İşlem desteklenmiyor.');
            return ['id'=>$id];
        }
        if($route==='returns'){
            $requests=new \KodPazar\Domain\ReturnRequests($db);
            if($action==='create')$requests->create($t,(int)$p['item_id'],(int)$p['quantity'],(string)$p['reason'],(string)($p['description']??''));
            else $requests->advance($t,(int)$p['id'],(int)$this->user['id'],$action,($p['restock']??'')==='1',(string)($p['reference']??''));
            return [];
        }
        if($route==='orders'){
            $orders=new Orders($db);
            if($action==='bulk-stage'){
                $_SESSION['order_bulk']=(new \KodPazar\Domain\OrderOperations($db))->bulkStage($t,(int)$this->user['id'],$p['ids']??[],(string)$p['stage']);
                return [];
            }
            if($action==='return'){
                $item=(int)($p['item_id']??0);
                $line=$db->one('SELECT order_id FROM order_items WHERE tenant_id=? AND id=?',[$t,$item]);
                if(!$line)throw new HttpError(404,'Sipariş kalemi bulunamadı.');
                (new \KodPazar\Domain\OrderReturns($db))->record($t,(int)$line['order_id'],$item,(int)($p['quantity']??0),($p['restock']??'')==='1',(string)($p['reference']??''));
            }
            elseif(in_array($action,['pay','cancel'],true))$orders->transition($t,(int)$p['id'],$action);
            elseif($action==='create')$orders->recordMany($t,'manual',(string)$p['external_id'],$p['lines']??[],$p,(string)($p['status']??'pending'));
            else throw new HttpError(405,'İşlem desteklenmiyor.');
            return [];
        }
        if($route==='modules'){$this->registry->toggle($t,(string)$p['module_id'],$action==='activate');return [];}
        if($route==='api-keys'){
            $tokens=new \KodPazar\Core\ApiTokens($db);
            if($action==='issue')$_SESSION['issued_api_token']=$tokens->issue($t,(string)$p['name'],$p['scopes']??[]);
            elseif($action==='revoke')$tokens->revoke($t,(int)$p['id']);
            else throw new HttpError(405,'İşlem desteklenmiyor.');
            return [];
        }
        if($route==='company'){(new \KodPazar\Domain\CompanyProfile($db))->save($t,$p);return [];}
        if($route==='staff'){
            $roles=new \KodPazar\Core\Roles($db);
            if($action==='role-save'){$roles->save($t,(int)($p['role_id']??0),(string)$p['name'],$p['permissions']??[]);return [];}
            if($action==='role-assign'){$roles->assign($t,(int)$p['user_id'],(int)$p['role_id']);return [];}
            if($action==='toggle'){$db->execute("UPDATE users SET active=1-active WHERE tenant_id=? AND id=? AND role='staff'",[$t,(int)$p['id']]);return [];}
            $email=filter_var($p['email']??'',FILTER_VALIDATE_EMAIL);$pass=(string)($p['password']??'');if(!$email||strlen($pass)<12||strlen($pass)>72)throw new \InvalidArgumentException('E-posta ve 12–72 bayt parola gerekli.');$db->transaction(function()use($db,$t,$email,$pass){(new \KodPazar\Core\PlanLimits($db))->enforce($t,'staff');$db->execute("INSERT INTO users(tenant_id,email,password_hash,role) VALUES(?,?,?,'staff')",[$t,$email,password_hash($pass,PASSWORD_DEFAULT)]);});return [];
        }
        throw new HttpError(405,'İşlem desteklenmiyor.');
    }
    private function integration(string $id,bool $post): void {
        $m=$this->registry->require($this->tenant,$id);$manifest=json_decode($m['manifest'],true);
        $mappings = new Mappings($this->db, $this->registry);
        $settings=new \KodPazar\Modules\ConnectionSettings($this->db,$this->config,$this->registry);
        $actions=new \KodPazar\Modules\Actions($this->db,$this->registry);
        $inbound=new \KodPazar\Domain\Inbound($this->db,$this->config,$this->registry);
        $lifecycle=new \KodPazar\Domain\FulfillmentLifecycle($this->db,$this->registry);
        $files=new \KodPazar\Domain\FulfillmentFiles($this->db,$this->registry);
        $schedules=new \KodPazar\Modules\Schedules($this->db,$this->registry);
        $returnShipping=new \KodPazar\Domain\ReturnShipments($this->db,$this->registry);
        $rules=new \KodPazar\Domain\FulfillmentRules($this->db,$this->registry);
        if($post&&in_array($_POST['action']??'',['fulfillment-rule','fulfillment-task','fulfillment-bulk'],true)){
            if(!in_array($m['type'],['shipping','invoice'],true))throw new HttpError(404,'İşlem bulunamadı.');
            $action=$_POST['action'];
            if($action==='fulfillment-task')$rules->queueTask($this->tenant,(int)$_POST['task_id'],(string)$_POST['kind'],$id);
            else{
                $connection=(int)$_POST['connection_id'];
                $accounts=array_filter($this->registry->connections($this->tenant,$m['type']),fn($a)=>$a['module_id']===$id);
                if(!in_array($connection,array_map('intval',array_column($accounts,'id')),true))throw new HttpError(404,'Bağlantı bulunamadı.');
                if($action==='fulfillment-rule')$rules->save($this->tenant,(string)$_POST['source_key'],$connection,(string)$_POST['kind'],($_POST['enabled']??'')==='1');
                else $_SESSION['fulfillment_bulk_'.$id]=$rules->bulk($this->tenant,$id,$connection,$_POST['orders']??[],(string)$_POST['kind']);
            }
            Audit::record($this->db,$this->user,$action,$id);
            View::redirect('integration:'.$id);
        }
        if($post&&($_POST['action']??'')==='return-shipment'){
            $operation=(string)$_POST['operation'];
            if($operation==='create_return_shipment')$returnShipping->create($this->tenant,$id,(int)$_POST['connection_id'],(int)$_POST['return_request_id'],(int)$_POST['warehouse_id']);
            else $returnShipping->queue($this->tenant,$id,(int)$_POST['record_id'],$operation);
            Audit::record($this->db,$this->user,'return.shipment',$id);
            View::redirect('integration:'.$id);
        }
        if($post&&($_POST['action']??'')==='schedule'){
            $schedules->save($this->tenant,$id,(int)$_POST['connection_id'],(string)$_POST['operation'],(int)$_POST['interval'],($_POST['enabled']??'')==='1');
            Audit::record($this->db,$this->user,'module.schedule',$id);
            View::redirect('integration:'.$id);
        }
        if(!$post&&isset($_GET['file_id'])){$files->download($this->tenant,$id,(int)$_GET['file_id']);return;}
        if($post&&($_POST['action']??'')==='job-review'){
            (new \KodPazar\Modules\JobReview($this->db,$this->registry))->resolve($this->tenant,$id,(int)$_POST['job_id'],$this->user,(string)$_POST['decision'],(string)$_POST['reference'],(string)($_POST['external_id']??''));
            $_SESSION['flash']='Mutabakat kaydedildi.';
            View::redirect('integration:'.$id);
        }
        if($post&&($_POST['action']??'')==='fulfillment-lifecycle'){
            $lifecycle->queue($this->tenant,$id,(int)$_POST['record_id'],(string)$_POST['operation']);
            Audit::record($this->db,$this->user,'fulfillment.lifecycle',$id);
            View::redirect('integration:'.$id);
        }
        if($post&&in_array($_POST['action']??'',['inbound-pull','inbound-apply'],true)){
            if($_POST['action']==='inbound-pull')$inbound->queue($this->tenant,$id,(int)$_POST['connection_id'],(string)$_POST['kind'],(string)($_POST['cursor']??''));
            else $inbound->apply($this->tenant,$id,(int)$_POST['record_id'],(int)($_POST['warehouse_id']??0),(int)($_POST['product_id']??0));
            Audit::record($this->db,$this->user,'inbound.'.$_POST['action'],$id);
            View::redirect('integration:'.$id);
        }
        if($post&&in_array($_POST['action']??'',['connection-update','connection-toggle','module-action'],true)){
            $connection=(int)$_POST['connection_id'];
            $action=(string)$_POST['action'];
            if($action==='connection-update')$settings->update($this->tenant,$id,$connection,(string)$_POST['name'],$_POST['fields']??[]);
            elseif($action==='connection-toggle')$settings->toggle($this->tenant,$id,$connection,($_POST['enabled']??'')==='1');
            else $actions->queue($this->tenant,$id,$connection,(string)$_POST['operation'],$_POST['values']??[]);
            Audit::record($this->db,$this->user,$action,$id);
            $_SESSION['flash']='İşlem kaydedildi.';
            View::redirect('integration:'.$id);
        }
        if ($post && in_array($_POST['action'] ?? '', ['mapping-save','mapping-remove'], true)) {
            $connection = (int)$_POST['connection_id'];
            if ($_POST['action'] === 'mapping-save') {
                $mappings->save($this->tenant, $id, $connection, (string)$_POST['kind'], (int)$_POST['local_id'], (string)$_POST['external_id']);
            } else {
                $mappings->remove($this->tenant, $id, $connection, (int)$_POST['mapping_id']);
            }
            Audit::record($this->db,$this->user,'mapping.'.$_POST['action'],$id);
            $_SESSION['flash']='Eşleştirme kaydedildi.';
            View::redirect('integration:'.$id);
        }
        if($post&&($_POST['action']??'')==='fulfill'){(new Fulfillment($this->db,$this->registry))->enqueue($this->tenant,$id,(int)$_POST['connection_id'],(int)$_POST['order_id'],(string)$_POST['kind']);Audit::record($this->db,$this->user,'fulfillment.queue',$id);$_SESSION['flash']='İşlem kuyruğa eklendi.';View::redirect('integration:'.$id);}
        if($post){$this->registry->addConnection($this->tenant,$id,(string)$_POST['name'],$_POST['fields']??[]);Audit::record($this->db,$this->user,'connection.create',$id);$_SESSION['flash']='Bağlantı bilgileri şifrelenerek kaydedildi.';View::redirect('integration:'.$id);}
        $bulkResult=$_SESSION['fulfillment_bulk_'.$id]??null;unset($_SESSION['fulfillment_bulk_'.$id]);
        $hasFulfillment=in_array($m['type'],['shipping','invoice'],true);
        $this->render('integration',['fulfillmentBulk'=>$bulkResult,'fulfillmentRules'=>$hasFulfillment?$rules->rows($this->tenant,$id,'fulfillment_rules'):[],'fulfillmentTasks'=>$hasFulfillment?$rules->rows($this->tenant,$id,'fulfillment_tasks'):[],'ruleSources'=>$hasFulfillment?$rules->sources($this->tenant):[],'title'=>$m['name'],'module'=>$m,'manifest'=>$manifest,'schedules'=>$schedules->rows($this->tenant,$id),'returnShippingRows'=>$m['type']==='shipping'?$returnShipping->rows($this->tenant,$id):[],'returnShippingCandidates'=>$m['type']==='shipping'?$returnShipping->candidates($this->tenant):[],'fulfillmentRows'=>$lifecycle->rows($this->tenant,$id),'fulfillmentFiles'=>in_array($m['type'],['invoice','shipping'],true)?$files->rows($this->tenant,$id):[],'inbound'=>$m['type']==='marketplace'?$inbound->rows($this->tenant,$id):[],'warehouses'=>$this->rows('warehouses'),'localProducts'=>$this->db->all("SELECT id,CONCAT(sku,' — ',name) name FROM products WHERE tenant_id=? ORDER BY sku",[$this->tenant]),'settings'=>$settings->rows($this->tenant,$id),'mappings'=>$m['type']==='marketplace'?$mappings->rows($this->tenant,$id):[],'attributeMappings'=>$m['type']==='marketplace'?$this->db->all('SELECT id,name FROM catalog_attributes WHERE tenant_id=? ORDER BY name',[$this->tenant]):[],'valueMappings'=>$m['type']==='marketplace'?$this->db->all("SELECT v.id,CONCAT(a.name,' / ',v.name) name FROM catalog_attribute_values v JOIN catalog_attributes a ON a.tenant_id=v.tenant_id AND a.id=v.attribute_id WHERE v.tenant_id=? ORDER BY a.name,v.name",[$this->tenant]):[],'categories'=>$this->rows('categories'),'brands'=>$this->rows('brands'),'connections'=>array_values(array_filter($this->registry->connections($this->tenant),fn($c)=>$c['module_id']===$id)),'orders'=>$this->db->all("SELECT id,external_id name FROM orders WHERE tenant_id=? AND status='paid' ORDER BY id DESC LIMIT 500",[$this->tenant]),'operations'=>$this->db->all('SELECT j.id,j.operation,j.status,j.available_at,j.error,c.name account,r.result_json FROM jobs j JOIN connections c ON c.tenant_id=j.tenant_id AND c.id=j.connection_id LEFT JOIN job_results r ON r.job_id=j.id AND r.tenant_id=j.tenant_id AND r.connection_id=j.connection_id WHERE j.tenant_id=? AND c.module_id=? ORDER BY j.id DESC LIMIT 100',[$this->tenant,$id])]);
    }
    private function dashboard(string $route): void {
        $t=$this->tenant;$db=$this->db;$days=(int)($_GET['days']??30);if(!in_array($days,[7,30,90],true))$days=30;$since=date('Y-m-d H:i:s',strtotime('-'.$days.' days'));
        $metrics=['Ürünler'=>$db->one('SELECT COUNT(*) n FROM products WHERE tenant_id=?',[$t])['n'],'Siparişler'=>$db->one('SELECT COUNT(*) n FROM orders WHERE tenant_id=? AND created_at>=?',[$t,$since])['n'],'Ciro (TL)'=>$db->one("SELECT COALESCE(SUM(total),0) n FROM orders WHERE tenant_id=? AND status='paid' AND created_at>=?",[$t,$since])['n'],'Kullanılabilir stok'=>$db->one('SELECT COALESCE(SUM(quantity-reserved),0) n FROM inventory WHERE tenant_id=?',[$t])['n']];
        $financial=new \KodPazar\Domain\FinancialReports($db);
        $series=$financial->daily($t,$since);
        $comparison=(new \KodPazar\Domain\PeriodComparison($db))->compare($t,$days);
        $finance=$financial->totals($t,$since);
        $modules=[];foreach($this->registry->available($t) as $m){$counts=$db->one("SELECT COUNT(DISTINCT c.id) accounts,COUNT(j.id) jobs,COALESCE(SUM(j.status='review'),0) errors FROM connections c LEFT JOIN jobs j ON j.tenant_id=c.tenant_id AND j.connection_id=c.id AND j.available_at>=? WHERE c.tenant_id=? AND c.module_id=? AND c.active=1",[$since,$t,$m['id']]);$modules[]=['id'=>$m['id'],'name'=>$m['name'],'type'=>$m['type'],'reports'=>(new \KodPazar\Modules\MetricRegistry($db))->cards($t,$m,$since)]+$counts;}
        $layout=new \KodPazar\Domain\DashboardPreferences($db);
        $preferences=$layout->read($t,(int)$this->user['id']);
        $modules=$layout->arrange($modules,$preferences);
        $analytics=new \KodPazar\Domain\Analytics($db);
        $breakdowns=[];$stock=[];$returnReport=[];$expenseTotals=[];
        if(\KodPazar\Core\Permissions::allows($this->user,'reports')){
            foreach(['product'=>'Ürün','variant'=>'Varyasyon','category'=>'Kategori','brand'=>'Marka'] as $key=>$label)$breakdowns[$label]=$analytics->sales($t,$since,$key);
            $stock=$analytics->stock($t);$returnReport=$analytics->returns($t,$since);
            $expenseTotals=(new \KodPazar\Domain\Expenses($db))->totals($t,$since);
        }
        $this->render('dashboard',['finance'=>\KodPazar\Core\Permissions::allows($this->user,'reports')?$finance:null,'comparison'=>$comparison,'unsold'=>$route==='reports'?(new \KodPazar\Domain\PeriodComparison($db))->unsold($t,$since):[],'breakdowns'=>$breakdowns,'stockReport'=>$stock,'returnReport'=>$returnReport,'expenseTotals'=>$expenseTotals,'preferences'=>$preferences,'title'=>$route==='reports'?'Raporlar':'Genel bakış','metrics'=>$metrics,'series'=>$series,'modules'=>$modules,'days'=>$days,'route'=>$route]);
    }
}
