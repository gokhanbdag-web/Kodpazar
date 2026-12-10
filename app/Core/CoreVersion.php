<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class CoreVersion
{
    public static function validate(string $version): string
    {
        if(!preg_match('/^(0|[1-9][0-9]{0,5})\.(0|[1-9][0-9]{0,5})\.(0|[1-9][0-9]{0,5})$/D',$version))throw new \RuntimeException('Invalid Core version.');
        return $version;
    }

    public static function current(?string $root=null): string
    {
        $path=($root??KP_ROOT).'/VERSION';
        if(!is_file($path)||is_link($path))throw new \RuntimeException('Core version missing.');
        return self::validate(trim((string)file_get_contents($path)));
    }
}
