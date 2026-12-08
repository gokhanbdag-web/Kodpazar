<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class BackupDatabase
{
    public function __construct(private Database $db) {}

    private static function name(string $value): string
    {
        if(!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$value))throw new \RuntimeException('Unsupported database identifier.');
        return chr(96).$value.chr(96);
    }

    public function dump(\ZipArchive $zip,string $stage): void
    {
        $tables=[];
        foreach($this->db->all('SHOW FULL TABLES') as $row){
            [$name,$type]=array_values($row);
            if($type!=='BASE TABLE')throw new \RuntimeException('Backup supports base tables only.');
            $name=self::name($name);
            $ddl=array_values($this->db->one('SHOW CREATE TABLE '.$name))[1];
            if(!str_contains($ddl,'ENGINE=InnoDB'))throw new \RuntimeException('Backup supports InnoDB tables only.');
            $tables[trim($name,chr(96))]=$ddl;
        }
        if($this->db->all('SHOW TRIGGERS'))throw new \RuntimeException('Custom triggers require a separate database backup.');
        if(!$zip->addFromString('schema.json',json_encode($tables,JSON_THROW_ON_ERROR)))throw new \RuntimeException('Schema archive failed.');
        foreach($tables as $name=>$ddl){
            $path=$stage.'/rows-'.$name;
            $file=fopen($path,'xb');if(!$file)throw new \RuntimeException('Cannot stage rows.');
            chmod($path,0600);
            $this->db->pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,false);
            try{
                $stmt=$this->db->pdo->query('SELECT * FROM '.self::name($name));
                while($row=$stmt->fetch(\PDO::FETCH_ASSOC)){
                    $encoded=array_map(static fn($value)=>$value===null?null:base64_encode((string)$value),$row);
                    $line=json_encode($encoded,JSON_THROW_ON_ERROR)."\n";
                    if(fwrite($file,$line)!==strlen($line))throw new \RuntimeException('Cannot write backup rows.');
                }
                $stmt->closeCursor();
            }finally{fclose($file);$this->db->pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,true);}
            if(!$zip->addFile($path,'rows/'.$name.'.jsonl'))throw new \RuntimeException('Cannot archive table.');
        }
    }

    public function restore(\ZipArchive $zip): void
    {
        if($this->db->all('SHOW FULL TABLES'))throw new \RuntimeException('Restore target database must be empty.');
        $raw=$zip->getFromName('schema.json');
        $tables=json_decode($raw===false?'':$raw,true,512,JSON_THROW_ON_ERROR);
        if(!is_array($tables)||!isset($tables['schema_versions'],$tables['account_identities'],$tables['users'],$tables['tenants']))throw new \RuntimeException('Not a KodPazar database archive.');
        foreach($tables as $name=>$ddl){
            $quoted=self::name($name);
            if(!is_string($ddl)||!str_starts_with($ddl,'CREATE TABLE '.$quoted.' (')||!str_contains($ddl,'ENGINE=InnoDB')||$zip->locateName('rows/'.$name.'.jsonl')===false)throw new \RuntimeException('Invalid table archive.');
        }
        $this->db->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        try{
            foreach($tables as $ddl)$this->db->pdo->exec($ddl);
            foreach($tables as $name=>$ddl)$this->restoreRows($zip,$name);
        }finally{$this->db->pdo->exec('SET FOREIGN_KEY_CHECKS=1');}
    }

    private function restoreRows(\ZipArchive $zip,string $name): void
    {
        $table=self::name($name);
        $columns=array_column($this->db->all('SHOW COLUMNS FROM '.$table),'Field');
        $sql='INSERT INTO '.$table.' ('.implode(',',array_map([self::class,'name'],$columns)).') VALUES('.implode(',',array_fill(0,count($columns),'?')).')';
        $stream=$zip->getStream('rows/'.$name.'.jsonl');
        if(!$stream)throw new \RuntimeException('Missing table rows.');
        try{
            $this->db->transaction(function()use($stream,$columns,$sql){
                $stmt=$this->db->pdo->prepare($sql);
                while(($line=fgets($stream,33554433))!==false){
                    if(!str_ends_with($line,"\n"))throw new \RuntimeException('Invalid or oversized backup row.');
                    $row=json_decode($line,true,512,JSON_THROW_ON_ERROR);
                    if(array_keys($row)!==$columns)throw new \RuntimeException('Backup column mismatch.');
                    $values=[];
                    foreach($row as $value){
                        if($value===null){$values[]=null;continue;}
                        if(!is_string($value)||($decoded=base64_decode($value,true))===false)throw new \RuntimeException('Invalid backup field.');
                        $values[]=$decoded;
                    }
                    $stmt->execute($values);
                }
                if(!feof($stream))throw new \RuntimeException('Backup row read failed.');
            });
        }finally{fclose($stream);}
    }
}
