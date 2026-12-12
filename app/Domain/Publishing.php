<?php
declare(strict_types=1);
namespace KodPazar\Domain;
use KodPazar\Core\{Database,HttpError};use KodPazar\Modules\Registry;
final class Publishing {
    private Database $db;private Registry $registry;
    public function __construct(Database $db,Registry $registry){$this->db=$db;$this->registry=$registry;}
    public function queue(int $tenant,int $product,array $targets,array $prices=[]): int {
        if(!$this->db->one('SELECT id FROM products WHERE tenant_id=? AND id=?',[$tenant,$product])) throw new HttpError(404,'Ürün bulunamadı.');
        $allowed=[];foreach($this->registry->connections($tenant,'marketplace') as $c)if(in_array('publish_product',$c['capabilities'],true))$allowed[(int)$c['id']]=$c;
        $targets=BulkCatalog::ids($targets);foreach($targets as $id)if(!isset($allowed[$id])) throw new HttpError(403,'Bu mağazada yayınlama yapılamaz.');
        return $this->db->transaction(function()use($tenant,$product,$targets,$prices){
            $current=$this->db->one('SELECT active FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$product]);
            if(!$current||!$current['active'])throw new HttpError(409,'Pasif ürün yayınlanamaz.');
            if($this->db->one('SELECT product_id FROM catalog_cost_drafts WHERE tenant_id=? AND product_id=?',[$tenant,$product]))throw new HttpError(409,'Alış maliyeti onaylanmamış ürün yayınlanamaz.');
            foreach($targets as $id){
            $central=new GlobalCatalogPublication($this->db);
            $manifest=$central->connectionManifest($tenant,$id);
            if(!$central->enabled($manifest))(new Attributes($this->db))->validatePublication($tenant,$product);
            $central->snapshot($tenant,$product,$id,$manifest);
            $listing=$this->db->one('SELECT status,external_id FROM listings WHERE tenant_id=? AND product_id=? AND connection_id=? FOR UPDATE',[$tenant,$product,$id]);
            if($listing&&($listing['external_id']||!in_array($listing['status'],['rejected'],true)))throw new HttpError(409,'Mevcut uzak kayıt için listeleme işlemlerini kullanın.');
            $existing=$this->db->one("SELECT id FROM jobs WHERE tenant_id=? AND connection_id=? AND operation IN ('publish_product','listing_status','update_product','unpublish_product','republish_product') AND status IN ('queued','running','review') AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.product_id'))=? LIMIT 1",[$tenant,$id,(string)$product]);
            if($existing)throw new HttpError(409,'Önce mevcut yayınlama işlemini sonuçlandırın.');
            $override=trim((string)($prices[$id]??''));$price=$override===''?null:Catalog::money($override);
            $this->db->execute('INSERT INTO listings(tenant_id,product_id,connection_id,status,price_override) VALUES(?,?,?,\'queued\',?) ON DUPLICATE KEY UPDATE status=\'queued\',price_override=VALUES(price_override)',[$tenant,$product,$id,$price]);
            $payload=json_encode(['product_id'=>$product,'price_override'=>$price],JSON_THROW_ON_ERROR);$key=hash('sha256',$tenant.'|'.$id.'|'.$payload.'|'.bin2hex(random_bytes(16)));
            $this->db->execute('INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,\'publish_product\',?,?)',[$tenant,$id,$payload,$key]);
        }return count($targets);});
    }
}
