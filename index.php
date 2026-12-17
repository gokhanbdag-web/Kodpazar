<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
(new KodPazar\Http\Application())->run(in_array($path,['/panel','/panel/','/panel/index.php'],true));
