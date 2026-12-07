<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class CatalogTransfer
{
    private const COLUMNS=['sku','name','barcode','cost','price','description'];

    public function __construct(private Database $db,private array $config) {}

    public function import(int $tenant,string $path): array
    {
        if(!is_file($path)||filesize($path)>2*1024*1024)throw new \InvalidArgumentException('CSV en fazla 2 MB olabilir.');
        $file=fopen($path,'rb');
        try{
            $header=fgetcsv($file,0,';','"','');
            if(!$header)throw new \InvalidArgumentException('CSV başlığı eksik.');
            $header[0]=preg_replace('/^\xEF\xBB\xBF/','',$header[0]);
            if($header!==self::COLUMNS)throw new \InvalidArgumentException('CSV başlıkları: '.implode(';',self::COLUMNS));
            $rows=[];
            while(($row=fgetcsv($file,0,';','"',''))!==false){
                if($row===[null])continue;
                if(count($rows)>=1000)throw new \InvalidArgumentException('Tek dosyada en fazla 1000 ürün aktarılabilir.');
                $rows[]=$row;
            }
        }finally{fclose($file);}
        $catalog=new Catalog($this->db,$this->config);$created=0;$errors=[];
        foreach($rows as $index=>$row){
            try{
                if(count($row)!==count(self::COLUMNS))throw new \InvalidArgumentException('Sütun sayısı hatalı.');
                $catalog->create($tenant,array_combine(self::COLUMNS,$row));
                $created++;
            }catch(\Throwable $e){
                $errors[]=['line'=>$index+2,'message'=>$e instanceof \InvalidArgumentException?$e->getMessage():'Ürün eklenemedi. SKU, paket limiti veya veritabanı kaydını kontrol edin.'];
            }
        }
        return ['created'=>$created,'errors'=>$errors];
    }

    public function export(int $tenant): void
    {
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
