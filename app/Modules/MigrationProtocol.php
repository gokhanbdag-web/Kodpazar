<?php
declare(strict_types=1);
namespace KodPazar\Modules;

/**
 * Local-only bounded dry-run protocol. No target DB, network, publishing, stock or finance writes.
 * The local host supplies a verified owner/read grant and approved field mapping; never from a remote request.
 */
final class MigrationProtocol
{
    private array $manifest;
    private ?string $cursor=null;
    private array $seen=[];
    private array $cursors=[];
    private ?array $pending=null;
    private int $page=0;
    private bool $finished=false;
    private const METHODS=['continuous_api','migration_api','migration_file','migration_readonly_db'];

    public function __construct(private MigrationReader $reader,private array $grant,private array $mapping,private array $targetSchema)
    {
        UniversalSchema::keys($grant,['tenant','sector','owner','source_id','product','version','group','method','read_authorized','local_only','mapping_version','limit']);
        foreach(['tenant','sector','owner','source_id','product','group'] as $key)UniversalSchema::key($grant[$key]);
        UniversalSchema::version($grant['version']);
        UniversalSchema::version($grant['mapping_version']);
        if($grant['local_only']!==true||$grant['read_authorized']!==true||!is_int($grant['limit'])||$grant['limit']<1||$grant['limit']>100||
            !in_array($grant['method'],array_slice(self::METHODS,1),true))UniversalSchema::fail();
        UniversalSchema::definition($targetSchema);
        if($targetSchema['type']!=='object'||!$mapping||count($mapping)>64||array_diff(array_keys($mapping),array_keys($targetSchema['properties']))||
            array_diff($targetSchema['required'],array_keys($mapping)))UniversalSchema::fail();
        $sources=[];
        foreach($mapping as $target=>$source){
            UniversalSchema::key($target);
            UniversalSchema::key($source);
            if(self::secret($target)||self::secret($source)||isset($sources[$source]))UniversalSchema::fail();
            $sources[$source]=true;
        }
        $this->manifest=$this->checkedManifest();
    }

    private static function secret(string $key): bool
    {
        return (bool)preg_match('/password|secret|credential|token|api[_-]?key|private[_-]?key|card[_-]?number|cvv/i',$key);
    }

    private function checkedManifest(): array
    {
        try{$m=$this->reader->manifest();}catch(\Throwable $e){throw new \RuntimeException('Source manifest unavailable.');}
        UniversalSchema::keys($m,['product','version','source_id','method','capabilities','groups','read_only','snapshot_digest']);
        foreach(['product','version','source_id','method'] as $key)if($m[$key]!==$this->grant[$key])UniversalSchema::fail();
        if(!is_string($m['snapshot_digest'])||!preg_match('/^[0-9a-f]{64}$/D',$m['snapshot_digest']))UniversalSchema::fail();
        UniversalRegistry::names($m['groups']);
        UniversalRegistry::names($m['capabilities']);
        if(array_diff($m['capabilities'],self::METHODS)||$m['read_only']!==true||!in_array($this->grant['method'],$m['capabilities'],true)||!in_array($this->grant['group'],$m['groups'],true))UniversalSchema::fail();
        return $m;
    }

