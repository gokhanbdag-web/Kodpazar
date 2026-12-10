<?php
declare(strict_types=1);
namespace KodPazar;
if (PHP_VERSION_ID < 80000) { http_response_code(500); exit('PHP 8.0+ required.'); }
define('KP_ROOT', dirname(__DIR__));
spl_autoload_register(static function(string $class): void {
    $prefix = 'KodPazar\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) return;
    $relative = substr($class, strlen($prefix));
    if (!preg_match('/^[A-Za-z0-9_\\\\]+$/D', $relative)) return;
    $path = __DIR__.'/'.str_replace('\\', '/', $relative).'.php';
    if (is_file($path)) require $path;
});
date_default_timezone_set('Europe/Istanbul');
