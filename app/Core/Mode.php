<?php
declare(strict_types=1);
namespace KodPazar\Core;
final class Mode {
    public const PERSONAL='personal'; public const SAAS='saas';
    public static function validate(string $mode): string { if(!in_array($mode,[self::PERSONAL,self::SAAS],true)) throw new \InvalidArgumentException('Geçersiz kurulum türü.'); return $mode; }
    public static function saas(array $config): bool { return ($config['mode']??'')===self::SAAS; }
    public static function packages(array $config): bool { return self::saas($config)&&($config['packages_enabled']??true)===true; }
}
