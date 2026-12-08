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
        $table = ['category' => 'categories', 'brand' => 'brands', 'attribute' => 'catalog_attributes', 'attribute_value' => 'catalog_attribute_values'][$kind] ?? null;
        $external = trim($external);
        if (!$table || $external === '' || strlen($external) > 190 || preg_match('/[\x00-\x1f\x7f]/',$external)) {
            throw new \InvalidArgumentException('Eşleştirme bilgileri geçersiz.');
        }
        $this->db->transaction(function()use($tenant,$module,$connection,$kind,$local,$external,$table){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $this->connection($tenant,$module,$connection);
            if (!$this->db->one("SELECT id FROM $table WHERE tenant_id=? AND id=? FOR UPDATE", [$tenant, $local])) {
                throw new HttpError(404, 'Yerel kayıt bulunamadı.');
            }
            $this->db->execute(
                'INSERT INTO mappings(tenant_id,connection_id,kind,local_id,external_id) VALUES(?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE external_id=VALUES(external_id)',
                [$tenant, $connection, $kind, $local, $external]
            );
            if(in_array($kind,['category','brand'],true)){
                $this->db->execute('UPDATE channel_records SET local_id=NULL WHERE tenant_id=? AND connection_id=? AND kind=? AND local_id=? AND external_id<>?',[$tenant,$connection,$kind,$local,$external]);
                $this->db->execute('UPDATE channel_records SET local_id=? WHERE tenant_id=? AND connection_id=? AND kind=? AND external_id=? AND local_id IS NULL',[$local,$tenant,$connection,$kind,$external]);
            }
        });
    }

    public function remove(int $tenant, string $module, int $connection, int $id): void
    {
        $this->db->transaction(function()use($tenant,$module,$connection,$id){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $this->connection($tenant,$module,$connection);
            $row=$this->db->one('SELECT kind,local_id,external_id FROM mappings WHERE tenant_id=? AND connection_id=? AND id=? FOR UPDATE',[$tenant,$connection,$id]);
            if(!$row)throw new HttpError(404,'Eşleştirme bulunamadı.');
            $this->db->execute('DELETE FROM mappings WHERE tenant_id=? AND connection_id=? AND id=?', [$tenant, $connection, $id]);
            if(in_array($row['kind'],['category','brand'],true)){
                $remaining=$this->db->one('SELECT local_id FROM mappings WHERE tenant_id=? AND connection_id=? AND kind=? AND external_id=? ORDER BY local_id LIMIT 1',[$tenant,$connection,$row['kind'],$row['external_id']]);
                $this->db->execute('UPDATE channel_records SET local_id=? WHERE tenant_id=? AND connection_id=? AND kind=? AND external_id=? AND local_id=?',[$remaining['local_id']??null,$tenant,$connection,$row['kind'],$row['external_id'],$row['local_id']]);
            }
        });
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
