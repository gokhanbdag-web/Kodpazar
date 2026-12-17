<?php
declare(strict_types=1);
namespace KodPazar\Core;

/** A release is a complete, signed inventory of managed application files. */
final class CoreRelease
{
    private const DIRS=['app','assets','bin','db'];
    private const FILES=['index.php','.htaccess','panel/index.php','VERSION','API.md','BILLING.md','FEATURES.md','README.md','SAAS-FINANCE.md','SDK.md','TEST-RESULTS.md','openapi.json','openapi-billing-webhook.json','openapi-provider-webhook.json','openapi-hub-management.json','UNIVERSAL-INTEGRATION-HUB.md','OPERATIONS.md'];
    private const MAX_ARCHIVE=67108864;
    private const MAX_EXPANDED=134217728;

    private static function safe(string $path): bool
    {
        if(in_array($path,self::FILES,true))return true;
        $parts=explode('/',$path);
        if(count($parts)<2||!in_array($parts[0],self::DIRS,true))return false;
        foreach($parts as $part)if(!preg_match('/^[A-Za-z0-9_-][A-Za-z0-9_.-]*$/D',$part))return false;
        return true;
    }

    public static function inventory(string $root): array
    {
        $files=[];
        foreach(self::FILES as $path){
            if(is_link($root.'/'.$path))throw new \RuntimeException('Symbolic link in managed release.');
            if(is_file($root.'/'.$path))$files[$path]=hash_file('sha256',$root.'/'.$path);
        }
        foreach(self::DIRS as $dir){
            $path=$root.'/'.$dir;
            if(is_link($path)||!is_dir($path))throw new \RuntimeException('Managed release directory missing.');
            $iter=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::SELF_FIRST);
            foreach($iter as $entry){
                if($entry->isLink())throw new \RuntimeException('Symbolic link in managed release.');
                if($entry->isDir())continue;
                $relative=substr($entry->getPathname(),strlen($root)+1);
                if(!$entry->isFile()||!self::safe($relative))throw new \RuntimeException('Invalid managed release path.');
                $files[$relative]=hash_file('sha256',$entry->getPathname());
            }
        }
        foreach(['VERSION','index.php','.htaccess','panel/index.php','app/bootstrap.php','bin/core-update.php','db/core.sql','db/saas.sql'] as $required)
            if(!isset($files[$required]))throw new \RuntimeException('Incomplete Core release.');
        ksort($files,SORT_STRING);
        return $files;
    }

    public static function build(string $root,string $archive,string $from): void
    {
        $version=CoreVersion::current($root);CoreVersion::validate($from);
        if(version_compare($version,$from,'<='))throw new \RuntimeException('Release must advance the version.');
        $files=self::inventory($root);
        $zip=new \ZipArchive();
        if($zip->open($archive,\ZipArchive::CREATE|\ZipArchive::EXCL)!==true)throw new \RuntimeException('Release archive unavailable.');
        try{
            if(!$zip->addFromString('release.json',json_encode(['format'=>1,'from'=>$from,'version'=>$version,'php_min'=>'8.0','files'=>$files],JSON_THROW_ON_ERROR)))throw new \RuntimeException('Release metadata failed.');
            foreach($files as $path=>$hash)if(!$zip->addFile($root.'/'.$path,$path))throw new \RuntimeException('Release file failed.');
            if(!$zip->close())throw new \RuntimeException('Release close failed.');
        }catch(\Throwable $e){@$zip->close();@unlink($archive);throw $e;}
    }

    public static function extract(string $archive,string $signature,string $publicKey,string $target,string $from): array
    {
        $size=filesize($archive);
        if($size===false||$size<1||$size>self::MAX_ARCHIVE)throw new \RuntimeException('Invalid release archive size.');
        $raw=file_get_contents($archive,false,null,0,self::MAX_ARCHIVE+1);
        $key=base64_decode(trim($publicKey),true);$sig=base64_decode(trim($signature),true);
        if($raw===false||strlen($raw)!==$size||$key===false||strlen($key)!==SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES||$sig===false||strlen($sig)!==SODIUM_CRYPTO_SIGN_BYTES||!sodium_crypto_sign_verify_detached($sig,$raw,$key))throw new \RuntimeException('Core release signature invalid.');
        if(file_exists($target)||!mkdir($target,0700))throw new \RuntimeException('Release staging unavailable.');
        $copy=$target.'/.verified.zip';
        $zip=new \ZipArchive();$opened=false;
        try{
            if(file_put_contents($copy,$raw)!==strlen($raw))throw new \RuntimeException('Release copy failed.');
            chmod($copy,0600);unset($raw);
            if($zip->open($copy,\ZipArchive::RDONLY)!==true)throw new \RuntimeException('Invalid release ZIP.');
            $opened=true;
            $manifest=json_decode((string)$zip->getFromName('release.json',1048577),true,32,JSON_THROW_ON_ERROR);
            if(($manifest['format']??null)!==1||($manifest['from']??null)!==$from||!is_string($manifest['version']??null)||version_compare(CoreVersion::validate($manifest['version']),$from,'<=')||($manifest['php_min']??null)!=='8.0'||!is_array($manifest['files']??null))throw new \RuntimeException('Incompatible Core release.');
            $files=$manifest['files'];
            if(count($files)>3000||$zip->numFiles!==count($files)+1)throw new \RuntimeException('Invalid release file count.');
            $seen=[];$total=0;
            for($i=0;$i<$zip->numFiles;$i++){
                $stat=$zip->statIndex($i);$path=$stat['name'];
                if(isset($seen[$path]))throw new \RuntimeException('Duplicate release entry.');
                $seen[$path]=true;
                if($path==='release.json')continue;
                $ops=0;$attrs=0;$zip->getExternalAttributesIndex($i,$ops,$attrs);
                if(!self::safe($path)||!isset($files[$path])||!is_string($files[$path])||!preg_match('/^[a-f0-9]{64}$/D',$files[$path])||(($attrs>>16)&0170000)===0120000)throw new \RuntimeException('Unsafe release entry.');
                $total+=$stat['size'];
                if($total>self::MAX_EXPANDED||$stat['size']>self::MAX_ARCHIVE)throw new \RuntimeException('Release expanded size limit.');
                $bytes=$zip->getFromIndex($i);
                if($bytes===false||!hash_equals($files[$path],hash('sha256',$bytes)))throw new \RuntimeException('Release checksum mismatch.');
                $out=$target.'/'.$path;
                if(!is_dir(dirname($out))&&!mkdir(dirname($out),0700,true))throw new \RuntimeException('Release directory failed.');
                if(file_put_contents($out,$bytes)!==strlen($bytes))throw new \RuntimeException('Release extraction failed.');
                chmod($out,0600);
            }
            $zip->close();$opened=false;unlink($copy);
            ksort($files,SORT_STRING);$manifest['files']=$files;
            if(CoreVersion::current($target)!==$manifest['version']||self::inventory($target)!==$files)throw new \RuntimeException('Release inventory mismatch.');
            return $manifest;
        }catch(\Throwable $e){if($opened)$zip->close();BackupFiles::clean($target);throw $e;}
    }
}
