<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if($argc!==3){fwrite(STDERR,"Usage: php bin/sign-module.php package.zip /private/module-secret.key\n");exit(1);}
$key=base64_decode(trim((string)file_get_contents($argv[2])),true);if($key===false||strlen($key)!==SODIUM_CRYPTO_SIGN_SECRETKEYBYTES)exit(1);echo base64_encode(sodium_crypto_sign_detached((string)file_get_contents($argv[1]),$key)).PHP_EOL;
