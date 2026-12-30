<?php
declare(strict_types=1);
// Test-only PHP CLI-server bridge for trusted HTTPS server-variable semantics.
// Never accepts a client header as transport evidence; never enabled in deployment.
if(PHP_SAPI!=='cli-server'||getenv('KP_SCHEMA_HTTP_TEST')!=='1'){http_response_code(404);exit;}
if(getenv('KP_SCHEMA_HTTPS')==='1')$_SERVER['HTTPS']='on';
else unset($_SERVER['HTTPS']);
if(parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH)!=='/index.php'){http_response_code(404);exit;}
require dirname(__DIR__).'/index.php';
