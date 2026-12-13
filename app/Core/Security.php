<?php
declare(strict_types=1);
namespace KodPazar\Core;
final class Security {
    public static function start(string $sessionName='kodpazar_session'): void {
        ini_set('session.use_strict_mode','1'); ini_set('session.use_only_cookies','1');
        session_name($sessionName);
        session_set_cookie_params(['httponly'=>true,'secure'=>(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off'),'samesite'=>'Lax','path'=>'/']);
        session_start();
    }
    public static function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
    public static function verifyCsrf(): void { if (!is_string($_POST['_csrf']??null)||!hash_equals(self::csrf(), $_POST['_csrf'])) throw new HttpError(403,'Geçersiz güvenlik anahtarı.'); }
    public static function encrypt(string $value,string $key): string {
        $nonce=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce.sodium_crypto_secretbox($value,$nonce,self::key($key)));
    }
    public static function decrypt(string $value,string $key): string {
        $raw=base64_decode($value,true); $n=SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        if ($raw===false || strlen($raw)<$n+SODIUM_CRYPTO_SECRETBOX_MACBYTES) throw new \RuntimeException('Geçersiz şifreli veri.');
        $plain=sodium_crypto_secretbox_open(substr($raw,$n),substr($raw,0,$n),self::key($key));
        if ($plain===false) throw new \RuntimeException('Şifreli veri doğrulanamadı.'); return $plain;
    }
    private static function key(string $key): string { $raw=base64_decode($key,true); if($raw===false||strlen($raw)!==SODIUM_CRYPTO_SECRETBOX_KEYBYTES) throw new \RuntimeException('Invalid application key.'); return $raw; }
}
