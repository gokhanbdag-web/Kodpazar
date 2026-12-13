<?php
declare(strict_types=1);
namespace KodPazar\Http;
use KodPazar\Core\{Database,Auth,Audit,Mode,HttpError};use KodPazar\Modules\Registry;use KodPazar\Domain\{Catalog,Inventory,Orders,Publishing,Fulfillment,Reservations,Mappings};
final class InventoryController extends TenantContext
{
    public function read(string $route): void
    {
        $t=$this->tenant;$db=$this->db;
        $scope=$this->user['resource_scope']??null;
        if($scope!==null){
            if(!in_array($scope['mode'],['warehouse','combined'],true))throw new HttpError(403,'Depo yetkisi yok.');
            $ids=$scope['ids'];$filter=static fn(array $rows,string $field='warehouse_id')=>\KodPazar\Core\StaffResourceScope::filter($rows,$ids,$field);
            if($route==='warehouses'){$this->render('warehouses',['title'=>'Yetkili depolar','rows'=>$filter((new \KodPazar\Domain\WarehouseOperations($db))->rows($t),'id')]);return;}
            if($route==='inventory'){
                $this->render('inventory_scoped',['title'=>'Yetkili depo stokları','operations'=>$scope['operations'],'warehouses'=>$filter($this->rows('warehouses'),'id'),'variants'=>$this->variants(),
                    'rows'=>$filter($db->all('SELECT i.*,v.sku,w.name warehouse FROM inventory i JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id JOIN warehouses w ON w.tenant_id=i.tenant_id AND w.id=i.warehouse_id WHERE i.tenant_id=?',[$t])),
                    'manualReservations'=>(new \KodPazar\Domain\ManualReservations($db))->rows($t,$ids),
                    'damaged'=>$filter((new \KodPazar\Domain\DamagedInventory($db))->rows($t)),
                    'movements'=>(new \KodPazar\Domain\StockTransfer($db))->movements($t,$_GET,$ids)]);return;
            }
            throw new HttpError(403,'Kaynak kapsamı dışında.');
        }
        switch($route){
            case 'warehouses':$this->render('warehouses',['title'=>'Depolar','rows'=>(new \KodPazar\Domain\WarehouseOperations($db))->rows($t)]);return;
            case 'inventory':$this->render('inventory',['title'=>'Stok yönetimi','allocationStores'=>$this->user['role']==='owner'?$this->registry->connections($t,'marketplace'):[],'allocations'=>$this->user['role']==='owner'?(new \KodPazar\Domain\StockAllocations($db))->rows($t):[],'manualReservations'=>(new \KodPazar\Domain\ManualReservations($db))->rows($t),'damaged'=>(new \KodPazar\Domain\DamagedInventory($db))->rows($t),'damagedMovements'=>(new \KodPazar\Domain\DamagedInventory($db))->movements($t),'variants'=>$this->variants(),'warehouses'=>$this->rows('warehouses'),'rows'=>$db->all('SELECT i.*,v.sku,w.name warehouse,COALESCE(p.minimum_stock,0) minimum_stock,COALESCE(p.safety_stock,0) safety_stock FROM inventory i JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id JOIN warehouses w ON w.tenant_id=i.tenant_id AND w.id=i.warehouse_id LEFT JOIN inventory_policies p ON p.tenant_id=i.tenant_id AND p.variant_id=i.variant_id AND p.warehouse_id=i.warehouse_id WHERE i.tenant_id=?',[$t]),'movements'=>(new \KodPazar\Domain\StockTransfer($db))->movements($t,$_GET)]);return;
            default:throw new HttpError(404,'Sayfa bulunamadı.');
        }
    }

