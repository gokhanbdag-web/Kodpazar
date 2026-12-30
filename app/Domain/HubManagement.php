<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Auth,Database,HttpError};

final class HubManagement
{
    private HubCategoryTargets $targets;
    public function __construct(private Database $db,private HubCapabilities $capabilities)
    {
        $this->targets=new HubCategoryTargets($db);
    }

    public function localConnections(): array
    {
        $owner=(new Auth($this->db))->user();
        if(!$owner||$owner['role']!=='owner')throw new HttpError(403,'Firma sahibi gerekli.');
        $rows=$this->db->all('SELECT h.connection_id id,c.name FROM hub_connection_bindings h JOIN connections c ON c.id=h.connection_id AND c.tenant_id=h.tenant_id WHERE h.tenant_id=? AND h.active=1 AND c.active=1 ORDER BY c.name,c.id LIMIT 200',[$owner['tenant_id']]);
        $out=[];
        foreach($rows as $row){
            try{
                $meta=$this->capabilities->manageLocal((int)$row['id'],'1',static fn(array $context,array $metadata)=>$metadata);
                $out[]=$row+['metadata'=>$meta];
            }catch(HttpError $e){if(!in_array($e->status,[403,404],true))throw $e;}
        }
        return $out;
    }

    public function local(int $connection,string $action,array $arguments): array
    {
        return $this->capabilities->manageLocal($connection,'1',fn(array $row,array $metadata)=>$this->execute($row,$metadata,$action,$arguments,true));
    }

    public function signed(array $claim,string $signature,string $grant,string $subject,string $version,string $action,array $arguments): array
    {
        return $this->capabilities->manageSigned($claim,$signature,$grant,$subject,$version,$action,$arguments,
            fn(array $row,array $metadata)=>$this->execute($row,$metadata,$action,$arguments,false));
    }

    private function execute(array $row,array $metadata,string $action,array $args,bool $ui): array
    {
        return match($action){
            'targets'=>['targets'=>$this->targets->choices($row,$metadata,$args['after'],$ui)],
            'preview'=>$this->targets->preview($row,$metadata,$args['mapping_id'],$ui),
            'approve'=>$this->targets->approve($row,$metadata,$args['mapping_id'],$args['digest'],$args['confirmed'],$ui),
            'revoke'=>$this->targets->revoke($row,$metadata,$args['category_id'],$args['revision'],$args['confirmed'],$ui),
            default=>throw new HttpError(404,'Hub işlemi bulunamadı.'),
        };
    }
}
