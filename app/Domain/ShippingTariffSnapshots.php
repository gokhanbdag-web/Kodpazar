<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;
use KodPazar\Modules\Registry;

final class ShippingTariffSnapshots
{
    public function __construct(private Database $db) {}

    public function capture(int $tenant,int $connection,string $kind,int $id,string $desi): void
    {
        if(!$this->db->pdo->inTransaction()||!in_array($kind,['full','partial'],true))throw new \LogicException('Invalid tariff snapshot context.');
        $minor=Money::minor($desi);
        if($minor===0)return; // No assumed conversion from weight to volumetric weight.
        $desi=Money::decimal($minor);
        $band=$this->db->one('SELECT upper_desi,gross_price FROM shipping_tariff_bands WHERE tenant_id=? AND connection_id=? AND upper_desi>=? ORDER BY upper_desi LIMIT 1 FOR UPDATE',[$tenant,$connection,$desi]);
        $this->db->execute('INSERT INTO shipping_tariff_snapshots(tenant_id,connection_id,record_kind,record_id,desi,upper_desi,gross_price) VALUES(?,?,?,?,?,?,?)',[$tenant,$connection,$kind,$id,$desi,$band['upper_desi']??null,$band['gross_price']??null]);
    }

    public function rows(int $tenant,string $module,Registry $registry): array
    {
        $registry->require($tenant,$module);
        return $this->db->all('SELECT s.*,c.name account FROM shipping_tariff_snapshots s JOIN connections c ON c.tenant_id=s.tenant_id AND c.id=s.connection_id AND c.active=1 WHERE s.tenant_id=? AND c.module_id=? ORDER BY s.quoted_at DESC,s.record_id DESC LIMIT 200',[$tenant,$module]);
    }
}
