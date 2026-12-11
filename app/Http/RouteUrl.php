<?php
declare(strict_types=1);
namespace KodPazar\Http;

/** Browser URLs are clean; machine-facing and legacy query endpoints remain compatible. */
final class RouteUrl
{
    private const BROWSER_PATHS=[
        'site-home'=>'/', 'site-page'=>'/page', 'plans-public'=>'/plans',
        'purchase'=>'/purchase', 'purchase-status'=>'/purchase/status',
        'purchase-activate'=>'/purchase/activate', 'register'=>'/register',
        'login'=>'/login', 'personnel-login'=>'/personnel/login',
        'personnel-activate'=>'/personnel/activate', 'password-reset'=>'/password-reset',
    ];

    public static function isPublic(string $route): bool
    {
        return isset(self::BROWSER_PATHS[$route])||
            in_array($route,['site-media','webhook','billing-webhook','provider-media'],true)||str_starts_with($route,'api/');
    }

    public static function fromPath(string $path): ?string
    {
        // Root retains the installer and personal-mode entry behavior.
        if($path==='/')return null;
        $route=array_search(rtrim($path,'/'),self::BROWSER_PATHS,true);
        return $route===false?null:$route;
    }

    public static function url(string $route,array $params=[]): string
    {
        if(isset(self::BROWSER_PATHS[$route])){
            unset($params['r']);
            $query=http_build_query($params);
            return self::BROWSER_PATHS[$route].($query===''?'':'?'.$query);
        }
        $entry=self::isPublic($route)?'/index.php':'/panel/';
        return $entry.'?'.http_build_query(['r'=>$route]+$params);
    }
}
