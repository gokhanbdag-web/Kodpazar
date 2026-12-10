<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class BackupFiles
{
    private const DIRECTORIES=['modules','product-images'];
    private const FILES=['module-public.key','core-release-public.key'];

    public static function add(\ZipArchive $zip,string $root): void
    {
        foreach(self::FILES as $name)if(is_file($root.'/'.$name))self::addFile($zip,$root,$root.'/'.$name);
        foreach(self::DIRECTORIES as $name){
            $dir=$root.'/'.$name;
            if(!is_dir($dir))continue;
            if(is_link($dir))throw new \RuntimeException('Symbolic link in backup storage.');
            $iter=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir,\FilesystemIterator::SKIP_DOTS));
            foreach($iter as $item){
                if($item->isLink()||!$item->isFile())throw new \RuntimeException('Unsupported private storage entry.');
                self::addFile($zip,$root,$item->getPathname());
            }
        }
    }

    private static function addFile(\ZipArchive $zip,string $root,string $path): void
    {
        if(is_link($path)||!$zip->addFile($path,'private/'.substr($path,strlen($root)+1)))throw new \RuntimeException('Cannot archive private file.');
    }

    public static function restore(\ZipArchive $zip,string $root): void
    {
        $seen=[];
        for($i=0;$i<$zip->numFiles;$i++){
            $name=$zip->getNameIndex($i);
            if(!is_string($name)||isset($seen[$name]))throw new \RuntimeException('Duplicate backup entry.');
            $seen[$name]=true;
            if(!str_starts_with($name,'private/'))continue;
            $relative=substr($name,8);
            $parts=explode('/',$relative);
            if(!in_array($relative,self::FILES,true)&&!(count($parts)>1&&in_array($parts[0],self::DIRECTORIES,true)))throw new \RuntimeException('Unknown private backup path.');
            foreach($parts as $part)if($part===''||$part==='.'||$part==='..'||!preg_match('/^[A-Za-z0-9_.-]+$/D',$part))throw new \RuntimeException('Unsafe private backup path.');
            $target=$root.'/'.$relative;
            if(!is_dir(dirname($target))&&!mkdir(dirname($target),0700,true))throw new \RuntimeException('Cannot restore directory.');
            $stream=$zip->getStream($name);$out=fopen($target,'xb');
            if(!$stream||!$out){if($stream)fclose($stream);if($out)fclose($out);throw new \RuntimeException('Cannot restore private file.');}
            chmod($target,0600);
            try{
                $bytes=stream_copy_to_stream($stream,$out);
                if($bytes===false||$bytes!==$zip->statIndex($i)['size'])throw new \RuntimeException('Incomplete private file.');
            }finally{fclose($stream);fclose($out);}
        }
    }

    public static function clean(string $dir): void
    {
        if(!is_dir($dir))return;
        $iter=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
        foreach($iter as $entry){if($entry->isDir()&&!$entry->isLink())rmdir($entry->getPathname());else unlink($entry->getPathname());}
        rmdir($dir);
    }
}
