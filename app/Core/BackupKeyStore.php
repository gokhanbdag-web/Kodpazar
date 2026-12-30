<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class BackupKeyStore
{
    public static function path(): string
    {
        return Config::directory().'/backup.key';
    }

    public static function getOrCreate(): string
    {
        $directory=Config::directory();
        if(is_link($directory)||!is_dir($directory)||!chmod($directory,0700))throw new \RuntimeException('Private backup storage is unavailable.');
        $path=$directory.'/backup.key';
        if(is_link($path))throw new \RuntimeException('Backup key must not be a symbolic link.');
        $stream=@fopen($path,'x+b');
        if($stream!==false){
            $key='';
            $ok=false;
            try{
                $key=bin2hex(random_bytes(32));
                if(!chmod($path,0600))throw new \RuntimeException('Backup key permissions could not be restricted.');
                for($offset=0,$length=strlen($key);$offset<$length;){
                    $written=fwrite($stream,substr($key,$offset));
                    if(!$written)throw new \RuntimeException('Backup key could not be stored.');
                    $offset+=$written;
                }
                if(!fflush($stream))throw new \RuntimeException('Backup key could not be flushed.');
                if(function_exists('fsync')&&!fsync($stream))throw new \RuntimeException('Backup key could not be synchronized.');
                $ok=true;
            }finally{
                fclose($stream);
                if(!$ok){@unlink($path);if($key!=='')sodium_memzero($key);}
            }
            return $key;
        }
        clearstatcache(true,$path);
        if(is_link($path)||!is_file($path))throw new \RuntimeException('Backup key storage could not be created.');
        if((fileperms($path)&0777)!==0600&&!chmod($path,0600))throw new \RuntimeException('Backup key permissions are unsafe.');
        $key=file_get_contents($path);
        if(!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key))throw new \RuntimeException('Stored backup key is invalid.');
        return $key;
    }
}
