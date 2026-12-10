<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('KP_BROWSER_FIXTURE')!=='1')exit(2);
$storage=getenv('KODPAZAR_STORAGE');
if(!$storage||!is_dir($storage))exit(2);
file_put_contents($storage.'/session8-mail.log',stream_get_contents(STDIN)."\n---MESSAGE---\n",FILE_APPEND|LOCK_EX);
chmod($storage.'/session8-mail.log',0600);
