<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\Registry;

final class Mappings
{
    public function __construct(private Database $db, private Registry $registry) {}

    private function connection(int $tenant, string $module, int $connection): void
    {
        foreach ($this->registry->connections($tenant, 'marketplace') as $account) {
            if ((int)$account['id'] === $connection && $account['module_id'] === $module) {
                return;
            }
        }
        throw new HttpError(404, 'Mağaza bağlantısı bulunamadı.');
    }

    public function save(int $tenant, string $module, int $connection, string $kind, int $local, string $external): void
    {
        $this->connection($tenant, $module, $connection);
        $table = ['category' => 'categories', 'brand' => 'brands', 'attribute' => 'catalog_attributes', 'attribute_value' => 'catalog_attribute_values'][$kind] ?? null;
        $external = trim($external);
        if (!$table || $external === '' || strlen($external) > 190) {
            throw new \InvalidArgumentException('Eşleştirme bilgileri geçersiz.');
        }
        if (!$this->db->one("SELECT id FROM $table WHERE tenant_id=? AND id=?", [$tenant, $local])) {
            throw new HttpError(404, 'Yerel kayıt bulunamadı.');
        }
        $this->db->execute(
            'INSERT INTO mappings(tenant_id,connection_id,kind,local_id,external_id) VALUES(?,?,?,?,?)
             ON DUPLICATE KEY UPDATE external_id=VALUES(external_id)',
            [$tenant, $connection, $kind, $local, $external]
        );
    }

    public function remove(int $tenant, string $module, int $connection, int $id): void
    {
        $this->connection($tenant, $module, $connection);
        $this->db->execute('DELETE FROM mappings WHERE tenant_id=? AND connection_id=? AND id=?', [$tenant, $connection, $id]);
    }

    public function rows(int $tenant, string $module): array
    {
        $rows = [];
        foreach ($this->registry->connections($tenant, 'marketplace') as $account) {
            if ($account['module_id'] !== $module) {
                continue;
            }
            foreach ($this->db->all('SELECT * FROM mappings WHERE tenant_id=? AND connection_id=? ORDER BY kind,local_id', [$tenant, $account['id']]) as $row) {
                $row['account'] = $account['name'];
                $rows[] = $row;
            }
        }
        return $rows;
    }
}
