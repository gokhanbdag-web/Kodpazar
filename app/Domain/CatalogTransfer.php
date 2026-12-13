<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class CatalogTransfer
{
    private const COLUMNS=['sku','name','barcode','cost','price','description'];
    private const VARIANT_COLUMNS=['product_sku','sku','barcode','price','attributes'];
    private const SAFE_COLUMNS=['sku','name','barcode','price','description'];
    private const CENTRAL_COLUMNS=['product_sku','sku','barcode','price','attribute_values'];

    public function __construct(private Database $db,private array $config) {}

    public function import(int $tenant,string $path,string $format='csv',bool $update=false,bool $variants=false,bool $withoutCost=false,bool $central=false): array
    {
        if($central&&!$variants||$withoutCost&&$variants&&!$central)throw new \InvalidArgumentException('Merkezi nitelik aktarımı seçin.');
        $columns=$variants?($central?self::CENTRAL_COLUMNS:self::VARIANT_COLUMNS):($withoutCost?self::SAFE_COLUMNS:self::COLUMNS);
        if($format==='xlsx'){
            $rows=Xlsx::read($path);
            $header=array_shift($rows);
            if(!$variants&&in_array($header,[array_merge($columns,['global_category_id']),array_merge($columns,['global_category_id','global_brand_id'])],true))$columns=$header;
            if($header!==$columns)throw new \InvalidArgumentException('XLSX başlıkları: '.implode(';',$columns));
            return $this->apply($tenant,$rows,$update,$variants,$columns,$withoutCost,$central);
        }
        if(!is_file($path)||filesize($path)>2*1024*1024)throw new \InvalidArgumentException('CSV en fazla 2 MB olabilir.');
        $file=fopen($path,'rb');
        try{
            $header=fgetcsv($file,0,';','"','');
            if(!$header)throw new \InvalidArgumentException('CSV başlığı eksik.');
            $header[0]=preg_replace('/^\xEF\xBB\xBF/','',$header[0]);
            if(!$variants&&in_array($header,[array_merge($columns,['global_category_id']),array_merge($columns,['global_category_id','global_brand_id'])],true))$columns=$header;
            if($header!==$columns)throw new \InvalidArgumentException('CSV başlıkları: '.implode(';',$columns));
            $rows=[];
            while(($row=fgetcsv($file,0,';','"',''))!==false){
                if($row===[null])continue;
                if(count($rows)>=1000)throw new \InvalidArgumentException('Tek dosyada en fazla 1000 ürün aktarılabilir.');
                $rows[]=$row;
            }
        }finally{fclose($file);}
        return $this->apply($tenant,$rows,$update,$variants,$columns,$withoutCost,$central);
    }

    private function apply(int $tenant,array $rows,bool $update,bool $variants,array $columns,bool $withoutCost,bool $central): array
    {
        $catalog=new Catalog($this->db,$this->config);$created=0;$updated=0;$errors=[];$updatedIds=[];
        if(count($rows)>1000)throw new \InvalidArgumentException('Tek dosyada en fazla 1000 satır aktarılabilir.');
        foreach($rows as $index=>$row){
            try{
                if(count($row)!==count($columns))throw new \InvalidArgumentException('Sütun sayısı hatalı.');
                $input=array_combine($columns,$row);
                if($central){
                    $values=json_decode((string)$input['attribute_values'],true,32,JSON_THROW_ON_ERROR);
                    if(!is_array($values)||!$values)throw new \InvalidArgumentException('Merkezi nitelik ve değer ID eşlemesi gerekli.');
                    $input['attribute_values']=$values;
                }
                if($variants){
                    $identity=$this->db->transaction(function()use($tenant,$input,$catalog,$update,$updatedIds){
                        $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
                        $p=$this->db->one('SELECT id FROM products WHERE tenant_id=? AND sku=? FOR UPDATE',[$tenant,$input['product_sku']]);
                        if(!$p)throw new \InvalidArgumentException('Ana ürün SKU bulunamadı.');
                        $id=(int)$p['id'];
                        if(isset($input['attribute_values'])&&$this->db->one('SELECT category_id FROM global_catalog_product_categories WHERE tenant_id=? AND product_id=?',[$tenant,$id])){
                            $input['global_variant_values']=$input['attribute_values'];unset($input['attribute_values']);
                        }
                        if($update){
                            $v=$this->db->one('SELECT id,attributes FROM variants WHERE tenant_id=? AND product_id=? AND sku=? FOR UPDATE',[$tenant,$id,$input['sku']]);
                            if(!$v)throw new \InvalidArgumentException('Güncellenecek varyasyon bulunamadı.');
                            $variantId=(int)$v['id'];
                            if(isset($updatedIds[$variantId]))throw new \InvalidArgumentException('Tekrarlanan varyasyon SKU.');
                            $catalog->updateVariant($tenant,$id,$variantId,$input+['attributes'=>$v['attributes']]);
                            return $variantId;
                        }
                        $catalog->addVariant($tenant,$id,$input);
                        return null;
                    });
                    if($update&&$identity!==null){$updatedIds[$identity]=true;$updated++;}else $created++;
                }elseif($update){
                    $identity=$this->db->transaction(function()use($tenant,$input,$catalog,$withoutCost,$updatedIds){
                        $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
                        $product=$this->db->one('SELECT * FROM products WHERE tenant_id=? AND sku=? FOR UPDATE',[$tenant,$input['sku']]);
                        if(!$product)throw new \InvalidArgumentException('Güncellenecek SKU bulunamadı.');
                        if(isset($updatedIds[(int)$product['id']]))throw new \InvalidArgumentException('Tekrarlanan ürün SKU.');
                        $catalog->update($tenant,(int)$product['id'],$input+['category_id'=>$product['category_id'],'brand_id'=>$product['brand_id']],null,$withoutCost);
                        $variant=$this->db->one('SELECT id,attributes FROM variants WHERE tenant_id=? AND product_id=? AND sku=?',[$tenant,$product['id'],$input['sku']]);
                        if($variant)$catalog->updateVariant($tenant,(int)$product['id'],(int)$variant['id'],$input+['attributes'=>$variant['attributes']]);
                        return (int)$product['id'];
                    });
                    $updatedIds[$identity]=true;$updated++;
                }else{
                    $catalog->create($tenant,$input,$withoutCost);
                    $created++;
                }
            }catch(\Throwable $e){
                $errors[]=['line'=>$index+2,'message'=>$e instanceof \InvalidArgumentException||$e instanceof \KodPazar\Core\HttpError?$e->getMessage():'Ürün eklenemedi. SKU, paket limiti veya veritabanı kaydını kontrol edin.'];
            }
        }
        return ['created'=>$created,'updated'=>$updated,'errors'=>$errors];
    }

    /** Build the same identity-safe rows for CSV and XLSX. */
    public function centralRows(int $tenant): array
    {
        $locked=(new GlobalCatalogPolicy($this->db))->locked();
        $rows=[self::CENTRAL_COLUMNS];
        $attributes=new Attributes($this->db);
        $legacy=$locked?'':'EXISTS (SELECT 1 FROM variant_attribute_values a WHERE a.tenant_id=v.tenant_id AND a.variant_id=v.id) OR ';
        $variants=$this->db->all("SELECT p.sku product_sku,v.id,v.sku,COALESCE(v.barcode,'') barcode,v.price,EXISTS (SELECT 1 FROM global_catalog_product_categories c WHERE c.tenant_id=v.tenant_id AND c.product_id=v.product_id) central_category FROM variants v JOIN products p ON p.tenant_id=v.tenant_id AND p.id=v.product_id WHERE v.tenant_id=? AND (".$legacy."EXISTS (SELECT 1 FROM global_catalog_variant_values g WHERE g.tenant_id=v.tenant_id AND g.variant_id=v.id)) ORDER BY v.id LIMIT 10001",[$tenant]);
        if(count($variants)>10000)throw new \InvalidArgumentException('Merkezi varyasyon dışa aktarımı en fazla 10000 kayıt.');
        foreach($variants as $row){
            $shared=$this->db->all('SELECT attribute_id,value_id FROM global_catalog_variant_values WHERE tenant_id=? AND variant_id=?',[$tenant,$row['id']]);
            if(!$locked&&!$shared&&(bool)$row['central_category'])throw new \InvalidArgumentException('Merkezi kategoriye bağlı eski varyasyon seçimlerini dışa aktarmadan önce uzlaştırın: '.$row['sku']);
            $values=$locked||$shared?array_column($shared,'value_id','attribute_id'):$attributes->selected($tenant,(int)$row['id'],true);
            $rows[]=[$row['product_sku'],$row['sku'],$row['barcode'],$row['price'],json_encode((object)$values,JSON_THROW_ON_ERROR)];
        }
        return $rows;
    }

    public function export(int $tenant,string $format='csv',bool $variants=false,bool $central=false): void
    {
        $locked=(new GlobalCatalogPolicy($this->db))->locked();
        if($central){
            $rows=$this->centralRows($tenant);
            if($format==='xlsx'){Xlsx::download('kodpazar-merkezi-varyasyonlar',$rows);return;}
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="kodpazar-merkezi-varyasyonlar.csv"');
            $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");
            foreach($rows as $row)fputcsv($out,array_map(static fn($v)=>FinancialReports::csvCell((string)$v),$row),';','"','');
            fclose($out);return;
        }
        if($variants){
            $sql='SELECT p.sku product_sku,v.sku,v.barcode,v.price,v.attributes FROM variants v JOIN products p ON p.tenant_id=v.tenant_id AND p.id=v.product_id WHERE v.tenant_id=? ORDER BY v.id';
            if($format==='xlsx'){
                $rows=[self::VARIANT_COLUMNS];
                foreach($this->db->all($sql.' LIMIT 10001',[$tenant]) as $row)$rows[]=array_values($row);
                Xlsx::download('kodpazar-varyasyonlar',$rows);return;
            }
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="kodpazar-varyasyonlar.csv"');
            $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");
            fputcsv($out,self::VARIANT_COLUMNS,';','"','');
            $statement=$this->db->execute($sql,[$tenant]);
            while($row=$statement->fetch())fputcsv($out,array_map(static fn($v)=>FinancialReports::csvCell((string)$v),array_values($row)),';','"','');
            fclose($out);return;
        }
        $columns=$locked?array_merge(self::COLUMNS,['global_category_id','global_brand_id']):self::COLUMNS;
        $barcode=' AND v.sku=p.sku';
        $sql="SELECT p.sku,p.name,COALESCE((SELECT v.barcode FROM variants v WHERE v.tenant_id=p.tenant_id AND v.product_id=p.id".$barcode." LIMIT 1),'') barcode,p.cost,p.price,p.description";
        $sql.=$locked?",COALESCE(g.category_id,'') global_category_id,COALESCE(b.brand_id,'') global_brand_id FROM products p LEFT JOIN global_catalog_product_categories g ON g.tenant_id=p.tenant_id AND g.product_id=p.id LEFT JOIN global_catalog_product_brands b ON b.tenant_id=p.tenant_id AND b.product_id=p.id":" FROM products p";
        $sql.=' WHERE p.tenant_id=? ORDER BY p.id';
        if($format==='xlsx'){
            $rows=[$columns];
            foreach($this->db->all($sql.' LIMIT 10001',[$tenant]) as $row)$rows[]=array_values($row);
            Xlsx::download('kodpazar-urunler',$rows);
            return;
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="kodpazar-urunler.csv"');
        $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");
        fputcsv($out,$columns,';','"','');
        $statement=$this->db->execute($sql,[$tenant]);
        while($row=$statement->fetch()){
            $values=array_map(static fn($value)=>FinancialReports::csvCell((string)$value),array_values($row));
            fputcsv($out,$values,';','"','');
        }
        fclose($out);
    }
}
