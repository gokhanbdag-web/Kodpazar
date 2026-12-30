<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class AutomaticSchemaUpdate
{
    private function stampPath(): string
    {
        return Config::directory().'/schema-auto-checked.json';
    }

    public function run(): void
    {
        $config=Config::read();
        if(!$config)return;
        $directory=Config::directory();
        foreach(['maintenance.flag','restore-incomplete.flag','core-update-incomplete.flag','schema-update-incomplete.flag'] as $marker){
            if(is_file($directory.'/'.$marker))return;
        }
        $version=CoreVersion::current();
        $mode=Mode::validate((string)($config['mode']??''));
        $stampPath=$this->stampPath();
        if(!is_link($stampPath)&&is_file($stampPath)){
            $stamp=json_decode((string)file_get_contents($stampPath),true);
            if(is_array($stamp)&&($stamp['version']??null)===$version&&($stamp['mode']??null)===$mode)return;
        }
        $db=new Database($config);
        if((new Migrations($db,$mode))->pending()){
            // SchemaUpdate owns the exclusive lock, durable failure marker and encrypted pre-DDL snapshot.
            (new SchemaUpdate())->run();
        }
        $this->saveStamp($version,$mode);
    }

    private function saveStamp(string $version,string $mode): void
    {
        $directory=Config::directory();
        $temporary=tempnam($directory,'schema-auto-');
        if($temporary===false)throw new \RuntimeException('Automatic schema state is unavailable.');
        try{
            if(!chmod($temporary,0600))throw new \RuntimeException('Automatic schema state permissions are unsafe.');
            $bytes=json_encode(['version'=>$version,'mode'=>$mode,'checked_at'=>gmdate('c')],JSON_THROW_ON_ERROR);
            if(file_put_contents($temporary,$bytes,LOCK_EX)!==strlen($bytes)||!rename($temporary,$this->stampPath()))throw new \RuntimeException('Automatic schema state could not be saved.');
        }finally{
            if(is_file($temporary))unlink($temporary);
        }
    }
}
