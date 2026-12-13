<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\{ApiAudit,Database,HttpError,PlanLimits};
use KodPazar\Domain\{Attributes,Catalog,CatalogOperations,CatalogRemoval,Categories,Fulfillment,Orders,ReturnRequests,WarehouseOperations};
use KodPazar\Modules\Registry;

final class ApiResources
{
    public const METHODS=[
        'products'=>['GET','POST','PATCH','DELETE'],'orders'=>['GET','POST'],'stock'=>['GET','POST'],
        'categories'=>['GET','POST','PATCH','DELETE'],'brands'=>['GET','POST','PATCH','DELETE'],
        'attributes'=>['GET','POST','PATCH','DELETE'],'variants'=>['GET','POST','PATCH','DELETE'],
        'warehouses'=>['GET','POST','PATCH','DELETE'],'returns'=>['GET','POST'],
        'documents'=>['GET','POST'],'shipments'=>['GET','POST'],
    ];

    public function __construct(private Database $db,private array $config) {}

    public function rows(int $tenant,string $resource,int $after): array
    {
        if($resource==='brands'&&(new \KodPazar\Domain\GlobalCatalogPolicy($this->db))->locked())return $this->db->all('SELECT id,name FROM global_catalog_brands WHERE active=1 AND id>? ORDER BY id LIMIT 100',[$after]);
        if($resource==='categories'&&(new \KodPazar\Domain\GlobalCatalogPolicy($this->db))->locked())return $this->db->all('SELECT id,name,parent_id,selectable,source_key FROM global_catalog_categories WHERE active=1 AND id>? ORDER BY id LIMIT 100',[$after]);
        $sql=[
            'products'=>'SELECT p.id,p.sku,p.name,p.description,p.price,p.active,p.category_id,p.brand_id,g.category_id global_category_id,b.brand_id global_brand_id FROM products p LEFT JOIN global_catalog_product_categories g ON g.tenant_id=p.tenant_id AND g.product_id=p.id LEFT JOIN global_catalog_product_brands b ON b.tenant_id=p.tenant_id AND b.product_id=p.id WHERE p.tenant_id=? AND p.id>? ORDER BY p.id LIMIT 100',
            'orders'=>'SELECT id,source,external_id,status,total,created_at FROM orders WHERE tenant_id=? AND id>? ORDER BY id LIMIT 100',
            'stock'=>'SELECT v.id,v.sku,COALESCE(SUM(GREATEST(0,i.quantity-i.reserved)),0) available FROM variants v LEFT JOIN inventory i ON i.tenant_id=v.tenant_id AND i.variant_id=v.id WHERE v.tenant_id=? AND v.id>? GROUP BY v.id,v.sku ORDER BY v.id LIMIT 100',
            'categories'=>'SELECT c.id,c.name,p.parent_id FROM categories c LEFT JOIN category_parents p ON p.tenant_id=c.tenant_id AND p.category_id=c.id WHERE c.tenant_id=? AND c.id>? ORDER BY c.id LIMIT 100',
            'brands'=>'SELECT id,name FROM brands WHERE tenant_id=? AND id>? ORDER BY id LIMIT 100',
            'variants'=>'SELECT id,product_id,sku,barcode,price,attributes FROM variants WHERE tenant_id=? AND id>? ORDER BY id LIMIT 100',
            'warehouses'=>'SELECT w.id,w.name,p.address,p.city,p.district,p.postcode,p.phone,COALESCE(p.priority,100) priority FROM warehouses w LEFT JOIN warehouse_profiles p ON p.tenant_id=w.tenant_id AND p.warehouse_id=w.id WHERE w.tenant_id=? AND w.id>? ORDER BY w.id LIMIT 100',
            'returns'=>'SELECT id,item_id,quantity,reason,status FROM return_requests WHERE tenant_id=? AND id>? ORDER BY id LIMIT 100',
        ][$resource]??null;
        if($resource==='attributes'){
            if((new \KodPazar\Domain\GlobalCatalogPolicy($this->db))->locked()){
                $rows=$this->db->all('SELECT id,name,data_type FROM global_catalog_attributes WHERE active=1 AND id>? ORDER BY id LIMIT 100',[$after]);
                foreach($rows as &$row){
                    $row['values']=$this->db->all('SELECT id,attribute_id,name FROM global_catalog_values WHERE attribute_id=? AND active=1 ORDER BY id',[$row['id']]);
                    $row['category_rules']=$this->db->all('SELECT category_id,required,variation FROM global_catalog_category_attributes WHERE attribute_id=? AND active=1 ORDER BY category_id',[$row['id']]);
                    $row['variation']=false;
                }
                unset($row);return $rows;
            }
            return (new Attributes($this->db))->page($tenant,$after);
        }
        if(in_array($resource,['documents','shipments'],true)){
            $registry=new Registry($this->db,$this->config);
            $ids=array_column($registry->connections($tenant,$resource==='documents'?'invoice':'shipping'),'id');
            if(!$ids)return [];
            $marks=implode(',',array_fill(0,count($ids),'?'));
            return $this->db->all("SELECT id,order_id,connection_id,status,external_id FROM $resource WHERE tenant_id=? AND id>? AND connection_id IN ($marks) ORDER BY id LIMIT 100",[$tenant,$after,...$ids]);
        }
        if(!$sql)throw new HttpError(404,'API kaynağı bulunamadı.');
        $rows=$this->db->all($sql,[$tenant,$after]);
        if($resource==='variants'){
            foreach($rows as &$row){
                $row['global_variant_values']=(object)array_column($this->db->all('SELECT attribute_id,value_id FROM global_catalog_variant_values WHERE tenant_id=? AND variant_id=?',[$tenant,$row['id']]),'value_id','attribute_id');
            }
            unset($row);
        }
        return $rows;
    }

