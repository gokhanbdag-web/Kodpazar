<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class Attributes
{
    public function __construct(private Database $db) {}

    public function rows(int $tenant): array
    {
        $rows=$this->db->all('SELECT * FROM catalog_attributes WHERE tenant_id=? ORDER BY name',[$tenant]);
        $values=$this->db->all('SELECT * FROM catalog_attribute_values WHERE tenant_id=? ORDER BY name',[$tenant]);
        return self::attachValues($rows,$values);
    }

    public function page(int $tenant,int $after): array
    {
        $rows=$this->db->all('SELECT * FROM catalog_attributes WHERE tenant_id=? AND id>? ORDER BY id LIMIT 100',[$tenant,$after]);
        if(!$rows)return [];
        $ids=array_column($rows,'id');$marks=implode(',',array_fill(0,count($ids),'?'));
        $values=$this->db->all("SELECT * FROM catalog_attribute_values WHERE tenant_id=? AND attribute_id IN ($marks) ORDER BY name",[$tenant,...$ids]);
        return self::attachValues($rows,$values);
    }

    private static function attachValues(array $rows,array $values): array
    {
        $grouped=[];foreach($values as $value)$grouped[(int)$value['attribute_id']][]=$value;
        foreach($rows as &$row)$row['values']=$grouped[(int)$row['id']]??[];
        unset($row);return $rows;
    }

    public function rules(int $tenant): array
    {
        return $this->db->all('SELECT r.*,c.name category,a.name attribute FROM category_attributes r JOIN categories c ON c.tenant_id=r.tenant_id AND c.id=r.category_id JOIN catalog_attributes a ON a.tenant_id=r.tenant_id AND a.id=r.attribute_id WHERE r.tenant_id=? ORDER BY c.name,a.name',[$tenant]);
    }

    public function eligible(int $tenant,?int $category): array
    {
        $rules=$this->rules($tenant);
        return array_values(array_filter($this->rows($tenant),static function($attribute)use($rules,$category){
            $matching=array_filter($rules,static fn($r)=>(int)$r['attribute_id']===(int)$attribute['id']);
            foreach($matching as $r)if((int)$r['category_id']===$category)return true;
            return !$matching;
        }));
    }

    public function create(int $tenant,string $name,bool $variation): int
    {
        (new GlobalCatalogPolicy($this->db))->denyLegacyWrite();
        $name=trim($name);
        if($name===''||strlen($name)>100)throw new \InvalidArgumentException('Nitelik adı geçersiz.');
        $this->db->execute('INSERT INTO catalog_attributes(tenant_id,name,variation) VALUES(?,?,?)',[$tenant,$name,(int)$variation]);
        return $this->db->id();
    }

    public function value(int $tenant,int $attribute,string $name): int
    {
        (new GlobalCatalogPolicy($this->db))->denyLegacyWrite();
        $name=trim($name);
        if($name===''||strlen($name)>120)throw new \InvalidArgumentException('Nitelik değeri geçersiz.');
        $this->db->execute('INSERT INTO catalog_attribute_values(tenant_id,attribute_id,name) VALUES(?,?,?)',[$tenant,$attribute,$name]);
        return $this->db->id();
    }

    public function rename(int $tenant,string $kind,int $id,string $name,?int $actor=null): void
    {
        (new GlobalCatalogPolicy($this->db))->denyLegacyWrite();
        $table=['attribute'=>'catalog_attributes','attribute_value'=>'catalog_attribute_values'][$kind]??null;
        $name=trim($name);
        if(!$table||$name===''||strlen($name)>($kind==='attribute'?100:120))throw new \InvalidArgumentException('Geçersiz nitelik adı.');
        $this->db->transaction(function()use($tenant,$kind,$id,$name,$table,$actor){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $old=$this->db->one("SELECT * FROM $table WHERE tenant_id=? AND id=? FOR UPDATE",[$tenant,$id]);
            if(!$old)throw new HttpError(404,'Nitelik kaydı bulunamadı.');
            if($old['name']===$name)return;
            $key=$kind==='attribute'?'attribute_id':'value_id';
            $variants=$this->db->all("SELECT v.id,v.product_id,v.attributes,a.name attribute_name,x.name value_name FROM variant_attribute_values s JOIN variants v ON v.tenant_id=s.tenant_id AND v.id=s.variant_id JOIN catalog_attributes a ON a.tenant_id=s.tenant_id AND a.id=s.attribute_id JOIN catalog_attribute_values x ON x.tenant_id=s.tenant_id AND x.id=s.value_id WHERE s.tenant_id=? AND s.$key=? ORDER BY v.product_id,v.id",[$tenant,$id]);
            $products=[];
            foreach($variants as $v)$products[(int)$v['product_id']]=true;
            foreach($this->db->all("SELECT DISTINCT product_id FROM product_attribute_values WHERE tenant_id=? AND $key=?",[$tenant,$id]) as $p)$products[(int)$p['product_id']]=true;
            ksort($products);
            foreach(array_keys($products) as $product)$this->db->one('SELECT id FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$product]);
            $this->db->execute("UPDATE $table SET name=? WHERE tenant_id=? AND id=?",[$name,$tenant,$id]);
            foreach($variants as $v){
                $labels=json_decode($v['attributes'],true,512,JSON_THROW_ON_ERROR);
                if(($labels[$v['attribute_name']]??null)!==$v['value_name'])throw new HttpError(409,'Varyasyon nitelik geçmişi önce uzlaştırılmalıdır.');
                if($kind==='attribute'){
                    if(isset($labels[$name])&&$name!==$v['attribute_name'])throw new HttpError(409,'Varyasyon niteliği çakışıyor.');
                    unset($labels[$v['attribute_name']]);$labels[$name]=$v['value_name'];
                }else $labels[$v['attribute_name']]=$name;
                ksort($labels);
                $this->db->execute('UPDATE variants SET attributes=? WHERE tenant_id=? AND id=?',[json_encode($labels,JSON_THROW_ON_ERROR),$tenant,$v['id']]);
            }
            foreach($variants as $v){
                $labels=json_decode($this->db->one('SELECT attributes FROM variants WHERE tenant_id=? AND id=?',[$tenant,$v['id']])['attributes'],true,512,JSON_THROW_ON_ERROR);
                $this->assertUnique($tenant,(int)$v['product_id'],$labels,(int)$v['id']);
            }
            foreach(array_keys($products) as $product)(new Events($this->db))->emit($tenant,'catalog.updated',['product_id'=>$product]);
            \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,$kind,$id,['name'=>$old['name']],['name'=>$name]);
        });
    }

    public function remove(int $tenant,string $kind,int $id): void
    {
        (new GlobalCatalogPolicy($this->db))->denyLegacyWrite();
        $table=['attribute'=>'catalog_attributes','attribute_value'=>'catalog_attribute_values'][$kind]??null;
        if(!$table)throw new \InvalidArgumentException('Geçersiz kayıt türü.');
        $this->db->transaction(function()use($tenant,$kind,$id,$table){
            if(!$this->db->one("SELECT id FROM $table WHERE tenant_id=? AND id=? FOR UPDATE",[$tenant,$id]))throw new HttpError(404,'Nitelik kaydı bulunamadı.');
            if($this->db->one('SELECT id FROM mappings WHERE tenant_id=? AND kind=? AND local_id=?',[$tenant,$kind,$id]))throw new HttpError(409,'Önce pazaryeri eşleştirmesini kaldırın.');
            // Foreign keys prohibit removing values used by a product or variant.
            $this->db->execute("DELETE FROM $table WHERE tenant_id=? AND id=?",[$tenant,$id]);
        });
    }

    public function rule(int $tenant,int $category,int $attribute,bool $required,bool $remove=false): void
    {
        (new GlobalCatalogPolicy($this->db))->denyLegacyWrite();
        if($remove){
            $this->db->execute('DELETE FROM category_attributes WHERE tenant_id=? AND category_id=? AND attribute_id=?',[$tenant,$category,$attribute]);
            return;
        }
        $this->db->execute('INSERT INTO category_attributes(tenant_id,category_id,attribute_id,required) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE required=VALUES(required)',[$tenant,$category,$attribute,(int)$required]);
    }

    public function selected(int $tenant,int $id,bool $variant=false): array
    {
        $table=$variant?'variant_attribute_values':'product_attribute_values';
        $column=$variant?'variant_id':'product_id';
        return array_column($this->db->all("SELECT attribute_id,value_id FROM $table WHERE tenant_id=? AND $column=?",[$tenant,$id]),'value_id','attribute_id');
    }

    /** Return validated, sorted value IDs and a provider-readable snapshot. */
    public function normalize(int $tenant,int $product,array $input,bool $variant): array
    {
        $p=$this->db->one('SELECT category_id FROM products WHERE tenant_id=? AND id=?',[$tenant,$product]);
        if(!$p)throw new HttpError(404,'Ürün bulunamadı.');
        $eligible=array_column($this->eligible($tenant,$p['category_id']===null?null:(int)$p['category_id']),null,'id');
        $ids=[];$labels=[];
        foreach($input as $key=>$value){
            if($value===''||$value===null)continue;
            if(!ctype_digit((string)$key)||!is_scalar($value)||!ctype_digit((string)$value)||!isset($eligible[$key])||(bool)$eligible[$key]['variation']!==$variant)throw new HttpError(422,'Nitelik bu ürün için uygun değil.');
            $a=$eligible[$key];$values=array_column($a['values'],null,'id');
            if(!isset($values[$value]))throw new HttpError(422,'Nitelik değeri eşleşmiyor.');
            $ids[(int)$key]=(int)$value;
            $labels[$a['name']]=$values[$value]['name'];
        }
        ksort($ids);ksort($labels);
        return ['ids'=>$ids,'labels'=>$labels];
    }

    public function replace(int $tenant,int $id,array $ids,bool $variant): void
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Attribute write requires transaction.');
        if((new GlobalCatalogPolicy($this->db))->locked()){
            $old=array_map('intval',$this->selected($tenant,$id,$variant));$new=array_map('intval',$ids);
            ksort($old);ksort($new);
            if($old!==$new)throw new HttpError(403,'Eski nitelik seçimleri salt okunurdur.');
            return;
        }
        $table=$variant?'variant_attribute_values':'product_attribute_values';
        $column=$variant?'variant_id':'product_id';
        $this->db->execute("DELETE FROM $table WHERE tenant_id=? AND $column=?",[$tenant,$id]);
        foreach($ids as $attribute=>$value)$this->db->execute("INSERT INTO $table(tenant_id,$column,attribute_id,value_id) VALUES(?,?,?,?)",[$tenant,$id,$attribute,$value]);
    }

    public function saveProduct(int $tenant,int $product,array $input): void
    {
        $this->db->transaction(function()use($tenant,$product,$input){
            $this->db->one('SELECT id FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$product]);
            $selected=$this->normalize($tenant,$product,$input,false);
            $this->replace($tenant,$product,$selected['ids'],false);
            (new Events($this->db))->emit($tenant,'catalog.updated',['product_id'=>$product]);
        });
    }

    public function assertUnique(int $tenant,int $product,array $labels,?int $except=null): void
    {
        if(!$labels)return;
        ksort($labels);
        foreach($this->db->all('SELECT id,attributes FROM variants WHERE tenant_id=? AND product_id=?',[$tenant,$product]) as $row){
            if((int)$row['id']===$except)continue;
            $existing=json_decode($row['attributes'],true,512,JSON_THROW_ON_ERROR);
            ksort($existing);
            if($existing===$labels)throw new HttpError(409,'Bu nitelik kombinasyonu zaten mevcut.');
        }
    }

    public function validatePublication(int $tenant,int $product): void
    {
        $p=$this->db->one('SELECT category_id FROM products WHERE tenant_id=? AND id=?',[$tenant,$product]);
        $productSelection=$this->selected($tenant,$product);
        $this->normalize($tenant,$product,$productSelection,false);
        $variants=$this->db->all('SELECT id FROM variants WHERE tenant_id=? AND product_id=?',[$tenant,$product]);
        foreach($variants as $v)$this->normalize($tenant,$product,$this->selected($tenant,(int)$v['id'],true),true);
        foreach($this->rules($tenant) as $rule){
            if((int)$rule['category_id']!==(int)$p['category_id']||!$rule['required'])continue;
            $attribute=(int)$rule['attribute_id'];
            $definition=$this->db->one('SELECT variation FROM catalog_attributes WHERE tenant_id=? AND id=?',[$tenant,$attribute]);
            if(!$definition['variation']){
                if(!isset($productSelection[$attribute]))throw new HttpError(422,'Zorunlu nitelik: '.$rule['attribute']);
            }else{
                foreach($variants as $v)if(!isset($this->selected($tenant,(int)$v['id'],true)[$attribute]))throw new HttpError(422,'Varyasyonda zorunlu nitelik: '.$rule['attribute']);
            }
        }
    }
}
