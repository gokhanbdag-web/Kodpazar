<?php
declare(strict_types=1);
// Test-only stand-in for the explicit supported web-server allowlist; never a deployment entry.
if(PHP_SAPI!=='cli-server'){http_response_code(404);exit;}
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
if(!is_string($path)||str_contains($path,'%')||str_contains($path,'\\')||preg_match('~(?:^|/)\.{1,2}(?:/|$)~',$path)){http_response_code(404);return true;}
if(preg_match('~^/assets/(?:app\.(?:css|js)|bootstrap(?:\.bundle)?\.min\.(?:css|js)|mfa-qr\.js|fonts/manrope-75274da\.ttf|vendor/qrcode-generator\.js)$~D',$path))return false;
if(!in_array($path,['/','/index.php','/panel','/panel/','/panel/index.php'],true)&&
    (preg_match('~^/(?:app|bin|db|tests|docs|assets|vendor|config|storage|private|logs|backup|\.)~i',$path)||is_file(dirname(__DIR__).$path)||is_dir(dirname(__DIR__).$path))){http_response_code(404);return true;}
if(getenv('KP_H04_TLS')==='1')$_SERVER['HTTPS']='on';
require dirname(__DIR__).'/index.php';
return true;
