<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\Maintenance;
$action=$argv[1]??'status';
if(!in_array($action,['on','off','status'],true)){fwrite(STDERR,"Usage: php bin/maintenance.php on|off|status\n");exit(2);}
if($action!=='status')Maintenance::set($action==='on');
echo Maintenance::enabled()?"Maintenance enabled\n":"Maintenance disabled\n";