    /** One page at a time, preserving source identity and exact decimal strings; never guesses conversions. */
    public function preview(): array
    {
        if($this->finished||$this->pending!==null||$this->page>=500)throw new \LogicException('Migration preview not available.');
        if(UniversalSchema::digest($this->checkedManifest())!==UniversalSchema::digest($this->manifest))UniversalSchema::fail();
        try{$page=$this->reader->page($this->grant['group'],$this->cursor,$this->grant['limit']);}
        catch(\Throwable $e){throw new \RuntimeException('Source page unavailable.');}
        UniversalSchema::keys($page,['records','next_cursor']);
        if(!is_array($page['records']))UniversalSchema::fail();
        UniversalSchema::list($page['records'],$this->grant['limit']);
        $next=$page['next_cursor'];
        if($next!==null&&(!is_string($next)||!preg_match('/^[A-Za-z0-9._:-]{1,128}$/D',$next)||$next===$this->cursor||isset($this->cursors[hash('sha256',$next)])||!$page['records']))UniversalSchema::fail();
        $rows=[];$quarantine=[];$ids=[];
        foreach($page['records'] as $index=>$record){
            try{
                if(!is_array($record))UniversalSchema::fail();
                UniversalSchema::keys($record,['id','fields']);
                UniversalSchema::validate(UniversalSchema::identifier(),$record['id']);
                if(!is_array($record['fields'])||count($record['fields'])>64||isset($this->seen[$record['id']])||isset($ids[$record['id']]))UniversalSchema::fail();
                $ids[$record['id']]=true;
                $source=$record['fields'];
                // Never silently discard unmapped or secret fields; quarantine the record instead.
                if(array_diff(array_keys($source),array_values($this->mapping)))UniversalSchema::fail();
                $normalized=new \stdClass();
                foreach($this->mapping as $target=>$field){
                    if(array_key_exists($field,$source)){
                        $value=$source[$field];
                        if(!is_string($value)&&!is_int($value)&&!is_bool($value))UniversalSchema::fail();
                        $normalized->{$target}=$value;
                    }
                }
                UniversalSchema::validate($this->targetSchema,$normalized);
                $rows[]=['source_id'=>$record['id'],'source_digest'=>UniversalSchema::digest($record),'normalized'=>$normalized,'normalized_digest'=>UniversalSchema::digest($normalized)];
            }catch(\InvalidArgumentException|\JsonException $e){
                // No raw row, value, exception detail or private identifier leaves quarantine evidence.
                $quarantine[]=['row'=>$index+1,'reason'=>'invalid_or_unmapped'];
            }
        }
        $evidence=['contract'=>'migration-preview-v1','grant_digest'=>UniversalSchema::digest($this->grant),'source_manifest_digest'=>UniversalSchema::digest($this->manifest),
            'mapping_digest'=>UniversalSchema::digest([$this->mapping,$this->targetSchema]),'page'=>$this->page+1,
            'cursor_digest'=>$this->cursor===null?null:hash('sha256',$this->cursor),'next_digest'=>$next===null?null:hash('sha256',$next),
            'row_count'=>count($page['records']),'valid_count'=>count($rows),'quarantine_count'=>count($quarantine),
            'record_digests'=>array_map(static fn(array $r)=>[$r['source_digest'],$r['normalized_digest']],$rows),'quarantine'=>$quarantine];
        $digest=UniversalSchema::digest($evidence);
        $this->pending=['digest'=>$digest,'evidence'=>$evidence,'next'=>$next,'ids'=>$ids];
        return ['digest'=>$digest,'evidence'=>$evidence,'rows'=>$rows];
    }

    /** Explicit verified local owner approval for exactly this preview. Receipt is not an import or cutover. */
    public function approve(string $owner,string $digest,bool $confirmed): array
    {
        if(!$confirmed||$owner!==$this->grant['owner']||$this->pending===null||!hash_equals($this->pending['digest'],$digest)||
            $this->pending['evidence']['quarantine_count']!==0)throw new \InvalidArgumentException('Migration approval denied.');
        if(UniversalSchema::digest($this->checkedManifest())!==$this->pending['evidence']['source_manifest_digest'])UniversalSchema::fail();
        $this->seen+=$this->pending['ids'];
        $this->cursor=$this->pending['next'];
        if($this->cursor!==null)$this->cursors[hash('sha256',$this->cursor)]=true;
        $this->finished=$this->cursor===null;
        $receipt=['approved_preview'=>$digest,'page'=>++$this->page,'last_page'=>$this->finished,'target_written'=>false];
        $this->pending=null;
        return $receipt;
    }

    /** Review/retry discards only the local preview; source and target remain unchanged. */
    public function discard(): void
    {
        $this->pending=null;
    }
}
