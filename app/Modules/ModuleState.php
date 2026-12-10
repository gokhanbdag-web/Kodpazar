<?php
declare(strict_types=1);
namespace KodPazar\Modules;

use KodPazar\Core\{Config,Database,Security};

final class ModuleState
{
    public function __construct(private Database $db,private string $key) {}

    private function encode(array $state): string
    {
        $json=json_encode($state,JSON_THROW_ON_ERROR);
        if(strlen($json)>262144)throw new \InvalidArgumentException('Module state exceeds 256 KiB.');
        return Security::encrypt($json,$this->key);
    }

    private function decode(string $encrypted): array
    {
        $state=json_decode(Security::decrypt($encrypted,$this->key),true,512,JSON_THROW_ON_ERROR);
        if(!is_array($state))throw new \RuntimeException('Invalid module state.');
        return $state;
    }

    public function read(int $tenant,int $connection,int $version): array
    {
        $row=$this->db->one('SELECT schema_version,encrypted_state FROM module_state WHERE tenant_id=? AND connection_id=?',[$tenant,$connection]);
        if(!$row)return [];
        if((int)$row['schema_version']!==$version)throw new \RuntimeException('Module state migration required.');
        return $this->decode($row['encrypted_state']);
    }

    public function save(int $tenant,int $connection,int $version,array $state): void
    {
        if(!$this->db->pdo->inTransaction()||$version<1)throw new \LogicException('Module state write requires an opted-in transaction.');
        $this->db->execute('INSERT INTO module_state(tenant_id,connection_id,schema_version,encrypted_state) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE schema_version=VALUES(schema_version),encrypted_state=VALUES(encrypted_state)',[$tenant,$connection,$version,$this->encode($state)]);
    }

    public static function migrate(Database $db,array $manifest,string $path): void
    {
        if(!$db->pdo->inTransaction())throw new \LogicException('Module migration requires transaction.');
        $version=$manifest['state_version']??0;
        $rows=$db->all('SELECT s.* FROM module_state s JOIN connections c ON c.tenant_id=s.tenant_id AND c.id=s.connection_id WHERE c.module_id=? AND s.schema_version<>? FOR UPDATE',[$manifest['id'],$version]);
        if(!$rows)return;
        if($version<1)throw new \RuntimeException('A module with retained state cannot drop state support.');
        $config=Config::read();
        if(!$config)throw new \RuntimeException('Application not configured.');
        $adapter=require $path.'/adapter.php';
        if(!$adapter instanceof StateMigrationAdapter)throw new \RuntimeException('Module state migration adapter required.');
        $store=new self($db,$config['key']);
        foreach($rows as $row){
            $state=$adapter->migrateState($store->decode($row['encrypted_state']),(int)$row['schema_version'],$version);
            $store->save((int)$row['tenant_id'],(int)$row['connection_id'],$version,$state);
        }
    }
}
