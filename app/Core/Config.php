<?php
declare(strict_types=1);
namespace KodPazar\Core;
final class Config {
    public static function directory(): string {
        $path = getenv('KODPAZAR_STORAGE') ?: dirname(KP_ROOT).'/kodpazar-storage';
        $root = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: realpath(KP_ROOT);
        if (!is_dir($path) && !mkdir($path, 0700, true) && !is_dir($path)) throw new \RuntimeException('Özel depolama dizini oluşturulamadı.');
        $real = realpath($path);
        if (!$real || $real === $root || str_starts_with($real, rtrim($root,'/').'/')) throw new \RuntimeException('Depolama dizini web kökü dışında olmalıdır.');
        return $real;
    }
    public static function read(): ?array {
        $file = self::directory().'/config.json';
        if (!is_file($file)) return null;
        return json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    }
    public static function write(array $data): void {
        $dir = self::directory(); $temp = tempnam($dir, 'config-');
        if ($temp === false) throw new \RuntimeException('Ayar dosyası oluşturulamadı.');
        chmod($temp, 0600);
        try {
            if (file_put_contents($temp, json_encode($data, JSON_THROW_ON_ERROR), LOCK_EX) === false || !rename($temp, $dir.'/config.json')) throw new \RuntimeException('Ayarlar kaydedilemedi.');
        } finally { if (is_file($temp)) unlink($temp); }
    }
}
