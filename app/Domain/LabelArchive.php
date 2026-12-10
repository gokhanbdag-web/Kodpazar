<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Config,HttpError};

final class LabelArchive
{
    public function __construct(private FulfillmentFiles $files) {}

    public function create(int $tenant,string $module,array $ids): string
    {
        $ids=BulkCatalog::ids($ids);
        $path=Config::directory().'/labels-'.bin2hex(random_bytes(16)).'.zip';
        $zip=new \ZipArchive();
        if($zip->open($path,\ZipArchive::CREATE|\ZipArchive::EXCL)!==true)throw new \RuntimeException('Etiket arşivi oluşturulamadı.');
        $ok=false;$closed=false;
        try{
            foreach($ids as $id){
                $file=$this->files->read($tenant,$module,$id);
                $extensions=['label_pdf'=>'pdf','label_png'=>'png','label_zpl'=>'zpl'];
                if(!isset($extensions[$file['kind']]))throw new HttpError(422,'Yalnız gönderi etiketleri seçilebilir.');
                if(!$zip->addFromString('label-'.$id.'.'.$extensions[$file['kind']],$file['content']))throw new \RuntimeException('Etiket arşivlenemedi.');
            }
            if(!$zip->close())throw new \RuntimeException('Arşiv tamamlanamadı.');
            $closed=true;
            if(!chmod($path,0600))throw new \RuntimeException('Arşiv izinleri ayarlanamadı.');
            $ok=true;return $path;
        }finally{if(!$ok){if(!$closed){try{$zip->close();}catch(\Throwable $ignored){error_log('KodPazar label archive close failed');}}if(is_file($path))unlink($path);}}
    }

    public function download(int $tenant,string $module,array $ids): void
    {
        $path=$this->create($tenant,$module,$ids);
        try{header('Content-Type: application/zip');header('Content-Disposition: attachment; filename="kodpazar-etiketler.zip"');header('Content-Length: '.filesize($path));readfile($path);}
        finally{unlink($path);}
    }
}