    public function readAuthorized(int $tenant,string $resource,int $after,int $token): array
    {
        return $this->db->transaction(function()use($tenant,$resource,$after,$token){
            if(!$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1 FOR SHARE',[$tenant]))throw new HttpError(403,'Aktif firma gerekli.');
            ApiAudit::authorize($this->db,$tenant,$token,$resource.'.read');
            if(\KodPazar\Core\Mode::packages($this->config)&&(new \KodPazar\Domain\SubscriptionLifecycle($this->db))->accessCurrent($tenant)==='blocked')throw new HttpError(403,'Abonelik yenilemesi gerekli.');
            return $this->rows($tenant,$resource,$after);
        });
    }

    private function id(array $input,string $key='id'): int
    {
        return ApiInput::integer($input[$key]??null,$key);
    }

    private function name(array $input): string
    {
        $name=trim((string)($input['name']??''));
        if($name===''||strlen($name)>180)throw new HttpError(422,'Ad zorunlu.');
        return $name;
    }

    private function row(int $tenant,string $table,int $id): array
    {
        $row=$this->db->one("SELECT * FROM $table WHERE tenant_id=? AND id=? FOR UPDATE",[$tenant,$id]);
        if(!$row)throw new HttpError(404,'Kayıt bulunamadı.');
        return $row;
    }

    public function mutate(int $tenant,string $resource,string $method,array $input,?int $apiToken=null): array
    {
        if($method==='GET'||!in_array($method,self::METHODS[$resource]??[],true))throw new HttpError(405,'Yöntem desteklenmiyor.');
        if(in_array($resource,['categories','attributes','brands'],true))(new \KodPazar\Domain\GlobalCatalogPolicy($this->db))->denyLegacyWrite();
        $input=ApiMutationInput::validate($resource,$input);
        return $this->db->transaction(function()use($tenant,$resource,$method,$input,$apiToken){
            if(!$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE',[$tenant]))throw new HttpError(403,'Aktif firma gerekli.');
            if($apiToken!==null&&\KodPazar\Core\Mode::packages($this->config)&&!$this->db->one("SELECT s.tenant_id FROM subscriptions s JOIN plans p ON p.id=s.plan_id AND p.active=1 WHERE s.tenant_id=? AND s.status IN ('active','trial') AND (s.ends_at IS NULL OR s.ends_at>NOW()) FOR SHARE",[$tenant]))throw new HttpError(403,'Aktif abonelik gerekli.');
            return ApiAudit::within($this->db,$tenant,$apiToken,$resource.'.write',fn()=>$this->write($tenant,$resource,$method,$input));
        });
    }

    private function write(int $tenant,string $resource,string $method,array $input): array
    {
        $catalog=new Catalog($this->db,$this->config);
        $id=$method==='POST'?null:$this->id($input);
        switch($resource){
            case 'products':
                foreach(['category_id'=>'categories','brand_id'=>'brands'] as $field=>$table){
                    if(!empty($input[$field]))$this->row($tenant,$table,(int)$input[$field]);
                }
                if($method==='POST'){
                    foreach(['name','sku','price','cost'] as $key)if(!isset($input[$key]))throw new HttpError(422,$key.' gerekli.');
                    $id=$catalog->create($tenant,$input);
                }elseif($method==='PATCH'){
                    $row=$this->row($tenant,'products',$id);
                    if(isset($input['specs']))$input['specs']+=(new \KodPazar\Domain\ProductSpecs($this->db))->read($tenant,$id);
                    $catalog->update($tenant,$id,array_intersect_key($input,array_flip(['name','description','category_id','brand_id','cost','price','specs','global_category_id','global_brand_id']))+$row);
                    if(array_key_exists('active',$input)){
                        if(!is_bool($input['active']))throw new HttpError(422,'active boolean olmalı.');
                        (new CatalogOperations($this->db))->active($tenant,$id,$input['active']);
                    }
                }else (new CatalogOperations($this->db))->active($tenant,$id,false);
                break;
            case 'orders':
                $id=(new Orders($this->db))->recordMany($tenant,'api',(string)($input['external_id']??''),$input['lines'],$input,(string)($input['status']??'pending'));
                break;
            case 'stock':
                $id=$this->id($input,'variant_id');
                $warehouse=$this->id($input,'warehouse_id');
                $quantity=ApiInput::integer($input['quantity']??null,'quantity',0,2147483647);
                $this->row($tenant,'variants',$id);
                $this->row($tenant,'warehouses',$warehouse);
                (new WarehouseOperations($this->db))->countStock($tenant,$id,$warehouse,$quantity);
                break;
            case 'categories':
                if($method==='DELETE')(new CatalogRemoval($this->db))->named($tenant,'categories',$id);
                else{
                    $row=$id?$this->row($tenant,'categories',$id):[];
                    if($id)$row['parent_id']=$this->db->one('SELECT parent_id FROM category_parents WHERE tenant_id=? AND category_id=?',[$tenant,$id])['parent_id']??null;
                    $values=$input+$row;
                    $id=(new Categories($this->db))->save($tenant,$id,$this->name($values),(int)($values['parent_id']??0)?:null);
                }
                break;
            case 'brands':
            case 'warehouses':
                if($method==='DELETE')(new CatalogRemoval($this->db))->named($tenant,$resource,$id);
                else{
                    $row=$id?$this->row($tenant,$resource,$id):[];
                    if($resource==='warehouses'&&$id)$row+=($this->db->one('SELECT * FROM warehouse_profiles WHERE tenant_id=? AND warehouse_id=?',[$tenant,$id])??[]);
                    $values=$input+$row;$name=$this->name($values);
                    if($resource==='brands'){
                        $id=(new \KodPazar\Domain\Brands($this->db))->save($tenant,$id,$name);
                    }else{
                        if(!$id){
                            (new PlanLimits($this->db))->enforce($tenant,'warehouses');
                            $this->db->execute('INSERT INTO warehouses(tenant_id,name) VALUES(?,?)',[$tenant,$name]);$id=$this->db->id();
                        }
                        (new WarehouseOperations($this->db))->save($tenant,$id,$values);
                    }
                }
                break;
            case 'attributes':
                $service=new Attributes($this->db);
                if($method==='POST'){
                    if(isset($input['attribute_id'])){
                        $attribute=$this->id($input,'attribute_id');
                        $this->row($tenant,'catalog_attributes',$attribute);
                        $id=$service->value($tenant,$attribute,$this->name($input));
                    }else $id=$service->create($tenant,$this->name($input),($input['is_variant']??false)===true);
                }else{
                    $kind=$input['kind']??'attribute';
                    if(!in_array($kind,['attribute','attribute_value'],true))throw new HttpError(422,'Geçersiz nitelik türü.');
                    if($method==='PATCH')$service->rename($tenant,$kind,$id,$this->name($input));
                    else{
                        // Existing assignments must not be silently removed, including category rules.
                        $table=$kind==='attribute'?'catalog_attributes':'catalog_attribute_values';
                        $this->row($tenant,$table,$id);
                        $dependencies=$kind==='attribute'
                            ? ['catalog_attribute_values'=>'attribute_id','category_attributes'=>'attribute_id','product_attribute_values'=>'attribute_id','variant_attribute_values'=>'attribute_id']
                            : ['product_attribute_values'=>'value_id','variant_attribute_values'=>'value_id'];
                        foreach($dependencies as $relation=>$column){
                            if($this->db->one("SELECT 1 FROM $relation WHERE tenant_id=? AND $column=? LIMIT 1",[$tenant,$id]))throw new HttpError(409,'Nitelik kullanılıyor; silinemez.');
                        }
                        $service->remove($tenant,$kind,$id);
                    }
                }
                break;
            case 'variants':
                if($method==='POST'){
                    $product=$this->id($input,'product_id');
                    foreach(['sku','price'] as $key)if(!isset($input[$key]))throw new HttpError(422,$key.' gerekli.');
                    if(is_array($input['attributes']??null))$input['attributes']=json_encode($input['attributes'],JSON_THROW_ON_ERROR);
                    $catalog->addVariant($tenant,$product,$input);
                    $id=(int)$this->db->one('SELECT id FROM variants WHERE tenant_id=? AND product_id=? AND sku=?',[$tenant,$product,trim((string)$input['sku'])])['id'];
                }else{
                    $row=$this->row($tenant,'variants',$id);$product=(int)$row['product_id'];
                    if($method==='DELETE')(new CatalogRemoval($this->db))->variant($tenant,$product,$id);
                    else{
                        if(is_array($input['attributes']??null))$input['attributes']=json_encode($input['attributes'],JSON_THROW_ON_ERROR);
                        $catalog->updateVariant($tenant,$product,$id,$input+$row);
                    }
                }
                break;
            case 'returns':
                $id=(new ReturnRequests($this->db))->create($tenant,$this->id($input,'order_item_id'),$input['quantity'],(string)($input['reason']??''),(string)($input['note']??''));
                break;
            case 'documents':
            case 'shipments':
                $registry=new Registry($this->db,$this->config);
                $connection=$this->id($input,'connection_id');
                $account=null;foreach($registry->connections($tenant,$resource==='documents'?'invoice':'shipping') as $c)if((int)$c['id']===$connection)$account=$c;
                if(!$account)throw new HttpError(404,'Bağlantı bulunamadı.');
                if(!$this->db->one('SELECT id FROM connections WHERE tenant_id=? AND id=? AND module_id=? AND active=1 FOR SHARE',[$tenant,$connection,$account['module_id']]))throw new HttpError(404,'Bağlantı bulunamadı.');
                $registry->lockEntitlements($tenant,$account['module_id']);
                $order=$this->id($input,'order_id');$kind=$resource==='documents'?(string)($input['kind']??''):'shipment';
                (new Fulfillment($this->db,$registry))->enqueue($tenant,$account['module_id'],$connection,$order,$kind);
                $id=(int)$this->db->one("SELECT id FROM $resource WHERE tenant_id=? AND connection_id=? AND order_id=? ORDER BY id DESC LIMIT 1",[$tenant,$connection,$order])['id'];
                break;
            default:throw new HttpError(404,'API kaynağı bulunamadı.');
        }
        ApiAudit::record($this->db,$tenant,'api.'.$resource.'.'.strtolower($method),$id);
        return ['id'=>$id];
    }
}
