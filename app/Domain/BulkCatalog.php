<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\Registry;

final class BulkCatalog
{
    public function __construct(private Database $db,private array $config) {}

    public static function ids(array $ids): array
    {
        foreach($ids as $id)if(!is_int($id)&&(!is_string($id)||!preg_match('/^[1-9][0-9]*$/D',$id)||(string)(int)$id!==$id))throw new \InvalidArgumentException('Geçersiz kayıt kimliği.');
        $ids=array_values(array_unique(array_map('intval',$ids)));
        if(!$ids||count($ids)>50||min($ids)<1)throw new \InvalidArgumentException('1–50 geçerli ürün seçin.');
        sort($ids);
        return $ids;
    }

    public function archive(int $tenant,array $ids,bool $active,?int $actor=null): void
    {
        $ids=self::ids($ids);
        $this->db->transaction(function()use($tenant,$ids,$active,$actor){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            foreach($ids as $id)(new CatalogOperations($this->db))->active($tenant,$id,$active,$actor);
        });
    }

    public function publish(int $tenant,array $ids,array $targets): array
    {
        $ids=self::ids($ids);
        $targets=self::ids($targets);
        if(count($ids)*count($targets)>250)throw new \InvalidArgumentException('Tek işlemde en fazla 250 ürün/mağaza çifti.');
        $registry=new Registry($this->db,$this->config);
        $allowed=array_map('intval',array_column($registry->connections($tenant,'marketplace'),'id'));
        if(array_diff($targets,$allowed))throw new HttpError(403,'Mağaza yetkisi bulunamadı.');
        $service=new Publishing($this->db,$registry);
        $queued=0;$errors=[];
        foreach($ids as $id)foreach($targets as $target){
            try{$queued+=$service->queue($tenant,$id,[$target]);}
            catch(HttpError|\InvalidArgumentException $e){$errors[]=['product'=>$id,'connection'=>$target,'message'=>$e->getMessage()];}
        }
        return ['queued'=>$queued,'errors'=>$errors];
    }

    /** Copy catalog data only. Never copy barcode, stock, external identities or financial history. */
    public function duplicate(int $tenant,int $source,string $sku): int
    {
        $sku=trim($sku);
        if($sku===''||strlen($sku)>70)throw new \InvalidArgumentException('Yeni SKU 1–70 bayt olmalıdır.');
        return $this->db->transaction(function()use($tenant,$source,$sku){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $p=$this->db->one('SELECT * FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$source]);
            if(!$p)throw new HttpError(404,'Ürün bulunamadı.');
            $catalog=new Catalog($this->db,$this->config);
            $specs=new ProductSpecs($this->db);
            $attrs=new Attributes($this->db);
            $draft=(bool)$this->db->one('SELECT product_id FROM catalog_cost_drafts WHERE tenant_id=? AND product_id=?',[$tenant,$source]);
            $central=$this->db->one('SELECT category_id FROM global_catalog_product_categories WHERE tenant_id=? AND product_id=?',[$tenant,$source]);
            $locked=(new GlobalCatalogPolicy($this->db))->locked();
            $id=$catalog->create($tenant,['sku'=>$sku,'name'=>$p['name'],'description'=>$p['description'],'cost'=>$p['cost'],'price'=>$p['price'],'category_id'=>$locked?null:$p['category_id'],'global_category_id'=>$central['category_id']??null,'brand_id'=>$locked?null:$p['brand_id'],'specs'=>$specs->read($tenant,$source)],$draft);
            if(!$locked)$attrs->saveProduct($tenant,$id,$attrs->selected($tenant,$source));
            elseif($locked){
                $state=(new GlobalCatalogLegacyValues($this->db))->reconcile($tenant,$source,false);
                if(!$state['ready']||$state['pending_writes']||!(new GlobalCatalogBrands($this->db))->legacy($tenant,$source,false))throw new HttpError(409,'Eski ürün nitelikleri ve marka önce uzlaştırılmalı.');
            }
            $brand=$this->db->one('SELECT brand_id FROM global_catalog_product_brands WHERE tenant_id=? AND product_id=?',[$tenant,$source]);
            if($brand)(new GlobalCatalogBrands($this->db))->assign($tenant,$id,(int)$brand['brand_id']);
            if($central){
                $service=new GlobalProductCatalog($this->db);
                $service->assign($tenant,$id,(int)$central['category_id']);
                foreach($this->db->all('SELECT attribute_id,value_id,text_value FROM global_catalog_product_values WHERE tenant_id=? AND product_id=?',[$tenant,$source]) as $selection)$service->saveValue($tenant,$id,(int)$selection['attribute_id'],(string)($selection['value_id']??$selection['text_value']));
            }
            $base=(int)$this->db->one('SELECT id FROM variants WHERE tenant_id=? AND product_id=?',[$tenant,$id])['id'];
            $rows=$this->db->all('SELECT v.*,c.cost variant_cost FROM variants v LEFT JOIN variant_costs c ON c.tenant_id=v.tenant_id AND c.variant_id=v.id WHERE v.tenant_id=? AND v.product_id=? ORDER BY v.id',[$tenant,$source]);
            $globalSelections=(new GlobalVariantCatalog($this->db))->selections($tenant,$source);
            foreach($rows as $i=>$v){
                $input=['sku'=>$i===0?$sku:$sku.'-'.($i+1),'price'=>$v['price'],'attributes'=>$v['attributes'],'variant_cost'=>$v['variant_cost']??''];
                $selection=$attrs->selected($tenant,(int)$v['id'],true);
                if(!$locked&&$selection)$input['attribute_values']=$selection;
                if($locked)$input['attributes']='{}';
                if(isset($globalSelections[(int)$v['id']])&&($locked||!$selection))$input['global_variant_values']=$globalSelections[(int)$v['id']];
                if($locked&&$selection&&!isset($input['global_variant_values']))throw new HttpError(409,'Eski varyasyon nitelikleri önce uzlaştırılmalı.');
                if($i===0)$catalog->updateVariant($tenant,$id,$base,$input);
                else $catalog->addVariant($tenant,$id,$input);
            }
            (new CatalogOperations($this->db))->active($tenant,$id,false);
            return $id;
        });
    }
}
