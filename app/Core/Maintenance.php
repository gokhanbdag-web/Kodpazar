<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class Maintenance
{
    /** All web and worker operations hold this shared lock for their lifetime. */
    public static function enter()
    {
        $file=self::lock(LOCK_SH|LOCK_NB);
        if(self::enabled()||is_file(Config::directory().'/restore-incomplete.flag')||is_file(Config::directory().'/core-update-incomplete.flag')){
            fclose($file);
            throw new HttpError(503,'Sistem bakımda. Lütfen daha sonra tekrar deneyin.');
        }
        return $file;
    }

    private static function lock(int $mode)
    {
        $file=fopen(Config::directory().'/maintenance.lock','c');
        if(!$file)throw new \RuntimeException('Maintenance lock unavailable.');
        if(!flock($file,$mode)){
            fclose($file);
            throw new HttpError(503,'Sistem bakımda. Lütfen daha sonra tekrar deneyin.');
        }
        return $file;
    }

    /** Server administrator only; waits for active web/worker requests to drain. */
    public static function set(bool $enabled): void
    {
        if(PHP_SAPI!=='cli')throw new \LogicException('CLI only.');
        $file=self::lock(LOCK_EX);
        try{
            $flag=Config::directory().'/maintenance.flag';
            if($enabled){
                if(file_put_contents($flag,gmdate('c'),LOCK_EX)===false)throw new \RuntimeException('Maintenance flag could not be written.');
                chmod($flag,0600);
            }else{
                if(is_file(Config::directory().'/restore-incomplete.flag')||is_file(Config::directory().'/core-update-incomplete.flag')||is_file(Config::directory().'/schema-update-incomplete.flag'))throw new \RuntimeException('Incomplete restore or Core update; keep maintenance enabled.');
                if(is_file($flag)&&!unlink($flag))throw new \RuntimeException('Maintenance flag could not be removed.');
            }
        }finally{fclose($file);}
    }

    public static function exclusive()
    {
        if(PHP_SAPI!=='cli')throw new \LogicException('CLI only.');
        $file=self::lock(LOCK_EX);
        if(!self::enabled()||is_file(Config::directory().'/schema-update-incomplete.flag')){fclose($file);throw new \RuntimeException('Enable maintenance first and resolve any incomplete schema update.');}
        return $file;
    }

    /** Internal schema updater only: never bypass an unfinished restore or release. */
    public static function schemaUpdateLock()
    {
        $file=self::lock(LOCK_EX|LOCK_NB);
        foreach(['restore-incomplete.flag','core-update-incomplete.flag','schema-update-incomplete.flag'] as $marker){
            if(is_file(Config::directory().'/'.$marker)){fclose($file);throw new HttpError(503,'Önce yarım kalan güncellemeyi veya geri yüklemeyi çözün.');}
        }
        return $file;
    }

    public static function enabled(): bool
    {
        return is_file(Config::directory().'/maintenance.flag')||is_file(Config::directory().'/schema-update-incomplete.flag');
    }
}
