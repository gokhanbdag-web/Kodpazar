<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class VariantGenerator
{
    public function __construct(private Database $db,private Catalog $catalog) {}

    public static function combinations(array $axes): array
    {
        if(!$axes||count($axes)>8)throw new \InvalidArgumentException('1–8 nitelik seçiniz.');
        $result=[[]];
        ksort($axes);
        foreach($axes as $attribute=>$values){
            if(!is_array($values)||!$values)throw new \InvalidArgumentException('Her nitelikte değer seçiniz.');
            $values=array_values(array_unique($values));
            if(count($result)*count($values)>100)throw new \InvalidArgumentException('Tek işlemde en fazla 100 varyasyon oluşturulabilir.');
            $next=[];
            foreach($result as $row)foreach($values as $value)$next[]=$row+[$attribute=>$value];
            $result=$next;
        }
        return $result;
    }

    public function generate(int $tenant,int $product,array $axes): int
    {
        (new GlobalCatalogPolicy($this->db))->denyLegacyWrite();
        $combinations=self::combinations(array_filter($axes));
        return $this->db->transaction(function()use($tenant,$product,$combinations){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $p=$this->db->one('SELECT * FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$product]);
            if(!$p)throw new HttpError(404,'Ürün bulunamadı.');
            $attributes=new Attributes($this->db);
            $existing=$this->db->all('SELECT * FROM variants WHERE tenant_id=? AND product_id=? ORDER BY id FOR UPDATE',[$tenant,$product]);
            $base=null;$seen=[];
            foreach($existing as $v){
                $labels=json_decode($v['attributes'],true,512,JSON_THROW_ON_ERROR);
                if(!$labels){
                    if(count($existing)!==1)throw new HttpError(409,'Niteliksiz mevcut varyasyonu önce düzenleyiniz.');
                    foreach(['inventory','stock_movements','order_items','product_images'] as $table){
                        if($this->db->one("SELECT 1 FROM $table WHERE tenant_id=? AND variant_id=? LIMIT 1",[$tenant,$v['id']]))throw new HttpError(409,'Mevcut stok/geçmiş bulunan ürünü otomatik dönüştürmek güvenli değil. Varyasyonu önce elle tanımlayınız.');
                    }
                    if($this->db->one('SELECT id FROM listings WHERE tenant_id=? AND product_id=?',[$tenant,$product]))throw new HttpError(409,'Yayınlanmış ürünü otomatik dönüştürmek güvenli değil.');
                    $base=$v;
                }else{
                    ksort($labels);$seen[json_encode($labels,JSON_THROW_ON_ERROR)]=true;
                }
            }
            $created=0;
            foreach($combinations as $combination){
                $selection=$attributes->normalize($tenant,$product,$combination,true);
                if(!$selection['ids'])throw new HttpError(422,'Varyasyon niteliği gerekli.');
                $signature=json_encode($selection['labels'],JSON_THROW_ON_ERROR);
                if(isset($seen[$signature]))continue;
                $sku=substr($p['sku'],0,73).'-'.substr(hash('sha256',json_encode($selection['ids'],JSON_THROW_ON_ERROR)),0,24);
                $input=['sku'=>$sku,'barcode'=>'','price'=>$p['price'],'attribute_values'=>$combination];
                if($base){
                    $input['sku']=$base['sku'];$input['barcode']=$base['barcode']??'';
                    $this->catalog->updateVariant($tenant,$product,(int)$base['id'],$input);
                    $base=null;
                }else $this->catalog->addVariant($tenant,$product,$input);
                $seen[$signature]=true;$created++;
            }
            return $created;
        });
    }
}
