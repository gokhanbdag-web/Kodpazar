<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class CoreReleaseFiles
{
    public static function snapshot(string $source,string $target,array $files): void
    {
        if(!mkdir($target,0700))throw new \RuntimeException('Release snapshot unavailable.');
        foreach($files as $path=>$hash){
            $out=$target.'/'.$path;
            if(!is_dir(dirname($out))&&!mkdir(dirname($out),0700,true))throw new \RuntimeException('Snapshot directory unavailable.');
            if(!copy($source.'/'.$path,$out)||!hash_equals($hash,hash_file('sha256',$out)))throw new \RuntimeException('Snapshot checksum mismatch.');
            chmod($out,0600);
        }
    }

    /** During maintenance, replace only known managed files, with atomic per-file writes. */
    public static function replace(string $root,string $source,array $expected,array $previous): void
    {
        if(CoreRelease::inventory($source)!==$expected)throw new \RuntimeException('Staged release changed.');
        // Reserved deterministic temporary names allow recovery after a killed CLI.
        foreach(array_keys($expected+$previous) as $path){
            $parent=dirname($path);
            while($parent!=='.'){
                if(is_link($root.'/'.$parent))throw new \RuntimeException('Release destination symbolic link.');
                $parent=dirname($parent);
            }
            $temp=dirname($root.'/'.$path).'/.kp-core-update-'.hash('sha256',$path);
            if(is_link($temp))throw new \RuntimeException('Unexpected release temporary symbolic link.');
            if(is_file($temp)&&!unlink($temp))throw new \RuntimeException('Interrupted release temporary file cannot be removed.');
        }
        $actual=CoreRelease::inventory($root);
        foreach($actual as $path=>$hash){
            if((!isset($previous[$path])||!hash_equals($previous[$path],$hash))&&(!isset($expected[$path])||!hash_equals($expected[$path],$hash)))throw new \RuntimeException('Managed code modified outside release process.');
        }
        foreach($expected as $path=>$hash){
            if(($actual[$path]??null)===$hash)continue;
            $out=$root.'/'.$path;$dir=dirname($out);
            if(!is_dir($dir)&&!mkdir($dir,0755,true))throw new \RuntimeException('Release destination directory unavailable.');
            if(is_link($out)||is_link($dir))throw new \RuntimeException('Release destination symbolic link.');
            $temp=$dir.'/.kp-core-update-'.hash('sha256',$path);
            $handle=fopen($temp,'xb');
            if(!$handle)throw new \RuntimeException('Release temporary file unavailable.');
            fclose($handle);
            try{
                if(!copy($source.'/'.$path,$temp)||!hash_equals($hash,hash_file('sha256',$temp)))throw new \RuntimeException('Release write mismatch.');
                chmod($temp,0644);
                if(!rename($temp,$out))throw new \RuntimeException('Release file replace failed.');
            }finally{if(is_file($temp))unlink($temp);}
        }
        foreach(array_diff_key($actual,$expected) as $path=>$hash)if(!unlink($root.'/'.$path))throw new \RuntimeException('Obsolete Core file removal failed.');
        if(CoreRelease::inventory($root)!==$expected)throw new \RuntimeException('Deployed Core inventory mismatch.');
    }
}
