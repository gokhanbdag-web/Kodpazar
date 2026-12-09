<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('KP_BROWSER_FIXTURE')!=='1'){http_response_code(404);exit(2);}

final class ConcurrentProcesses
{
    public static function run(array $tasks): array
    {
        $dir=\KodPazar\Core\Config::directory().'/race-'.bin2hex(random_bytes(10));
        if(!mkdir($dir,0700))throw new RuntimeException('Race barrier unavailable');
        $children=[];$results=[];
        try{
            foreach($tasks as $i=>$task){
                $path=$dir.'/'.$i.'.json';
                file_put_contents($path,json_encode($task,JSON_THROW_ON_ERROR),LOCK_EX);chmod($path,0600);
                $process=proc_open([PHP_BINARY,__DIR__.'/session13-child.php',$path],[
                    0=>['pipe','r'],1=>['file',$dir.'/'.$i.'.out','w'],2=>['file',$dir.'/'.$i.'.err','w']
                ],$pipes);
                if(!is_resource($process))throw new RuntimeException('Race child failed to start');
                fclose($pipes[0]);$children[$i]=$process;
            }
            $deadline=microtime(true)+30;
            while(count(glob($dir.'/*.ready'))!==count($tasks)){
                if(microtime(true)>$deadline)throw new RuntimeException('Race barrier timeout');
                usleep(10000);
            }
            touch($dir.'/start');
            $deadline=microtime(true)+60;
            foreach($children as $i=>$process){
                do{
                    $status=proc_get_status($process);
                    if(!$status['running'])break;
                    if(microtime(true)>$deadline)throw new RuntimeException('Concurrent operation timeout');
                    usleep(10000);
                }while(true);
                $exit=$status['exitcode'];$close=proc_close($process);unset($children[$i]);
                if($exit!==0&&$close!==0)throw new RuntimeException('Concurrent child failed: '.substr((string)file_get_contents($dir.'/'.$i.'.err'),0,2000));
                $results[$i]=json_decode((string)file_get_contents($dir.'/'.$i.'.out'),true,32,JSON_THROW_ON_ERROR);
            }
            return $results;
        }finally{
            foreach($children as $process){proc_terminate($process,9);proc_close($process);}
            \KodPazar\Core\BackupFiles::clean($dir);
        }
    }
}
