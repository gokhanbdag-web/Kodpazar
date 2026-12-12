<?php
declare(strict_types=1);
namespace KodPazar\Domain;
use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\{Registry,IntegrationJobGrants};

final class Inbound
{
    public function __construct(private Database $db,private array $config,private Registry $registry) {}

    private function account(int $tenant,string $module,int $connection,?string $capability=null): array
    {
        foreach($this->registry->connections($tenant,'marketplace') as $row){
            if((int)$row['id']===$connection&&$row['module_id']===$module&&($capability===null||in_array($capability,$row['capabilities'],true)))return $row;
        }
        throw new HttpError(404,'Pazaryeri bağlantısı bulunamadı.');
    }

    public function queue(int $tenant,string $module,int $connection,string $kind,string $cursor='',?array $actor=null): int
    {
        if(!in_array($kind,['products','orders'],true)||strlen($cursor)>500)throw new \InvalidArgumentException('Geçersiz aktarım isteği.');
        try{$cursor=\KodPazar\Modules\ImportPagination::cursor($cursor);}
        catch(\RuntimeException $e){throw new HttpError(422,'Geçersiz aktarım sayfa anahtarı.');}
        $operation='import_'.$kind;
        return $this->db->transaction(function()use($tenant,$module,$connection,$operation,$cursor,$actor){
            $grants=new IntegrationJobGrants($this->db,$this->registry);
            $revision=$actor===null?null:$grants->owner($tenant,$actor);
            $this->account($tenant,$module,$connection,$operation);
            $key=hash('sha256',$tenant.'|'.$connection.'|'.$operation.'|'.bin2hex(random_bytes(24)));
            $this->db->execute('INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,?,?,?)',[$tenant,$connection,$operation,json_encode(['cursor'=>$cursor],JSON_THROW_ON_ERROR),$key]);
            $job=$this->db->id();
            if($actor!==null)$grants->attach($tenant,$module,$job,$actor,$revision);
            return $job;
        });
    }

