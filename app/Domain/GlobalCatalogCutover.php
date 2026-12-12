<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError,Maintenance};

/** A one-way transition; no automatic deletion or fallback to tenant definitions. */
final class GlobalCatalogCutover
{
    public function __construct(private Database $db){}

    public function readiness(): array
    {
        $issues=[];$checked=0;$blocked=0;$pending=0;$listingBlocked=0;$cursor=0;
        if(!$this->db->one("SELECT id FROM global_catalog_releases WHERE status='approved' LIMIT 1")||!$this->db->one('SELECT id FROM global_catalog_categories WHERE active=1 AND selectable=1 LIMIT 1'))$issues[]='Onaylı merkezi katalog yüklenmeli.';
        $legacy=new GlobalCatalogLegacyValues($this->db);
        do{
            $rows=$this->db->all('SELECT id,tenant_id FROM products WHERE id>? ORDER BY id LIMIT 100',[$cursor]);
            foreach($rows as $row){
                $cursor=(int)$row['id'];$checked++;
                $result=$legacy->reconcile((int)$row['tenant_id'],$cursor,false);
                if(!$result['ready']||!(new GlobalCatalogBrands($this->db))->legacy((int)$row['tenant_id'],$cursor,false))$blocked++;
                if($result['pending_writes'])$pending++;
            }
        }while(count($rows)===100);
        if($blocked)$issues[]=$blocked.' ürün uzlaştırılmalı.';
        if($pending)$issues[]=$pending.' ürünün merkezi nitelik yazmaları tamamlanmalı.';
        $pub=new GlobalCatalogPublication($this->db);$cursor=0;
        do{
            $rows=$this->db->all("SELECT l.id,l.tenant_id,l.product_id,l.connection_id,m.manifest FROM listings l JOIN connections c ON c.tenant_id=l.tenant_id AND c.id=l.connection_id JOIN modules m ON m.id=c.module_id WHERE l.id>? AND l.external_id IS NOT NULL AND c.active=1 AND m.active=1 AND m.installed=1 ORDER BY l.id LIMIT 100",[$cursor]);
            foreach($rows as $row){
                $cursor=(int)$row['id'];$manifest=json_decode($row['manifest'],true,512,JSON_THROW_ON_ERROR);
                try{
                    if(!($manifest['central_catalog']??false))throw new HttpError(409,'Legacy adapter.');
                    $pub->snapshot((int)$row['tenant_id'],(int)$row['product_id'],(int)$row['connection_id'],$manifest);
                }catch(HttpError $e){$listingBlocked++;}
            }
        }while(count($rows)===100);
        if($listingBlocked)$issues[]=$listingBlocked.' aktif mağaza listelemesi merkezi yayın sözleşmesine geçirilmeli.';
        $unsupported=0;
        foreach($this->db->all("SELECT manifest FROM modules WHERE installed=1 AND active=1 AND type='marketplace'") as $row){
            $manifest=json_decode($row['manifest'],true,512,JSON_THROW_ON_ERROR);
            if(array_intersect(['publish_product','import_products','update_product','republish_product'],$manifest['capabilities']??[])&&!($manifest['central_catalog']??false))$unsupported++;
        }
        if($unsupported)$issues[]=$unsupported.' etkin adaptör merkezi katalog sözleşmesini desteklemiyor.';
        return ['ready'=>!$issues,'products_checked'=>$checked,'products_blocked'=>$blocked,'products_pending'=>$pending,'listings_blocked'=>$listingBlocked,'adapters_blocked'=>$unsupported,'issues'=>$issues];
    }

    /** Caller must hold the exclusive maintenance lock for the entire inspection and commit. */
    public function activate(): array
    {
        if(PHP_SAPI!=='cli'||!Maintenance::enabled())throw new HttpError(403,'Yetkili bakım işlemi gerekli.');
        return $this->db->transaction(function(){
            $row=$this->db->one('SELECT legacy_locked FROM global_catalog_policy WHERE id=1 FOR UPDATE');
            if(!$row)throw new \RuntimeException('Central catalog policy missing.');
            if($row['legacy_locked'])return ['activated'=>true,'already_locked'=>true];
            $result=$this->readiness();
            if(!$result['ready'])return $result+['activated'=>false];
            $this->db->execute('UPDATE global_catalog_policy SET legacy_locked=1,locked_at=NOW() WHERE id=1');
            return $result+['activated'=>true];
        });
    }
}
