<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\{HttpError,Mode};

final class AdminLoginPath
{
    public static function validate(string $path): string
    {
        if(strlen($path)>180||!preg_match('~^/[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*$~D',$path))throw new \InvalidArgumentException('Geçerli tek veya çok seviyeli giriş yolu girin.');
        $first=strtolower(explode('/',substr($path,1))[0]);
        if(in_array($first,['index','index.php','assets','app','bin','db','tests','api','webhook','register','login','personnel','password-reset','dashboard'],true))throw new \InvalidArgumentException('Giriş yolu sistem rotasıyla çakışıyor.');
        return $path;
    }

    public static function path(array $config): string
    {
        return self::validate($config['admin_login_path']??'/admin/login');
    }

    public static function url(array $config): string
    {
        return '/index.php'.self::path($config);
    }

    public static function route(array $config,string $route,array $server): string
    {
        $path=parse_url($server['REQUEST_URI']??'/index.php',PHP_URL_PATH);
        if(!is_string($path))throw new HttpError(404,'Sayfa bulunamadı.');
        if(Mode::saas($config)&&in_array($path,[self::path($config),self::url($config)],true)){
            if(isset($_GET['r']))throw new HttpError(404,'Sayfa bulunamadı.');
            return 'admin-login';
        }
        if($route==='admin-login'||!in_array($path,['/','/index.php','/panel/','/panel/index.php'],true))throw new HttpError(404,'Sayfa bulunamadı.');
        return $route;
    }
}
