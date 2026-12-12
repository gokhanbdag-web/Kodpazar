<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

/** Exact, additive reconciliation of legacy selections. Never removes source records. */
final class GlobalCatalogLegacyValues
{
    public function __construct(private Database $db){}

    private function target(array $definitions,string $name,string $value,bool $variation): ?array
    {
        $matches=array_values(array_filter($definitions,static fn($a)=>$a['name']===$name&&(bool)$a['variation']===$variation));
        if(count($matches)!==1)return null;
        $a=$matches[0];
        if($a['data_type']==='text'&&!$variation&&trim($value)!==''&&preg_match('/^.{1,1000}$/usD',$value)&&!preg_match('/[\x00-\x1f\x7f]/',$value))return ['attribute'=>(int)$a['id'],'value'=>$value,'enum'=>false];
        if($a['data_type']!=='enum')return null;
        $values=array_values(array_filter($a['values'],static fn($v)=>$v['name']===$value));
        return count($values)===1?['attribute'=>(int)$a['id'],'value'=>(string)$values[0]['id'],'enum'=>true]:null;
    }

    private function legacy(int $tenant,int $id,bool $variant): array
    {
        $table=$variant?'variant_attribute_values':'product_attribute_values';
        $column=$variant?'variant_id':'product_id';
        return $this->db->all("SELECT a.name attribute_name,v.name value_name FROM $table s JOIN catalog_attributes a ON a.tenant_id=s.tenant_id AND a.id=s.attribute_id JOIN catalog_attribute_values v ON v.tenant_id=s.tenant_id AND v.id=s.value_id WHERE s.tenant_id=? AND s.$column=? ORDER BY a.id",[$tenant,$id]);
    }

