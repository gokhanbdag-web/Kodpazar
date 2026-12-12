<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class GlobalCatalogBrands
{
    public function __construct(private Database $db){}
    public function search(string $query=''): array
    {
        if(strlen($query)>255)throw new HttpError(422,'Marka araması çok uzun.');
        return $this->db->all('SELECT id,name FROM global_catalog_brands WHERE active=1 AND (?=\'\' OR LOCATE(CONVERT(? USING utf8mb4) COLLATE utf8mb4_bin,name)>0) ORDER BY name,id LIMIT 30',[$query,$query]);
    }

    public function create(string $name): int
    {
        $name=trim($name);
        if(!preg_match('/^.{1,255}$/usD',$name)||preg_match('/[\x00-\x1f\x7f]/',$name))throw new HttpError(422,'Geçersiz marka adı.');
        return $this->db->transaction(function()use($name){
            $this->db->execute('INSERT INTO global_catalog_brands(name) VALUES(?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)',[$name]);
            return $this->db->id();
        });
    }
    public function approve(int $brand,string $provider,string $external,string $digest): void
    {
        if(!preg_match('/^[a-z][a-z0-9-]{1,79}$/D',$provider)||$external===''||trim($external)!==$external||strlen($external)>190||preg_match('/[\x00-\x1f\x7f]/',$external)||!preg_match('/^[a-f0-9]{64}$/D',$digest))throw new HttpError(422,'Geçersiz marka kanıtı.');
        $this->db->transaction(function()use($brand,$provider,$external,$digest){
            if(!$this->db->one("SELECT id FROM modules WHERE id=? AND type='marketplace' AND installed=1 FOR UPDATE",[$provider])||!$this->db->one('SELECT id FROM global_catalog_brands WHERE id=? AND active=1 FOR UPDATE',[$brand]))throw new HttpError(404,'Etkin marka ve kurulu modül gerekli.');
            $old=$this->db->one('SELECT brand_id,external_id FROM global_catalog_provider_brands WHERE provider=? AND (brand_id=? OR external_id=?) FOR UPDATE',[$provider,$brand,$external]);
            if($old&&((int)$old['brand_id']!==$brand||$old['external_id']!==$external))throw new HttpError(409,'Marka eşleştirmesi çakışıyor.');
            $this->db->execute("INSERT INTO global_catalog_provider_brands(brand_id,provider,external_id,status,evidence_sha256,verified_at) VALUES(?,?,?,'verified',?,NOW()) ON DUPLICATE KEY UPDATE status='verified',evidence_sha256=VALUES(evidence_sha256),verified_at=NOW()",[$brand,$provider,$external,$digest]);
        });
    }
    /** Revoke the exact reviewed identity without deleting historical product links. */
    public function revoke(int $brand,string $provider,string $external): void
    {
        $this->db->transaction(function()use($brand,$provider,$external){
            $this->db->one('SELECT id FROM modules WHERE id=? FOR UPDATE',[$provider]);
            $this->db->one('SELECT id FROM global_catalog_brands WHERE id=? FOR UPDATE',[$brand]);
            if($this->db->execute("UPDATE global_catalog_provider_brands SET status='stale' WHERE brand_id=? AND provider=? AND external_id=? AND status='verified'",[$brand,$provider,$external])->rowCount()!==1)throw new HttpError(409,'Onaylı marka eşleştirmesi bulunamadı.');
        });
    }

    public function assign(int $tenant,int $product,int $brand): void
    {
        $this->db->transaction(function()use($tenant,$product,$brand){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            if(!$this->db->one('SELECT id FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$product]))throw new HttpError(404,'Ürün bulunamadı.');
            if(!$this->db->one('SELECT id FROM global_catalog_brands WHERE id=? AND active=1 FOR UPDATE',[$brand]))throw new HttpError(422,'Etkin merkezi marka seçin.');
            $this->db->execute('INSERT INTO global_catalog_product_brands(tenant_id,product_id,brand_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE brand_id=VALUES(brand_id)',[$tenant,$product,$brand]);
        });
    }
    public function legacy(int $tenant,int $product,bool $apply=false): bool
    {
        return $this->db->transaction(function()use($tenant,$product,$apply){
            $row=$this->db->one('SELECT p.brand_id legacy_id,b.name legacy_name,g.brand_id central_id FROM products p LEFT JOIN brands b ON b.tenant_id=p.tenant_id AND b.id=p.brand_id LEFT JOIN global_catalog_product_brands g ON g.tenant_id=p.tenant_id AND g.product_id=p.id WHERE p.tenant_id=? AND p.id=? FOR UPDATE',[$tenant,$product]);
            if(!$row)throw new HttpError(404,'Ürün bulunamadı.');
            if($row['central_id']!==null)return (bool)$this->db->one('SELECT id FROM global_catalog_brands WHERE id=? AND active=1',[$row['central_id']]);
            if($row['legacy_id']===null)return true;
            $match=$this->db->one('SELECT id FROM global_catalog_brands WHERE name=CONVERT(? USING utf8mb4) COLLATE utf8mb4_bin AND active=1',[$row['legacy_name']]);
            if(!$match)return false;
            if($apply)$this->assign($tenant,$product,(int)$match['id']);
            return $apply;
        });
    }
    public function remote(int $tenant,int $product,string $provider): ?string
    {
        $row=$this->db->one('SELECT p.brand_id legacy_id,g.brand_id central_id FROM products p LEFT JOIN global_catalog_product_brands g ON g.tenant_id=p.tenant_id AND g.product_id=p.id WHERE p.tenant_id=? AND p.id=?',[$tenant,$product]);
        if(!$row)throw new HttpError(404,'Ürün bulunamadı.');
        if($row['central_id']===null){
            if($row['legacy_id']!==null)throw new HttpError(409,'Eski marka merkezi katalogla uzlaştırılmalı.');
            return null;
        }
        $mapping=$this->db->one("SELECT m.external_id FROM global_catalog_provider_brands m JOIN global_catalog_brands b ON b.id=m.brand_id WHERE m.brand_id=? AND m.provider=? AND m.status='verified' AND b.active=1 FOR SHARE",[$row['central_id'],$provider]);
        if(!$mapping)throw new HttpError(409,'Merkezi marka eşleştirmesi doğrulanmalı.');
        return $mapping['external_id'];
    }
    public function reverse(string $provider,string $external): int
    {
        $row=$this->db->one("SELECT m.brand_id FROM global_catalog_provider_brands m JOIN global_catalog_brands b ON b.id=m.brand_id WHERE m.provider=? AND m.external_id=? AND m.status='verified' AND b.active=1 FOR SHARE",[$provider,$external]);
        if(!$row)throw new HttpError(409,'Uzak marka merkezi katalogla eşleşmedi.');
        return (int)$row['brand_id'];
    }
}
