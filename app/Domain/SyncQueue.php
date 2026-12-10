<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Config,Database};
use KodPazar\Modules\Registry;

/**
 * Transactional publication of stock and price changes.
 * The worker reads the latest values at execution time, not a stale snapshot.
 */
final class SyncQueue
{
    public function __construct(private Database $db) {}

    public function forVariant(int $tenant, int $variant, string $operation): int
    {
        $row = $this->db->one('SELECT product_id FROM variants WHERE tenant_id=? AND id=?', [$tenant,$variant]);
        return $row ? $this->forProduct($tenant,(int)$row['product_id'],$operation) : 0;
    }

    public function forProduct(int $tenant, int $product, string $operation, ?int $onlyConnection=null): int
    {
        if (!$this->db->pdo->inTransaction()) {
            throw new \LogicException('Synchronization must be queued in the same transaction.');
        }
        if (!in_array($operation,['sync_stock','sync_price'],true)) {
            throw new \InvalidArgumentException('Unsupported synchronization operation.');
        }
        $config = Config::read();
        if (!$config) {
            throw new \LogicException('Configuration missing.');
        }
        $registry = new Registry($this->db,$config);
        $count = 0;
        foreach ($registry->connections($tenant,'marketplace') as $account) {
            if (!in_array($operation,$account['capabilities'],true)) {
                continue;
            }
            $connection = (int)$account['id'];
            if($onlyConnection!==null&&$connection!==$onlyConnection)continue;
            $listing = $this->db->one(
                "SELECT id FROM listings WHERE tenant_id=? AND connection_id=? AND product_id=? AND status='published' AND external_id IS NOT NULL",
                [$tenant,$connection,$product]
            );
            if (!$listing) {
                continue;
            }
            $payload = json_encode(['product_id'=>$product],JSON_THROW_ON_ERROR);
            $key = hash('sha256',$tenant.'|'.$connection.'|'.$operation.'|'.$payload.'|'.bin2hex(random_bytes(16)));
            $this->db->execute(
                'INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,?,?,?)',
                [$tenant,$connection,$operation,$payload,$key]
            );
            $count++;
        }
        return $count;
    }

    public function resyncTenant(int $tenant): void
    {
        $config=Config::read();
        if(!$config)return;
        $modules=(new Registry($this->db,$config))->available($tenant);
        foreach($modules as $module)if($module['type']==='marketplace')$this->resyncModule($tenant,$module['id']);
    }

    public function resyncModule(int $tenant,string $module): void
    {
        $config=Config::read();
        if(!$config)return;
        foreach((new Registry($this->db,$config))->connections($tenant,'marketplace') as $account){
            if($account['module_id']!==$module)continue;
            $connection=(int)$account['id'];
            foreach($this->db->all("SELECT product_id FROM listings WHERE tenant_id=? AND connection_id=? AND status='published' AND external_id IS NOT NULL",[$tenant,$connection]) as $row){
                foreach(['sync_stock','sync_price'] as $operation)$this->forProduct($tenant,(int)$row['product_id'],$operation,$connection);
            }
        }
    }
}
