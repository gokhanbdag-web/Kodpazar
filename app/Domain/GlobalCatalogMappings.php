<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

/** Platform-wide candidates are not publication authorization. */
final class GlobalCatalogMappings
{
    public function __construct(private Database $db){}

    public function candidate(int $category,$provider,$external,$provenance): int
    {
        if(!is_string($provider)||!preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D',$provider)||!is_string($external)||trim($external)!==$external||$external===''||strlen($external)>190||preg_match('/[\x00-\x1f\x7f]/',$external)||!is_string($provenance)||trim($provenance)===''||strlen($provenance)>500||preg_match('/[\x00-\x1f\x7f]/',$provenance))throw new HttpError(422,'Geçersiz eşleştirme adayı veya kaynak.');
        return $this->db->transaction(function()use($category,$provider,$external,$provenance){
            if(!$this->db->one('SELECT id FROM global_catalog_categories WHERE id=? AND active=1 AND selectable=1 FOR UPDATE',[$category]))throw new HttpError(422,'Etkin son kategori gerekli.');
            if(!$this->db->one("SELECT id FROM modules WHERE id=? AND type='marketplace' AND installed=1",[$provider]))throw new HttpError(422,'Kurulu pazaryeri modülü gerekli.');
            $existing=$this->db->one('SELECT id,provenance FROM global_catalog_provider_categories WHERE provider=? AND category_id=? AND external_id=? FOR UPDATE',[$provider,$category,$external]);
            if($existing){
                if($existing['provenance']!==$provenance)throw new HttpError(409,'Mevcut adayın kaynağı değiştirilemez.');
                return (int)$existing['id'];
            }
            $this->db->execute("INSERT INTO global_catalog_provider_categories(provider,category_id,external_id,status,provenance) VALUES(?,?,?,'candidate',?)",[$provider,$category,$external,$provenance]);
            return $this->db->id();
        });
    }

    private static function remoteId($value): string
    {
        if(!is_string($value)||$value===''||strlen($value)>190||trim($value)!==$value||preg_match('/[\x00-\x1f\x7f]/',$value))throw new HttpError(422,'Geçersiz uzak kimlik.');
        return $value;
    }

    /** Explicit operator review of licensed, authoritative metadata; not a live API verification. */
    public function approve(int $id,array $schema,array $attributes,string $evidence,?string $previousEvidence=null): void
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$evidence)||count($attributes)>200)throw new HttpError(422,'Kaynak özeti ve geçerli nitelik eşleştirmeleri gerekli.');
        if($previousEvidence!==null&&(!preg_match('/^[a-f0-9]{64}$/D',$previousEvidence)||hash_equals($previousEvidence,$evidence)))throw new HttpError(422,'Yeniden onay için farklı ve geçerli kanıt gerekli.');
        $schema=ProviderCategorySchema::normalize($schema);
        $json=json_encode($schema,JSON_THROW_ON_ERROR);
        $this->db->transaction(function()use($id,$json,$attributes,$evidence,$previousEvidence){
            $row=$this->db->one('SELECT category_id,provider,external_id FROM global_catalog_provider_categories WHERE id=?',[$id]);
            if(!$row)throw new HttpError(404,'Aday bulunamadı.');
            if(!$this->db->one("SELECT id FROM modules WHERE id=? AND type='marketplace' AND installed=1 FOR UPDATE",[$row['provider']]))throw new HttpError(409,'Kurulu pazaryeri gerekli.');
            $category=(int)$row['category_id'];
            if(!$this->db->one('SELECT id FROM global_catalog_categories WHERE id=? AND active=1 AND selectable=1 FOR UPDATE',[$category]))throw new HttpError(409,'Kategori etkin değil.');
            $row=$this->db->one('SELECT * FROM global_catalog_provider_categories WHERE id=? FOR UPDATE',[$id]);
            if(!$row)throw new HttpError(404,'Aday bulunamadı.');
            if($previousEvidence===null&&$row['status']!=='candidate')throw new HttpError(409,'Yalnız bekleyen aday onaylanabilir.');
            if($previousEvidence!==null&&($row['status']!=='stale'||!hash_equals('operator-reviewed-sha256:'.$previousEvidence,$row['provenance'])))throw new HttpError(409,'İptal edilmiş eşleştirme ve önceki kanıt gerekli.');
            if($this->db->one("SELECT id FROM global_catalog_provider_categories WHERE provider=? AND (category_id=? OR external_id=?) AND status='verified' AND id<>? FOR UPDATE",[$row['provider'],$category,$row['external_id'],$id]))throw new HttpError(409,'Bu pazaryeri için başka onaylı eşleştirme var.');
            if($previousEvidence!==null)$this->archive($id,$row,$previousEvidence);
            $seen=[];$remoteSeen=[];
            foreach($attributes as $entry){
                if(!is_array($entry)||!is_array($entry['values']??null)||count($entry['values'])>10000)throw new HttpError(422,'Geçersiz nitelik eşleştirmesi.');
                $attribute=GlobalProductCatalog::inputId($entry['attribute_id']??null);
                $remote=self::remoteId($entry['external_id']??null);
                if($attribute===null||isset($seen[$attribute])||isset($remoteSeen[$remote]))throw new HttpError(422,'Tekil nitelik eşleştirmesi gerekli.');
                $seen[$attribute]=true;$remoteSeen[$remote]=true;
                $def=$this->db->one('SELECT a.data_type FROM global_catalog_category_attributes r JOIN global_catalog_attributes a ON a.id=r.attribute_id WHERE r.category_id=? AND r.attribute_id=? AND r.active=1 AND a.active=1',[$category,$attribute]);
                if(!$def||($def['data_type']!=='enum'&&$entry['values']))throw new HttpError(422,'Kategoriye uygun nitelik gerekli.');
                $this->db->execute("INSERT INTO global_catalog_provider_attributes(mapping_id,category_id,attribute_id,external_id,status) VALUES(?,?,?,?,'verified')",[$id,$category,$attribute,$remote]);
                $mapping=$this->db->id();$valueSeen=[];
                foreach($entry['values'] as $local=>$external){
                    $value=GlobalProductCatalog::inputId($local);$external=self::remoteId($external);
                    if($value===null||isset($valueSeen[$external])||!$this->db->one('SELECT id FROM global_catalog_values WHERE id=? AND attribute_id=? AND active=1',[$value,$attribute]))throw new HttpError(422,'Geçerli ve tekil nitelik değeri gerekli.');
                    $valueSeen[$external]=true;
                    $this->db->execute("INSERT INTO global_catalog_provider_values(mapping_id,attribute_id,value_id,external_id,status) VALUES(?,?,?,?,'verified')",[$mapping,$attribute,$value,$external]);
                }
            }
            $this->db->execute("UPDATE global_catalog_provider_categories SET status='verified',schema_json=?,schema_hash=?,verified_at=NOW(),provenance=? WHERE id=?",[$json,hash('sha256',$json),'operator-reviewed-sha256:'.$evidence,$id]);
        });
    }

    /** Archive the complete old contract before atomically replacing stale children. */
    private function archive(int $id,array $row,string $evidence): void
    {
        $attributes=$this->db->all('SELECT * FROM global_catalog_provider_attributes WHERE mapping_id=? ORDER BY id FOR UPDATE',[$id]);
        $values=$this->db->all('SELECT v.* FROM global_catalog_provider_values v JOIN global_catalog_provider_attributes a ON a.id=v.mapping_id WHERE a.mapping_id=? ORDER BY v.mapping_id,v.value_id,v.external_id FOR UPDATE',[$id]);
        $snapshot=json_encode(['category'=>$row,'attributes'=>$attributes,'values'=>$values],JSON_THROW_ON_ERROR);
        $this->db->execute('INSERT INTO global_catalog_mapping_history(mapping_id,evidence_sha256,snapshot) VALUES(?,?,?)',[$id,$evidence,$snapshot]);
        $this->db->execute('DELETE v FROM global_catalog_provider_values v JOIN global_catalog_provider_attributes a ON a.id=v.mapping_id WHERE a.mapping_id=?',[$id]);
        $this->db->execute('DELETE FROM global_catalog_provider_attributes WHERE mapping_id=?',[$id]);
    }

    public function revoke(int $id): void
    {
        $this->db->transaction(function()use($id){
            $row=$this->db->one('SELECT category_id FROM global_catalog_provider_categories WHERE id=?',[$id]);
            if(!$row)throw new HttpError(404,'Eşleştirme bulunamadı.');
            $this->db->one('SELECT id FROM global_catalog_categories WHERE id=? FOR UPDATE',[$row['category_id']]);
            if($this->db->execute("UPDATE global_catalog_provider_categories SET status='stale' WHERE id=? AND status='verified'",[$id])->rowCount()!==1)throw new HttpError(409,'Onaylı eşleştirme bulunamadı.');
        });
    }
}
