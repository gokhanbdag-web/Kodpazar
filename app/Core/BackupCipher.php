<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class BackupCipher
{
    private const MAGIC="KPBACKUP1\n";
    private const BLOCK=1048576;

    public static function key(string $hex): string
    {
        if(!preg_match('/^[a-fA-F0-9]{64}$/D',$hex))throw new \InvalidArgumentException('KODPAZAR_BACKUP_KEY must contain 64 hexadecimal characters.');
        return hex2bin($hex);
    }

    private static function write($stream,string $bytes): void
    {
        for($offset=0,$length=strlen($bytes);$offset<$length;){
            $n=fwrite($stream,substr($bytes,$offset));
            if(!$n)throw new \RuntimeException('Backup write failed.');
            $offset+=$n;
        }
    }

    private static function read($stream,int $length): string
    {
        $data='';
        while(strlen($data)<$length&&!feof($stream)){
            $chunk=fread($stream,$length-strlen($data));
            if($chunk===false||$chunk==='')break;
            $data.=$chunk;
        }
        if(strlen($data)!==$length)throw new \RuntimeException('Truncated backup.');
        return $data;
    }

    public static function seal(string $source,string $destination,string $hex): void
    {
        $key=self::key($hex);
        $in=fopen($source,'rb');$out=fopen($destination,'xb');
        if(!$in||!$out){if($in)fclose($in);if($out){fclose($out);unlink($destination);}throw new \RuntimeException('Backup file could not be opened.');}
        chmod($destination,0600);
        $ok=false;
        try{
            [$state,$header]=sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
            self::write($out,self::MAGIC.$header);
            while(!feof($in)){
                $plain=fread($in,self::BLOCK);
                if($plain===false)throw new \RuntimeException('Backup read failed.');
                if($plain==='')break;
                $cipher=sodium_crypto_secretstream_xchacha20poly1305_push($state,$plain,'',SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
                self::write($out,pack('N',strlen($cipher)).$cipher);
            }
            $final=sodium_crypto_secretstream_xchacha20poly1305_push($state,'','',SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
            self::write($out,pack('N',strlen($final)).$final);
            if(!fflush($out))throw new \RuntimeException('Backup flush failed.');
            $ok=true;
        }finally{fclose($in);fclose($out);if(!$ok)unlink($destination);sodium_memzero($key);}
    }

    public static function open(string $source,string $destination,string $hex): void
    {
        $key=self::key($hex);
        $in=fopen($source,'rb');$out=fopen($destination,'xb');
        if(!$in||!$out){if($in)fclose($in);if($out){fclose($out);unlink($destination);}throw new \RuntimeException('Backup file could not be opened.');}
        chmod($destination,0600);$ok=false;
        try{
            if(self::read($in,strlen(self::MAGIC))!==self::MAGIC)throw new \RuntimeException('Unknown backup format.');
            $state=sodium_crypto_secretstream_xchacha20poly1305_init_pull(self::read($in,SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES),$key);
            $overhead=SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES;
            while(true){
                $length=unpack('N',self::read($in,4))[1];
                if($length<$overhead||$length>self::BLOCK+$overhead)throw new \RuntimeException('Invalid encrypted record size.');
                $record=sodium_crypto_secretstream_xchacha20poly1305_pull($state,self::read($in,$length));
                if($record===false)throw new \RuntimeException('Backup authentication failed.');
                [$plain,$tag]=$record;
                if($tag===SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL){
                    if($plain!==''||fread($in,1)!=='')throw new \RuntimeException('Invalid final backup record.');
                    break;
                }
                if($tag!==SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE)throw new \RuntimeException('Unexpected backup tag.');
                self::write($out,$plain);
            }
            if(!fflush($out))throw new \RuntimeException('Backup flush failed.');
            $ok=true;
        }finally{fclose($in);fclose($out);if(!$ok)unlink($destination);sodium_memzero($key);}
    }
}
