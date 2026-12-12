<?php
declare(strict_types=1);
namespace KodPazar\Domain;
use KodPazar\Core\{Database,Mode,HttpError};
final class Catalog {
    private Database $db;private array $config;
    public function __construct(Database $db,array $config){$this->db=$db;$this->config=$config;}
    public static function money($v): string { $s=trim((string)$v);if(!preg_match('/^\d{1,12}(\.\d{1,2})?$/D',$s)) throw new \InvalidArgumentException('Geçersiz fiyat.');return $s; }
    public function create(int $tenant,array $input,bool $costDraft=false): int {
        $name=trim((string)$input['name']);$sku=trim((string)$input['sku']);if($name===''||$sku===''||strlen($name)>240||strlen($sku)>100) throw new \InvalidArgumentException('Ürün adı ve SKU zorunlu.');
        $cost=$costDraft?'0':self::money($input['cost']);$price=self::money($input['price']);
        return $this->db->transaction(function()use($tenant,$input,$name,$sku,$cost,$price,$costDraft){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            if(Mode::packages($this->config)) {$limit=$this->db->one('SELECT p.product_limit FROM plans p JOIN subscriptions s ON s.plan_id=p.id WHERE s.tenant_id=? AND p.active=1 AND s.status IN (\'active\',\'trial\') AND (s.ends_at IS NULL OR s.ends_at>NOW())',[$tenant]);$count=$this->db->one('SELECT COUNT(*) n FROM products WHERE tenant_id=?',[$tenant]);if(!$limit||($limit['product_limit']!==null&&(int)$count['n']>=(int)$limit['product_limit'])) throw new HttpError(403,'Ürün limiti veya abonelik durumu uygun değil.');}
            $policy=new GlobalCatalogPolicy($this->db);
            $policy->assertCreate(GlobalProductCatalog::inputId($input['global_category_id']??null),$input['category_id']??null);
            $policy->assertCategoryChange(null,$input['brand_id']??null);
            (new \KodPazar\Core\PlanLimits($this->db))->enforce($tenant,'variants');
            $this->db->execute('INSERT INTO products(tenant_id,category_id,brand_id,sku,name,description,cost,price) VALUES(?,?,?,?,?,?,?,?)',[$tenant,(int)($input['category_id']??0)?:null,(int)($input['brand_id']??0)?:null,$sku,$name,DescriptionMarkup::sanitize((string)($input['description']??'')),$cost,$price]);$id=$this->db->id();
            $this->db->execute('INSERT INTO variants(tenant_id,product_id,sku,barcode,attributes,price) VALUES(?,?,?,?,?,?)',[$tenant,$id,$sku,trim((string)($input['barcode']??''))?:null,'{}',$price]);
            if($costDraft){
                $this->db->execute('UPDATE products SET active=0 WHERE tenant_id=? AND id=?',[$tenant,$id]);
                $this->db->execute('INSERT INTO catalog_cost_drafts(product_id,tenant_id) VALUES(?,?)',[$id,$tenant]);
            }
            $central=GlobalProductCatalog::inputId($input['global_category_id']??null);
            if($central!==null)(new GlobalProductCatalog($this->db))->assign($tenant,$id,$central);
            $brand=GlobalProductCatalog::inputId($input['global_brand_id']??null);
            if($brand!==null)(new GlobalCatalogBrands($this->db))->assign($tenant,$id,$brand);
            if(isset($input['specs']))(new ProductSpecs($this->db))->save($tenant,$id,$input['specs']);
            (new Events($this->db))->emit($tenant,'catalog.created',['product_id'=>$id]);return $id;
        });
    }
    public function addVariant(int $tenant,int $product,array $input): void {
        $sku=trim((string)$input['sku']);if($sku===''||strlen($sku)>100) throw new \InvalidArgumentException('SKU zorunlu.');
        $attrs=json_decode((string)($input['attributes']??'{}'),true,512,JSON_THROW_ON_ERROR);if(!is_array($attrs)) throw new \InvalidArgumentException('Geçersiz varyasyon.');
        $this->db->transaction(function()use($tenant,$product,$sku,$input,$attrs){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            if(!$this->db->one('SELECT id FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$product]))throw new HttpError(404,'Ürün bulunamadı.');
            (new GlobalCatalogPolicy($this->db))->assertVariantWrite($input,$attrs);
            $attributes=new Attributes($this->db);
            $selection=isset($input['attribute_values'])?$attributes->normalize($tenant,$product,$input['attribute_values'],true):null;
            if($selection)$attrs=$selection['labels'];
            $attributes->assertUnique($tenant,$product,$attrs);
            (new \KodPazar\Core\PlanLimits($this->db))->enforce($tenant,'variants');
            $this->db->execute('INSERT INTO variants(tenant_id,product_id,sku,barcode,attributes,price) VALUES(?,?,?,?,?,?)',[$tenant,$product,$sku,trim((string)($input['barcode']??''))?:null,json_encode($attrs,JSON_THROW_ON_ERROR),self::money($input['price'])]);
            $variantId=$this->db->id();
            if($selection)$attributes->replace($tenant,$variantId,$selection['ids'],true);
            if(array_key_exists('global_variant_values',$input)){
                if(!is_array($input['global_variant_values'])||isset($input['attribute_values']))throw new HttpError(422,'Tek bir tanımlı varyasyon biçimi gerekli.');
                (new GlobalVariantCatalog($this->db))->save($tenant,$product,$variantId,$input['global_variant_values']);
            }
            if(isset($input['variant_cost']))(new ProductSpecs($this->db))->cost($tenant,$variantId,trim((string)$input['variant_cost']));
            (new SyncQueue($this->db))->forProduct($tenant,$product,'sync_price');
            (new SyncQueue($this->db))->forProduct($tenant,$product,'sync_stock');
            (new Events($this->db))->emit($tenant,'catalog.variant_added',['product_id'=>$product]);
        });
    }
    public function updateVariant(int $tenant, int $product, int $variant, array $input, ?int $actor=null): void {
        $sku = trim((string)($input['sku'] ?? ''));
        $barcode = trim((string)($input['barcode'] ?? ''));
        $attributes = json_decode((string)($input['attributes'] ?? '{}'), true, 512, JSON_THROW_ON_ERROR);
        if ($sku === '' || strlen($sku) > 100 || strlen($barcode) > 100 || !is_array($attributes)) {
            throw new \InvalidArgumentException('Geçersiz varyasyon.');
        }
        if (!$this->db->one('SELECT id FROM variants WHERE tenant_id=? AND product_id=? AND id=?', [$tenant, $product, $variant])) {
            throw new HttpError(404, 'Varyasyon bulunamadı.');
        }
        $this->db->transaction(function()use($sku,$barcode,$attributes,$input,$tenant,$product,$variant,$actor){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $this->db->one('SELECT id FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$product]);
            $previous=$this->db->one('SELECT sku,barcode,price,attributes FROM variants WHERE tenant_id=? AND product_id=? AND id=? FOR UPDATE',[$tenant,$product,$variant]);
            if(!$previous)throw new HttpError(404,'Varyasyon bulunamadı.');
            $previous['variant_cost']=$this->db->one('SELECT cost FROM variant_costs WHERE tenant_id=? AND variant_id=?',[$tenant,$variant])['cost']??null;
            $policy=new GlobalCatalogPolicy($this->db);
            if($policy->locked()){
                $legacy=json_decode($previous['attributes'],true,512,JSON_THROW_ON_ERROR);
                $policy->assertVariantWrite($input,$attributes,$legacy);
                $attributes=$legacy;
                unset($input['attribute_values']);
            }
            $service=new Attributes($this->db);
            $selection=isset($input['attribute_values'])?$service->normalize($tenant,$product,$input['attribute_values'],true):null;
            $managed=$service->selected($tenant,$variant,true);
            if($selection){
                if(!$selection['ids']&&!$managed)$attributes=json_decode($previous['attributes'],true,512,JSON_THROW_ON_ERROR);
                else $attributes=$selection['labels'];
                $service->assertUnique($tenant,$product,$attributes,$variant);
            }elseif($managed&&$attributes!==json_decode($previous['attributes'],true,512,JSON_THROW_ON_ERROR)){
                throw new HttpError(422,'Merkezi nitelikler ürün ekranından değiştirilmelidir.');
            }
            $service->assertUnique($tenant,$product,$attributes,$variant);
            $this->db->execute(
                'UPDATE variants SET sku=?,barcode=?,attributes=?,price=? WHERE tenant_id=? AND product_id=? AND id=?',
                [$sku, $barcode ?: null, json_encode($attributes, JSON_THROW_ON_ERROR), self::money($input['price']), $tenant, $product, $variant]
            );
            if($selection)$service->replace($tenant,$variant,$selection['ids'],true);
            if(array_key_exists('global_variant_values',$input)){
                if(!is_array($input['global_variant_values'])||isset($input['attribute_values']))throw new HttpError(422,'Tek bir tanımlı varyasyon biçimi gerekli.');
                (new GlobalVariantCatalog($this->db))->save($tenant,$product,$variant,$input['global_variant_values']);
            }
            if(isset($input['variant_cost']))(new ProductSpecs($this->db))->cost($tenant,$variant,trim((string)$input['variant_cost']));
            (new SyncQueue($this->db))->forProduct($tenant,$product,'sync_price');
            (new Events($this->db))->emit($tenant,'catalog.variant_updated',['product_id'=>$product,'variant_id'=>$variant]);
            $after=$this->db->one('SELECT sku,barcode,price,attributes FROM variants WHERE tenant_id=? AND product_id=? AND id=?',[$tenant,$product,$variant]);
            $after['variant_cost']=$this->db->one('SELECT cost FROM variant_costs WHERE tenant_id=? AND variant_id=?',[$tenant,$variant])['cost']??null;
            \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'variant',$variant,$previous,$after);
        });
    }
    public function update(int $tenant,int $id,array $input,?int $actor=null,bool $preserveCost=false): void {
        $name=trim((string)$input['name']);if($name===''||strlen($name)>240) throw new \InvalidArgumentException('Ürün adı zorunlu.');
        $this->db->transaction(function()use($name,$input,$tenant,$id,$actor,$preserveCost){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $before=$this->db->one('SELECT name,description,category_id,brand_id,cost,price FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$id]);
            if(!$before)throw new HttpError(404,'Ürün bulunamadı.');
            $policy=new GlobalCatalogPolicy($this->db);
            $policy->assertCategoryChange($before['category_id'],$input['category_id']??null);
            $policy->assertCategoryChange($before['brand_id'],$input['brand_id']??null);
            $this->db->execute('UPDATE products SET name=?,description=?,category_id=?,brand_id=?,cost=?,price=? WHERE tenant_id=? AND id=?',[$name,DescriptionMarkup::sanitize((string)$input['description']),(int)($input['category_id']??0)?:null,(int)($input['brand_id']??0)?:null,$preserveCost?$before['cost']:self::money($input['cost']),self::money($input['price']),$tenant,$id]);
            $newCategory=(int)($input['category_id']??0)?:null;
            if((int)$before['category_id']!==(int)$newCategory){
                $attributes=new Attributes($this->db);
                $attributes->normalize($tenant,$id,$attributes->selected($tenant,$id),false);
                foreach($this->db->all('SELECT id FROM variants WHERE tenant_id=? AND product_id=?',[$tenant,$id]) as $variant)$attributes->normalize($tenant,$id,$attributes->selected($tenant,(int)$variant['id'],true),true);
            }
            $central=GlobalProductCatalog::inputId($input['global_category_id']??null);
            if($central!==null)(new GlobalProductCatalog($this->db))->assign($tenant,$id,$central);
            $brand=GlobalProductCatalog::inputId($input['global_brand_id']??null);
            if($brand!==null)(new GlobalCatalogBrands($this->db))->assign($tenant,$id,$brand);
            if(!$preserveCost)$this->db->execute('DELETE FROM catalog_cost_drafts WHERE tenant_id=? AND product_id=?',[$tenant,$id]);
            if(isset($input['specs']))(new ProductSpecs($this->db))->save($tenant,$id,$input['specs']);
            (new SyncQueue($this->db))->forProduct($tenant,$id,'sync_price');
            (new Events($this->db))->emit($tenant,'catalog.updated',['product_id'=>$id]);
            $after=$this->db->one('SELECT name,description,category_id,brand_id,cost,price FROM products WHERE tenant_id=? AND id=?',[$tenant,$id]);
            \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'product',$id,$before,$after);
        });
    }
}
