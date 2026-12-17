<?php
declare(strict_types=1);
namespace KodPazar\Modules;

/** Generic authorized local NDJSON export reader. No URLs, target credentials, SQL or writes. */
final class LocalJsonLinesReader implements MigrationReader
{
    private string $path;
    private const MAX_FILE=16777216;
    private const MAX_LINE=65536;

    public function __construct(string $approvedRoot,string $file,private array $source)
    {
        UniversalSchema::keys($source,['product','version','source_id','group','snapshot_digest']);
        if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}\\.ndjson$/D',$file)||!preg_match('/^[0-9a-f]{64}$/D',$source['snapshot_digest']))UniversalSchema::fail();
        $root=realpath($approvedRoot);
        $path=$root!==false?realpath($root.DIRECTORY_SEPARATOR.$file):false;
        if($root===false||$path===false||dirname($path)!==$root||is_link($root.DIRECTORY_SEPARATOR.$file)||!is_file($path))UniversalSchema::fail();
        $this->path=$path;
    }

    /** Check the same opened file before reading; source must be an immutable authorized export. */
    private function open()
    {
        $f=@fopen($this->path,'rb');
        if($f===false)throw new \RuntimeException('Source export unavailable.');
        try{
            if(!flock($f,LOCK_SH|LOCK_NB))throw new \RuntimeException('Source export unavailable.');
            $stat=fstat($f);
            $link=lstat($this->path);
            if(!$link||!$stat||$link['ino']!==$stat['ino']||$link['dev']!==$stat['dev'])UniversalSchema::fail();
            if(!$stat||($stat['mode']&0170000)!==0100000||$stat['size']>self::MAX_FILE)UniversalSchema::fail();
            $hash=hash_init('sha256');
            if(hash_update_stream($hash,$f,self::MAX_FILE+1)!==$stat['size']||!hash_equals($this->source['snapshot_digest'],hash_final($hash))||!rewind($f))UniversalSchema::fail();
            return $f;
        }catch(\Throwable $e){fclose($f);throw $e;}
    }

    public function manifest(): array
    {
        $f=$this->open();fclose($f);
        return ['product'=>$this->source['product'],'version'=>$this->source['version'],'source_id'=>$this->source['source_id'],
            'method'=>'migration_file','capabilities'=>['migration_file'],'groups'=>[$this->source['group']],'read_only'=>true,
            'snapshot_digest'=>$this->source['snapshot_digest']];
    }

    public function page(string $group,?string $cursor,int $limit): array
    {
        if($group!==$this->source['group']||$limit<1||$limit>100||($cursor!==null&&!preg_match('/^[1-9][0-9]{0,7}$/D',$cursor)))UniversalSchema::fail();
        $f=$this->open();
        try{
            $offset=$cursor===null?0:(int)$cursor;
            $size=fstat($f)['size'];
            if($offset>$size||($offset>0&&(fseek($f,$offset-1)!==0||fgetc($f)!=="\n"))||fseek($f,$offset)!==0)UniversalSchema::fail();
            $rows=[];
            while(count($rows)<$limit&&ftell($f)<$size){
                $line=fgets($f,self::MAX_LINE+2);
                if($line===false)UniversalSchema::fail();
                if(strlen($line)>self::MAX_LINE)UniversalSchema::fail();
                try{
                    $v=UniversalSchema::decode($line,self::MAX_LINE);
                    if(!$v instanceof \stdClass||!isset($v->fields)||!$v->fields instanceof \stdClass)UniversalSchema::fail();
                    $row=get_object_vars($v);
                    $row['fields']=get_object_vars($v->fields);
                    $rows[]=$row;
                }catch(\InvalidArgumentException $e){$rows[]=null;}
            }
            $next=ftell($f);
            if($next===false||$next>$size)UniversalSchema::fail();
            return ['records'=>$rows,'next_cursor'=>$next===$size?null:(string)$next];
        }finally{fclose($f);}
    }
}
