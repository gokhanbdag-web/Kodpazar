<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

/** Local definitions only; no upstream synchronization or remote identities. */
final class GlobalCatalogDefinitions
{
    public function __construct(private Database $db){}

    private function name($value): string
    {
        if(!is_string($value))throw new HttpError(422,'Ad gerekli.');
        $value=trim($value);
        if(!preg_match('/^.{1,255}$/usD',$value)||preg_match('/[\x00-\x1f\x7f]/',$value))throw new HttpError(422,'Geçersiz tanım adı.');
        return $value;
    }

    private function release(): int
    {
        // Serialize local definition writes using the initial source row.
        if(!$this->db->one("SELECT id FROM global_catalog_releases WHERE source='shopify' AND source_version=? AND locale='tr' AND status='approved' FOR UPDATE",[GlobalCatalogImport::VERSION]))throw new HttpError(409,'Önce başlangıç kategorileri yüklenmeli.');
        $this->db->execute("INSERT INTO global_catalog_releases(source,source_version,locale,content_sha256,status) VALUES('kodpazar','local','tr',?,'approved') ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)",[hash('sha256','kodpazar-local')]);
        return $this->db->id();
    }

    public function category($label,int $parent=0): int
    {
        $name=$this->name($label);
        return $this->db->transaction(function()use($name,$parent){
            $release=$this->release();
            if($parent){
                $row=$this->db->one('SELECT selectable FROM global_catalog_categories WHERE id=? AND active=1 FOR UPDATE',[$parent]);
                if(!$row)throw new HttpError(422,'Etkin üst kategori gerekli.');
                if($row['selectable']){
                    if($this->db->one('SELECT product_id FROM global_catalog_product_categories WHERE category_id=? LIMIT 1',[$parent])||$this->db->one('SELECT id FROM global_catalog_provider_categories WHERE category_id=? LIMIT 1',[$parent]))throw new HttpError(409,'Kullanılan son kategoriye alt kategori eklenemez.');
                    $this->db->execute('UPDATE global_catalog_categories SET selectable=0 WHERE id=?',[$parent]);
                }
            }
            if($this->db->one('SELECT id FROM global_catalog_categories WHERE parent_id <=> ? AND TRIM(name)=? LIMIT 1',[$parent?:null,$name]))throw new HttpError(409,'Aynı üst kategoride bu ad zaten var.');
            $this->db->execute("INSERT INTO global_catalog_categories(source,source_key,parent_id,name,active,selectable,release_id) VALUES('kodpazar',?,?,?,1,1,?)",[bin2hex(random_bytes(16)),$parent?:null,$name,$release]);
            return $this->db->id();
        });
    }

    public function attribute($label,$type): int
    {
        $name=$this->name($label);
        if(!in_array($type,['enum','text'],true))throw new HttpError(422,'Geçersiz nitelik türü.');
        return $this->db->transaction(function()use($name,$type){
            $release=$this->release();
            if($this->db->one('SELECT id FROM global_catalog_attributes WHERE TRIM(name)=? AND data_type=? LIMIT 1',[$name,$type]))throw new HttpError(409,'Bu nitelik zaten var.');
            $this->db->execute("INSERT INTO global_catalog_attributes(source,source_key,name,data_type,active,release_id) VALUES('kodpazar',?,?,?,1,?)",[bin2hex(random_bytes(16)),$name,$type,$release]);
            return $this->db->id();
        });
    }

    public function value(int $attribute,$label): int
    {
        $name=$this->name($label);
        return $this->db->transaction(function()use($attribute,$name){
            $release=$this->release();
            if(!$this->db->one("SELECT id FROM global_catalog_attributes WHERE id=? AND active=1 AND data_type='enum' FOR UPDATE",[$attribute]))throw new HttpError(422,'Etkin seçimli nitelik gerekli.');
            if($this->db->one('SELECT id FROM global_catalog_values WHERE attribute_id=? AND TRIM(name)=? LIMIT 1',[$attribute,$name]))throw new HttpError(409,'Bu değer zaten var.');
            $this->db->execute('INSERT INTO global_catalog_values(attribute_id,source_key,name,active,release_id) VALUES(?,?,?,1,?)',[$attribute,'local-'.bin2hex(random_bytes(16)),$name,$release]);
            return $this->db->id();
        });
    }

    public function attach(int $category,int $attribute): void
    {
        $this->db->transaction(function()use($category,$attribute){
            $this->release();
            if(!$this->db->one('SELECT id FROM global_catalog_categories WHERE id=? AND active=1 AND selectable=1 FOR UPDATE',[$category])||!$this->db->one('SELECT id FROM global_catalog_attributes WHERE id=? AND active=1 FOR UPDATE',[$attribute]))throw new HttpError(422,'Etkin son kategori ve nitelik gerekli.');
            $existing=$this->db->one('SELECT active FROM global_catalog_category_attributes WHERE category_id=? AND attribute_id=? FOR UPDATE',[$category,$attribute]);
            if($existing){
                if(!(bool)$existing['active'])throw new HttpError(409,'Pasif kategori niteliği otomatik olarak yeniden etkinleştirilemez.');
                return;
            }
            $this->db->execute('INSERT INTO global_catalog_category_attributes(category_id,attribute_id,required,variation,active) VALUES(?,?,0,0,1)',[$category,$attribute]);
        });
    }
}
