<?php
declare(strict_types=1);
namespace KodPazar\Http;

/** Content fingerprints stay stable across requests and change with deployed bytes. */
final class AssetUrl
{
    private static array $versions=[];

    public static function url(string $file): string
    {
        if(!in_array($file,['bootstrap.min.css','app.css','bootstrap.bundle.min.js','app.js','vendor/qrcode-generator.js','mfa-qr.js'],true))
            throw new \InvalidArgumentException('Unknown static asset.');
        if(!isset(self::$versions[$file])){
            $path=KP_ROOT.'/assets/'.$file;
            $hash=is_file($path)?hash_file('sha256',$path):false;
            self::$versions[$file]=$hash===false?'missing':$hash;
        }
        return '/assets/'.$file.'?v='.self::$versions[$file];
    }
}
