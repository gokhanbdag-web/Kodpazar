<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\{Auth,Audit,Database,HttpError};

final class GlobalCatalogController
{
    /** An absent HTML checkbox is false; malformed submitted values must never clear a rule. */
    private static function ruleFlag(array $input,string $field): bool
    {
        if(!array_key_exists($field,$input))return false;
        if(!in_array($input[$field],['0','1'],true))throw new HttpError(422,$field.' geçerli bir seçim olmalıdır.');
        return $input[$field]==='1';
    }

    public static function handle(Database $db,array $user,array $menu,bool $post,bool $personal=false): void
    {
        Auth::requireRole($user,$personal?['owner']:['platform_admin']);
        if($post){
            $action=$_POST['action']??'';
            if(in_array($action,['category-create','attribute-create','value-create','attribute-attach'],true)){
                $definitions=new \KodPazar\Domain\GlobalCatalogDefinitions($db);
                $category=0;$name=$_POST['name']??null;
                if($action==='category-create'){
                    $category=$definitions->category($name,ApiInput::integer($_POST['parent_id']??'0','parent_id',0));$id=$category;
                }elseif($action==='attribute-create'){
                    $id=$definitions->attribute($name,$_POST['data_type']??null);
                }elseif($action==='value-create'){
                    $id=$definitions->value(ApiInput::integer($_POST['attribute_id']??null,'attribute_id'),$name);
                }else{
                    $category=ApiInput::integer($_POST['category_id']??null,'category_id');
                    $id=ApiInput::integer($_POST['attribute_id']??null,'attribute_id');
                    $definitions->attach($category,$id);
                }
                Audit::record($db,$user,'global_catalog.'.$action,'id='.$id);
                View::redirect('global-catalog',$category?['category_id'=>$category]:['q'=>is_string($name)?$name:'']);
            }
            if($action==='brand-create'){
                $name=$_POST['name']??null;
                if(!is_string($name))throw new HttpError(422,'Marka adı gerekli.');
                $id=(new \KodPazar\Domain\GlobalCatalogBrands($db))->create($name);
                Audit::record($db,$user,'global_catalog.brand_create','id='.$id);
                View::redirect('global-catalog',['q'=>$name]);
            }
            if($action==='rule-save'){
                $category=ApiInput::integer($_POST['category_id']??null,'category_id');
                $attribute=ApiInput::integer($_POST['attribute_id']??null,'attribute_id');
                (new \KodPazar\Domain\GlobalCatalogRules($db))->save($category,$attribute,self::ruleFlag($_POST,'required'),self::ruleFlag($_POST,'variation'));
                Audit::record($db,$user,'global_catalog.rule','category='.$category.'; attribute='.$attribute);
                View::redirect('global-catalog',['category_id'=>$category]);
            }
            if($action!=='candidate-add')throw new HttpError(405,'İşlem desteklenmiyor.');
            $category=ApiInput::integer($_POST['category_id']??null,'category_id');
            $provider=$_POST['provider']??null;$external=$_POST['external_id']??null;$provenance=$_POST['provenance']??null;
            $id=(new \KodPazar\Domain\GlobalCatalogMappings($db))->candidate($category,$provider,$external,$provenance);
            Audit::record($db,$user,'global_catalog.mapping_candidate','id='.$id);
            View::redirect('global-catalog',['category_id'=>$category]);
        }
        $q=$_GET['q']??'';
        if(!is_string($q)||strlen($q)>255)throw new HttpError(422,'Geçersiz arama.');
        $after=ApiInput::integer($_GET['after']??'0','after',0);
        $category=ApiInput::integer($_GET['category_id']??'0','category_id',0);
        if(preg_match('/^#[0-9]+$/D',$q)){
            $id=ApiInput::integer(substr($q,1),'category_id');
            $rows=$db->all('SELECT c.id,c.name,c.source_key,c.active,c.selectable,p.name parent_name FROM global_catalog_categories c LEFT JOIN global_catalog_categories p ON p.id=c.parent_id WHERE c.id=? AND c.id>?',[$id,$after]);
        }else{
            $rows=$db->all("SELECT c.id,c.name,c.source_key,c.active,c.selectable,p.name parent_name FROM global_catalog_categories c LEFT JOIN global_catalog_categories p ON p.id=c.parent_id WHERE c.id>? AND (?='' OR LOCATE(?,c.name)>0 OR CAST(c.source_key AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_bin=CONVERT(? USING utf8mb4) COLLATE utf8mb4_bin) ORDER BY c.id LIMIT 101",[$after,$q,$q,$q]);
        }
        $next=count($rows)>100?(int)$rows[99]['id']:null;
        $rows=array_slice($rows,0,100);
        $selected=$category?$db->one('SELECT id,name,active,selectable FROM global_catalog_categories WHERE id=?',[$category]):null;
        if($category&&!$selected)throw new HttpError(404,'Kategori bulunamadı.');
        $attributes=$selected?$db->all('SELECT a.id,a.name,a.data_type,r.required,r.variation,r.active,a.active attribute_active,(SELECT COUNT(*) FROM global_catalog_values v WHERE v.attribute_id=a.id AND v.active=1) value_count FROM global_catalog_category_attributes r JOIN global_catalog_attributes a ON a.id=r.attribute_id WHERE r.category_id=? ORDER BY a.name',[$category]):[];
        $mappings=$selected?$db->all('SELECT provider,external_id,status,provenance FROM global_catalog_provider_categories WHERE category_id=? ORDER BY provider,id LIMIT 100',[$category]):[];
        View::render('global_catalog',['title'=>'Merkezi katalog','brands'=>(new \KodPazar\Domain\GlobalCatalogBrands($db))->search($q),'releases'=>$db->all('SELECT source,source_version,locale,status,created_at FROM global_catalog_releases ORDER BY id DESC LIMIT 30'),'definitions'=>$db->all("SELECT id,name,data_type FROM global_catalog_attributes WHERE active=1 AND (?='' OR LOCATE(?,name)>0) ORDER BY name,id LIMIT 30",[$q,$q]),'rows'=>$rows,'query'=>$q,'next'=>$next,'selected'=>$selected,'attributes'=>$attributes,'mappings'=>$mappings],$menu,$user);
    }
}
