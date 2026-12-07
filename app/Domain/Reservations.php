<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class Reservations
{
    public function __construct(private Database $db) {}

    public function adjust(int $tenant, int $variant, int $warehouse, int $delta): void
    {
        if ($delta === 0) {
            throw new \InvalidArgumentException('Rezervasyon değişimi sıfır olamaz.');
        }
        $this->db->transaction(function () use ($tenant, $variant, $warehouse, $delta) {
            $keys = [$tenant, $variant, $warehouse];
            $row = $this->db->one(
                'SELECT quantity,reserved FROM inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=? FOR UPDATE',
                $keys
            );
            if (!$row) {
                throw new HttpError(404, 'Stok kaydı bulunamadı.');
            }
            $next = (int)$row['reserved'] + $delta;
            if ($next < 0 || $next > (int)$row['quantity']) {
                throw new HttpError(422, 'Rezervasyon miktarı stok sınırını aşıyor.');
            }
            $this->db->execute(
                'UPDATE inventory SET reserved=? WHERE tenant_id=? AND variant_id=? AND warehouse_id=?',
                [$next, ...$keys]
            );
            (new SyncQueue($this->db))->forVariant($tenant,$variant,'sync_stock');
        });
    }
}
