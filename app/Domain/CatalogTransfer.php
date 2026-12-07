<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class CatalogTransfer
{
    private const COLUMNS=['sku','name','barcode','cost','price','description'];
    private const VARIANT_COLUMNS=['product_sku','sku','barcode','price','attributes'];

    public function __construct(private Database $db,private array $config) {}

    public function import(int $tenant,string $path,string $format='csv',bool $update=false,bool $variants=false): array
    {
        $columns=$variants?self::VARIANT_COLUMNS:self::COLUMNS;
        if($format==='xlsx'){
            $rows=Xlsx::read($path);
            $header=array_shift($rows);
            if($header!==$columns)throw new \InvalidArgumentException('XLSX başlıkları: '.implode(';',$columns));
            return $this->apply($tenant,$rows,$update,$variants);
        }
        if(!is_file($path)||filesize($path)>2*1024*1024)throw new \InvalidArgumentException('CSV en fazla 2 MB olabilir.');
        $file=fopen($path,'rb');
        try{
            $header=fgetcsv($file,0,';','"','');
            if(!$header)throw new \InvalidArgumentException('CSV başlığı eksik.');
            $header[0]=preg_replace('/^\xEF\xBB\xBF/','',$header[0]);
            if($header!==$columns)throw new \InvalidArgumentException('CSV başlıkları: '.implode(';',$columns));
            $rows=[];
            while(($row=fgetcsv($file,0,';','"',''))!==false){
                if($row===[null])continue;
                if(count($rows)>=1000)throw new \InvalidArgumentException('Tek dosyada en fazla 1000 ürün aktarılabilir.');
                $rows[]=$row;
            }
        }finally{fclose($file);}
        return $this->apply($tenant,$rows,$update,$variants);
    }

    private function apply(int $tenant,array $rows,bool $update,bool $variants): array
    {
        $catalog=new Catalog($this->db,$this->config);$created=0;$updated=0;$errors=[];$columns=$variants?self::VARIANT_COLUMNS:self::COLUMNS;
        foreach($rows as $index=>$row){
            try{
                if(count($row)!==count($columns))throw new \InvalidArgumentException('Sütun sayısı hatalı.');
                $input=array_combine($columns,$row);
                if($variants){
                    $this->db->transaction(function()use($tenant,$input,$catalog,$update){
                        $p=$this->db->one('SELECT id FROM products WHERE tenant_id=? AND sku=? FOR UPDATE',[$tenant,$input['product_sku']]);
                        if(!$p)throw new \InvalidArgumentException('Ana ürün SKU bulunamadı.');
                        $id=(int)$p['id'];
                        if($update){
                            $v=$this->db->one('SELECT id FROM variants WHERE tenant_id=? AND product_id=? AND sku=? FOR UPDATE',[$tenant,$id,$input['sku']]);
                            if(!$v)throw new \InvalidArgumentException('Güncellenecek varyasyon bulunamadı.');
                            $catalog->updateVariant($tenant,$id,(int)$v['id'],$input);
                        }else $catalog->addVariant($tenant,$id,$input);
                    });
                    if($update)$updated++;else $created++;
                }elseif($update){
                    $this->db->transaction(function()use($tenant,$input,$catalog){
                        $product=$this->db->one('SELECT * FROM products WHERE tenant_id=? AND sku=? FOR UPDATE',[$tenant,$input['sku']]);
                        if(!$product)throw new \InvalidArgumentException('Güncellenecek SKU bulunamadı.');
                        $catalog->update($tenant,(int)$product['id'],$input+['category_id'=>$product['category_id'],'brand_id'=>$product['brand_id']]);
                        $variant=$this->db->one('SELECT id,attributes FROM variants WHERE tenant_id=? AND product_id=? AND sku=?',[$tenant,$product['id'],$input['sku']]);
                        if($variant)$catalog->updateVariant($tenant,(int)$product['id'],(int)$variant['id'],$input+['attributes'=>$variant['attributes']]);
                    });
                    $updated++;
                }else{
                    $catalog->create($tenant,$input);
                    $created++;
                }
            }catch(\Throwable $e){
                $errors[]=['line'=>$index+2,'message'=>$e instanceof \InvalidArgumentException?$e->getMessage():'Ürün eklenemedi. SKU, paket limiti veya veritabanı kaydını kontrol edin.'];
            }
        }
        return ['created'=>$created,'updated'=>$updated,'errors'=>$errors];
    }

    public function export(int $tenant,string $format='csv',bool $variants=false): void
    {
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
