<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\Registry;

final class ListingOperations
{
    public const OPERATIONS=['listing_status'=>'Durumu sorgula','update_product'=>'Yayındaki ürünü güncelle','unpublish_product'=>'Satışa kapat','republish_product'=>'Tekrar satışa aç'];
    public function __construct(private Database $db,private Registry $registry) {}

    private function account(int $tenant,int $connection,?string $operation=null): array
    {
        foreach($this->registry->connections($tenant,'marketplace') as $c)if((int)$c['id']===$connection&&($operation===null||in_array($operation,$c['capabilities'],true)))return $c;
        throw new HttpError(404,'Etkin mağaza veya işlem bulunamadı.');
    }

    public function content(int $tenant,int $product,int $connection,string $title,string $description,array $prices): void
    {
        $this->account($tenant,$connection);
        $description=DescriptionMarkup::sanitize($description);
        if(strlen($title)>240||strlen($description)>60000)throw new \InvalidArgumentException('Mağaza içerik sınırı aşıldı.');
        $this->db->transaction(function()use($tenant,$product,$connection,$title,$description,$prices){
            if(!$this->db->one('SELECT id FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$product]))throw new HttpError(404,'Ürün bulunamadı.');
            $this->db->execute('INSERT INTO listing_content(tenant_id,product_id,connection_id,title,description) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE title=VALUES(title),description=VALUES(description)',[$tenant,$product,$connection,$title,$description]);
            foreach($prices as $variant=>$price){
                if(!$this->db->one('SELECT id FROM variants WHERE tenant_id=? AND product_id=? AND id=?',[$tenant,$product,$variant]))throw new HttpError(404,'Varyasyon bulunamadı.');
                if(trim((string)$price)==='')$this->db->execute('DELETE FROM listing_variant_prices WHERE tenant_id=? AND connection_id=? AND variant_id=?',[$tenant,$connection,$variant]);
                else $this->db->execute('INSERT INTO listing_variant_prices(tenant_id,connection_id,variant_id,price) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE price=VALUES(price)',[$tenant,$connection,$variant,Catalog::money($price)]);
            }
        });
    }

    public function overrides(int $tenant,int $product,int $connection): array
    {
        $data=$this->db->one('SELECT title,description FROM listing_content WHERE tenant_id=? AND product_id=? AND connection_id=?',[$tenant,$product,$connection])??[];
        $data['variant_prices']=array_column($this->db->all('SELECT lp.variant_id,lp.price FROM listing_variant_prices lp JOIN variants v ON v.tenant_id=lp.tenant_id AND v.id=lp.variant_id WHERE lp.tenant_id=? AND lp.connection_id=? AND v.product_id=?',[$tenant,$connection,$product]),'price','variant_id');
        return $data;
    }

    public function queue(int $tenant,int $product,int $connection,string $operation): int
    {
        if(!isset(self::OPERATIONS[$operation]))throw new HttpError(422,'Geçersiz listeleme işlemi.');
        $this->account($tenant,$connection,$operation);
        return $this->db->transaction(function()use($tenant,$product,$connection,$operation){
            $p=$this->db->one('SELECT active FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$product]);
            $row=$this->db->one('SELECT * FROM listings WHERE tenant_id=? AND product_id=? AND connection_id=? FOR UPDATE',[$tenant,$product,$connection]);
            if(!$p||!$row||!$row['external_id'])throw new HttpError(404,'Uzak ürün kimliği bulunamadı.');
            if($operation==='republish_product'&&(!$p['active']||$row['status']!=='unpublished'))throw new HttpError(409,'Yeniden açmak için aktif yerel ve kapalı uzak ürün gerekli.');
            if(in_array($operation,['update_product','republish_product'],true)){
                if(!$p['active']||$this->db->one('SELECT product_id FROM catalog_cost_drafts WHERE tenant_id=? AND product_id=?',[$tenant,$product]))throw new HttpError(409,'Ürün satış onayı bekliyor.');
                $central=new GlobalCatalogPublication($this->db);
                $manifest=$central->connectionManifest($tenant,$connection);
                if(!$central->enabled($manifest))(new Attributes($this->db))->validatePublication($tenant,$product);
                $central->snapshot($tenant,$product,$connection,$manifest);
            }
            if(in_array($operation,['unpublish_product','update_product'],true)&&$row['status']!=='published')throw new HttpError(409,'Ürün yayında değil.');
            $busy=$this->db->one("SELECT id FROM jobs WHERE tenant_id=? AND connection_id=? AND operation IN ('publish_product','listing_status','update_product','unpublish_product','republish_product') AND status IN ('queued','running','review') AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.product_id'))=? LIMIT 1",[$tenant,$connection,(string)$product]);
            if($busy)throw new HttpError(409,'Mevcut listeleme işlemi sonuçlanmadı.');
            $payload=['product_id'=>$product,'external_id'=>$row['external_id'],'price_override'=>$row['price_override']];
            $key=hash('sha256',$tenant.'|'.$connection.'|'.$operation.'|'.bin2hex(random_bytes(24)));
            $this->db->execute('INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,?,?,?)',[$tenant,$connection,$operation,json_encode($payload,JSON_THROW_ON_ERROR),$key]);
            return $this->db->id();
        });
    }

    public function apply(array $job,array $payload,array $result): void
    {
        if(!isset(self::OPERATIONS[$job['operation']]))return;
        $state=$result['status']??null;
        $valid=['published','unpublished','pending','submitted','rejected'];
        if(!in_array($state,$valid,true))throw new \RuntimeException('Listing outcome unconfirmed.');
        if($job['operation']==='unpublish_product'&&!in_array($state,['unpublished','pending'],true))throw new \RuntimeException('Unpublish outcome unconfirmed.');
        if($job['operation']==='republish_product'&&!in_array($state,['published','pending','submitted','rejected'],true))throw new \RuntimeException('Republish outcome unconfirmed.');
        $row=$this->db->one('SELECT external_id FROM listings WHERE tenant_id=? AND connection_id=? AND product_id=? FOR UPDATE',[$job['tenant_id'],$job['connection_id'],$payload['product_id']]);
        if(!$row||$row['external_id']!==$payload['external_id'])throw new \RuntimeException('Listing identity changed.');
        $this->db->execute('UPDATE listings SET status=? WHERE tenant_id=? AND connection_id=? AND product_id=?',[$state,$job['tenant_id'],$job['connection_id'],$payload['product_id']]);
    }
}
