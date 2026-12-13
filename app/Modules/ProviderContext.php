<?php
declare(strict_types=1);
namespace KodPazar\Modules;

final class ProviderContext
{
    public static function origin(): ?string
    {
        $base=getenv('KODPAZAR_PUBLIC_BASE_URL');
        if($base===false||$base==='')return null;
        if(!preg_match('~^https://[a-zA-Z0-9](?:[a-zA-Z0-9.-]*[a-zA-Z0-9])?(?::443)?/?$~D',$base)||!filter_var($base,FILTER_VALIDATE_URL))throw new \RuntimeException('Geçersiz HTTPS uygulama adresi.');
        return rtrim($base,'/');
    }

    public static function callback(int $connection): ?string
    {
        $origin=self::origin();
        return $origin===null?null:$origin.'/index.php?'.http_build_query(['r'=>'webhook','connection_id'=>$connection]);
    }
}
