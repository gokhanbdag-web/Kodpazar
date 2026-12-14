<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\HttpError;

final class PublicSiteInput
{
    public static function text(array $input,string $key,int $max,bool $required=true): string
    {
        $value=$input[$key]??'';
        if(!is_string($value))throw new HttpError(422,'Geçersiz alan: '.$key);
        $value=trim($value);
        if(($required&&$value==='')||strlen($value)>$max||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$value))throw new HttpError(422,'Geçersiz alan: '.$key);
        return $value;
    }

    public static function integer(array $input,string $key,int $min=0,int $max=PHP_INT_MAX): int
    {
        return OrderCreation::integer($input[$key]??null,$min,$max);
    }

    public static function flag(array $input,string $key): int
    {
        if(!in_array($input[$key]??null,['0','1',0,1],true))throw new HttpError(422,'Geçersiz durum: '.$key);
        return (int)$input[$key];
    }

    public static function slug(string $slug,array $config): string
    {
        if(!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$slug)||strlen($slug)>80||self::reserved('/'.$slug,$config))throw new HttpError(422,'Sayfa adresi geçersiz veya sistem için ayrılmış.');
        return $slug;
    }

    private static function reserved(string $path,array $config): bool
    {
        $first=strtolower(explode('/',ltrim($path,'/'))[0]);
        $admin=strtolower(explode('/',ltrim($config['admin_login_path']??'/admin','/'))[0]);
        return in_array($first,['admin',$admin,'api','panel','auth','app','assets','bin','db','tests','storage','index.php','webhook','billing-webhook','site-media','provider-media','login','register','personnel','password-reset','plans','purchase','dashboard','page'],true);
    }

    /** Links never run code, disclose the private administrator entry, or invoke a query route. */
    public static function url(string $url,array $config): string
    {
        if($url===''||strlen($url)>1000||preg_match('/[\x00-\x20\x7f\\\\]/',$url))throw new HttpError(422,'Geçersiz bağlantı.');
        $decoded=$url;
        for($i=0;$i<5;$i++)$decoded=rawurldecode($decoded);
        if(preg_match('/[\x00-\x20\x7f\\\\]/',$decoded)||str_starts_with($decoded,'//'))throw new HttpError(422,'Geçersiz bağlantı.');
        $parts=parse_url($decoded);
        if($parts===false||isset($parts['user'])||isset($parts['pass']))throw new HttpError(422,'Geçersiz bağlantı.');
        if(str_starts_with($url,'/')){
            if(isset($parts['scheme'])||isset($parts['host']))throw new HttpError(422,'Geçersiz yerel bağlantı.');
        }elseif(!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower($parts['scheme']??''),['http','https'],true)||empty($parts['host']))throw new HttpError(422,'Yalnız güvenli yerel veya HTTP/HTTPS bağlantıları kullanılabilir.');
        $path=$parts['path']??'/';
        if(str_contains($path,'%')||preg_match('~(?:^|/)\.{1,2}(?:/|$)~',$path))throw new HttpError(422,'Geçersiz bağlantı yolu.');
        $public=['/','/login','/personnel/login','/personnel/activate','/password-reset','/register','/plans','/purchase','/purchase/status','/purchase/activate','/page'];
        if(self::reserved($path,$config)&&!in_array(rtrim($path,'/')?:'/',$public,true))throw new HttpError(422,'Yönetim veya sistem bağlantısı yayımlanamaz.');
        parse_str($parts['query']??'',$query);
        if(isset($query['r']))throw new HttpError(422,'Sistem rotası bağlantısı yayımlanamaz.');
        return $url;
    }

    public static function path(string $url): string
    {
        for($i=0;$i<5;$i++)$url=rawurldecode($url);
        return strtolower((string)(parse_url($url,PHP_URL_PATH)??'/'));
    }
}
