<?php
declare(strict_types=1);
namespace KodPazar\Modules;

use KodPazar\Core\{Config,Security};

final class ActionFiles
{
    public const MAX_BYTES=2097152;
    public const MIMES=['image/jpeg','image/png','application/pdf','application/zpl'];

    public static function validate(string $bytes,string $mime): void
    {
        if($bytes===''||strlen($bytes)>self::MAX_BYTES||!in_array($mime,self::MIMES,true))throw new \InvalidArgumentException('Geçersiz dosya.');
        if($mime==='application/pdf'){
            if(!str_starts_with($bytes,'%PDF-')||!str_contains(substr($bytes,-1024),'%%EOF'))throw new \InvalidArgumentException('Geçersiz PDF.');
        }elseif($mime==='application/zpl'){
            if(!str_starts_with(trim($bytes),'^XA')||!str_ends_with(trim($bytes),'^XZ')||preg_match('/[^\x09\x0a\x0d\x20-\x7e]/',$bytes))throw new \InvalidArgumentException('Geçersiz etiket.');
        }else{
            $image=@getimagesizefromstring($bytes);
            if(!$image||$image['mime']!==$mime||$image[0]<1||$image[1]<1||$image[0]*$image[1]>25000000)throw new \InvalidArgumentException('Geçersiz görsel.');
        }
    }

    public static function capture(array $fields,array $uploads): array
    {
        $out=[];$total=0;
        foreach($fields as $id=>$field){
            if(($field['type']??'text')!=='file')continue;
            $error=$uploads['error'][$id]??UPLOAD_ERR_NO_FILE;
            if($error===UPLOAD_ERR_NO_FILE&&!($field['required']??true))continue;
            $tmp=$uploads['tmp_name'][$id]??null;
            if($error!==UPLOAD_ERR_OK||!is_string($tmp)||!is_uploaded_file($tmp)||filesize($tmp)>self::MAX_BYTES)throw new \InvalidArgumentException('Geçerli dosya yükleyin.');
            $bytes=file_get_contents($tmp,false,null,0,self::MAX_BYTES+1);
            if($bytes===false)throw new \RuntimeException('Dosya okunamadı.');
            $mime=(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
            if(!is_string($mime)||!in_array($mime,$field['mimes'],true))throw new \InvalidArgumentException('Dosya türü izinli değil.');
            self::validate($bytes,$mime);
            $total+=strlen($bytes);
            if($total>self::MAX_BYTES)throw new \InvalidArgumentException('Toplam dosya boyutu aşıldı.');
            $out[$id]=['mime'=>$mime,'base64'=>base64_encode($bytes),'checksum'=>hash('sha256',$bytes)];
        }
        return $out;
    }

    public static function seal(array $files): string
    {
        $config=Config::read();
        if(!$config)throw new \RuntimeException('Uygulama yapılandırılmadı.');
        return Security::encrypt(json_encode($files,JSON_THROW_ON_ERROR),$config['key']);
    }

    // Called only within the authorized dispatch callback. Never pass private paths.
    public static function open(array $payload,string $key): array
    {
        if(!isset($payload['_core_action_files']))return $payload;
        $files=json_decode(Security::decrypt($payload['_core_action_files'],$key),true,16,JSON_THROW_ON_ERROR);
        unset($payload['_core_action_files']);
        if(!is_array($files))throw new \RuntimeException('Geçersiz dosya kaydı.');
        foreach($files as $file){
            if(!is_array($file)||!is_string($file['base64']??null)||!is_string($file['mime']??null)||!is_string($file['checksum']??null))throw new \RuntimeException('Geçersiz dosya kaydı.');
            $bytes=base64_decode($file['base64'],true);
            if($bytes===false||!hash_equals($file['checksum'],hash('sha256',$bytes)))throw new \RuntimeException('Dosya bütünlüğü bozuldu.');
            self::validate($bytes,$file['mime']);
        }
        $payload['action_files']=$files;
        return $payload;
    }
}
