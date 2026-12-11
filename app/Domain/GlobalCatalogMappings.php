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
}