    // Remote records are staged, not silently merged into the central catalog.
    public function stage(array $job,array $result): void
    {
        if(!in_array($job['operation'],['import_products','import_orders'],true))return;
        if(($result['status']??null)!=='completed'||!is_array($result['records']??null)||count($result['records'])>100)throw new \RuntimeException('Geçersiz aktarım yanıtı.');
        $kind=$job['operation']==='import_products'?'product':'order';
        $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$job['tenant_id']]);
        $seen=[];
        foreach($result['records'] as $row){
            if(!is_array($row)||!is_string($row['external_id']??null)||trim($row['external_id'])===''||strlen($row['external_id'])>190||preg_match('/[\x00-\x1f\x7f]/',$row['external_id'])||trim($row['external_id'])!==$row['external_id'])throw new \RuntimeException('Geçersiz uzak kayıt kimliği.');
            if(isset($seen[$row['external_id']]))throw new \RuntimeException('Duplicate inbound record.');
            $seen[$row['external_id']]=true;
            $payload=json_encode($row,JSON_THROW_ON_ERROR);
            if(strlen($payload)>262144)throw new \RuntimeException('Uzak kayıt çok büyük.');
            $safe=true;
            if($kind==='order'){
                $safe=(new ProviderOrderSnapshot($this->db))->record($job,$row);
                $latest=$this->db->one('SELECT job_id FROM provider_order_snapshots WHERE tenant_id=? AND connection_id=? AND external_id=?',[$job['tenant_id'],$job['connection_id'],$row['external_id']]);
                if($latest&&(int)$latest['job_id']>(int)$job['id'])continue;
                $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$job['tenant_id']]);
                $existing=$this->db->one("SELECT local_id,status FROM inbound_records WHERE tenant_id=? AND connection_id=? AND kind='order' AND external_id=? FOR UPDATE",[$job['tenant_id'],$job['connection_id'],$row['external_id']]);
                if($safe&&$existing&&$existing['status']==='applied'){
                    (new InboundOrderStatus($this->db))->synchronize((int)$job['tenant_id'],(int)$job['connection_id'],(int)$existing['local_id'],$row);
                }
            }
            // A subsequent pull never overwrites a confirmed local mapping.
            $this->db->execute("INSERT INTO inbound_records(tenant_id,connection_id,kind,external_id,payload) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE payload=IF(status='pending',VALUES(payload),payload)",[$job['tenant_id'],$job['connection_id'],$kind,$row['external_id'],$payload]);
            if($safe)(new InboundPolicies($this->db,$this->config,$this->registry))->attempt((int)$job['tenant_id'],(int)$job['connection_id'],$kind,$row['external_id']);
        }
        $cursor=\KodPazar\Modules\ImportPagination::cursor($result['next_cursor']??'');
        $this->db->execute('INSERT INTO job_results(job_id,tenant_id,connection_id,result_json) VALUES(?,?,?,?)',[$job['id'],$job['tenant_id'],$job['connection_id'],json_encode(['Kayıt sayısı'=>count($result['records']),'Sonraki sayfa'=>$cursor],JSON_THROW_ON_ERROR)]);
    }

    public function rows(int $tenant,string $module): array
    {
        return $this->db->all('SELECT i.id,i.connection_id,i.kind,i.external_id,i.payload,i.status,i.local_id,e.reason policy_error,c.name account,s.state package_state,s.job_id snapshot_job,s.payload provider_snapshot FROM inbound_records i LEFT JOIN inbound_policy_errors e ON e.record_id=i.id LEFT JOIN provider_order_snapshots s ON s.tenant_id=i.tenant_id AND s.connection_id=i.connection_id AND s.external_id=i.external_id AND i.kind=\'order\' JOIN connections c ON c.tenant_id=i.tenant_id AND c.id=i.connection_id WHERE i.tenant_id=? AND c.module_id=? AND c.active=1 ORDER BY i.id DESC LIMIT 200',[$tenant,$module]);
    }

    public function apply(int $tenant,string $module,int $id,int $warehouse=0,int $existing=0): int
    {
        return $this->db->transaction(function()use($tenant,$module,$id,$warehouse,$existing){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $row=$this->db->one('SELECT * FROM inbound_records WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$id]);
            if(!$row)throw new HttpError(404,'Aktarım kaydı bulunamadı.');
            $this->account($tenant,$module,(int)$row['connection_id']);
            if($row['kind']==='order'&&$this->db->one("SELECT external_id FROM provider_order_snapshots WHERE tenant_id=? AND connection_id=? AND external_id=? AND state='review'",[$tenant,$row['connection_id'],$row['external_id']]))throw new HttpError(409,'Paket farkı incelemesi gerekli; otomatik stok işlemi engellendi.');
            if($row['status']==='applied')return (int)$row['local_id'];
            if($row['status']!=='pending')throw new HttpError(409,'Aktarım kaydı beklemede değil.');
            $data=json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);
            if($row['kind']==='product'){
                $sku=trim((string)($data['sku']??''));
                $manifest=json_decode($this->registry->require($tenant,$module)['manifest'],true,512,JSON_THROW_ON_ERROR);
                $central=(new GlobalCatalogPublication($this->db))->enabled($manifest)?(new GlobalCatalogInbound($this->db))->translate($module,$data):null;
                if($existing){
                    $product=$this->db->one('SELECT id FROM products WHERE tenant_id=? AND id=? AND sku=?',[$tenant,$existing,$sku]);
                    if(!$product)throw new HttpError(422,'Seçilen ürünün SKU bilgisi eşleşmiyor.');
                    $local=(int)$product['id'];
                    if($central!==null)(new GlobalCatalogInbound($this->db))->assertExisting($tenant,$local,$central);
                }else{
                    if($this->db->one('SELECT id FROM products WHERE tenant_id=? AND sku=?',[$tenant,$sku]))throw new HttpError(409,'Bu SKU mevcut. Ürünü açıkça seçerek eşleştirin.');
                    $local=(new Catalog($this->db,$this->config))->create($tenant,['sku'=>$sku,'name'=>$data['name']??'','barcode'=>$data['barcode']??'','price'=>$data['price']??'','cost'=>$data['cost']??'0','description'=>$data['description']??'','global_category_id'=>$central['category_id']??null]);
                    if($central!==null){
                        if($central['brand_id']!==null)(new GlobalCatalogBrands($this->db))->assign($tenant,$local,$central['brand_id']);
                        $taxonomy=new GlobalProductCatalog($this->db);
                        foreach($central['values'] as $attribute=>$value)$taxonomy->saveValue($tenant,$local,$attribute,$value);
                    }
                }
                $variants=$data['variants']??[];
                if(!is_array($variants)||count($variants)>100)throw new HttpError(422,'Geçersiz varyasyon listesi.');
                $seen=[];
                foreach($variants as $variant){
                    if(!is_array($variant)||!is_string($variant['sku']??null)||trim($variant['sku'])===''||isset($seen[$variant['sku']]))throw new HttpError(422,'Geçersiz veya tekrar eden varyasyon SKU.');
                    $seen[$variant['sku']]=true;
                    $localVariant=$this->db->one('SELECT id FROM variants WHERE tenant_id=? AND product_id=? AND sku=?',[$tenant,$local,$variant['sku']]);
                    if($existing){
                        if(!$localVariant)throw new HttpError(422,'Mevcut ürünün varyasyon SKU bilgisi eşleşmiyor.');
                        continue;
                    }
                    $attributes=$variant['attributes']??[];
                    if(!is_array($attributes))throw new HttpError(422,'Geçersiz varyasyon nitelikleri.');
                    $input=['sku'=>$variant['sku'],'barcode'=>$variant['barcode']??'','price'=>$variant['price']??$data['price'],'attributes'=>json_encode($attributes,JSON_THROW_ON_ERROR)];
                    if($central!==null){
                        $input['attributes']='{}';
                        $input['global_variant_values']=$central['variants'][$variant['sku']];
                    }
                    $catalog=new Catalog($this->db,$this->config);
                    if($localVariant)$catalog->updateVariant($tenant,$local,(int)$localVariant['id'],$input);
                    else $catalog->addVariant($tenant,$local,$input);
                }
                if($central!==null)(new GlobalCatalogInbound($this->db))->assertExisting($tenant,$local,$central);
                $listing=$this->db->one('SELECT external_id FROM listings WHERE tenant_id=? AND product_id=? AND connection_id=?',[$tenant,$local,$row['connection_id']]);
                if($listing&&$listing['external_id']!==$row['external_id'])throw new HttpError(409,'Ürünün farklı bir uzak kaydı bulunmaktadır.');
                $duplicate=$this->db->one('SELECT product_id FROM listings WHERE tenant_id=? AND connection_id=? AND external_id=? AND product_id<>?',[$tenant,$row['connection_id'],$row['external_id'],$local]);
                if($duplicate)throw new HttpError(409,'Uzak ürün başka bir yerel ürüne bağlı.');
                if(!$listing)$this->db->execute("INSERT INTO listings(tenant_id,product_id,connection_id,status,external_id) VALUES(?,?,?,'published',?)",[$tenant,$local,$row['connection_id'],$row['external_id']]);
            }else{
                if(!$this->db->one('SELECT id FROM warehouses WHERE tenant_id=? AND id=?',[$tenant,$warehouse]))throw new HttpError(422,'Geçerli depo seçiniz.');
                $lines=[];
                foreach($data['lines']??[] as $line){
                    $variant=$this->db->one('SELECT id FROM variants WHERE tenant_id=? AND sku=?',[$tenant,(string)($line['sku']??'')]);
                    if(!$variant)throw new HttpError(422,'Sipariş SKU eşleşmesi eksik.');
                    $lines[]=['variant_id'=>$variant['id'],'warehouse_id'=>$warehouse,'quantity'=>$line['quantity']??0,'price'=>$line['price']??'','vat_rate'=>$line['vat_rate']??'0'];
                }
                $local=(new Orders($this->db))->recordMany($tenant,'connection:'.$row['connection_id'],$row['external_id'],$lines,is_array($data['details']??null)?$data['details']:[],(string)($data['status']??'pending'));
            }
            $this->db->execute("UPDATE inbound_records SET status='applied',local_id=? WHERE tenant_id=? AND id=?",[$local,$tenant,$id]);
            $this->db->execute('DELETE FROM inbound_policy_errors WHERE record_id=?',[$id]);
            return $local;
        });
    }
}
