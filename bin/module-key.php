<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if($argc!==2){fwrite(STDERR,"Usage: php bin/module-key.php /private/key-directory\n");exit(1);}
$dir=$argv[1];if(!is_dir($dir))mkdir($dir,0700,true);if(file_exists($dir.'/module-secret.key')||file_exists($dir.'/module-public.key'))exit("Keys already exist\n");
$pair=sodium_crypto_sign_keypair();umask(0077);file_put_contents($dir.'/module-secret.key',base64_encode(sodium_crypto_sign_secretkey($pair)));file_put_contents($dir.'/module-public.key',base64_encode(sodium_crypto_sign_publickey($pair)));echo "Keep the secret offline; copy only module-public.key into private application storage.\n";
