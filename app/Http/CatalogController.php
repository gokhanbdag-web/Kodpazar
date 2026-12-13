<?php
declare(strict_types=1);
namespace KodPazar\Http;
use KodPazar\Core\{Database,Auth,Audit,Mode,HttpError};use KodPazar\Modules\Registry;use KodPazar\Domain\{Catalog,Inventory,Orders,Publishing,Fulfillment,Reservations,Mappings};
final class CatalogController extends TenantContext
{
    public function read(string $route): void
    {
        $t=$this->tenant;$db=$this->db;
        if(in_array($route,['categories','brands','attributes'],true)&&(new \KodPazar\Domain\GlobalCatalogPolicy($db))->locked()){
            $q=$_GET['q']??'';
            if(!is_string($q))throw new HttpError(422,'Geçersiz katalog araması.');
            $data=(new \KodPazar\Domain\GlobalCatalogBrowse($db))->page($route,$q,ApiInput::integer($_GET['after']??'0','after',0),ApiInput::integer($_GET['attribute_id']??'0','attribute_id',0));
            $this->render('global_catalog_browse',['title'=>['categories'=>'Merkezi kategoriler','brands'=>'Merkezi markalar','attributes'=>'Merkezi nitelikler'][$route]]+$data);return;
        }
        if($route==='product'&&isset($this->user['resource_scope'])){
            $data=(new \KodPazar\Domain\ScopedCatalog($db))->detail($t,(int)($_GET['id']??0),$this->user['resource_scope']);
            $this->render('product_scoped',['title'=>$data['product']['name']]+$data);return;
        }
        if($route==='products'&&(isset($this->user['resource_scope'])||!\KodPazar\Core\Permissions::cost($this->user))){
            $scope=$this->user['resource_scope']??null;
            $rows=(new \KodPazar\Domain\CatalogOperations($db))->search($t,$_GET,$scope);
            $warehouses=$this->rows('warehouses');$stores=$this->registry->connections($t,'marketplace');
            if($scope!==null){
                $warehouses=\KodPazar\Core\StaffResourceScope::filter($warehouses,$scope['mode']==='store'?[]:$scope['ids'],'id');
                $stores=\KodPazar\Core\StaffResourceScope::filter($stores,\KodPazar\Core\StaffResourceScope::stores($scope),'id');
            }
            $import=$_SESSION['catalog_import']??null;unset($_SESSION['catalog_import']);
            $this->render('products_no_cost',['centralLocked'=>(new \KodPazar\Domain\GlobalCatalogPolicy($db))->locked(),'globalCreateChoices'=>(new \KodPazar\Domain\GlobalProductCatalog($db))->search(is_string($_GET['global_q']??'')?($_GET['global_q']??''):''),'globalCreateQuery'=>is_string($_GET['global_q']??'')?($_GET['global_q']??''):'','globalBrandChoices'=>(new \KodPazar\Domain\GlobalCatalogBrands($db))->search(is_string($_GET['global_q']??'')?($_GET['global_q']??''):'') ,'title'=>'Ürünler','import'=>$import,'rows'=>array_map(static fn($r)=>array_intersect_key($r,array_flip(['id','sku','name','price','active','category','brand','cost_pending'])),$rows),'filterWarehouses'=>$warehouses,'filterStores'=>$stores,'categories'=>$scope===null?$this->rows('categories'):[],'brands'=>$scope===null?$this->rows('brands'):[]]);return;
        }
        if($route==='product'&&!\KodPazar\Core\Permissions::cost($this->user)){
            $id=(int)($_GET['id']??0);
            $product=$db->one('SELECT id,sku,name,description,category_id,brand_id,price FROM products WHERE tenant_id=? AND id=?',[$t,$id]);
            if(!$product)throw new HttpError(404,'Ürün bulunamadı.');
            $this->render('product_no_cost',['centralLocked'=>(new \KodPazar\Domain\GlobalCatalogPolicy($db))->locked(),'globalCatalog'=>\KodPazar\Core\Permissions::allows($this->user,'product',true)?(new \KodPazar\Domain\GlobalProductCatalog($db))->read($t,$id,is_string($_GET['global_q']??'')?($_GET['global_q']??''):''):[],'title'=>$product['name'],'product'=>$product,'variants'=>$db->all('SELECT id,sku,barcode,attributes,price FROM variants WHERE tenant_id=? AND product_id=? ORDER BY id',[$t,$id]),'categories'=>$this->rows('categories'),'brands'=>$this->rows('brands'),'attributeDefinitions'=>(new \KodPazar\Domain\Attributes($db))->eligible($t,$product['category_id']===null?null:(int)$product['category_id']),'productSelection'=>(new \KodPazar\Domain\Attributes($db))->selected($t,$id),'variantSelections'=>$db->all('SELECT a.* FROM variant_attribute_values a JOIN variants v ON v.tenant_id=a.tenant_id AND v.id=a.variant_id WHERE a.tenant_id=? AND v.product_id=?',[$t,$id])]);return;
        }
        switch($route){
            case 'attributes':$attributes=new \KodPazar\Domain\Attributes($db);$this->render('attributes',['centralLocked'=>(new \KodPazar\Domain\GlobalCatalogPolicy($db))->locked(),'title'=>'Ürün nitelikleri','attributes'=>$attributes->rows($t),'rules'=>$attributes->rules($t),'categories'=>$this->rows('categories')]);return;
            case 'categories':$this->render('categories',['centralLocked'=>(new \KodPazar\Domain\GlobalCatalogPolicy($db))->locked(),'title'=>'Kategoriler','rows'=>$this->rows('categories')]);return;
            case 'brands':$labels=['categories'=>'Kategoriler','brands'=>'Markalar','warehouses'=>'Depolar'];$this->render('named',['title'=>$labels[$route],'rows'=>$this->rows($route),'route'=>$route,'centralLocked'=>(new \KodPazar\Domain\GlobalCatalogPolicy($db))->locked()]);return;
            case 'products':$import=$_SESSION['catalog_import']??null;$publication=$_SESSION['bulk_publication']??null;unset($_SESSION['catalog_import'],$_SESSION['bulk_publication']);$this->render('products',['centralLocked'=>(new \KodPazar\Domain\GlobalCatalogPolicy($db))->locked(),'globalCreateChoices'=>(new \KodPazar\Domain\GlobalProductCatalog($db))->search(is_string($_GET['global_q']??'')?($_GET['global_q']??''):''),'globalCreateQuery'=>is_string($_GET['global_q']??'')?($_GET['global_q']??''):'','globalBrandChoices'=>(new \KodPazar\Domain\GlobalCatalogBrands($db))->search(is_string($_GET['global_q']??'')?($_GET['global_q']??''):'') ,'publication'=>$publication,'import'=>$import,'title'=>'Ürünler','rows'=>(new \KodPazar\Domain\CatalogOperations($db))->search($t,$_GET),'categories'=>$this->rows('categories'),'brands'=>$this->rows('brands'),'targets'=>$this->publishTargets(),'filterWarehouses'=>$this->rows('warehouses'),'filterStores'=>$this->registry->connections($t,'marketplace')]);return;
            case 'product':$id=(int)($_GET['id']??0);$product=$db->one('SELECT * FROM products WHERE tenant_id=? AND id=?',[$t,$id]);if(!$product)throw new HttpError(404,'Ürün bulunamadı.');$this->render('product',['centralLocked'=>(new \KodPazar\Domain\GlobalCatalogPolicy($db))->locked(),'globalCatalog'=>\KodPazar\Core\Permissions::allows($this->user,'product',true)?(new \KodPazar\Domain\GlobalProductCatalog($db))->read($t,$id,is_string($_GET['global_q']??'')?($_GET['global_q']??''):''):[],'title'=>$product['name'],'product'=>$product,'costPending'=>(bool)$db->one('SELECT product_id FROM catalog_cost_drafts WHERE tenant_id=? AND product_id=?',[$t,$id]),'providerForms'=>($this->user['role']??'')==='owner'?(new \KodPazar\Domain\ProviderProductFields($db,$this->registry))->forms($t,$id):[],'channelOverrides'=>array_map(fn($c)=>['connection'=>$c,'data'=>(new \KodPazar\Domain\ListingOperations($db,$this->registry))->overrides($t,$id,(int)$c['id'])+(new \KodPazar\Domain\ChannelPolicies($db,$this->registry))->read($t,$id,(int)$c['id'])],$this->publishTargets()),'specs'=>(new \KodPazar\Domain\ProductSpecs($db))->read($t,$id),'attributeDefinitions'=>(new \KodPazar\Domain\Attributes($db))->eligible($t,$product['category_id']===null?null:(int)$product['category_id']),'productSelection'=>(new \KodPazar\Domain\Attributes($db))->selected($t,$id),'variantSelections'=>$db->all('SELECT a.* FROM variant_attribute_values a JOIN variants v ON v.tenant_id=a.tenant_id AND v.id=a.variant_id WHERE a.tenant_id=? AND v.product_id=?',[$t,$id]),'imageResult'=>$_SESSION['image_upload_result']??null,'images'=>(new \KodPazar\Domain\ProductImages($db))->rows($t,$id),'variants'=>$db->all('SELECT v.*,vc.cost variant_cost FROM variants v LEFT JOIN variant_costs vc ON vc.tenant_id=v.tenant_id AND vc.variant_id=v.id WHERE v.tenant_id=? AND v.product_id=?',[$t,$id]),'categories'=>$this->rows('categories'),'brands'=>$this->rows('brands'),'targets'=>$this->publishTargets(),'listings'=>$this->visibleListings($id)]);unset($_SESSION['image_upload_result']);return;
            default:throw new HttpError(404,'Sayfa bulunamadı.');
        }
    }

