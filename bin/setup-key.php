<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\Config;
if(Config::read())exit("Already installed\n");$file=Config::directory().'/setup.key';$key=bin2hex(random_bytes(24));umask(0077);$handle=fopen($file,'x');if(!$handle)exit("Setup key already exists.\n");fwrite($handle,$key);fclose($handle);echo $key.PHP_EOL;
