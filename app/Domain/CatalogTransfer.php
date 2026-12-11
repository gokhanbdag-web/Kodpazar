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
            if(!$variants&&$header===array_merge($columns,['global_category_id']))$columns=$header;
            if($header!==$columns)throw new \InvalidArgumentException('XLSX başlıkları: '.implode(';',$columns));
            return $this->apply($tenant,$rows,$update,$variants,$columns,$withoutCost,$central);
        }
        if(!is_file($path)||filesize($path)>2*1024*1024)throw new \InvalidArgumentException('CSV en fazla 2 MB olabilir.');
        $file=fopen($path,'rb');
        try{
            $header=fgetcsv($file,0,';','"','');
            if(!$header)throw new \InvalidArgumentException('CSV başlığı eksik.');
            $header[0]=preg_replace('/^\xEF\xBB\xBF/','',$header[0]);
            if(!$variants&&$header===array_merge($columns,['global_category_id']))$columns=$header;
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
        $catalog=new Catalog($this->db,$this->config);$created=0;$updated=0;$errors=[];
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
                    $this->db->transaction(function()use($tenant,$input,$catalog,$update){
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
                            $catalog->updateVariant($tenant,$id,(int)$v['id'],$input+['attributes'=>$v['attributes']]);
                        }else $catalog->addVariant($tenant,$id,$input);
                    });
                    if($update)$updated++;else $created++;
                }elseif($update){
                    $this->db->transaction(function()use($tenant,$input,$catalog,$withoutCost){
                        $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
                        $product=$this->db->one('SELECT * FROM products WHERE tenant_id=? AND sku=? FOR UPDATE',[$tenant,$input['sku']]);
                        if(!$product)throw new \InvalidArgumentException('Güncellenecek SKU bulunamadı.');
                        $catalog->update($tenant,(int)$product['id'],$input+['category_id'=>$product['category_id'],'brand_id'=>$product['brand_id']],null,$withoutCost);
                        $variant=$this->db->one('SELECT id,attributes FROM variants WHERE tenant_id=? AND product_id=? AND sku=?',[$tenant,$product['id'],$input['sku']]);
                        if($variant)$catalog->updateVariant($tenant,(int)$product['id'],(int)$variant['id'],$input+['attributes'=>$variant['attributes']]);
                    });
                    $updated++;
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

    public function export(int $tenant,string $format='csv',bool $variants=false,bool $central=false): void
    {
        if($central){
            $rows=[self::CENTRAL_COLUMNS];
            $attributes=new Attributes($this->db);
            $variants=$this->db->all("SELECT p.sku product_sku,v.id,v.sku,COALESCE(v.barcode,'') barcode,v.price FROM variants v JOIN products p ON p.tenant_id=v.tenant_id AND p.id=v.product_id WHERE v.tenant_id=? AND (EXISTS (SELECT 1 FROM variant_attribute_values a WHERE a.tenant_id=v.tenant_id AND a.variant_id=v.id) OR EXISTS (SELECT 1 FROM global_catalog_variant_values g WHERE g.tenant_id=v.tenant_id AND g.variant_id=v.id)) ORDER BY v.id LIMIT 10001",[$tenant]);
            if(count($variants)>10000)throw new \InvalidArgumentException('Merkezi varyasyon dışa aktarımı en fazla 10000 kayıt.');
            foreach($variants as $row){
                $shared=$this->db->all('SELECT attribute_id,value_id FROM global_catalog_variant_values WHERE tenant_id=? AND variant_id=?',[$tenant,$row['id']]);
                $values=$shared?array_column($shared,'value_id','attribute_id'):$attributes->selected($tenant,(int)$row['id'],true);
                $rows[]=[$row['product_sku'],$row['sku'],$row['barcode'],$row['price'],json_encode((object)$values,JSON_THROW_ON_ERROR)];
            }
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
        if($format==='xlsx'){
            $rows=[self::COLUMNS];
            foreach($this->db->all("SELECT p.sku,p.name,COALESCE((SELECT v.barcode FROM variants v WHERE v.tenant_id=p.tenant_id AND v.product_id=p.id AND v.sku=p.sku LIMIT 1),'') barcode,p.cost,p.price,p.description FROM products p WHERE p.tenant_id=? ORDER BY p.id LIMIT 10001",[$tenant]) as $row)$rows[]=array_values($row);
            Xlsx::download('kodpazar-urunler',$rows);
            return;
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="kodpazar-urunler.csv"');
        $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");
        fputcsv($out,self::COLUMNS,';','"','');
        $statement=$this->db->execute("SELECT p.sku,p.name,COALESCE((SELECT v.barcode FROM variants v WHERE v.tenant_id=p.tenant_id AND v.product_id=p.id ORDER BY v.id LIMIT 1),'') barcode,p.cost,p.price,p.description FROM products p WHERE p.tenant_id=? ORDER BY p.id",[$tenant]);
        while($row=$statement->fetch()){
            $values=array_map(static fn($value)=>FinancialReports::csvCell((string)$value),array_values($row));
            fputcsv($out,$values,';','"','');
        }
        fclose($out);
    }
}
