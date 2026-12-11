<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

/** Bounded, atomic generation of central variant combinations. */
final class GlobalVariantGenerator
{
    public function __construct(private Database $db,private Catalog $catalog){}

    public function generate(int $tenant,int $product,array $axes): int
    {
        $clean=[];
        foreach($axes as $attribute=>$values){
            if(!is_array($values))throw new HttpError(422,'Varyasyon değerleri liste olmalıdır.');
            if(!$values)continue;
            $a=GlobalProductCatalog::inputId($attribute);
            if($a===null)throw new HttpError(422,'Nitelik kimliği gerekli.');
            foreach($values as $value){
                $v=GlobalProductCatalog::inputId($value);
                if($v===null)throw new HttpError(422,'Değer kimliği gerekli.');
                $clean[$a][]=$v;
            }
        }
        $combinations=VariantGenerator::combinations($clean);
        return $this->db->transaction(function()use($tenant,$product,$combinations){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $p=$this->db->one('SELECT sku,price FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$product]);
            if(!$p)throw new HttpError(404,'Ürün bulunamadı.');
            $service=new GlobalVariantCatalog($this->db);
            $existing=$this->db->all('SELECT id,sku,barcode,price,attributes FROM variants WHERE tenant_id=? AND product_id=? ORDER BY id FOR UPDATE',[$tenant,$product]);
            $selected=$service->selections($tenant,$product);$seen=[];$base=null;
            foreach($existing as $v){
                $id=(int)$v['id'];
                if(isset($selected[$id])){
                    $values=$selected[$id];ksort($values,SORT_NUMERIC);
                    $seen[json_encode($values,JSON_THROW_ON_ERROR)]=true;continue;
                }
                if(count($existing)!==1||json_decode($v['attributes'],true,512,JSON_THROW_ON_ERROR))throw new HttpError(409,'Eski varyasyonları önce merkezi değerlerle uzlaştırın.');
                foreach(['inventory','stock_movements','order_items','product_images'] as $table){
                    if($this->db->one("SELECT 1 FROM $table WHERE tenant_id=? AND variant_id=? LIMIT 1",[$tenant,$id]))throw new HttpError(409,'Geçmişi olan varyasyon otomatik dönüştürülemez.');
                }
                if($this->db->one('SELECT id FROM listings WHERE tenant_id=? AND product_id=? LIMIT 1',[$tenant,$product]))throw new HttpError(409,'Yayınlanmış ürün otomatik dönüştürülemez.');
                $base=$v;
            }
            $count=0;
            foreach($combinations as $values){
                ksort($values,SORT_NUMERIC);$signature=json_encode($values,JSON_THROW_ON_ERROR);
                if(isset($seen[$signature]))continue;
                if($base){
                    $service->save($tenant,$product,(int)$base['id'],$values);
                    $base=null;
                }else{
                    $sku=substr($p['sku'],0,70).'-g-'.substr(hash('sha256',$signature),0,24);
                    $this->catalog->addVariant($tenant,$product,['sku'=>$sku,'price'=>$p['price'],'global_variant_values'=>$values]);
                }
                $seen[$signature]=true;$count++;
            }
            return $count;
        });
    }
}