    public function mutate(string $route): array
    {
        $p=$_POST;$t=$this->tenant;$db=$this->db;$action=(string)($p['action']??'');
        if(in_array($route,['categories','attributes','brands'],true))(new \KodPazar\Domain\GlobalCatalogPolicy($db))->denyLegacyWrite();
        if(isset($this->user['resource_scope']))throw new HttpError(403,'Kapsamlı katalog erişimi salt okunurdur.');
        if($route==='product'&&$action==='global-variant-generate'){
            $id=ApiInput::integer($p['id']??null,'id');
            $axes=$p['global_axes']??[];
            if(!is_array($axes))throw new HttpError(422,'Geçersiz varyasyon eksenleri.');
            (new \KodPazar\Domain\GlobalVariantGenerator($db,new Catalog($db,$this->config)))->generate($t,$id,$axes);
            \KodPazar\Core\Audit::record($db,$this->user,'catalog.global_variant_generate','product='.$id);
            return ['id'=>$id];
        }
        if($route==='product'&&in_array($action,['global-category','global-value','global-variant-values','global-brand'],true)){
            $id=ApiInput::integer($p['id']??null,'id');
            $central=new \KodPazar\Domain\GlobalProductCatalog($db);
            if($action==='global-category')$central->assign($t,$id,ApiInput::integer($p['global_category_id']??null,'global_category_id'));
            elseif($action==='global-brand')(new \KodPazar\Domain\GlobalCatalogBrands($db))->assign($t,$id,ApiInput::integer($p['global_brand_id']??null,'global_brand_id'));
            elseif($action==='global-value')$central->saveValue($t,$id,ApiInput::integer($p['attribute_id']??null,'attribute_id'),$p['global_value']??null);
            else{
                $values=$p['global_variant_values']??[];
                if(!is_array($values))throw new HttpError(422,'Geçersiz merkezi varyasyon değerleri.');
                (new \KodPazar\Domain\GlobalVariantCatalog($db))->save($t,$id,ApiInput::integer($p['variant_id']??null,'variant_id'),$values);
            }
            \KodPazar\Core\Audit::record($db,$this->user,'catalog.'.$action,'product='.$id);
            return ['id'=>$id];
        }
        if($route==='product'&&$action==='provider-fields'){
            if(($this->user['role']??'')!=='owner')throw new HttpError(403,'Bu işlem için firma sahibi yetkisi gerekli.');
            $id=(int)$p['id'];(new \KodPazar\Domain\ProviderProductFields($db,$this->registry))->save($t,$id,(int)$p['connection_id'],(int)($p['variant_id']??0),$p['provider_values']??[],(string)($p['schema_hash']??''));return ['id'=>$id];
        }
        if($route==='products'&&!\KodPazar\Core\Permissions::cost($this->user)){
            if($action==='import'&&!array_diff(array_keys($p),['_csrf','action','import_mode','import_kind'])){
                $this->importCatalog($p,true);return [];
            }
            if($action==='create'&&!array_diff(array_keys($p),['_csrf','action','name','sku','barcode','price','description','category_id','brand_id','global_category_id','global_brand_id'])){
                $id=(new Catalog($db,$this->config))->create($t,$p,true);
                return [];
            }
            if($action!=='sale-price'||array_diff(array_keys($p),['_csrf','action','id','price']))throw new HttpError(403,'Maliyet veya katalog işlem yetkisi yok.');
            (new \KodPazar\Domain\CatalogOperations($db))->price($t,[(int)$p['id']],(string)$p['price'],(int)$this->user['id']);return [];
        }
        if($route==='product'&&!\KodPazar\Core\Permissions::cost($this->user)){
            $id=(int)($p['id']??0);$catalog=new Catalog($db,$this->config);
            $fields=['_csrf','action','id'];
            if($action==='update'&&!array_diff(array_keys($p),array_merge($fields,['name','description','category_id','brand_id','price'])))$catalog->update($t,$id,$p,(int)$this->user['id'],true);
            elseif($action==='variant-generate'&&!array_diff(array_keys($p),array_merge($fields,['axes']))) (new \KodPazar\Domain\VariantGenerator($db,$catalog))->generate($t,$id,$p['axes']??[]);
            elseif($action==='attribute-save'&&!array_diff(array_keys($p),array_merge($fields,['attribute_values']))) (new \KodPazar\Domain\Attributes($db))->saveProduct($t,$id,$p['attribute_values']??[]);
            elseif(in_array($action,['variant-update','variant'],true)&&!array_diff(array_keys($p),array_merge($fields,['variant_id','sku','barcode','price','attributes','attribute_values','global_variant_values']))){
                if($action==='variant-update'){
                    $db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$t]);
                    $previous=$db->one('SELECT attributes FROM variants WHERE tenant_id=? AND product_id=? AND id=? FOR UPDATE',[$t,$id,(int)($p['variant_id']??0)]);
                    if(!$previous)throw new HttpError(404,'Varyasyon bulunamadı.');
                    $p['attributes']=$previous['attributes'];$catalog->updateVariant($t,$id,(int)$p['variant_id'],$p,(int)$this->user['id']);
                }else{unset($p['attributes']);$catalog->addVariant($t,$id,$p);}
            }else throw new HttpError(403,'Maliyet veya katalog işlem yetkisi yok.');
            return ['id'=>$id];
        }
        if(in_array($route,['categories','brands'],true)&&$action==='delete'){(new \KodPazar\Domain\CatalogRemoval($db))->named($t,$route,(int)$p['id']);return [];}
        if($route==='attributes'){
            $attributes=new \KodPazar\Domain\Attributes($db);
            if($action==='attribute-add')$attributes->create($t,(string)$p['name'],($p['variation']??'')==='1');
            elseif($action==='value-add')$attributes->value($t,(int)$p['attribute_id'],(string)$p['name']);
            elseif($action==='rename')$attributes->rename($t,(string)$p['kind'],(int)$p['id'],(string)$p['name'],(int)$this->user['id']);
            elseif($action==='remove')$attributes->remove($t,(string)$p['kind'],(int)$p['id']);
            elseif(in_array($action,['rule-save','rule-remove'],true))$attributes->rule($t,(int)$p['category_id'],(int)$p['attribute_id'],($p['required']??'')==='1',$action==='rule-remove');
            else throw new HttpError(405,'İşlem desteklenmiyor.');
            return [];
        }
        if($route==='categories'){(new \KodPazar\Domain\Categories($db))->save($t,$action==='rename'?(int)$p['id']:null,(string)$p['name'],(int)($p['parent_id']??0)?:null,(int)$this->user['id']);return [];}
        if($route==='brands'){
            if(!in_array($action,['','create','add','rename'],true))throw new HttpError(405,'İşlem desteklenmiyor.');
            (new \KodPazar\Domain\Brands($db))->save($t,$action==='rename'?(int)$p['id']:null,(string)$p['name'],(int)$this->user['id']);
            return [];
        }
        if($route==='products'&&in_array($action,['bulk-archive','bulk-activate','bulk-delete','bulk-publish'],true)){
            $bulk=new \KodPazar\Domain\BulkCatalog($db,$this->config);
            if($action==='bulk-delete')(new \KodPazar\Domain\CatalogRemoval($db))->products($t,$p['ids']??[]);
            elseif($action==='bulk-publish')$_SESSION['bulk_publication']=$bulk->publish($t,$p['ids']??[],$p['targets']??[]);
            else $bulk->archive($t,$p['ids']??[],$action==='bulk-activate',(int)$this->user['id']);
            return [];
        }
        if($route==='product'&&$action==='duplicate'){
            $new=(new \KodPazar\Domain\BulkCatalog($db,$this->config))->duplicate($t,(int)$p['id'],(string)$p['copy_sku']);
            return ['id'=>$new];
        }
        if($route==='products'&&$action==='bulk-price'){(new \KodPazar\Domain\CatalogOperations($db))->price($t,$p['ids']??[],(string)$p['bulk_price'],(int)$this->user['id']);return [];}
        if($route==='products'&&$action==='import'){
            $this->importCatalog($p,false);
            return [];
        }
        if($route==='products'){
            if(!in_array($action,['','create'],true))throw new HttpError(405,'İşlem desteklenmiyor.');
            $db->transaction(function()use($db,$t,$p){$id=(new Catalog($db,$this->config))->create($t,$p);$targets=$p['targets']??[];if($targets)(new Publishing($db,$this->registry))->queue($t,$id,$targets,$p['prices']??[]);});return [];
        }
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
        if($route==='product'){$id=(int)$p['id'];$catalog=new Catalog($db,$this->config);if($action==='channel-price-rule')(new \KodPazar\Domain\ChannelPolicies($db,$this->registry))->savePrice($t,$id,(int)$p['connection_id'],($p['enabled']??'')==='1',$p,(int)$this->user['id']);elseif($action==='channel-stock-cap')(new \KodPazar\Domain\ChannelPolicies($db,$this->registry))->saveStock($t,$id,(int)$p['connection_id'],$p['caps']??[],(int)$this->user['id']);elseif($action==='channel-price')(new \KodPazar\Domain\ChannelPricing($db,$this->registry))->apply($t,$id,(int)$p['connection_id'],(string)$p['fixed'],(string)$p['commission'],(string)$p['margin']);elseif($action==='listing-content')(new \KodPazar\Domain\ListingOperations($db,$this->registry))->content($t,$id,(int)$p['connection_id'],(string)$p['title'],(string)$p['description'],$p['variant_prices']??[]);elseif($action==='listing-operation')(new \KodPazar\Domain\ListingOperations($db,$this->registry))->queue($t,$id,(int)$p['connection_id'],(string)$p['operation']);elseif($action==='active')(new \KodPazar\Domain\CatalogOperations($db))->active($t,$id,($p['active']??'')==='1',(int)$this->user['id']);elseif($action==='attribute-save')(new \KodPazar\Domain\Attributes($db))->saveProduct($t,$id,$p['attribute_values']??[]);elseif($action==='variant-generate')(new \KodPazar\Domain\VariantGenerator($db,$catalog))->generate($t,$id,$p['axes']??[]);elseif($action==='variant')$catalog->addVariant($t,$id,$p);elseif($action==='variant-delete')(new \KodPazar\Domain\CatalogRemoval($db))->variant($t,$id,(int)$p['variant_id']);elseif($action==='variant-update'){$p['attribute_values']=$p['attribute_values']??[];$catalog->updateVariant($t,$id,(int)$p['variant_id'],$p,(int)$this->user['id']);}elseif($action==='publish')(new Publishing($db,$this->registry))->queue($t,$id,$p['targets']??[],$p['prices']??[]);elseif($action==='update')$catalog->update($t,$id,$p,(int)$this->user['id']);else throw new HttpError(405,'İşlem desteklenmiyor.');return ['id'=>$id];}
        throw new HttpError(405,'İşlem desteklenmiyor.');
    }
    private function importCatalog(array $input,bool $withoutCost): void
    {
        $file=$_FILES['catalog']??[];
        if(($file['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name']))throw new HttpError(422,'CSV veya XLSX dosyası seçin.');
        $kind=$input['import_kind']??'products';
        if(!in_array($kind,$withoutCost?['products','central-variants']:['products','variants','central-variants'],true))throw new HttpError(422,'Geçersiz aktarım türü.');
        $format=strtolower(pathinfo((string)$file['name'],PATHINFO_EXTENSION));
        if(!in_array($format,['csv','xlsx'],true))throw new HttpError(422,'CSV veya XLSX dosyası seçin.');
        $_SESSION['catalog_import']=(new \KodPazar\Domain\CatalogTransfer($this->db,$this->config))->import($this->tenant,$file['tmp_name'],$format,($input['import_mode']??'create')==='update',$kind!=='products',$withoutCost,$kind==='central-variants');
    }
}
