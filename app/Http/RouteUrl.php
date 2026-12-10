<?php
declare(strict_types=1);
namespace KodPazar\Http;

/** Canonical browser entry points; legacy query routes remain compatible. */
final class RouteUrl
{
    public static function isPublic(string $route): bool
    {
        return in_array($route,[
            'site-home','site-page','site-media','plans-public','purchase','purchase-status',
            'purchase-activate','register','login','personnel-login','personnel-activate','password-reset',
            'webhook','billing-webhook',
        ],true)||str_starts_with($route,'api/');
    }

    public static function url(string $route,array $params=[]): string
    {
        $entry=self::isPublic($route)?'/index.php':'/panel/index.php';
        return $entry.'?'.http_build_query(['r'=>$route]+$params);
    }
}