    public function reconcile(int $tenant,int $product,bool $apply=false): array
    {
        return $this->db->transaction(function()use($tenant,$product,$apply){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            if(!$this->db->one('SELECT id FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$product]))throw new HttpError(404,'Ürün bulunamadı.');
            $catalog=new GlobalProductCatalog($this->db);
            $info=$catalog->read($tenant,$product);
            $out=['product_id'=>$product,'ready'=>false,'pending_writes'=>0,'product_values'=>0,'variant_values'=>0,'issues'=>[]];
            if(!$info['current']||!$info['current']['active']||!$info['current']['selectable']){
                $out['issues'][]='Etkin merkezi son kategori gerekli.';
                return $out;
            }
            // Optional selections are evidence too: a retired value or rule must block activation.
            if($this->db->one("SELECT s.attribute_id FROM global_catalog_product_values s JOIN global_catalog_category_attributes r ON r.category_id=s.category_id AND r.attribute_id=s.attribute_id JOIN global_catalog_attributes a ON a.id=s.attribute_id LEFT JOIN global_catalog_values v ON v.id=s.value_id AND v.attribute_id=s.attribute_id WHERE s.tenant_id=? AND s.product_id=? AND (r.active=0 OR r.variation=1 OR a.active=0 OR (a.data_type='enum' AND (s.value_id IS NULL OR v.active=0 OR s.text_value IS NOT NULL)) OR (a.data_type='text' AND (s.value_id IS NOT NULL OR s.text_value IS NULL OR TRIM(s.text_value)=''))) LIMIT 1",[$tenant,$product]))$out['issues'][]='Etkin olmayan veya geçersiz merkezi ürün seçimi.';
            if($this->db->one("SELECT s.attribute_id FROM global_catalog_variant_values s JOIN global_catalog_category_attributes r ON r.category_id=s.category_id AND r.attribute_id=s.attribute_id JOIN global_catalog_attributes a ON a.id=s.attribute_id JOIN global_catalog_values v ON v.id=s.value_id AND v.attribute_id=s.attribute_id JOIN variants t ON t.tenant_id=s.tenant_id AND t.id=s.variant_id WHERE s.tenant_id=? AND s.product_id=? AND (r.active=0 OR r.variation=0 OR a.active=0 OR a.data_type<>'enum' OR v.active=0 OR t.product_id<>s.product_id) LIMIT 1",[$tenant,$product]))$out['issues'][]='Etkin olmayan veya geçersiz merkezi varyasyon seçimi.';
            $defs=$info['attributes'];$existing=array_column($defs,null,'id');$productValues=[];
            foreach($this->legacy($tenant,$product,false) as $row){
                $match=$this->target($defs,$row['attribute_name'],$row['value_name'],false);
                if(!$match){$out['issues'][]='Ürün niteliği eşleşmedi: '.$row['attribute_name'];continue;}
                $a=$match['attribute'];$old=$existing[$a]['value_id']??$existing[$a]['text_value'];
                if(($old!==null&&(string)$old!==$match['value'])||(isset($productValues[$a])&&$productValues[$a]!==$match['value'])){
                    $out['issues'][]='Ürün niteliği çakışıyor: '.$row['attribute_name'];continue;
                }
                $productValues[$a]=$match['value'];
            }
            $variants=$this->db->all('SELECT id,attributes FROM variants WHERE tenant_id=? AND product_id=? ORDER BY id FOR UPDATE',[$tenant,$product]);
            $service=new GlobalVariantCatalog($this->db);$selected=$service->selections($tenant,$product);
            $variantValues=[];$signatures=[];
            foreach($variants as $variant){
                $id=(int)$variant['id'];$labels=json_decode($variant['attributes'],true,512,JSON_THROW_ON_ERROR);
                $values=$selected[$id]??[];
                if(!is_array($labels)){$out['issues'][]='Geçersiz eski varyasyon: '.$id;continue;}
                foreach($this->legacy($tenant,$id,true) as $row){
                    $name=$row['attribute_name'];$value=$row['value_name'];
                    if(array_key_exists($name,$labels)&&$labels[$name]!==$value){$out['issues'][]='Eski varyasyon kanıtı çakışıyor: '.$id;continue;}
                    $labels[$name]=$value;
                }
                foreach($labels as $name=>$value){
                    if(!is_string($name)||!is_string($value)){$out['issues'][]='Geçersiz eski varyasyon değeri: '.$id;continue;}
                    $match=$this->target($defs,$name,$value,true);
                    if(!$match){$out['issues'][]='Varyasyon niteliği eşleşmedi: '.$id.' / '.$name;continue;}
                    $a=$match['attribute'];$v=(int)$match['value'];
                    if(isset($values[$a])&&$values[$a]!==$v){$out['issues'][]='Varyasyon niteliği çakışıyor: '.$id.' / '.$name;continue;}
                    $values[$a]=$v;
                }
                if(count($variants)>1&&!$values)$out['issues'][]='Çoklu varyasyonda merkezi seçim eksik: '.$id;
                ksort($values,SORT_NUMERIC);
                if($values){
                    $signature=json_encode($values,JSON_THROW_ON_ERROR);
                    if(isset($signatures[$signature]))$out['issues'][]='Merkezi varyasyon kombinasyonu çakışıyor: '.$id;
                    $signatures[$signature]=true;
                }
                $variantValues[$id]=$values;
            }
            foreach($defs as $a){
                if(!$a['required'])continue;
                $id=(int)$a['id'];
                if($a['variation']){
                    foreach($variantValues as $variant=>$values)if(!isset($values[$id]))$out['issues'][]='Zorunlu varyasyon niteliği eksik: '.$variant.' / '.$a['name'];
                }elseif(!isset($productValues[$id])&&$a['value_id']===null&&$a['text_value']===null)$out['issues'][]='Zorunlu ürün niteliği eksik: '.$a['name'];
            }
            foreach($productValues as $a=>$value){
                $old=$existing[$a]['value_id']??$existing[$a]['text_value'];
                if($old===null||(string)$old!==$value)$out['pending_writes']++;
            }
            foreach($variantValues as $variant=>$values){
                $previous=$selected[$variant]??[];ksort($previous,SORT_NUMERIC);
                if($values!==$previous)$out['pending_writes']++;
            }
            $out['product_values']=count($productValues);
            $out['variant_values']=array_sum(array_map('count',$variantValues));
            $out['ready']=!$out['issues'];
            if($apply&&$out['ready']){
                foreach($productValues as $attribute=>$value)$catalog->saveValue($tenant,$product,$attribute,$value);
                foreach($variantValues as $variant=>$values)if($values!==($selected[$variant]??[]))$service->save($tenant,$product,$variant,$values);
            }
            return $out;
        });
    }

    public function batch(int $tenant,int $after=0,bool $apply=false): array
    {
        $rows=$this->db->all('SELECT id FROM products WHERE tenant_id=? AND id>? ORDER BY id LIMIT 101',[$tenant,$after]);
        $next=count($rows)>100?(int)$rows[99]['id']:null;$results=[];
        foreach(array_slice($rows,0,100) as $row)$results[]=$this->reconcile($tenant,(int)$row['id'],$apply);
        return ['next_after'=>$next,'products'=>$results];
    }
}