    public function mutate(string $route): array
    {
        $p=$_POST;$t=$this->tenant;$db=$this->db;$action=(string)($p['action']??'');
        if($route==='inventory'){
            // Validate before casting: a malformed warehouse ID or quantity must not become a valid mutation.
            if(!is_string($p['action']??''))throw new HttpError(422,'Geçersiz stok işlemi.');
            $action=$action===''?'adjust':$action;
            $fields=[
                'adjust'=>['variant_id','warehouse_id'],'transfer'=>['variant_id','warehouse_id','to_id'],
                'reserve'=>['variant_id','warehouse_id'],'release'=>['variant_id','warehouse_id'],
                'reserve-timed'=>['variant_id','warehouse_id'],'release-timed'=>['id'],
                'damaged'=>['variant_id','warehouse_id'],'stock-import'=>[],
                'count'=>['variant_id','warehouse_id'],'policy'=>['variant_id','warehouse_id'],
                'allocate-store'=>['variant_id','warehouse_id','connection_id'],'transfer-store'=>['variant_id','warehouse_id','to_id','connection_id'],
            ];
            if(!isset($fields[$action]))throw new HttpError(isset($this->user['resource_scope'])?403:405,'Stok işlemi desteklenmiyor.');
            $p['action']=$action;
            foreach($fields[$action] as $field)$p[$field]=ApiInput::integer($p[$field]??null,$field);
            if(in_array($action,['transfer','reserve','release','reserve-timed','damaged','transfer-store','count','allocate-store'],true))
                $p['quantity']=ApiInput::integer($p['quantity']??null,'quantity',in_array($action,['count','allocate-store'],true)?0:1,2147483647);
            if($action==='reserve-timed')$p['minutes']=ApiInput::integer($p['minutes']??null,'minutes',5,10080);
            if($action==='adjust')$p['delta']=ApiInput::signedInteger($p['delta']??null,'delta',-2147483647,2147483647);
            if($action==='policy')foreach(['minimum_stock','safety_stock'] as $field)$p[$field]=ApiInput::integer($p[$field]??null,$field,0,2147483647);
        }
        if(isset($this->user['resource_scope'])){if($route!=='inventory')throw new HttpError(403,'Depo yönetimi yetkisi yok.');(new \KodPazar\Core\StaffResourceScope($db,$this->registry))->enforceInventory($this->user,$p);if($action==='adjust')$action='';}
        if(in_array($route,['warehouses'],true)&&$action==='delete'){(new \KodPazar\Domain\CatalogRemoval($db))->named($t,$route,(int)$p['id']);return [];}
        if($route==='warehouses'&&$action==='rename'){(new \KodPazar\Domain\WarehouseOperations($db))->save($t,(int)$p['id'],$p,(int)$this->user['id']);return [];}
        if(in_array($route,['warehouses'],true)){$name=trim((string)$p['name']);if($name===''||strlen($name)>180)throw new \InvalidArgumentException('Ad zorunlu.');if($action==='rename')$db->execute('UPDATE '.$route.' SET name=? WHERE tenant_id=? AND id=?',[$name,$t,(int)$p['id']]);else $db->transaction(function()use($db,$route,$t,$name){if($route==='warehouses')(new \KodPazar\Core\PlanLimits($db))->enforce($t,'warehouses');$db->execute('INSERT INTO '.$route.'(tenant_id,name) VALUES(?,?)',[$t,$name]);});return [];}
        if($route==='inventory'&&in_array($action,['allocate-store','transfer-store'],true)){
            Auth::requireRole($this->user,['owner']);
            $service=new \KodPazar\Domain\StockAllocations($db);$quantity=\KodPazar\Domain\WarehouseOperations::quantity($p['quantity']??'');
            if($action==='allocate-store')$service->save($t,(int)$p['variant_id'],(int)$p['warehouse_id'],(int)$p['connection_id'],$quantity,$this->user,$this->registry);
            else $service->transfer($t,(int)$p['variant_id'],(int)$p['warehouse_id'],(int)$p['to_id'],(int)$p['connection_id'],$quantity,$this->user,$this->registry);
            return [];
        }
        if($route==='inventory'&&$action==='reserve-timed'){
            (new \KodPazar\Domain\ManualReservations($db))->create($t,(int)$p['variant_id'],(int)$p['warehouse_id'],(int)$p['quantity'],(int)$p['minutes'],(int)$this->user['id']);
            return [];
        }
        if($route==='inventory'&&$action==='release-timed'){
            (new \KodPazar\Domain\ManualReservations($db))->release($t,(int)$p['id'],false,(int)$this->user['id']);
            return [];
        }
        if($route==='inventory'&&$action==='damaged'){
            (new \KodPazar\Domain\DamagedInventory($db))->move($t,(int)$p['variant_id'],(int)$p['warehouse_id'],\KodPazar\Domain\WarehouseOperations::quantity($p['quantity']??''),(string)$p['operation'],(int)$this->user['id']);
            return [];
        }
        if($route==='inventory'&&$action==='stock-import'){
            $file=$_FILES['stock_file']??[];
            if(($file['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name']))throw new HttpError(422,'XLSX dosyası seçin.');
            (new \KodPazar\Domain\StockTransfer($db))->import($t,$file['tmp_name'],(int)$this->user['id'],$this->user['resource_scope']['ids']??null);
            return [];
        }
        if($route==='inventory'&&in_array($action,['count','policy'],true)){
            $ops=new \KodPazar\Domain\WarehouseOperations($db);
            if($action==='count')$ops->countStock($t,(int)$p['variant_id'],(int)$p['warehouse_id'],\KodPazar\Domain\WarehouseOperations::quantity($p['quantity']??''),(int)$this->user['id']);
            else $ops->policy($t,(int)$p['variant_id'],(int)$p['warehouse_id'],\KodPazar\Domain\WarehouseOperations::quantity($p['minimum_stock']??''),\KodPazar\Domain\WarehouseOperations::quantity($p['safety_stock']??''),(int)$this->user['id']);
            return [];
        }
        if($route==='inventory'){$stock=new Inventory($db);if($action==='reserve'||$action==='release'){ $quantity=(int)$p['quantity'];if($quantity<1)throw new \InvalidArgumentException('Miktar pozitif olmalıdır.');(new Reservations($db))->adjust($t,(int)$p['variant_id'],(int)$p['warehouse_id'],$action==='reserve'?$quantity:-$quantity,(int)$this->user['id']);return [];}if($action==='transfer')$stock->transfer($t,(int)$p['variant_id'],(int)$p['warehouse_id'],(int)$p['to_id'],(int)$p['quantity'],(int)$this->user['id']);else $stock->adjust($t,(int)$p['variant_id'],(int)$p['warehouse_id'],(int)$p['delta'],'manual',(int)$this->user['id']);return [];}
        throw new HttpError(405,'İşlem desteklenmiyor.');
    }
}
