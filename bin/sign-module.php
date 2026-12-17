<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if($argc!==3){fwrite(STDERR,"Usage: php bin/sign-module.php package.zip /private/module-secret.key\n");exit(1);}
function readSigningFile(string $path, string $label): string
{
    $data = is_file($path) ? @file_get_contents($path) : false;
    if ($data === false || $data === '' || strlen($data) !== @filesize($path)) {
        fwrite(STDERR, "Cannot read complete, nonempty $label.\n");
        exit(1);
    }
    return $data;
}

$key = base64_decode(trim(readSigningFile($argv[2], 'secret key')), true);
if ($key === false || strlen($key) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
    fwrite(STDERR, "Invalid signing key.\n");
    exit(1);
}
$package = readSigningFile($argv[1], 'module package');
echo base64_encode(sodium_crypto_sign_detached($package, $key)).PHP_EOL;
