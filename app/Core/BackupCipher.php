<?php
declare(strict_types=1);
namespace KodPazar\\Core;

final class BackupCipher
{
    private const MAGIC="KPBACKUP1\\n";
    private const BLOCK=1048576;

    public static function validate(#[\\SensitiveParameter] string $hex): void
    {
        if(preg_match('/^[a-fA-F0-9]{64}$/D',$hex)!==1)throw new \\InvalidArgumentException('KODPAZAR_BACKUP_KEY must contain 64 hexadecimal characters.');
    }

    public static function key(#[\\SensitiveParameter] string $hex): string
    {
        try{
            self::validate($hex);
            $key=hex2bin($hex);
            if(!is_string($key))throw new \\InvalidArgumentException('Backup key is invalid.');
            return $key;
        }finally{
            if($hex!=='')sodium_memzero($hex);
        }
    }

    private static function write($stream,string $bytes): void
    {
        for($offset=0,$length=strlen($bytes);$offset<$length;){
            $n=fwrite($stream,substr($bytes,$offset));
            if(!$n)throw new \\RuntimeException('Backup write failed.');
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
        if(strlen($data)!==$length)throw new \\RuntimeException('Truncated backup.');
        return $data;
    }

    public static function seal(string $source,string $destination,#[\\SensitiveParameter] string $hex): void
    {
        $key=null;$in=null;$out=null;$created=false;$ok=false;$state=null;
        try{
            $key=self::key($hex);
            $in=@fopen($source,'rb');
            if(!is_resource($in))throw new \\RuntimeException('Backup source could not be opened.');
            $out=@fopen($destination,'xb');
            if(!is_resource($out))throw new \\RuntimeException('Backup destination could not be created.');
            $created=true;
            if(!chmod($destination,0600))throw new \\RuntimeException('Backup file permissions are unsafe.');
            [$state,$header]=sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
            self::write($out,self::MAGIC.$header);
            while(!feof($in)){
                $plain=fread($in,self::BLOCK);
                if($plain===false)throw new \\RuntimeException('Backup read failed.');
                if($plain==='')break;
                try{
                    $cipher=sodium_crypto_secretstream_xchacha20poly1305_push($state,$plain,'',SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
                    self::write($out,pack('N',strlen($cipher)).$cipher);
                }finally{
                    if($plain!=='')sodium_memzero($plain);
                }
            }
            $final=sodium_crypto_secretstream_xchacha20poly1305_push($state,'','',SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
            self::write($out,pack('N',strlen($final)).$final);
            if(!fflush($out))throw new \\RuntimeException('Backup flush failed.');
            $ok=true;
        }finally{
            if(is_resource($in))fclose($in);
            if(is_resource($out))fclose($out);
            if(!$ok&&$created&&is_file($destination))@unlink($destination);
            if(is_string($state)&&$state!=='')sodium_memzero($state);
            if(is_string($key)&&$key!=='')sodium_memzero($key);
            if($hex!=='')sodium_memzero($hex);
        }
    }

    public static function open(string $source,string $destination,#[\\SensitiveParameter] string $hex): void
    {
        $key=null;$in=null;$out=null;$created=false;$ok=false;$state=null;
        try{
            $key=self::key($hex);
            $in=@fopen($source,'rb');
            if(!is_resource($in))throw new \\RuntimeException('Backup source could not be opened.');
            $out=@fopen($destination,'xb');
            if(!is_resource($out))throw new \\RuntimeException('Backup destination could not be created.');
            $created=true;
            if(!chmod($destination,0600))throw new \\RuntimeException('Restored backup file permissions are unsafe.');
            if(self::read($in,strlen(self::MAGIC))!==self::MAGIC)throw new \\RuntimeException('Unknown backup format.');
            $state=sodium_crypto_secretstream_xchacha20poly1305_init_pull(self::read($in,SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES),$key);
            $overhead=SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES;
            while(true){
                $length=unpack('N',self::read($in,4))[1];
                if($length<$overhead||$length>self::BLOCK+$overhead)throw new \\RuntimeException('Invalid encrypted record size.');
                $record=sodium_crypto_secretstream_xchacha20poly1305_pull($state,self::read($in,$length));
                if($record===false)throw new \\RuntimeException('Backup authentication failed.');
                try{
                    $tag=$record[1];
                    if($tag===SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL){
                        if($record[0]!==''||fread($in,1)!=='')throw new \\RuntimeException('Invalid final backup record.');
                        break;
                    }
                    if($tag!==SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE)throw new \\RuntimeException('Unexpected backup tag.');
                    self::write($out,$record[0]);
                }finally{
                    if(is_array($record)&&is_string($record[0]??null)&&$record[0]!=='')sodium_memzero($record[0]);
                    unset($record);
                }
            }
            if(!fflush($out))throw new \\RuntimeException('Backup flush failed.');
            $ok=true;
        }finally{
            if(is_resource($in))fclose($in);
            if(is_resource($out))fclose($out);
            if(!$ok&&$created&&is_file($destination))@unlink($destination);
            if(is_string($state)&&$state!=='')sodium_memzero($state);
            if(is_string($key)&&$key!=='')sodium_memzero($key);
            if($hex!=='')sodium_memzero($hex);
        }
    }
}
